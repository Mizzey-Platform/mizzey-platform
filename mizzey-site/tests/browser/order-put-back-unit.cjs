/**
 * Database-free checks of the order screen's put-back controls (specs/093, slice 3, AC-7 and AC-9): the refund hint in
 * a row of its own, and the returned parcel's waiting, errors, zero numbers, focus look and result. The page is the
 * markup StockPutBack and WooCommerce print, with WordPress's and WooCommerce's own admin sheets when a local runtime
 * is found (MIZZEY_WP_PATH, or app/wp above the repository), on a made-up address.
 * Run: node mizzey-site/tests/browser/order-put-back-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, REPO } = require( './_theme-preview.cjs' );

const SITE = path.join( REPO, 'mizzey-site', 'assets' );
const SHEETS = [ 'wp-admin/css/common.css', 'wp-admin/css/forms.css', 'wp-includes/css/buttons.css', 'wp-content/plugins/woocommerce/assets/css/admin.css' ];

function runtime() {
	const places = process.env.MIZZEY_WP_PATH ? [ process.env.MIZZEY_WP_PATH ] : [];
	for ( let dir = REPO; dir !== path.dirname( dir ); dir = path.dirname( dir ) ) {
		places.push( path.join( dir, 'app', 'wp' ) );
	}
	return places.find( ( place ) => SHEETS.every( ( sheet ) => fs.existsSync( path.join( place, sheet ) ) ) );
}

const admin = runtime();
const css = ( admin ? SHEETS.map( ( sheet ) => fs.readFileSync( path.join( admin, sheet ), 'utf8' ) ).join( '\n' ) : '' )
	+ fs.readFileSync( path.join( SITE, 'admin-plugin-styles.css' ), 'utf8' );
const script = fs.readFileSync( path.join( SITE, 'order-put-back.js' ), 'utf8' );

const figure = ( total ) => `<span hidden class="mizzey-put-back-refund" data-total="${ total }" data-label="Put the refunded items back in stock" data-hint="Only pieces that are back with you and fit to sell. Up to ${ total } can go back."></span>`;
const page = `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>${ css }</style></head><body class="wp-core-ui wp-admin post-type-shop_order">
<div id="order_data" class="panel"><div class="order_data_column_container"><div class="order_data_column" style="width:320px">
<p class="form-field form-field-wide" id="before"><label>Customer</label><input type="text"></p>
<div class="form-field form-field-wide mizzey-next-steps"><p id="mizzey-next-steps-title" class="mizzey-next-steps-title">Next step</p><p class="description">When the parcel is back.</p><p class="description mizzey-put-back-pointer">Use the button below.</p></div>
<div class="form-field form-field-wide mizzey-put-back" role="group" aria-labelledby="mizzey-put-back-title"><p id="mizzey-put-back-title" class="mizzey-put-back-title">Returned parcel</p><p class="description">Lower a number.</p>
<p><label for="mizzey-put-back-11">Mug</label> <input type="number" id="mizzey-put-back-11" form="mizzey-put-back-none" data-item="11" min="0" max="2" step="1" value="2"></p>
<p><button type="button" class="button" data-url="/answer" data-action="a" data-order="1" data-nonce="n" data-confirm="Sure?" data-busy="Putting back..." data-none="Enter at least 1 for an item." data-failed="No answer came back.">Put returned items back in stock</button></p>
<div class="mizzey-put-back-answer" role="status" tabindex="-1"></div></div></div></div></div>
<div id="woocommerce-order-items" style="width:900px"><div class="inside"><div class="wc-order-data-row wc-order-refund-items"><table class="wc-order-totals">
<tr><td class="label"><label for="restock_refunded_items">Restock refunded items:</label></td><td class="total"><input type="checkbox" id="restock_refunded_items" checked></td></tr>
<tr id="next"><td class="label">Amount already refunded:</td><td class="total">-100</td></tr></table></div>${ figure( 2 ) }</div></div>
<script>${ script }</script></body></html>`;

const failures = [];
async function check( name, run ) {
	try {
		await run();
		console.log( `ok   ${ name }` );
	} catch ( error ) {
		failures.push( name );
		console.log( `FAIL ${ name }\n     ${ error.message }` );
	}
}

/** The page, with each request answered by the next of `answers` once `release()` is called. */
async function open( browser, answers = [], options = {} ) {
	const context = await browser.newContext( { viewport: { width: 1280, height: 900 }, ...options } );
	const tab = await context.newPage();
	const seen = { posts: 0, asked: 0, errors: [] };
	const waiting = [];
	await context.route( '**/*', async ( route ) => {
		if ( new URL( route.request().url() ).pathname !== '/answer' ) {
			return route.fulfill( { status: 200, contentType: 'text/html', body: page } );
		}
		seen.posts++;
		await new Promise( ( done ) => waiting.push( done ) );
		const body = answers.shift();
		return body ? route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( body ) } ) : route.abort();
	} );
	tab.on( 'dialog', ( dialog ) => {
		seen.asked++;
		dialog.accept();
	} );
	tab.on( 'pageerror', ( error ) => seen.errors.push( error.message ) );
	await tab.goto( 'http://store.test/' );
	const release = async () => {
		while ( ! waiting.length ) {
			await tab.waitForTimeout( 10 );
		}
		waiting.shift()();
	};
	return { context, tab, seen, release };
}

