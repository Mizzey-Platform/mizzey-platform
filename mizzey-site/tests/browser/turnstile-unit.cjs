/**
 * Database-free checks of the Turnstile module (specs/070-launch-security, slice 2, FR-001): neither the module nor
 * anything from Cloudflare loads until the shopper starts on a form with a slot (the loader is account.js's own lines);
 * a form sent before the module is here waits for it, and goes as it is if it cannot be fetched; the widget then renders once into the slot with the form's
 * key, action and the page's language, shown only when Cloudflare needs the shopper; a form sent before its token is
 * ready waits and its own handler sees one send that carries the token; if Cloudflare's script cannot load the form
 * is still sent, without a token, for the server to decide, and the load is tried again on a later send after a
 * pause, never given up for the page; the invisible checkout slot gives Place order its token;
 * a tap on the form leaves no focus ring on the slot; the slot takes no height until Cloudflare asks the shopper to act,
 * and none again when it checks anew; and in the real sign-in, tracking and review scripts the button waits from the
 * press into the send without a blink, and is given back when the send is stopped. Cloudflare's script is a stub served in place of the real one.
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
const source = ( ...parts ) => fs.readFileSync( path.join( REPO, ...parts ), 'utf8' );
const SCRIPTS = {
	'/account.js': ACCOUNT,
	'/account-tracking.js': source( 'mizzey-theme', 'assets', 'js', 'account-tracking.js' ),
	'/entry.js': source( 'mizzey-site', 'src', 'Storefront', 'product', 'details', 'entry.js' ),
	'/password-meter.js': source( 'mizzey-theme', 'assets', 'js', 'password-meter.js' ),
	'/policies.js': source( 'mizzey-theme', 'assets', 'js', 'policies.js' ),
};
// The slot's own style, as Turnstile.php prints it.
const UNSEEN = source( 'mizzey-site', 'src', 'Security', 'Turnstile.php' ).match( /UNSEEN = '([^']+)'/ )[ 1 ];
const LAST = 'document.addEventListener( type, botCheck, true );\n}';
const LOADER = ACCOUNT.slice( ACCOUNT.indexOf( '// The bot check (specs/070, FR-001)' ), ACCOUNT.indexOf( LAST ) + LAST.length );
// The checkout's own import of the module, waited for by Place order.
const ROBOT = fs.readFileSync( path.join( REPO, 'mizzey-theme', 'assets', 'js', 'checkout-page.js' ), 'utf8' ).match( /^ *(const soon = .*\n *const robot = .*)$/m )[ 1 ];

// Cloudflare's api.js, as far as our script uses it: render() adds the hidden field and calls back with a token, and
// reset() makes a new one. window.__mode: 'asks' shows a widget (65 high) and waits for window.__solve(); 'never' answers nothing.
const STUB = `window.turnstile = {
  render( slot, options ) {
    window.__rendered = ( window.__rendered || [] ).concat( [ { action: options.action, sitekey: options.sitekey, language: options.language, appearance: options.appearance, theme: options.theme, size: options.size } ] );
    const field = document.createElement( 'input' );
    // As Cloudflare draws it: a host with an inline frame inside, so the host's line can make it taller than the frame.
    const host = document.createElement( 'div' );
    const box = document.createElement( 'span' );
    box.style.display = 'inline-block';
    box.style.inlineSize = '300px';
    host.append( box );
    field.type = 'hidden';
    field.name = 'cf-turnstile-response';
    slot.append( host, field );
    let made = 0;
    this.make = () => {
      made += 1;
      box.style.blockSize = '0px';
      field.value = '';
      const token = 'token-' + options.action + ( made > 1 ? '-' + made : '' );
      const pass = () => { field.value = token; options.callback( token ); };
      if ( window.__mode === 'never' ) { return; }
      if ( window.__mode === 'asks' ) {
        setTimeout( () => { box.style.blockSize = '65px'; options[ 'before-interactive-callback' ](); }, 100 );
        window.__solve = pass;
        return;
      }
      setTimeout( pass, 300 );
    };
    this.make();
    return 'widget-' + options.action;
  },
  reset() { window.__resets = ( window.__resets || 0 ) + 1; this.make(); },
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

// One real form script over its own form, the made-up server holding each answer for a second.
const slotFor = ( name ) => `<div class="mizzey-turnstile" style="${ UNSEEN }" data-mizzey-turnstile="${ name }" data-mode="managed" data-sitekey="1x00000000000000000000AA" data-action="${ name }" data-language="en"></div>`;
const REAL = {
	account: `<div data-mizzey-auth data-messages='{"login":"Enter your email or phone."}'><p data-mizzey-auth-attention aria-live="polite"></p><form id="form" data-mizzey-auth-form="sign-in" action="/send/" method="post"><input id="field" name="username" required value="a@b.co">${ slotFor( 'sign-in' ) }<button type="submit" class="mizzey-button" data-mizzey-busy="Checking"><span class="mizzey-button__label">Sign in</span></button></form></div>`,
	'account-tracking': `<div data-mizzey-tracking><p data-mizzey-tracking-announcement></p><template data-mizzey-tracking-empty></template><template data-mizzey-tracking-offline><div data-mizzey-tracking-focus tabindex="-1"><strong>Offline</strong></div></template><div data-mizzey-tracking-result><div data-mizzey-tracking-notice></div><form id="form" data-mizzey-tracking-form action="/send/" method="post"><input id="field" name="orderid" required value="1">${ slotFor( 'tracking' ) }<button type="submit" class="mizzey-button" data-mizzey-busy="Checking"><span class="mizzey-button__label">Track</span></button></form></div></div>`,
	entry: `<form id="form" class="mizzey-review-entry__form" data-rest="/send/" data-photos="/photos/" data-nonce="n" data-done="Thanks"><input type="file"><ul class="mizzey-review-entry__chosen"></ul><label class="mizzey-review-entry__add"></label><textarea id="field" name="comment" required>Good</textarea><input type="hidden" name="comment_post_ID" value="1"><p class="mizzey-review-entry__error"></p>${ slotFor( 'review' ) }<button type="submit" class="mizzey-button mizzey-review-entry__send"><span class="mizzey-button__label">Send review</span></button></form>`,
};
const real = ( name, options ) => `<!doctype html><html lang="en"><head><meta charset="utf-8"><script type="importmap">{"imports":{"mizzey-site/turnstile":"/turnstile.js","mizzey-theme/password-meter":"/password-meter.js","mizzey-theme/policies":"/policies.js"}}</script>
<style>form { display: grid; gap: 16px; } .mizzey-review-entry__error:empty { display: none; }</style></head><body>${ REAL[ name ] }
<script>window.__mode = '${ options.mode || '' }'; window.__log = []; window.__at = {};
const watched = document.querySelector( '#form [type="submit"]' );
new MutationObserver( () => window.__log.push( [ watched.getAttribute( 'aria-busy' ), watched.getAttribute( 'aria-disabled' ) ].join() ) ).observe( watched, { attributes: true, attributeFilter: [ 'aria-busy', 'aria-disabled' ] } );</script>
<script type="module" src="/${ name }.js"></script></body></html>`;

async function open( browser, options = {} ) {
	const { script = '', mode = '', blocked = false, slow = 0, missing = false, stalled = false, ...contextOptions } = options;
	const gate = { blocked };
	const context = await browser.newContext( { viewport: { width: 390, height: 844 }, ...contextOptions } );
	const loads = [];
	const modules = [];
	const sends = [];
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
		if ( SCRIPTS[ url.pathname ] ) {
			return route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPTS[ url.pathname ] } );
		}
		if ( '/send/' === url.pathname ) {
			sends.push( route.request().postData() || '' );
			await new Promise( ( done ) => setTimeout( done, 1000 ) );
			return route.fulfill( { status: 503, contentType: 'application/json', body: '{"message":"Please try again."}' } ).catch( () => {} );
		}
		return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: script ? real( script, { mode } ) : page } );
	} );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/account/' );
	await tab.waitForFunction( () => document.readyState === 'complete' );
	return { context, tab, loads, modules, gate, sends };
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
		assert.deepEqual( rendered.find( ( r ) => r.action === 'sign-in' ), { action: 'sign-in', sitekey: '1x00000000000000000000AA', language: 'ar-eg', appearance: 'interaction-only', theme: 'light', size: 'flexible' } );
		await context.close();
	} );

	await check( 'a form sent before its token is ready waits, and its own handler sees one send with the token', async () => {
		const { context, tab } = await open( browser );
		await tab.click( 'button' );
		await tab.waitForFunction( () => ( window.__sent || [] ).length > 0, null, { timeout: 4000 } );
		await tab.waitForTimeout( 200 );
		assert.deepEqual( await tab.evaluate( () => window.__sent ), [ 'token-sign-in' ] );
		assert.equal( await tab.evaluate( () => window.__resets || 0 ), 0, 'the widget moved while the send was on its way' );
		await tab.click( 'button' );
		await tab.waitForFunction( () => window.__sent.length > 1, null, { timeout: 4000 } );
		assert.deepEqual( await tab.evaluate( () => window.__sent ), [ 'token-sign-in', 'token-sign-in-2' ], 'a token is good once' );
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

	await check( 'account-tracking.js: an empty field is answered at the press, with no wait for the check', async () => {
		for ( const slow of [ 0, 3000 ] ) {
			const { context, tab, sends } = await open( browser, { script: 'account-tracking', slow } );
			await tab.fill( '#field', '' );
			await tab.evaluate( () => { document.querySelector( '#form' ).noValidate = true; } ); // as the page prints it
			await tab.click( '#form [type="submit"]' );
			await tab.waitForTimeout( 400 );
			assert.equal( sends.length, 1, `the server marks the empty field at once (module after ${ slow } ms)` );
			await tab.waitForTimeout( slow + 1200 );
			assert.equal( sends.length, 1, 'one press, one send' );
			assert.equal( await tab.evaluate( () => document.querySelector( '#form [type="submit"]' ).getAttribute( 'aria-busy' ) ), null );
			await context.close();
		}
	} );

	const height = () => document.getElementById( 'form' ).getBoundingClientRect().height;
	for ( const script of Object.keys( REAL ) ) {
		await check( `${ script }.js: the form keeps its height while the check runs unseen, and grows once by the widget and one gap when Cloudflare asks`, async () => {
			for ( const mode of [ 'never', 'asks' ] ) {
				const { context, tab } = await open( browser, { script, mode } );
				const without = await tab.evaluate( () => {
					const slot = document.querySelector( '.mizzey-turnstile' );
					const next = slot.nextSibling;
					const form = slot.parentElement;
					slot.remove();
					const bare = form.getBoundingClientRect().height;
					next.before( slot );
					return bare;
				} );
				assert.equal( await tab.evaluate( height ), without, 'the empty slot takes a row' );
				await tab.focus( '#field' );
				await tab.waitForFunction( () => ( window.__rendered || [] ).length > 0 );
				await tab.waitForTimeout( 250 );
				assert.equal( await tab.evaluate( height ), 'asks' === mode ? without + 65 + 16 : without, `${ mode }: height` );
				if ( 'asks' === mode ) {
					const gaps = await tab.evaluate( () => {
						const [ box, button ] = [ '.mizzey-turnstile', '#form [type="submit"]' ].map( ( one ) => document.querySelector( one ).getBoundingClientRect() );
						return button.top - box.bottom;
					} );
					assert.equal( gaps, 16 );
				}
				await context.close();
			}
		} );

		await check( `${ script }.js: the button waits from the press into the send without a blink, and is given back when it fails`, async () => {
			for ( const slow of [ 0, 600 ] ) {
				const { context, tab, sends } = await open( browser, { script, slow } );
				const early = await tab.evaluate( () => {
					document.querySelector( '#form [type="submit"]' ).click();
					const button = document.querySelector( '#form [type="submit"]' );
					return [ button.getAttribute( 'aria-busy' ), button.getAttribute( 'aria-disabled' ) ];
				} );
				assert.deepEqual( early, [ 'true', 'true' ], 'the button looks at rest after the press' );
				await tab.waitForTimeout( slow + 900 );
				assert.equal( sends.length, 1 );
				assert.ok( sends[ 0 ].includes( `token-${ { account: 'sign-in', 'account-tracking': 'tracking', entry: 'review' }[ script ] }` ), 'the send carries the token' );
				assert.ok( ! ( await tab.evaluate( () => window.__log ) ).some( ( one ) => ! one.startsWith( 'true' ) ), 'the button blinked' );
				await context.close();
			}
			if ( 'account' === script ) {
				return; // A failed answer sends the sign-in form as a page.
			}
			const { context, tab } = await open( browser, { script } );
			await tab.click( '#form [type="submit"]' );
			await tab.waitForFunction( () => ',' === window.__log.at( -1 ), null, { timeout: 5000 } );
			await context.close();
		} );

		await check( `${ script }.js: a field emptied while the check runs stops the send and gives the button back`, async () => {
			const { context, tab, sends } = await open( browser, { script, mode: 'asks' } );
			await tab.click( '#form [type="submit"]' );
			await tab.waitForFunction( () => window.__solve );
			await tab.evaluate( () => { document.getElementById( 'field' ).value = ''; window.__solve(); } );
			await tab.waitForTimeout( 100 );
			const state = await tab.evaluate( () => [ 'aria-busy', 'aria-disabled' ].map( ( name ) => document.querySelector( '#form [type="submit"]' ).getAttribute( name ) ) );
			assert.deepEqual( [ state, sends.length ], [ [ null, null ], 0 ] );
			await context.close();
		} );
	}

	await check( 'account.js: a form with an empty field shows its error at the press, never waits and never sends', async () => {
		const { context, tab, sends } = await open( browser, { script: 'account', slow: 600 } );
		await tab.fill( '#field', '' );
		await tab.click( '#form [type="submit"]' );
		const state = await tab.evaluate( () => [ document.getElementById( 'field' ).getAttribute( 'aria-invalid' ), document.activeElement.id, document.querySelector( '#form [type="submit"]' ).getAttribute( 'aria-busy' ) ] );
		assert.deepEqual( state, [ 'true', 'field', null ] );
		await tab.waitForTimeout( 1300 );
		assert.equal( sends.length, 0 );
		await context.close();
	} );

	await check( 'in a column under 300 the widget is the compact one', async () => {
		const { context, tab } = await open( browser, { script: 'account', viewport: { width: 300, height: 800 } } );
		await tab.focus( '#field' );
		await tab.waitForFunction( () => ( window.__rendered || [] ).length > 0 );
		assert.equal( await tab.evaluate( () => window.__rendered[ 0 ].size ), 'compact' );
		await context.close();
	} );

	await check( 'a press on the button never moves it: a shown widget already used stays until the send asks for a new one', async () => {
		const { context, tab } = await open( browser, { script: 'entry', mode: 'asks' } );
		await tab.focus( '#field' );
		await tab.waitForFunction( () => window.__solve );
		await tab.waitForTimeout( 150 );
		await tab.evaluate( () => window.__solve() );
		await tab.click( '#form [type="submit"]' );
		await tab.waitForFunction( () => ',' === window.__log.at( -1 ), null, { timeout: 5000 } );
		const top = () => document.querySelector( '#form [type="submit"]' ).getBoundingClientRect().top - document.querySelector( '.mizzey-turnstile' ).getBoundingClientRect().top;
		const before = await tab.evaluate( top );
		const box = await tab.locator( '#form [type="submit"]' ).boundingBox();
		await tab.mouse.move( box.x + 5, box.y + 5 );
		await tab.mouse.down();
		assert.equal( await tab.evaluate( top ), before );
		await tab.mouse.up();
		assert.equal( await tab.evaluate( () => window.__resets ), 1, 'the send asked for a new token' );
		await context.close();
	} );

	await browser.close();
	if ( failures.length ) {
		process.exitCode = 1;
	}
} )();
