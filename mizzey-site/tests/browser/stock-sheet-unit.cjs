/**
 * Database-free check of the stock sheet screen (specs/093-own-stock-sheet-and-returns, FR-005, FR-007, FR-008, FR-011).
 *
 * The pages are the ones StockSheetScreen prints: tools/tests/test_stock_sheet.py makes them over its own small shop and
 * passes their file, so this is run by that test and not by hand. They are served on a made-up address with the
 * screen's own script and styles, and with WordPress's own admin styles when MIZZEY_WP_PATH names a WordPress. What the
 * server would answer is said by each case.
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, REPO } = require( './_theme-preview.cjs' );

const PAGES = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const ORIGIN = 'http://store.test';
const ASSETS = path.join( REPO, 'mizzey-site', 'assets' );
const WP = process.env.MIZZEY_WP_PATH || '';
const ADMIN = [ 'wp-admin/css/common.css', 'wp-admin/css/forms.css', 'wp-includes/css/buttons.css' ].map( ( file ) => path.join( WP, file ) ).filter( ( file ) => WP && fs.existsSync( file ) );
const read = ( file ) => ( fs.existsSync( file ) ? fs.readFileSync( file, 'utf8' ) : '' );
const STYLES = '.widefat{width:100%}.widefat td,.widefat th{padding:8px 10px}\n' + ADMIN.map( read ).join( '\n' ) + '\nbody{margin:0;min-width:0}\n' + read( path.join( ASSETS, 'stock-sheet.css' ) );
const document_ = ( name ) => `<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>${ STYLES }</style></head><body class="wp-admin wp-core-ui">${ PAGES[ name ] }<script src="/stock-sheet.js"></script></body></html>`;

const wait = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );
const APPLY = 'button:text-is("Apply this sheet")';
const DISCARD = 'text="Discard this sheet"';
const box = ( page, css ) => page.locator( css ).first().boundingBox();
const said = ( json, after = 0 ) => ( { json, after } );
const REFUSED = said( { error: 'Give a reason of at least 3 characters. Nothing was changed.', busy: false } );

async function fill( page ) {
	await page.fill( '#mizzey-stock-sheet-reason', 'Shelf count' );
	await page.check( 'input[name="read"]' );
}

const CASES = {
	async 'FR-008 a double press on Apply after a refusal applies, and discards nothing'( { page, posts, answers } ) {
		await fill( page );
		answers.apply = [ REFUSED, said( { done: 50, total: 60, text: '50 of 60 rows applied', html: PAGES.applyingPart, said: '' }, 900 ), said( {}, 60000 ) ];
		await page.click( APPLY );
		await page.waitForSelector( '[data-sheet-stopped]:visible' );
		const before = await box( page, APPLY );
		const [ x, y ] = [ before.x + before.width / 2, before.y + before.height - 4 ];
		await page.mouse.move( x, y );
		await page.mouse.down();
		await page.mouse.up();
		await wait( 80 );
		assert.deepEqual( await box( page, APPLY ), before, 'Apply moved under the pointer' );
		await page.mouse.down();
		await page.mouse.up();
		await wait( 300 );
		await page.locator( DISCARD ).first().click( { force: true } );
		await wait( 1100 );
		assert.deepEqual( posts.filter( ( one ) => one.what === 'discard' ), [], 'a discard was sent' );
		assert.equal( posts.filter( ( one ) => one.what === 'apply' ).length, 3, 'the refused press, the first batch, and the one after it' );
		// While its rows are being applied, stopping cannot be pressed.
		await page.locator( 'text="Stop here and keep what was applied"' ).click( { force: true } );
		assert.equal( await page.locator( 'text="Yes, stop here"' ).isVisible(), false );
	},
	async 'FR-011 a discard asks first, in place, and then says what it did'( { page, posts, answers } ) {
		answers.discard = [ REFUSED, said( { html: PAGES.noPart.replace( '3. The sheet</h2>', '3. The sheet</h2><div id="mizzey-stock-sheet-message" tabindex="-1"><p>The sheet was discarded.</p></div>' ) } ) ];
		await page.dblclick( DISCARD );
		await wait( 100 );
		assert.deepEqual( posts, [], 'the first press sent it' );
		assert.ok( await page.locator( 'text=None of it is applied' ).isVisible(), 'it says that nothing is applied' );
		await page.click( 'text="Keep it"' );
		assert.equal( await page.locator( 'text=None of it is applied' ).isVisible(), false );
		assert.equal( await page.evaluate( () => document.activeElement.tagName ), 'SUMMARY' );
		await page.click( DISCARD );
		await page.click( 'text="Yes, discard it"' );
		await page.locator( '[data-sheet-stopped]:visible' ).waitFor();
		await page.click( 'text="Yes, discard it"' );
		await page.waitForSelector( 'text="The sheet was discarded."' );
		assert.equal( await page.evaluate( () => document.activeElement.id ), 'mizzey-stock-sheet-message' );
		assert.equal( posts.length, 2 );
		assert.ok( ! posts[ 0 ].body.includes( 'name="stop"' ) );
	},
	'FR-011 stopping a part applied sheet is asked for by that name': { on: 'applying', async run( { page, posts, answers } ) {
		answers.discard = [ said( { html: PAGES.noPart } ) ];
		await page.click( 'text="Stop here and keep what was applied"' );
		assert.deepEqual( posts, [] );
		assert.ok( await page.locator( 'text=The rows applied so far stay applied' ).isVisible() );
		await page.click( 'text="Yes, stop here"' );
		await wait( 200 );
		assert.match( posts[ 0 ].body, /name="stop"\r\n\r\n1/ );
	} },
	async 'FR-008 a refusal leaves the focus on the button and is announced'( { page, answers } ) {
		await fill( page );
		answers.apply = [ REFUSED, 'lost' ];
		await page.focus( APPLY );
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( '[data-sheet-stopped]:visible' );
		const seen = () => page.evaluate( () => ( { on: document.activeElement.textContent, role: document.querySelector( '[data-sheet-stopped]:not([hidden])' ).getAttribute( 'role' ), text: document.querySelector( '[data-sheet-stopped]:not([hidden])' ).textContent } ) );
		assert.deepEqual( await seen(), { on: 'Apply this sheet', role: 'alert', text: 'Give a reason of at least 3 characters. Nothing was changed.' } );
		await page.keyboard.press( 'Enter' );
		await page.waitForFunction( () => document.querySelector( '[data-sheet-stopped]:not([hidden])' )?.textContent.includes( 'It stopped' ) );
		assert.equal( ( await seen() ).on, 'Apply this sheet' );
	},
	'FR-005 each download fills in its own time, by the server': { on: 'downloaded', async run( { page, posts, answers } ) {
		const field = page.locator( '#mizzey-stock-sheet-started' );
		const button = page.locator( 'button:text-is("Download stock sheet")' );
		const get = async () => {
			const file = page.waitForEvent( 'download' );
			await button.click();
			assert.equal( ( await file ).suggestedFilename(), 'stock-sheet-2026-12-25-1130.xlsx' );
			await wait( 100 );
		};
		assert.equal( await field.inputValue(), '2026-12-24T09:00:05' );
		answers.download = [ { file: '2026-12-25T11:30:07' }, { file: '2026-12-25T11:45:08' }, { file: '2026-12-25T11:50:09' }, said( { error: 'None of these products has a row in a stock sheet.' } ) ];
		await get();
		assert.equal( await field.inputValue(), '2026-12-25T11:30:07', 'the field kept an older download' );
		assert.equal( await page.locator( '[data-sheet-typed]' ).isVisible(), false );
		await field.fill( '2026-12-25T10:00:00' );
		await get();
		assert.match( await field.inputValue(), /^2026-12-25T10:00/, 'a typed time was overwritten' );
		assert.match( await page.locator( '[data-sheet-typed]' ).innerText(), /2026-12-25 11:45:08/ );
		await page.click( 'text="Use the time of the download"' );
		assert.equal( await field.inputValue(), '2026-12-25T11:45:08' );
		assert.equal( await page.evaluate( () => document.activeElement.id ), 'mizzey-stock-sheet-started' );
		assert.equal( await page.locator( '[data-sheet-typed]' ).isVisible(), false );
		await get();
		assert.equal( await field.inputValue(), '2026-12-25T11:50:09', 'a time taken over is not a typed one' );
		await button.click();
		await page.waitForSelector( 'text="None of these products has a row in a stock sheet."' );
		assert.equal( posts.length, 4 );
	} },
	'FR-005 a first download fills in a blank field': { on: 'fresh', async run( { page, answers } ) {
		answers.download = [ { file: '2026-12-25T11:30:07' } ];
		const file = page.waitForEvent( 'download' );
		await page.click( 'button:text-is("Download stock sheet")' );
		await file;
		await wait( 100 );
		assert.equal( await page.inputValue( '#mizzey-stock-sheet-started' ), '2026-12-25T11:30:07' );
	} },
	'FR-007 on a phone the preview scrolls in its own box': { phone: true, run: narrow },
	'FR-014 on a phone the result scrolls in its own box': { phone: true, on: 'applied', run: narrow },
	'a tap leaves no ring, a key shows one, and every target is 44 high': { phone: true, async run( { page } ) {
		const ring = () => page.evaluate( () => [ getComputedStyle( document.activeElement ).boxShadow, getComputedStyle( document.activeElement ).outlineStyle ].join() );
		await page.tap( DISCARD );
		await page.waitForSelector( 'text="Keep it"' );
		assert.equal( await ring(), 'none,none' );
		const small = await page.evaluate( () => [ ...document.querySelectorAll( 'button, summary, a.button, input:not([type=hidden]), select, label:has(input)' ) ].filter( ( el ) => el.checkVisibility() && ! ( el.type === 'checkbox' ) ).map( ( el ) => [ el.textContent || el.name, el.getBoundingClientRect().height ] ).filter( ( one ) => one[ 1 ] < 44 ) );
		assert.deepEqual( small, [] );
		await page.focus( '#mizzey-stock-sheet-reason' );
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Tab' );
		assert.notEqual( await ring(), 'none,none' );
	} },
};

async function narrow( { page } ) {
	const seen = await page.evaluate( () => {
		const region = document.querySelector( '[role="region"]' );
		return { page: document.documentElement.scrollWidth, name: region && region.getAttribute( 'aria-label' ), tab: region && region.tabIndex, inner: region && region.scrollWidth, outer: region && region.clientWidth };
	} );
	assert.equal( seen.page, 390, 'the page is ' + seen.page + ' wide' );
	assert.ok( seen.name && seen.tab === 0 && seen.inner > seen.outer, JSON.stringify( seen ) );
	await page.focus( '[role="region"]' );
	await page.keyboard.press( 'ArrowRight' );
	await page.waitForFunction( () => document.querySelector( '[role="region"]' ).scrollLeft > 0 );
}

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	let failed = 0;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : {} ).catch( () => null );
		if ( ! browser ) {
			console.log( `SKIP: ${ engine } was not found.` );
			continue;
		}
		for ( const [ name, one ] of Object.entries( CASES ) ) {
			const { on = 'checked', phone = false, run = one } = one;
			const context = await browser.newContext( phone ? { hasTouch: true, isMobile: true, viewport: { width: 390, height: 800 } } : { viewport: { width: 1440, height: 900 } } );
			const page = await context.newPage();
			page.setDefaultTimeout( 4000 );
			const posts = [], answers = {}, errors = [];
			page.on( 'pageerror', ( error ) => errors.push( error.message ) );
			await context.route( ORIGIN + '/**', async ( route ) => {
				const url = new URL( route.request().url() );
				if ( url.pathname === '/stock-sheet.js' ) {
					return route.fulfill( { contentType: 'text/javascript', body: read( path.join( ASSETS, 'stock-sheet.js' ) ) } );
				}
				if ( route.request().method() !== 'POST' ) {
					return route.fulfill( { contentType: 'text/html; charset=utf-8', body: document_( on ) } );
				}
				const what = url.searchParams.get( 'action' ).split( '_' ).pop();
				posts.push( { what, body: route.request().postData() || '' } );
				const answer = ( answers[ what ] || [] ).shift() || 'lost';
				if ( answer === 'lost' ) {
					return route.abort();
				}
				if ( answer.file ) {
					return route.fulfill( { contentType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', headers: { 'Content-Disposition': 'attachment; filename="stock-sheet-2026-12-25-1130.xlsx"', 'X-Mizzey-Downloaded': answer.file }, body: 'file' } );
				}
				await wait( answer.after );
				return route.fulfill( { json: answer.json } ).catch( () => {} );
			} );
			try {
				await page.goto( ORIGIN + '/wp-admin/edit.php' );
				await run( { page, posts, answers } );
				assert.deepEqual( errors, [] );
				console.log( `ok - ${ engine }: ${ name }` );
			} catch ( error ) {
				failed++;
				console.log( `not ok - ${ engine }: ${ name }\n${ error.message.split( '\n' ).slice( 0, 8 ).join( '\n' ) }` );
			}
			await context.close().catch( () => {} );
		}
		await browser.close();
	}
	console.log( failed ? `\n${ failed } failed` : '\nall passed' );
	process.exit( failed ? 1 : 0 );
} )();