const state = ( tab ) => tab.evaluate( () => {
	const button = document.querySelector( '.mizzey-put-back button' );
	const answer = document.querySelector( '.mizzey-put-back-answer' );
	const look = getComputedStyle( answer );
	return {
		button: button && [ button.textContent, button.getAttribute( 'aria-disabled' ), button.classList.contains( 'disabled' ) ],
		text: answer.textContent, role: answer.getAttribute( 'role' ), color: look.color, focused: document.activeElement === answer,
		ring: look.boxShadow !== 'none', padding: look.paddingInlineStart,
	};
} );
const READY = [ 'Put returned items back in stock', null, false ];
const RED = 'rgb(214, 54, 56)';
const BUTTON = '.mizzey-put-back button';
const said = ( tab, text ) => tab.waitForFunction( ( words ) => document.querySelector( '.mizzey-put-back-answer' ).textContent === words, text, { timeout: 5000 } );

( async () => {
	const { pw, launch } = loadPlaywright();
	const browser = await pw.chromium.launch( launch );

	await check( 'AC-7 the hint has a row of its own under the box, and leaves with it', async () => {
		const { context, tab, seen } = await open( browser );
		const read = () => tab.evaluate( () => {
			const box = document.getElementById( 'restock_refunded_items' );
			const hint = document.getElementById( 'mizzey-put-back-hint' );
			if ( ! box || ! hint ) {
				return [ Boolean( box ), Boolean( hint ), document.querySelectorAll( '.wc-order-totals tr' ).length ];
			}
			const cell = hint.parentElement;
			return { span: cell.colSpan, under: box.closest( 'tr' ).nextElementSibling === cell.parentElement, by: box.getAttribute( 'aria-describedby' ), align: getComputedStyle( hint ).textAlign, height: hint.getBoundingClientRect().height };
		} );
		const { height, ...rest } = await read();
		assert.deepEqual( rest, { span: 2, under: true, by: 'mizzey-put-back-hint', align: 'end' } );
		assert.ok( height < 45, `at most two lines, was ${ height }px` );
		await tab.evaluate( ( html ) => { document.querySelector( '.mizzey-put-back-refund' ).outerHTML = html; }, figure( 0 ) );
		await tab.waitForTimeout( 50 );
		assert.deepEqual( await read(), [ false, false, 1 ] );
		assert.deepEqual( seen.errors, [] );
		await context.close();
	} );

	await check( 'AC-9 the title looks and sits as Next step', async () => {
		const { context, tab } = await open( browser );
		const got = await tab.evaluate( () => [ 'next-steps', 'put-back' ].map( ( name ) => {
			const title = document.getElementById( `mizzey-${ name }-title` );
			const look = getComputedStyle( title );
			const group = title.parentElement;
			return [ look.fontSize, look.fontWeight, look.color, look.lineHeight, look.marginBottom, Math.round( title.getBoundingClientRect().top - group.previousElementSibling.getBoundingClientRect().bottom ) ];
		} ) );
		console.log( `     ${ JSON.stringify( got ) }` );
		assert.deepEqual( got[ 1 ], got[ 0 ] );
		await context.close();
	} );

	await check( 'AC-9 only zeros: said at once, no confirmation and no request', async () => {
		const { context, tab, seen } = await open( browser );
		await tab.fill( '[data-item]', '0' );
		await tab.click( BUTTON );
		const now = await state( tab );
		assert.deepEqual( [ now.text, now.role, now.color, seen.asked, seen.posts ], [ 'Enter at least 1 for an item.', 'alert', RED, 0, 0 ] );
		await context.close();
	} );

	await check( 'AC-9 waiting, an error that reads as one, and an old message cleared by the next send', async () => {
		const { context, tab, seen, release } = await open( browser, [ { success: false, data: { message: 'Refused.' } }, null, { success: true, data: { message: 'Put back in stock: 2 x Mug.', html: figure( 0 ) } } ] );
		await tab.click( BUTTON );
		assert.deepEqual( ( await state( tab ) ).button, [ 'Putting back...', 'true', true ] );
		await tab.click( BUTTON, { force: true } );
		await release();
		await said( tab, 'Refused.' );
		let now = await state( tab );
		assert.deepEqual( [ now.role, now.color, now.focused, now.ring, now.button, seen.posts ], [ 'alert', RED, true, false, READY, 1 ] );
		await tab.click( BUTTON );
		assert.equal( ( await state( tab ) ).text, '', 'the old message is gone while sending' );
		await release();
		await said( tab, 'No answer came back.' );
		assert.equal( ( await state( tab ) ).role, 'alert' );
		await tab.click( BUTTON );
		await release();
		await said( tab, 'Put back in stock: 2 x Mug.' );
		await tab.waitForTimeout( 50 );
		now = await state( tab );
		assert.deepEqual( [ now.role, now.color === RED, now.focused, now.ring, now.button ], [ 'status', false, true, false, null ] );
		assert.equal( await tab.locator( '.mizzey-put-back-pointer, #restock_refunded_items, #mizzey-put-back-hint' ).count(), 0, 'nothing points to the used button or offers a refund put-back' );
		assert.deepEqual( seen.errors, [] );
		await context.close();
	} );

	for ( const [ name, press ] of [ [ 'the button', async ( tab ) => { await tab.focus( BUTTON ); await tab.keyboard.press( 'Enter' ); } ], [ 'a number', async ( tab ) => { await tab.focus( '[data-item]' ); await tab.keyboard.press( 'Enter' ); } ] ] ) {
		await check( `AC-9 Enter on ${ name } shows the focus look on the answer, with space around the text`, async () => {
			const { context, tab, release } = await open( browser, [ { success: true, data: { message: 'Done.', html: figure( 0 ) } } ] );
			await press( tab );
			await release();
			await said( tab, 'Done.' );
			const now = await state( tab );
			assert.deepEqual( [ now.focused, now.ring, now.padding ], [ true, true, '4px' ] );
			await context.close();
		} );
	}
	await browser.close();

	const phone = await pw.webkit.launch( { headless: true } );
	await check( 'AC-9 WebKit with touch: no ring on the answer after a tap', async () => {
		const { context, tab, release } = await open( phone, [ { success: false, data: { message: 'Refused.' } } ], { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } );
		await tab.tap( BUTTON );
		await release();
		await said( tab, 'Refused.' );
		const now = await state( tab );
		assert.deepEqual( [ now.focused, now.ring ], [ true, false ] );
		await context.close();
	} );
	await phone.close();

	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exit( 1 );
	}
	console.log( '\nall passed' );
} )();
