/**
 * Database-free check of the order note on a phone's Review (specs/074, ckp-2): it stands inside the order summary there,
 * and the summary is drawn again by every cart answer (a discount code, a delivery choice answered late). The note, its
 * words and the shopper's place in it stay. The theme's own checkout-page.js on a small page, on a made-up address.
 * Run: node mizzey-site/tests/browser/checkout-note-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const summary = ( total ) => `<aside class="mizzey-checkout__summary"><h2>Order summary</h2><form class="mizzey-cart__code-form" novalidate><input type="text" name="coupon_code"><button class="mizzey-cart__code-apply">Apply</button></form>
<dl class="mizzey-cart__sums"><div class="mizzey-cart__sum--total"><dt>Total</dt><dd>${ total }</dd></div></dl></aside>`;
const PAGE = `<!doctype html><html lang="en-US"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="data:,">
<script type="importmap">{"imports":{"mizzey-theme/phone":"/theme/assets/js/phone.js","mizzey-theme/checkout-language":"/theme/assets/js/checkout-language.js"}}</script>
<script type="module" src="/theme/assets/js/checkout-page.js"></script></head>
<body><div class="mizzey-checkout" data-checkout data-step="review" data-shopper="one" data-messages='{"applied":"Applied","applying":"Applying","failed":"Failed"}' data-cart="${ ORIGIN }/cart" data-store-nonce="one" data-placed="${ ORIGIN }/placed">
<div class="mizzey-checkout__page"><div class="mizzey-checkout__main"><form data-checkout-form action="/checkout/" method="post" novalidate><div data-checkout-alert tabindex="-1" hidden><span data-checkout-alert-text></span></div>
<section data-checkout-address class="is-done"><h2 id="mizzey-checkout-address" tabindex="-1">Address</h2><div data-checkout-done></div><div data-checkout-open hidden><div data-checkout-fields></div></div></section></form>
<section data-checkout-shipping hidden><h2 id="mizzey-checkout-shipping-title" tabindex="-1">Shipping</h2></section><section data-checkout-payment hidden><h2 id="mizzey-checkout-payment-title" tabindex="-1">Payment</h2></section>
<section data-checkout-review><h2 id="mizzey-checkout-review-title" tabindex="-1">Review</h2><div data-checkout-note><label for="mizzey-checkout-note">Order notes</label><textarea id="mizzey-checkout-note" name="note" rows="3" form="mizzey-checkout-place-form"></textarea></div>
<div data-checkout-terms><input type="checkbox" name="terms" value="1"></div><form id="mizzey-checkout-place-form" data-checkout-place-form></form><button type="button" data-checkout-place>Place order</button></section>
</div><div class="mizzey-checkout__summary-host" data-checkout-part="summary">${ summary( 'EGP 500' ) }</div></div></div></body></html>`;

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	let failed = 0;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : { headless: true } ).catch( () => null );
		if ( ! browser ) {
			failed++;
			console.log( `not ok - ${ engine } was not found` );
			continue;
		}
		for ( const width of [ 390, 1440 ] ) {
			const context = await browser.newContext( { viewport: { width, height: 844 } } );
			const tab = await context.newPage();
			let release;
			const held = new Promise( ( done ) => { release = done; } );
			await tab.route( ORIGIN + '/**', async ( route ) => {
				const url = new URL( route.request().url() );
				if ( url.pathname.startsWith( '/theme/' ) ) {
					return route.fulfill( { contentType: 'text/javascript', body: fs.readFileSync( path.join( THEME, url.pathname.replace( '/theme/', '' ) ) ) } );
				}
				if ( url.pathname.startsWith( '/cart' ) ) {
					await held;
					return route.fulfill( { contentType: 'application/json', headers: { Nonce: 'two' }, body: JSON.stringify( { mizzey_checkout: { summary: summary( 'EGP 450' ) } } ) } );
				}
				return route.fulfill( { contentType: 'text/html', body: PAGE } );
			} );
			try {
				await tab.goto( ORIGIN + '/checkout/?step=review' );
				const phone = width < 1024;
				await tab.waitForFunction( ( inside ) => !! document.querySelector( '[data-checkout-part="summary"] #mizzey-checkout-note' ) === inside, phone, { timeout: 5000 } );
				await tab.fill( '[name="coupon_code"]', 'CODE10' );
				await tab.click( '.mizzey-cart__code-apply' );
				// The answer is still on its way: the shopper goes on to the note.
				await tab.click( '#mizzey-checkout-note' );
				await tab.keyboard.type( 'Leave it with' );
				release();
				await tab.waitForFunction( () => document.querySelector( '.mizzey-cart__sum--total dd' ).textContent === 'EGP 450', null, { timeout: 5000 } );
				await tab.keyboard.type( ' the guard' );
				const now = await tab.evaluate( () => {
					const note = document.querySelector( '#mizzey-checkout-note' );
					const sums = document.querySelector( '.mizzey-cart__sums' );
					return { count: document.querySelectorAll( '[data-checkout-note]' ).length, value: note?.value, focus: document.activeElement === note, above: note?.closest( '[data-checkout-note]' ).nextElementSibling === sums };
				} );
				assert.deepEqual( now, { count: 1, value: 'Leave it with the guard', focus: true, above: phone } );
				console.log( `ok - ${ engine } ${ width }: the note, its words and the caret stay when the summary is drawn again` );
			} catch ( error ) {
				failed++;
				console.log( `not ok - ${ engine } ${ width }: ${ String( error.message ).slice( 0, 700 ) }` );
			}
			await context.close();
		}
		await browser.close();
	}
	console.log( failed ? `${ failed } FAILED` : 'ALL PASSED' );
	process.exitCode = failed ? 1 : 0;
} )();
