/**
 * Database-free checks of the Turnstile module (specs/070-launch-security, slice 2, FR-001): neither the module nor
 * anything from Cloudflare loads until the shopper starts on a form with a slot (the loader is account.js's own lines);
 * a form sent before the module is here waits for it, and goes as it is if it cannot be fetched; the widget then renders once into the slot with the form's
 * key, action and the page's language, shown only when Cloudflare needs the shopper; a form sent before its token is
 * ready waits and its own handler sees one send that carries the token; if Cloudflare's script cannot load the form
 * is still sent, without a token, for the server to decide, and the load is tried again on a later send after a
 * pause, never given up for the page; the invisible checkout slot gives Place order its token;
 * and a tap on the form leaves no focus ring on the slot. Cloudflare's script is a stub served in place of the real one.
 * Run: node mizzey-site/tests/browser/turnstile-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, REPO } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const CLOUDFLARE = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
const SCRIPT = fs.readFileSync( path.join( REPO, 'mizzey-site', 'assets', 'turnstile.js' ) );
const ACCOUNT = fs.readFileSync( path.join( REPO, 'mizzey-theme', 'assets', 'js', 'account.js' ), 'utf8' );
const LAST = 'document.addEventListener( type, botCheck, true );\n}';
const LOADER = ACCOUNT.slice( ACCOUNT.indexOf( '// The bot check (specs/070, FR-001)' ), ACCOUNT.indexOf( LAST ) + LAST.length );
// The checkout's own import of the module, waited for by Place order.
const ROBOT = fs.readFileSync( path.join( REPO, 'mizzey-theme', 'assets', 'js', 'checkout-page.js' ), 'utf8' ).match( /^ *(const robot = .*)$/m )[ 1 ];

// Cloudflare's api.js, as far as our script uses it: render() adds the hidden field and calls back with a token.
const STUB = `window.turnstile = {
  render( slot, options ) {
    window.__rendered = ( window.__rendered || [] ).concat( [ { action: options.action, sitekey: options.sitekey, language: options.language, appearance: options.appearance } ] );
    const field = document.createElement( 'input' );
    field.type = 'hidden';
    field.name = 'cf-turnstile-response';
    slot.appendChild( field );
    setTimeout( () => { field.value = 'token-' + options.action; options.callback( field.value ); }, 300 );
    return 'widget-' + options.action;
  },
  reset() { window.__resets = ( window.__resets || 0 ) + 1; },
};`;

const page = `<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><script type="importmap">{"imports":{"mizzey-site/turnstile":"/turnstile.js"}}</script></head><body>
<form id="sign-in" method="post" action="/account/"><label for="email">Email</label><input id="email" name="email" type="email">
<div class="mizzey-turnstile" data-mizzey-turnstile="sign-in" data-mode="managed" data-sitekey="1x00000000000000000000AA" data-action="sign-in" data-language="ar-eg"></div>
<button type="submit">Sign in</button></form>
<form id="place"><div class="mizzey-turnstile" data-mizzey-turnstile="checkout" data-mode="invisible" data-sitekey="1x00000000000000000000BB" data-action="checkout" data-language="ar-eg"></div></form>
<script>
document.getElementById( 'sign-in' ).addEventListener( 'submit', ( event ) => {
  event.preventDefault();
  window.__sent = ( window.__sent || [] ).concat( [ new FormData( event.target ).get( 'cf-turnstile-response' ) ] );
} );</script>
<script type="module">${ LOADER }</script></body></html>`;

async function open( browser, options = {} ) {
	const { blocked = false, slow = 0, missing = false, stalled = false, ...contextOptions } = options;
	const gate = { blocked };
	const context = await browser.newContext( { viewport: { width: 390, height: 844 }, ...contextOptions } );
	const loads = [];
	const modules = [];
	await context.route( '**/*', async ( route ) => {
		const url = new URL( route.request().url() );
		if ( CLOUDFLARE === url.href ) {
			loads.push( url.pathname );
			return gate.blocked ? route.abort() : route.fulfill( { status: 200, contentType: 'text/javascript', body: STUB } );
		}
		if ( url.origin !== ORIGIN ) {
			return route.abort();
		}
		if ( '/turnstile.js' === url.pathname ) {
			modules.push( url.pathname );
			if ( missing ) {
				return route.abort();
			}
			if ( stalled ) {
				return; // The connection is open and no byte ever comes.
			}
			await new Promise( ( done ) => setTimeout( done, slow ) );
			return route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } );
		}
		return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: page } );
	} );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/account/' );
	await tab.waitForFunction( () => document.readyState === 'complete' );
	return { context, tab, loads, modules, gate };
}

