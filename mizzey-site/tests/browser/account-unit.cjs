/**
 * Database-free checks of the account script (mizzey-theme/assets/js/account.js) in a real browser: the page is
 * served by Playwright's request routing on a made-up address, so no site and no database are touched.
 * Run: node mizzey-site/tests/browser/account-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const SCRIPT = fs.readFileSync( path.join( THEME, 'assets', 'js', 'account.js' ), 'utf8' );

// The profile form as account-profile.php prints it: a hidden field named "action" beside the form's own action.
const PROFILE = `<!doctype html><html lang="en"><body><div class="woocommerce">
<section data-mizzey-profile data-mizzey-auth data-messages="{}">
<form action="${ ORIGIN }/my-account/edit-account/" method="post" novalidate data-mizzey-auth-form="profile">
<input id="account_display_name" name="account_display_name" value="Mona">
<input type="hidden" name="action" value="save_account_details">
<button type="submit" name="save_account_details" value="1">Save changes</button>
</form></section></div><script src="/account.js"></script></body></html>`;

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const browser = await loaded.pw.chromium.launch( loaded.launch );
	const failures = [];
	const check = async ( name, body ) => {
		try {
			await body();
			console.log( 'ok - ' + name );
		} catch ( error ) {
			failures.push( name );
			console.log( 'not ok - ' + name + '\n' + error.message );
		}
	};
	try {
		await check( 'profile: the profile form is sent to its own address, never to the hidden "action" field', async () => {
			const page = await browser.newPage();
			const posts = [];
			await page.route( ORIGIN + '/**', ( route ) => {
				const request = route.request();
				const url = new URL( request.url() );
				if ( url.pathname === '/account.js' ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } );
				}
				if ( request.method() === 'POST' ) {
					posts.push( request.url() );
					return route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { kind: 'card', html: '<section data-mizzey-profile></section>' } ) } );
				}
				return route.fulfill( { status: 200, contentType: 'text/html', body: PROFILE } );
			} );
			await page.goto( ORIGIN + '/my-account/edit-account/' );
			await page.locator( 'button[type="submit"]' ).click();
			await page.waitForFunction( () => ! document.querySelector( 'form' ) );
			assert.deepEqual( posts, [ ORIGIN + '/my-account/edit-account/' ] );
			await page.close();
		} );
		await check( 'Overview note: the Overview note\'s link opens Profile with the cursor in the phone field', async () => {
			const page = await browser.newPage();
			const form = PROFILE.replace( '<input id="account_display_name"', '<input id="billing_phone" name="billing_phone" type="tel"><input id="account_display_name"' );
			await page.route( ORIGIN + '/**', ( route ) => new URL( route.request().url() ).pathname === '/account.js'
				? route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } )
				: route.fulfill( { status: 200, contentType: 'text/html', body: form } ) );
			await page.goto( ORIGIN + '/my-account/edit-account/#billing_phone' );
			assert.equal( await page.evaluate( () => document.activeElement.id ), 'billing_phone' );
			// A fresh load (a hash change alone keeps the page): an unknown name moves nothing.
			await page.goto( ORIGIN + '/my-account/' );
			await page.goto( ORIGIN + '/my-account/edit-account/#not-a-field' );
			assert.equal( await page.evaluate( () => document.activeElement.tagName ), 'BODY' );
			await page.close();
		} );
		await check( 'L Weak: a typed password that meets no rule still shows the red third of the bar, an empty field none', async () => {
			const page = await browser.newPage();
			const form = PROFILE.replace( '<input type="hidden"', '<input id="password_1" name="password_1" type="password"><div class="mizzey-strength" id="password_1-strength" data-mizzey-strength="password_1" data-common="[]"><div class="mizzey-strength__meter" hidden data-mizzey-strength-meter><span class="mizzey-strength__bar"><span class="mizzey-strength__fill"></span></span><span data-mizzey-strength-level></span></div><ul class="mizzey-strength__rules"><li data-rule="length">8</li></ul></div><input type="hidden"' );
			await page.route( ORIGIN + '/**', ( route ) => new URL( route.request().url() ).pathname === '/account.js'
				? route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } )
				: route.fulfill( { status: 200, contentType: 'text/html', body: form } ) );
			await page.goto( ORIGIN + '/my-account/edit-account/' );
			const fill = () => page.evaluate( () => document.getElementById( 'password_1-strength' ).style.getPropertyValue( '--mizzey-strength' ) );
			await page.locator( '#password_1' ).fill( 'aaaa' );
			assert.equal( await page.evaluate( () => document.getElementById( 'password_1-strength' ).dataset.level ), 'weak' );
			assert.ok( Number( await fill() ) > 0, 'Weak fills a third, not an empty track' );
			await page.locator( '#password_1' ).fill( '' );
			assert.equal( Number( await fill() ), 0 );
			await page.close();
		} );
		await check( 'C1-Sign-In: at 1440 the sign-in panel keeps its own height and sticks one gap under the whole header, only when the window holds it', async () => {
			const css = [ 'tokens.css', 'account.css' ].map( ( name ) => fs.readFileSync( path.join( THEME, 'assets', 'css', name ), 'utf8' ) ).join( '\n' );
			const html = `<!doctype html><html lang="en"><head><style>${ css }</style></head><body style="margin:0">
<header class="wp-block-template-part" style="position:sticky;top:0;block-size:128px;background:#fff;z-index:2"><div class="mizzey-header">header</div></header>
<main class="mizzey-auth"><aside class="mizzey-auth__aside" style="block-size:560px"><p class="mizzey-auth__aside-title">Welcome</p></aside>
<div class="mizzey-auth__card" style="block-size:2400px">form</div></main><script type="module" src="${ ORIGIN }/account.js"></script></body></html>`;
			const measure = async ( width, height ) => {
				const page = await browser.newPage( { viewport: { width, height } } );
				await page.route( ORIGIN + '/**', ( route ) => new URL( route.request().url() ).pathname === '/account.js'
					? route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } )
					: route.fulfill( { status: 200, contentType: 'text/html', body: html } ) );
				await page.goto( ORIGIN + '/my-account/' );
				await page.waitForFunction( () => document.querySelector( '.mizzey-auth' ).dataset.mizzeyStick === '1' );
				const box = () => page.evaluate( () => {
					const aside = document.querySelector( '.mizzey-auth__aside' ).getBoundingClientRect();
					return { top: Math.round( aside.top ), height: Math.round( aside.height ), card: Math.round( document.querySelector( '.mizzey-auth__card' ).getBoundingClientRect().height ) };
				} );
				const before = await box();
				await page.evaluate( () => window.scrollTo( 0, 1200 ) );
				const after = await box();
				await page.close();
				return { before, after };
			};
			const wide = await measure( 1440, 900 );
			assert.ok( wide.before.card > 2000 && wide.before.height < 800, 'the panel is not stretched to the form, nor the form to the panel: ' + JSON.stringify( wide ) );
			assert.equal( wide.after.height, wide.before.height );
			assert.equal( wide.after.top, 128 + 24, 'stuck under the measured header (128) and one gap (24)' );
			const short = await measure( 1440, 700 );
			assert.ok( short.after.top < 0, 'a window shorter than header, gap, panel and gap lets the panel scroll: ' + JSON.stringify( short ) );
			const phone = await measure( 390, 900 );
			assert.ok( phone.after.top < 0, 'the phone panel scrolls away as before' );
		} );
		// Motion 4.6: the profile is saved; the answer's form carries the success notice.
		const saved = ( reduce ) => async () => {
			const page = await browser.newPage( { reducedMotion: reduce ? 'reduce' : 'no-preference' } );
			const answer = `<section data-mizzey-profile data-mizzey-auth data-messages="{}">
<form action="${ ORIGIN }/my-account/edit-account/" method="post" data-mizzey-auth-form="profile"><div data-mizzey-profile-success>Your details are saved.</div>
<input id="account_first_name" name="account_first_name" value="Noura"><input id="account_email" name="account_email" value="nour@example.com">
<button type="submit" class="mizzey-button mizzey-button--primary" name="save_account_details" value="1"><span class="mizzey-button__label">Save changes</span></button></form></section>`;
			const form = PROFILE.replace( '<input id="account_display_name" name="account_display_name" value="Mona">', '<input id="account_first_name" name="account_first_name" value="Nour"><input id="account_email" name="account_email" value="nour@example.com">' );
			await page.route( ORIGIN + '/**', ( route ) => {
				const request = route.request();
				if ( new URL( request.url() ).pathname === '/account.js' ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } );
				}
				return request.method() === 'POST'
					? route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { kind: 'card', html: answer } ) } )
					: route.fulfill( { status: 200, contentType: 'text/html', body: form } );
			} );
			await page.goto( ORIGIN + '/my-account/edit-account/' );
			await page.fill( '#account_first_name', 'Noura' );
			await page.locator( 'button[type="submit"]' ).click();
			await page.waitForSelector( '[data-mizzey-profile-success]', { state: 'attached' } );
			const state = () => page.evaluate( () => ( {
				tick: !! document.querySelector( 'button.is-saved .mizzey-button__tick' ),
				first: document.querySelector( '#account_first_name' ).classList.contains( 'is-saved' ),
				email: document.querySelector( '#account_email' ).classList.contains( 'is-saved' ),
			} ) );
			const during = await state();
			await page.waitForTimeout( 1400 );
			const after = await state();
			await page.close();
			return { during, after };
		};
		await check( 'motion 4.6: the button turns to a tick and back, only the changed field glows', async () => {
			const { during, after } = await saved( false )();
			assert.deepEqual( during, { tick: true, first: true, email: false } );
			// The ring ends with its own animation (account-profile.css, not loaded here); the words are back.
			assert.equal( after.tick, false );
		} );
		await check( 'motion 4.6 reduced: simply the final state, the notice and no ring', async () => {
			const { during } = await saved( true )();
			assert.deepEqual( during, { tick: false, first: false, email: false } );
		} );
		// Motion 4.5: an address is saved; the list comes back with the card marked saved and the notice.
		const ADDRESSES = fs.readFileSync( path.join( THEME, 'assets', 'js', 'account-addresses.js' ), 'utf8' );
		// The durations are the theme's motion tokens, read from tokens.css as on the site.
		const TOKENS = fs.readFileSync( path.join( THEME, 'assets', 'css', 'tokens.css' ), 'utf8' );
		const addressSaved = async ( reduce ) => {
			const page = await browser.newPage( { reducedMotion: reduce ? 'reduce' : 'no-preference' } );
			const shell = ( inner ) => `<div class="mizzey-addresses" data-title="Addresses" data-document-title="Addresses">${ inner }</div>`;
			const list = shell( `<div class="mizzey-addresses__notice" role="status">Address saved. It’s ready to use at checkout.</div>
<article class="mizzey-addresses__card"><strong>Nour Hassan</strong></article>
<article class="mizzey-addresses__card" data-address-saved><strong>Nour Hassan</strong><span>14 Al Nakheel Street</span><span class="mizzey-addresses__saved">Saved</span></article>` );
			const page1 = `<!doctype html><html lang="en"><head><meta charset="utf-8"><style>${ TOKENS }</style></head><body><h1 class="mizzey-account__title">Add an address</h1>
${ shell( `<form class="mizzey-addresses__form" data-address-form action="${ ORIGIN }/my-account/addresses/" method="post">
<input name="state" value="GZ"><input name="city" value="zayed"><button type="submit">Save address</button></form>` ) }
<script src="/addresses.js"></script></body></html>`;
			await page.route( ORIGIN + '/**', ( route ) => {
				const request = route.request();
				if ( new URL( request.url() ).pathname === '/addresses.js' ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: ADDRESSES } );
				}
				return request.method() === 'POST'
					? route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { ok: true, html: list, url: ORIGIN + '/my-account/addresses/', title: 'Addresses' } ) } )
					: route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: page1 } );
			} );
			await page.goto( ORIGIN + '/my-account/addresses/new/' );
			await page.locator( 'button[type="submit"]' ).click();
			await page.waitForSelector( '[data-address-saved]', { state: 'attached' } );
			const frames = await page.evaluate( () => {
				const card = document.querySelector( '[data-address-saved]' );
				const notice = document.querySelector( '.mizzey-addresses__notice' );
				return {
					card: card.getAnimations().map( ( a ) => [ a.effect.getTiming().delay, a.effect.getTiming().duration ] ),
					notice: notice.getAnimations().map( ( a ) => [ a.effect.getTiming().delay, a.effect.getTiming().duration ] ),
					tick: card.querySelector( '.mizzey-addresses__saved' ).getAnimations().map( ( a ) => a.effect.getTiming().delay ),
				};
			} );
			await page.close();
			return frames;
		};
		await check( 'motion 4.5: the gap opens, the card drops in, the notice arrives, the tick fades 2 s later', async () => {
			const frames = await addressSaved( false );
			// The board's clock (C1-Motion-Moments 4.5) counts from the form's fold (0 to 450 ms): the gap opens to 900, the
			// card drops in to 1,300 and the notice arrives to 1,600; the tick is held 2 s after the notice. Here the clock
			// starts after the fold, so each mark is 450 earlier.
			const ends = ( [ delay, duration ] ) => 450 + delay + duration;
			assert.deepEqual( frames.card.map( ends ), [ 900, 1300 ] );
			assert.deepEqual( frames.notice.map( ends ), [ 1600 ] );
			assert.deepEqual( frames.tick, [ 1600 - 450 + 2000 ] );
		} );
		await check( 'motion 4.5 reduced: simply the final state, the tick kept', async () => {
			const frames = await addressSaved( true );
			assert.deepEqual( frames, { card: [], notice: [], tick: [] } );
		} );
	} finally {
		await browser.close();
	}
	if ( failures.length ) {
		process.exitCode = 1;
	}
} )();
