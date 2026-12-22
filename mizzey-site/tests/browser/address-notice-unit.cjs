/**
 * Database-free check of the notice on My Account, Addresses (ACCT-04; C1-Notices: it "pauses on hover and focus"): the
 * real account-addresses.js with the theme's stylesheets.
 *
 * - On a touch screen a tap does not hold it: the browser keeps :hover on what was tapped last, so hover counts only
 *   where the device hovers.
 * - With a mouse, hover holds it, and so does the focus; on a touch screen only a keyboard's focus does. If its life has ended while held, it leaves when the
 *   pointer or the focus goes.
 * - Every other notice with a life line pauses under a mouse, the focus and toast.js's own mark (is-held) as before.
 *
 * Chromium and WebKit, a phone with touch (390 by 844) and 1440 wide, English and Arabic. Served by Playwright's request
 * routing on a made-up address, so no site is touched. Run: node mizzey-site/tests/browser/address-notice-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const asset = ( ...parts ) => fs.readFileSync( path.join( THEME, 'assets', ...parts ), 'utf8' );
const CSS = [ 'tokens', 'base', 'components', 'account-addresses' ].map( ( file ) => asset( 'css', file + '.css' ) ).join( '\n' );
const SCRIPT = asset( 'js', 'account-addresses.js' );
// The life is shortened; everything else is the theme's.
const LIFE = 700;
const notice = `<div class="mizzey-notice mizzey-notice--success" role="status"><span class="mizzey-notice__text"><strong>Address saved.</strong></span>
<button type="button" class="mizzey-notice__action">Undo</button><button type="button" class="mizzey-notice__close" aria-label="Close">x</button>
<span class="mizzey-notice__edge" aria-hidden="true"><span class="mizzey-notice__life"></span></span></div>`;
const pageOf = ( lang ) => `<!doctype html><html lang="${ lang }" dir="${ lang === 'ar' ? 'rtl' : 'ltr' }"><head><meta name="viewport" content="width=device-width, initial-scale=1"><style>${ CSS }
:root { --mizzey-motion-life-toast: ${ LIFE }ms; }</style></head><body><h1 class="mizzey-account__title">Addresses</h1>
<div class="mizzey-addresses" data-title="Addresses" data-document-title="Addresses"><div class="mizzey-addresses__notice" tabindex="-1">${ notice }</div></div>
<p style="margin-block-start:200px"><button type="button" id="elsewhere">Elsewhere</button></p>
<div id="toast" style="margin-block-start:80px">${ notice }</div><script src="/account-addresses.js"></script></body></html>`;

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const failures = [];
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : {} ).catch( () => null );
		if ( ! browser ) {
			console.log( `SKIP: ${ engine } was not found.` );
			continue;
		}
		const check = async ( name, body ) => {
			try {
				await body();
				console.log( `ok - ${ engine }: ${ name }` );
			} catch ( error ) {
				failures.push( name );
				console.log( `not ok - ${ engine }: ${ name }\n${ error.message }` );
			}
		};
		const open = async ( phone, lang ) => {
			const context = await browser.newContext( phone ? { hasTouch: true, isMobile: true, viewport: { width: 390, height: 844 } } : { viewport: { width: 1440, height: 900 } } );
			const page = await context.newPage();
			await page.route( ORIGIN + '/**', ( route ) => ( new URL( route.request().url() ).pathname === '/account-addresses.js'
				? route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } )
				: route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: pageOf( lang ) } ) ) );
			await page.goto( ORIGIN + '/my-account/addresses/' );
			return { page, close: () => context.close() };
		};
		const left = ( page ) => page.locator( '.mizzey-addresses__notice' ).count();
		const gone = ( page ) => page.waitForFunction( () => ! document.querySelector( '.mizzey-addresses__notice' ), null, { timeout: LIFE + 1500 } );
		const focusAway = ( page ) => page.evaluate( () => document.querySelector( '#elsewhere' ).focus() );
		const line = ( page, root ) => page.evaluate( ( at ) => getComputedStyle( document.querySelector( `${ at } .mizzey-notice__life` ) ).animationPlayState, root );
		/** The end of the life while the notice is held (a hold that came with its last frame). */
		const end = ( page ) => page.evaluate( () => document.querySelector( '.mizzey-addresses__notice .mizzey-notice__life' ).getAnimations().forEach( ( a ) => a.finish() ) );

		for ( const lang of [ 'en', 'ar' ] ) {
			for ( const [ what, target ] of [ [ 'Undo', '.mizzey-notice__action' ], [ 'the notice itself', '.mizzey-notice__text' ] ] ) {
				await check( `390 touch ${ lang }: after a tap on ${ what } the notice leaves at the end of its life, though :hover and the focus stay on it; the focus goes to the title, with no ring`, async () => {
					const { page, close } = await open( true, lang );
					assert.equal( await page.evaluate( () => matchMedia( '(hover: hover)' ).matches ), false, 'the phone does not hover' );
					await page.locator( `.mizzey-addresses__notice ${ target }` ).tap();
					assert.deepEqual( await page.evaluate( () => [ ':hover', ':focus-within' ].map( ( held ) => document.querySelector( '.mizzey-addresses__notice' ).matches( held ) ) ), [ true, true ], 'the browser keeps both after the tap' );
					assert.equal( await line( page, '.mizzey-addresses__notice' ), 'running' );
					await gone( page );
					assert.deepEqual( await page.evaluate( () => [ document.activeElement.className, document.activeElement.matches( ':focus-visible' ), scrollY ] ), [ 'mizzey-account__title', false, 0 ] );
					await close();
				} );
			}
			await check( `390 touch ${ lang }: a keyboard's focus holds it, and it leaves once the focus goes`, async () => {
				const { page, close } = await open( true, lang );
				await page.keyboard.press( 'Tab' );
				await page.evaluate( () => document.querySelector( '.mizzey-addresses__notice .mizzey-notice__action' ).focus( { focusVisible: true } ) );
				assert.equal( await line( page, '.mizzey-addresses__notice' ), 'paused' );
				await page.waitForTimeout( LIFE + 300 );
				assert.equal( await left( page ), 1 );
				await focusAway( page );
				await gone( page );
				await close();
			} );
			await check( `1440 mouse ${ lang }: hover holds it, and it leaves once the pointer goes`, async () => {
				const { page, close } = await open( false, lang );
				await page.locator( '.mizzey-addresses__notice .mizzey-notice__text' ).hover();
				await focusAway( page );
				await page.waitForTimeout( LIFE + 300 );
				assert.equal( await left( page ), 1 );
				await page.mouse.move( 700, 890 );
				await gone( page );
				await close();
			} );
		}
		await check( '1440 mouse: a life that ended under the pointer or the focus: it stays while either holds it and leaves when both have gone', async () => {
			const { page, close } = await open( false, 'en' );
			await page.locator( '.mizzey-addresses__notice .mizzey-notice__text' ).hover();
			await end( page );
			await page.waitForTimeout( 100 );
			assert.equal( await left( page ), 1, 'held by both' );
			await page.evaluate( () => document.querySelector( '.mizzey-addresses__notice .mizzey-notice__close' ).focus() );
			await page.mouse.move( 700, 890 );
			await page.waitForTimeout( 100 );
			assert.equal( await left( page ), 1, 'the focus moved inside and still holds it' );
			await focusAway( page );
			await page.waitForTimeout( 100 );
			assert.equal( await left( page ), 0, 'gone with the focus' );
			await close();
			const second = await open( false, 'en' );
			await second.page.locator( '.mizzey-addresses__notice .mizzey-notice__text' ).hover();
			await focusAway( second.page );
			await end( second.page );
			await second.page.waitForTimeout( 100 );
			assert.equal( await left( second.page ), 1, 'held by the pointer' );
			await second.page.mouse.move( 700, 890 );
			await second.page.waitForTimeout( 100 );
			assert.equal( await left( second.page ), 0, 'gone with the pointer' );
			await second.close();
		} );
		await check( 'every other notice: a mouse, the focus and is-held pause its line as before; after a tap it runs on', async () => {
			const { page, close } = await open( false, 'en' );
			assert.equal( await line( page, '#toast' ), 'running' );
			await page.locator( '#toast .mizzey-notice__text' ).hover();
			assert.equal( await line( page, '#toast' ), 'paused', 'hover' );
			await page.mouse.move( 0, 0 );
			assert.equal( await line( page, '#toast' ), 'running' );
			await page.evaluate( () => document.querySelector( '#toast .mizzey-notice__action' ).focus() );
			assert.equal( await line( page, '#toast' ), 'paused', 'focus' );
			await focusAway( page );
			await page.evaluate( () => document.querySelector( '#toast .mizzey-notice' ).classList.add( 'is-held' ) );
			assert.equal( await line( page, '#toast' ), 'paused', 'is-held' );
			await close();
			const touch = await open( true, 'en' );
			await touch.page.locator( '#toast .mizzey-notice__text' ).tap();
			assert.equal( await line( touch.page, '#toast' ), 'running' );
			await touch.close();
		} );
		await browser.close();
	}
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	} else {
		console.log( '\nall passed' );
	}
} )();
