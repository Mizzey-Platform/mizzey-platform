#!/usr/bin/env node
/**
 * The Arabic product page's letters, reading order and stillness (spec 066, slice 9), in Chromium and WebKit, at 390 and
 * 1440. Driven by t112, which passes a JSON plan as the only argument: { urls: { var, simple, latin }, notMade } (Arabic pages,
 * and the flavour "2 tubs" is not made in);
 * prints one JSON object: { checks: [{ ok, what }] }.
 *
 * - The gallery's counter, "Showing", and the line the limit opens: Arabic words in the Arabic face, the numbers in Inter.
 * - A value in Latin letters ("1 tub") reads left to right wherever it is printed: the options and their legends, the
 *   stock line, the line that says what to do, the buy bar, the delivery box, and a Latin name, which sits on the right.
 * - Nothing on the price's line moves sideways when the late fonts (Inter, Tajawal Medium) arrive.
 *
 * Playwright is test tooling on the developer's machine, not a dependency of the site (see _theme-preview.cjs).
 */

const fs = require( 'node:fs' );
const { loadPlaywright } = require( './_theme-preview.cjs' );

const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const checks = [];
const check = ( ok, what ) => checks.push( { ok: !! ok, what } );
const T = 90000;

/** Whether a value reads left to right in every place of a selector that prints it; where it does not, or is not printed. */
const order = ( page, selector, value ) => page.evaluate( ( [ sel, text ] ) => {
	const out = [];
	let seen = 0;
	for ( const el of document.querySelectorAll( sel ) ) {
		const walk = document.createTreeWalker( el, NodeFilter.SHOW_TEXT );
		for ( let node = walk.nextNode(); node; node = walk.nextNode() ) {
			const at = node.data.indexOf( text );
			if ( at < 0 || ! el.getClientRects().length ) {
				continue;
			}
			const x = ( i ) => {
				const range = document.createRange();
				range.setStart( node, i );
				range.setEnd( node, i + 1 );
				return range.getBoundingClientRect().left;
			};
			seen++;
			if ( x( at ) >= x( at + text.length - 1 ) ) {
				out.push( node.data );
			}
		}
	}
	return seen ? out.join( ' | ' ) : 'not printed';
}, [ selector, value ] );

/** The faces an element's words are drawn in (Chromium says). */
async function faces( page, selector ) {
	const client = await page.context().newCDPSession( page );
	await client.send( 'DOM.enable' );
	await client.send( 'CSS.enable' );
	const { root } = await client.send( 'DOM.getDocument', { depth: 0 } );
	const { nodeId } = await client.send( 'DOM.querySelector', { nodeId: root.nodeId, selector } );
	const { fonts } = await client.send( 'CSS.getPlatformFontsForNode', { nodeId } );
	await client.detach();
	return fonts.map( ( f ) => f.familyName.split( ' ' )[ 0 ] );
}