const failures = [];
async function check( name, run ) {
	try {
		await run();
		console.log( `ok - ${ name }` );
	} catch ( error ) {
		failures.push( name );
		console.log( `not ok - ${ name }\n  ${ String( error.message ).split( '\n' ).join( '\n  ' ) }` );
	}
}

( async () => {
	const pw = loadPlaywright();
	const browser = await pw.pw.chromium.launch( pw.launch );

	await check( 'neither the module nor Cloudflare loads before the shopper starts on the form, then it loads once and renders in the page\'s language', async () => {
		const { context, tab, loads, modules } = await open( browser );
		await tab.waitForTimeout( 300 );
		assert.equal( modules.length, 0, 'our module loaded with the page' );
		assert.equal( loads.length, 0, 'Cloudflare loaded on page load' );
		await tab.focus( '#email' );
		await tab.waitForFunction( () => ( window.__rendered || [] ).length > 0 );
		await tab.focus( 'button' );
		const rendered = await tab.evaluate( () => window.__rendered );
		assert.equal( loads.length, 1 );
		assert.equal( modules.length, 1 );
		assert.deepEqual( rendered.find( ( r ) => r.action === 'sign-in' ), { action: 'sign-in', sitekey: '1x00000000000000000000AA', language: 'ar-eg', appearance: 'interaction-only' } );
		await context.close();
	} );

	await check( 'a form sent before its token is ready waits, and its own handler sees one send with the token', async () => {
		const { context, tab } = await open( browser );
		await tab.click( 'button' );
		await tab.waitForFunction( () => ( window.__sent || [] ).length > 0, null, { timeout: 4000 } );
		await tab.waitForTimeout( 200 );
		assert.deepEqual( await tab.evaluate( () => window.__sent ), [ 'token-sign-in' ] );
		assert.ok( await tab.evaluate( () => window.__resets >= 1 ), 'the widget was not reset after the send' );
		await context.close();
	} );

	await check( 'a form pressed twice while the module is still on its way is sent once, with the token', async () => {
		const { context, tab } = await open( browser, { slow: 600 } );
		await tab.evaluate( () => {
			const button = document.querySelector( '#sign-in button' );
			button.click();
			button.click();
			setTimeout( () => button.click(), 750 );
		} );
		await tab.waitForFunction( () => ( window.__sent || [] ).length > 0, null, { timeout: 4000 } );
		await tab.waitForTimeout( 500 );
		assert.deepEqual( await tab.evaluate( () => window.__sent ), [ 'token-sign-in' ] );
		assert.equal( await tab.getAttribute( '#sign-in', 'aria-busy' ), null );
		await context.close();
	} );

	await check( 'when our own module cannot be fetched the form is still sent, for the server to decide', async () => {
		const { context, tab } = await open( browser, { missing: true } );
		await tab.click( 'button' );
		await tab.waitForFunction( () => ( window.__sent || [] ).length > 0, null, { timeout: 3000 } );
		await tab.waitForTimeout( 200 );
		assert.deepEqual( await tab.evaluate( () => window.__sent ), [ null ] );
		await context.close();
	} );

	await check( 'when our own module never arrives the form waits ten seconds, as for Cloudflare, and is sent once for the server to decide', async () => {
		const { context, tab } = await open( browser, { stalled: true } );
		await tab.clock.install();
		await tab.click( 'button' );
		await tab.clock.runFor( 9000 );
		assert.deepEqual( await tab.evaluate( () => [ window.__sent, document.getElementById( 'sign-in' ).getAttribute( 'aria-busy' ) ] ), [ undefined, 'true' ] );
		await tab.click( 'button' );
		await tab.clock.runFor( 2000 );
		assert.deepEqual( await tab.evaluate( () => [ window.__sent, document.getElementById( 'sign-in' ).getAttribute( 'aria-busy' ) ] ), [ [ null ], null ] );
		await tab.clock.runFor( 30000 );
		assert.deepEqual( await tab.evaluate( () => window.__sent ), [ null ] );
		await context.close();
	} );

	await check( 'Place order stops waiting for our own module after the same ten seconds, and goes on without a token', async () => {
		const { context, tab } = await open( browser, { stalled: true } );
		await tab.clock.install();
		await tab.evaluate( `window.__bot = 'waiting'; ${ ROBOT } robot().then( ( bot ) => { window.__bot = bot === undefined ? 'none' : 'here'; } ); 0` );
		await tab.clock.runFor( 9000 );
		assert.equal( await tab.evaluate( () => window.__bot ), 'waiting' );
		await tab.clock.runFor( 2000 );
		assert.equal( await tab.evaluate( () => window.__bot ), 'none' );
		await context.close();
	} );

	await check( 'when Cloudflare\'s script cannot load the form is still sent, without a token, for the server to decide', async () => {
		const { context, tab } = await open( browser, { blocked: true } );
		await tab.click( 'button' );
		await tab.waitForFunction( () => ( window.__sent || [] ).length > 0, null, { timeout: 3000 } );
		assert.deepEqual( await tab.evaluate( () => window.__sent ), [ null ] );
		await context.close();
	} );

	await check( 'a failed load of Cloudflare\'s script is tried again on a later send after a pause, and that send carries the token', async () => {
		const { context, tab, loads, gate } = await open( browser, { blocked: true } );
		await tab.click( 'button' );
		await tab.waitForFunction( () => ( window.__sent || [] ).length > 0, null, { timeout: 3000 } );
		assert.equal( loads.length, 1 );
		gate.blocked = false;
		await tab.waitForTimeout( 2200 );
		await tab.click( 'button' );
		await tab.waitForFunction( () => ( window.__sent || [] ).length > 1, null, { timeout: 4000 } );
		assert.deepEqual( await tab.evaluate( () => window.__sent ), [ null, 'token-sign-in' ] );
		assert.equal( loads.length, 2 );
		await context.close();
	} );

	await check( 'the invisible checkout slot gives Place order its token', async () => {
		const { context, tab } = await open( browser );
		const token = await tab.evaluate( async () => ( await import( 'mizzey-site/turnstile' ) ).token( document.querySelector( '[data-mode="invisible"]' ) ) );
		assert.equal( token, 'token-checkout' );
		await context.close();
	} );

	await check( 'a tap on the form starts the check but leaves no focus or ring on the slot', async () => {
		const { context, tab } = await open( browser, { hasTouch: true, isMobile: true } );
		await tab.tap( '#email' );
		await tab.waitForFunction( () => ( window.__rendered || [] ).length > 0 );
		await tab.waitForTimeout( 400 );
		const state = await tab.evaluate( () => {
			const slot = document.querySelector( '[data-mizzey-turnstile="sign-in"]' );
			return { focused: slot.contains( document.activeElement ) && document.activeElement !== document.body, tabIndex: slot.tabIndex, outline: getComputedStyle( slot ).outlineStyle };
		} );
		assert.deepEqual( state, { focused: false, tabIndex: -1, outline: 'none' } );
		await context.close();
	} );

	await browser.close();
	if ( failures.length ) {
		process.exitCode = 1;
	}
} )();
