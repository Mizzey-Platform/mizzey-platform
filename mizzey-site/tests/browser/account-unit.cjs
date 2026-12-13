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
		await check( 'fix 1: the profile form is sent to its own address, never to the hidden "action" field', async () => {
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
		await check( 'fix 6: the Overview note\'s link opens Profile with the cursor in the phone field', async () => {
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
		await check( 'fix 11: at 1440 the sign-in panel keeps its own height and sticks while the form scrolls', async () => {
			const css = [ 'tokens.css', 'account.css' ].map( ( name ) => fs.readFileSync( path.join( THEME, 'assets', 'css', name ), 'utf8' ) ).join( '\n' );
			const html = `<!doctype html><html lang="en"><head><style>${ css }</style></head><body style="margin:0">
<main class="mizzey-auth"><aside class="mizzey-auth__aside"><p class="mizzey-auth__aside-title">Welcome</p></aside>
<div class="mizzey-auth__card" style="block-size:2400px">form</div></main></body></html>`;
			const measure = async ( width ) => {
				const page = await browser.newPage( { viewport: { width, height: 900 } } );
				await page.route( ORIGIN + '/**', ( route ) => route.fulfill( { status: 200, contentType: 'text/html', body: html } ) );
				await page.goto( ORIGIN + '/my-account/' );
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
			const wide = await measure( 1440 );
			assert.ok( wide.before.height < wide.before.card / 2, 'the panel is not stretched to the form: ' + JSON.stringify( wide ) );
			assert.equal( wide.after.height, wide.before.height );
			assert.equal( wide.after.top, 72 + 24, 'stuck under the header (72) and one gap (24)' );
			const phone = await measure( 390 );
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
		await check( 'fix 10, motion 4.6: the button turns to a tick and back, only the changed field glows', async () => {
			const { during, after } = await saved( false )();
			assert.deepEqual( during, { tick: true, first: true, email: false } );
			// The ring ends with its own animation (account-profile.css, not loaded here); the words are back.
			assert.equal( after.tick, false );
		} );
		await check( 'fix 10, motion 4.6 reduced: simply the final state, the notice and no ring', async () => {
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
					card: card.getAnimations().map( ( a ) => a.effect.getTiming().delay ),
					notice: notice.getAnimations().map( ( a ) => a.effect.getTiming().delay ),
					tick: card.querySelector( '.mizzey-addresses__saved' ).getAnimations().map( ( a ) => a.effect.getTiming().delay ),
				};
			} );
			await page.close();
			return frames;
		};
		await check( 'fix 10, motion 4.5: the gap opens, the card drops in, the notice arrives, the tick fades 2 s later', async () => {
			const frames = await addressSaved( false );
			// The board's clock after the fold (450 ms): gap 450, drop 450, notice at 900, the tick held 2 s after the notice.
			assert.deepEqual( frames.card, [ 0, 450 ] );
			assert.deepEqual( frames.notice, [ 900 ] );
			assert.deepEqual( frames.tick, [ 900 + 320 + 2000 ] );
		} );
		await check( 'fix 10, motion 4.5 reduced: simply the final state, the tick kept', async () => {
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