( async () => {
	const { pw, launch } = loadPlaywright();
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( engine === 'webkit' ? { headless: true } : launch );
		for ( const width of [ 390, 1440 ] ) {
			const at = `[${ engine } ar ${ width }]`;
			const ctx = await browser.newContext( { viewport: { width, height: 900 }, hasTouch: width === 390, isMobile: width === 390 } );
			await ctx.addCookies( [ { name: 'mizzey_consent', value: 'denied', url: new URL( plan.urls.var ).origin } ] );
			try {
				// ---- Reading order -----------------------------------------------------------------------------------
				let page = await ctx.newPage();
				// Pressed until the page has answered: WebKit's module may still be on its way.
				const choose = ( values, says ) => page.waitForFunction( ( [ all, said ] ) => {
					all.forEach( ( v ) => document.querySelector( `.mizzey-buy__option[data-value="${ v }"]` ).click() );
					return !! document.querySelector( '.mizzey-buy__message-text' ).textContent === said;
				}, [ values, says ], { timeout: 20000, polling: 300 } );
				await page.goto( plan.urls.var, { waitUntil: 'load', timeout: T } );
				await page.waitForFunction( () => ( document.querySelector( '.mizzey-gallery-counter' ) || { textContent: '' } ).textContent.includes( 'Vanilla' ), null, { timeout: T } );
				for ( const [ what, sel ] of [ [ 'an option', '.mizzey-buy__option-label' ], [ 'its legend', '.mizzey-buy__legend-value' ], [ 'the stock line', '.mizzey-buy__stock-text' ] ] ) {
					const wrong = await order( page, sel, '1 tub' );
					check( wrong === '', `PDP-05, PDP-06 ${ at } ${ what } reads "1 tub", left to right (${ wrong })` );
				}
				if ( width === 390 ) {
					await page.evaluate( () => window.scrollTo( 0, document.querySelector( '.mizzey-buy__delivery' ).getBoundingClientRect().top + window.scrollY ) );
					await page.waitForSelector( '.mizzey-buy-bar.is-shown', { timeout: T } );
					const wrong = await order( page, '.mizzey-buy-bar__note', '1 tub' );
					check( wrong === '', `PDP-08 ${ at } and the buy bar (${ wrong })` );
				}
				await choose( [ '2 tubs', plan.notMade ], true );
				check( await order( page, '.mizzey-buy__message-text', '2 tubs' ) === '', `PDP-06 ${ at } and the line about a choice that is not made (${ await page.textContent( '.mizzey-buy__message-text' ) })` );
				const returned = await order( page, '.mizzey-buy__policy span', '14 days' );
				check( returned === '', `PDP-15 ${ at } and a returns summary in Latin letters (${ returned })` );

				// ---- Letters -----------------------------------------------------------------------------------------
				await choose( [ '1 tub', 'Vanilla' ], false );
				const word = 'فانيليا';
				await page.evaluate( ( w ) => {
					document.querySelector( '.mizzey-gallery-counter > span' ).lastChild.data = ` · ${ w }`;
					const chip = document.querySelector( '.mizzey-gallery__showing' );
					chip.hidden = false;
					chip.textContent = w;
					// The line the store holds beside the controls, opened as the stepper opens it.
					const line = document.querySelector( '.mizzey-limit' );
					line.classList.add( 'is-shown' );
					line.querySelector( '.mizzey-limit__text' ).textContent = `وصلت إلى الحد المتاح لهذا المنتج ${ w }`;
				}, word );
				await page.waitForTimeout( 400 );
				const first = ( sel ) => page.evaluate( ( s ) => getComputedStyle( document.querySelector( s ) ).fontFamily.split( ',' )[ 0 ].replace( /"/g, '' ), sel );
				check( await first( '.mizzey-gallery-counter > span' ) === 'Tajawal' && await first( '.mizzey-gallery-counter bdi' ) === 'Inter', `PDP-02 ${ at } the counter's words are Tajawal, its numbers Inter` );
				if ( engine === 'chromium' ) {
					for ( const sel of [ '.mizzey-gallery-counter > span', '.mizzey-gallery__showing', '.mizzey-limit .mizzey-limit__text' ] ) {
						const drawn = await faces( page, sel );
						check( drawn.length > 0 && drawn.every( ( f ) => [ 'Tajawal', 'Inter' ].includes( f ) ), `PDP-02 ${ at } ${ sel } is drawn in the store's faces (${ drawn })` );
					}
				}
				await page.close();

				// ---- A Latin name ------------------------------------------------------------------------------------
				page = await ctx.newPage();
				await page.goto( plan.urls.latin, { waitUntil: 'load', timeout: T } );
				const name = await order( page, '.mizzey-buy__name', '24 oz' );
				check( name === '', `PDP-03 ${ at } a name in Latin letters reads left to right (${ name })` );
				const side = await page.evaluate( () => {
					const el = document.querySelector( '.mizzey-buy__name' );
					const range = document.createRange();
					range.selectNodeContents( el );
					return Math.round( el.getBoundingClientRect().right - range.getBoundingClientRect().right );
				} );
				check( side === 0, `PDP-03 ${ at } and sits on the page's side (${ side })` );
				await page.close();

				// ---- Stillness ---------------------------------------------------------------------------------------
				page = await ctx.newPage();
				let late = 0;
				await page.route( /(inter-var-latin|tajawal-500)[^/]*\.woff2/, async ( route ) => {
					late++;
					await new Promise( ( r ) => setTimeout( r, 1500 ) );
					await route.continue().catch( () => {} );
				} );
				await page.addInitScript( () => {
					window.mizzeySeen = {};
					const look = () => {
						for ( const part of [ 'price', 'old', 'save', 'saving', 'saving-amount' ] ) {
							const el = document.querySelector( `.mizzey-buy__${ part }` );
							const range = document.createRange();
							if ( el && el.getClientRects().length ) {
								range.selectNodeContents( el );
								const r = range.getBoundingClientRect();
								( window.mizzeySeen[ part ] = window.mizzeySeen[ part ] || [] ).push( r.left, r.right );
							}
						}
						requestAnimationFrame( look );
					};
					requestAnimationFrame( look );
				} );
				await page.goto( plan.urls.simple, { waitUntil: 'load', timeout: T } );
				await page.waitForTimeout( 2600 );
				const moved = await page.evaluate( () => Object.fromEntries( Object.entries( window.mizzeySeen ).map( ( [ part, all ] ) => {
					const side = ( odd ) => all.filter( ( x, i ) => i % 2 === odd );
					const spread = ( list ) => Math.max( ...list ) - Math.min( ...list );
					return [ part, Math.round( 10 * Math.max( spread( side( 0 ) ), spread( side( 1 ) ) ) ) / 10 ];
				} ) ) );
				// WebKit sets a word with a shadda ("وفّر") apart while its face is on the way: the price and the struck price there.
				const held = engine === 'chromium' ? [ 'price', 'old', 'save', 'saving', 'saving-amount' ] : [ 'price', 'old' ];
				check( late >= 2 && held.every( ( part ) => moved[ part ] <= 0.6 ), `PDP-04 ${ at } nothing of the price moves sideways when the late fonts arrive (${ JSON.stringify( moved ) }, ${ late } late)` );
				await page.close();
			} catch ( error ) {
				check( false, `${ at } stopped: ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
			}
			await ctx.close();
		}
		await browser.close();
	}
	console.log( JSON.stringify( { checks } ) );
} )().catch( ( e ) => {
	console.log( JSON.stringify( { checks, error: String( e && e.stack ? e.stack : e ) } ) );
	process.exit( 1 );
} );
