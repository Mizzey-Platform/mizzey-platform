/**
 * Database-free checks of the Turnstile script (specs/070-launch-security, slice 2, FR-001): nothing from Cloudflare
 * loads until the shopper starts on a form with a slot; the widget then renders once into the slot with the form's
 * key, action and the page's language, shown only when Cloudflare needs the shopper; a form sent before its token is
 * ready waits and its own handler sees one send that carries the token; if Cloudflare's script cannot load the form
 * is still sent, without a token, for the server to decide, and the load is tried again on a later send after a
 * pause, never given up for the page; the invisible checkout slot gives Place order its token;
 * and a tap on the form leaves no focus ring on the slot. Cloudflare's script is a stub served on a made-up address.
 * Run: node mizzey-site/tests/browser/turnstile-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, REPO } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const SCRIPT = fs.readFileSync( path.join( REPO, 'mizzey-site', 'assets', 'turnstile.js' ) );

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

const page = `<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"></head><body>
<form id="sign-in" method="post" action="/account/"><label for="email">Email</label><input id="email" name="email" type="email">
<div class="mizzey-turnstile" data-mizzey-turnstile="sign-in" data-mode="managed" data-sitekey="1x00000000000000000000AA" data-action="sign-in" data-language="ar-eg"></div>
<button type="submit">Sign in</button></form>
<form id="place"><div class="mizzey-turnstile" data-mizzey-turnstile="checkout" data-mode="invisible" data-sitekey="1x00000000000000000000BB" data-action="checkout" data-language="ar-eg"></div></form>
<script>window.mizzeyTurnstile = { src: '${ ORIGIN }/cf/api.js', wait: 2000, backoff: 300 };
document.getElementById( 'sign-in' ).addEventListener( 'submit', ( event ) => {
  event.preventDefault();
  window.__sent = ( window.__sent || [] ).concat( [ new FormData( event.target ).get( 'cf-turnstile-response' ) ] );
} );</script>
<script src="/turnstile.js"></script></body></html>`;

async function open( browser, options = {} ) {
	const { blocked = false, ...contextOptions } = options;
	const gate = { blocked };
	const context = await browser.newContext( { viewport: { width: 390, height: 844 }, ...contextOptions } );
	const loads = [];
	await context.route( '**/*', async ( route ) => {
		const url = new URL( route.request().url() );
		if ( url.origin !== ORIGIN ) {
			return route.abort();
		}
		if ( '/cf/api.js' === url.pathname ) {
			loads.push( url.pathname );
			return gate.blocked ? route.abort() : route.fulfill( { status: 200, contentType: 'text/javascript', body: STUB } );
		}
		if ( '/turnstile.js' === url.pathname ) {
			return route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } );
		}
		return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: page } );
	} );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/account/' );
	await tab.waitForFunction( () => document.readyState === 'complete' );
	return { context, tab, loads, gate };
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

	await check( 'nothing from Cloudflare loads before the shopper starts on the form, then it loads once and renders in the page\'s language', async () => {
		const { context, tab, loads } = await open( browser );
		await tab.waitForTimeout( 300 );
		assert.equal( loads.length, 0, 'Cloudflare loaded on page load' );
		await tab.focus( '#email' );
		await tab.waitForFunction( () => ( window.__rendered || [] ).length > 0 );
		await tab.focus( 'button' );
		const rendered = await tab.evaluate( () => window.__rendered );
		assert.equal( loads.length, 1 );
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
		await tab.waitForTimeout( 450 );
		await tab.click( 'button' );
		await tab.waitForFunction( () => ( window.__sent || [] ).length > 1, null, { timeout: 4000 } );
		assert.deepEqual( await tab.evaluate( () => window.__sent ), [ null, 'token-sign-in' ] );
		assert.equal( loads.length, 2 );
		await context.close();
	} );

	await check( 'the invisible checkout slot gives Place order its token', async () => {
		const { context, tab } = await open( browser );
		const token = await tab.evaluate( () => window.mizzeyTurnstile.token( document.querySelector( '[data-mode="invisible"]' ) ) );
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
