/**
 * Database-free check of the notice on My Account, Addresses (ACCT-04; C1-Notices: it "pauses on hover and focus"): the
 * real account-addresses.js and toast.js with the theme's stylesheets.
 *
 * - On a touch screen a tap does not hold it: the browser keeps :hover on what was tapped last, so hover counts only
 *   where the device hovers.
 * - With a mouse, hover holds it; the focus holds it only from the keyboard, with a mouse as on a touch screen. If its
 *   life has ended while held, it leaves when the pointer or the focus goes.
 * - After a save it takes the focus, by a tap on Save or by the phone keyboard's Go alike without a ring, and its life
 *   starts once it is fully shown (C1-Motion-Moments 4.5: the card drops first).
 * - A link to a form in place (Edit) waits as busy at once; the loading line comes after 300 ms, finishes and goes, and
 *   a line that the page layer shows is left alone (specs/071 FR-022, FR-023).
 * - Every other notice (toast.js): a mouse and the focus hold its line and its life; after a tap it leaves on time.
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
const SCRIPTS = { '/account-addresses.js': asset( 'js', 'account-addresses.js' ), '/toast.js': asset( 'js', 'toast.js' ) };
// The life is shortened; everything else is the theme's.
const LIFE = 700;
const TOAST = 1800; // A toast takes 500 ms to come up, and is pressed once it stands still.
const notice = `<div class="mizzey-notice mizzey-notice--success" role="status"><span class="mizzey-notice__text"><strong>Address saved.</strong></span>
<button type="button" class="mizzey-notice__action">Undo</button><button type="button" class="mizzey-notice__close" aria-label="Close">x</button>
<span class="mizzey-notice__edge" aria-hidden="true"><span class="mizzey-notice__life"></span></span></div>`;
const root = ( body ) => `<div class="mizzey-addresses" data-title="Addresses" data-document-title="Addresses">${ body }</div>`;
const saved = root( `<div class="mizzey-addresses__notice" tabindex="-1">${ notice }</div>` );
const form = root( `<form class="mizzey-addresses__form" data-address-form method="post" action="${ ORIGIN }/my-account/addresses/">
<input type="hidden" name="state" value="C"><input type="hidden" name="city" value="nasr"><p><input name="first_name" aria-label="First name"></p><button type="submit">Save address</button></form>` );
const edit = root( `<p><a href="${ ORIGIN }/my-account/addresses/?edit=1" data-address-nav>Edit</a></p>` );
const SLOW = 800;
// The answer to a save: the notice, and the card it is about.
const answer = { ok: true, url: ORIGIN + '/my-account/addresses/', html: root( `<div class="mizzey-addresses__notice" tabindex="-1">${ notice }</div>
<article class="mizzey-addresses__card" data-address-saved><p>12 Abbas El Akkad</p></article>` ) };
const pageOf = ( lang, body = saved ) => `<!doctype html><html lang="${ lang }" dir="${ lang === 'ar' ? 'rtl' : 'ltr' }"><head><meta name="viewport" content="width=device-width, initial-scale=1"><style>${ CSS }
:root { --mizzey-motion-life-toast: ${ LIFE }ms; }</style></head><body><h1 class="mizzey-account__title">Addresses</h1>
${ body }
<p style="margin-block-start:200px"><button type="button" id="elsewhere">Elsewhere</button></p>
<div class="mizzey-card-toasts" id="toast"></div><template id="mizzey-card-toast-added">${ notice }</template><script>window.inPlaceNavigation={push:(add)=>add({register:(name,script)=>document.querySelector(script.selector)&&script.mount(document.body,{first:true})})}</script><script src="/account-addresses.js"></script>
<script type="module">import { show } from '/toast.js'; window.toast = () => { document.documentElement.style.setProperty( '--mizzey-motion-life-toast', '${ TOAST }ms' ); show( 'card', 'added' ); }; window.ready = true;</script></body></html>`;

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
		const open = async ( phone, lang, body = saved ) => {
			const context = await browser.newContext( phone ? { hasTouch: true, isMobile: true, viewport: { width: 390, height: 844 } } : { viewport: { width: 1440, height: 900 } } );
			const page = await context.newPage();
			await page.route( ORIGIN + '/**', async ( route ) => {
				if ( route.request().url().endsWith( '?edit=1' ) ) {
					await new Promise( ( resolve ) => setTimeout( resolve, SLOW ) );
					return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: pageOf( lang, form ) } );
				}
				const script = SCRIPTS[ new URL( route.request().url() ).pathname ];
				if ( script ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: script } );
				}
				return route.request().method() === 'POST' ? route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( answer ) } )
					: route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: pageOf( lang, body ) } );
			} );
			await page.goto( ORIGIN + '/my-account/addresses/' );
			await page.waitForFunction( () => window.ready );
			return { page, close: () => context.close() };
		};
		const left = ( page ) => page.locator( '.mizzey-addresses__notice' ).count();
		const gone = ( page ) => page.waitForFunction( () => ! document.querySelector( '.mizzey-addresses__notice' ), null, { timeout: LIFE + 1500 } );
		const focusAway = ( page ) => page.evaluate( () => document.querySelector( '#elsewhere' ).focus() );
		const line = ( page, root ) => page.evaluate( ( at ) => getComputedStyle( document.querySelector( `${ at } .mizzey-notice__life` ) ).animationPlayState, root );
		/** The end of the life while the notice is held (a hold that came with its last frame). */
		const end = ( page ) => page.evaluate( () => document.querySelector( '.mizzey-addresses__notice .mizzey-notice__life' ).getAnimations().forEach( ( a ) => a.finish() ) );

		/** The link's busy state and the loading line, on the press, once the line is due, on the answer and at the end. */
		const steps = ( page, before = () => {} ) => page.evaluate( async ( prepare ) => {
			const html = document.documentElement;
			const link = document.querySelector( '[data-address-nav]' );
			const wait = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );
			const look = () => [ link.getAttribute( 'aria-busy' ), html.classList.contains( 'mizzey-nav' ), html.classList.contains( 'mizzey-nav-done' ) ];
			( 0, eval )( `( ${ prepare } )` )();
			link.click();
			const seen = [ look() ];
			await wait( 450 );
			seen.push( look() );
			while ( ! document.querySelector( '[data-address-form]' ) ) { await wait( 10 ); }
			seen.push( look() );
			await wait( 600 );
			seen.push( look() );
			return seen;
		}, before.toString() );
		await check( 'a link to a form in place is busy from the press; its line comes when the answer is slow, finishes and goes', async () => {
			const { page, close } = await open( true, 'en', edit );
			assert.deepEqual( await steps( page ), [ [ 'true', false, false ], [ 'true', true, false ], [ null, true, true ], [ null, false, false ] ] );
			await close();
		} );
		await check( 'a loading line that was there, or that the page layer shows, is not taken away by the form', async () => {
			for ( const before of [ () => document.documentElement.classList.add( 'mizzey-nav' ), () => { document.documentElement.dataset.navigationState = 'loading'; } ] ) {
				const { page, close } = await open( true, 'en', edit );
				assert.deepEqual( ( await steps( page, before ) ).slice( 1 ), [ [ 'true', true, false ], [ null, true, false ], [ null, true, false ] ], before.toString() );
				await close();
			}
		} );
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
			await page.evaluate( () => document.querySelector( '.mizzey-addresses__notice .mizzey-notice__close' ).focus( { focusVisible: true } ) );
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
		/** When the notice of a save came, was first fully shown and went, and what held the focus meanwhile. */
		const watch = ( page ) => page.evaluate( () => {
			window.times = {};
			const look = () => {
				const shown = document.querySelector( '.mizzey-addresses__notice' );
				const now = performance.now();
				if ( shown && ! times.came ) {
					times.came = now;
					times.focus = [ document.activeElement === shown, shown.matches( ':focus-visible' ) ];
				}
				if ( shown && ! times.full && getComputedStyle( shown ).opacity === '1' ) {
					times.full = now;
					times.life = new DOMMatrix( getComputedStyle( shown.querySelector( '.mizzey-notice__life' ) ).transform ).a;
				}
				if ( ! shown && times.came ) {
					times.went = now;
					return;
				}
				requestAnimationFrame( look );
			};
			look();
		} );
		const SAVES = {
			'a tap on Save': async ( page ) => {
				await page.locator( '[name="first_name"]' ).tap();
				await page.keyboard.type( 'Mona' );
				await page.locator( '[type="submit"]' ).tap();
			},
			'the keyboard\'s Go': async ( page ) => {
				await page.locator( '[name="first_name"]' ).tap();
				await page.keyboard.type( 'Mona' );
				await page.keyboard.press( 'Enter' );
			},
		};
		for ( const lang of [ 'en', 'ar' ] ) {
			for ( const [ how, save ] of Object.entries( SAVES ) ) {
				await check( `390 touch ${ lang }: saved by ${ how }: the notice takes the focus with no ring, is there for its whole life once fully shown, then leaves`, async () => {
					const { page, close } = await open( true, lang, form );
					await watch( page );
					await save( page );
					await page.waitForFunction( () => window.times.went, null, { timeout: 5000 } ).catch( () => {} );
					const times = await page.evaluate( () => window.times );
					assert.deepEqual( times.focus, [ true, false ], 'the focus, and its ring' );
					assert.ok( times.full, 'it was fully shown before it left' );
					assert.ok( times.life > 0.85, 'its line is whole when it is fully shown: ' + times.life );
					assert.ok( times.went, 'it left' );
					const life = times.went - times.full;
					assert.ok( life > LIFE - 100 && life < LIFE + 400, `shown for ${ Math.round( life ) } ms` );
					await close();
				} );
			}
		}
		for ( const lang of [ 'en', 'ar' ] ) {
			await check( `1440 mouse ${ lang }: saved with a click, the pointer then away: the focus on it has no ring and does not hold it`, async () => {
				const { page, close } = await open( false, lang, form );
				await watch( page );
				await page.locator( '[type="submit"]' ).click();
				await page.mouse.move( 700, 890 );
				await page.waitForFunction( () => window.times.went, null, { timeout: 5000 } ).catch( () => {} );
				const times = await page.evaluate( () => window.times );
				assert.deepEqual( times.focus, [ true, false ], 'the focus, and its ring' );
				assert.ok( times.went, 'it left' );
				const life = times.went - times.full;
				assert.ok( life > LIFE - 100 && life < LIFE + 400, `shown for ${ Math.round( life ) } ms` );
				await close();
			} );
		}
		await check( '390 touch: saved with a keyboard (Tab to Save, Enter), the notice has the ring and stays while it has the focus', async () => {
			const { page, close } = await open( true, 'en', form );
			await page.locator( '[name="first_name"]' ).tap();
			await page.evaluate( () => document.activeElement.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Tab', bubbles: true } ) ) );
			await page.locator( '[type="submit"]' ).focus();
			await page.keyboard.press( 'Enter' );
			await page.waitForSelector( '.mizzey-addresses__notice' );
			await page.waitForTimeout( 1150 + LIFE + 500 );
			assert.equal( await left( page ), 1 );
			assert.equal( await page.evaluate( () => document.activeElement.matches( '.mizzey-addresses__notice:focus-visible' ) ), true );
			await focusAway( page );
			await gone( page );
			await close();
		} );
		await check( 'every other notice, 1440 (toast.js): a mouse and the focus hold its line and its life, and it leaves when they go', async () => {
			const { page, close } = await open( false, 'en' );
			const there = () => page.locator( '#toast .mizzey-notice:not(.is-leaving)' ).count();
			for ( const [ what, hold, release ] of [
				[ 'hover', () => page.locator( '#toast .mizzey-notice__text' ).hover(), () => page.mouse.move( 0, 0 ) ],
				[ 'focus', () => page.evaluate( () => document.querySelector( '#toast .mizzey-notice__action' ).focus() ), () => focusAway( page ) ],
			] ) {
				await page.evaluate( () => window.toast() );
				assert.equal( await line( page, '#toast' ), 'running' );
				await hold();
				assert.equal( await line( page, '#toast' ), 'paused', what );
				await page.waitForTimeout( TOAST + 300 );
				assert.equal( await there(), 1, what );
				await release();
				await page.waitForFunction( () => ! document.querySelector( '#toast .mizzey-notice' ), null, { timeout: TOAST + 600 } );
			}
			await page.evaluate( () => window.toast() );
			await page.evaluate( () => document.querySelector( '#toast .mizzey-notice' ).classList.add( 'is-held' ) );
			assert.equal( await line( page, '#toast' ), 'paused', 'is-held' );
			await close();
		} );
		for ( const lang of [ 'en', 'ar' ] ) {
			await check( `every other notice, 390 touch ${ lang } (toast.js): after a tap on its text it leaves on time`, async () => {
				const { page, close } = await open( true, lang );
				await page.evaluate( () => window.toast() );
				await page.locator( '#toast .mizzey-notice__text' ).tap();
				assert.equal( await line( page, '#toast' ), 'running' );
				await page.waitForFunction( () => ! document.querySelector( '#toast .mizzey-notice' ), null, { timeout: TOAST + 600 } );
				await close();
			} );
		}
		await browser.close();
	}
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	} else {
		console.log( '\nall passed' );
	}
} )();
