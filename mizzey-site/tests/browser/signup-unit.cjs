/**
 * Database-free checks of the sign-up flow's script (mizzey-theme/assets/js/account.js) in a real browser: the terms
 * popup (two tabs, I agree only after both ends, the box and the link open it, I agree ticks the box, the focus is
 * trapped and returns, Escape closes without agreeing) and the password meter (four levels, one hint line, the script
 * loaded on the first focus only, short is Weak whatever the score, the typed email counts against the password).
 * The page is served by Playwright's request routing on a made-up address, so no site and no database are touched.
 * Run: node mizzey-site/tests/browser/signup-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const SCRIPT = fs.readFileSync( path.join( THEME, 'assets', 'js', 'account.js' ), 'utf8' );

// The words account.php prints as data-messages (the test owns both sides, so it checks the script's behaviour).
const MESSAGES = {
	strength: { weak: 'Weak', fair: 'Fair', good: 'Good', strong: 'Strong' },
	hints: { weak: 'Add another word.', fair: 'Getting there.', good: 'Good. One more word.', strong: 'Strong password.' },
	bar: 'Password strength: %s',
	policies: {
		start: 'Read to the end of both to agree',
		terms: 'Terms read. Now the privacy policy.',
		both: 'You have read both.',
		count: [ '0 of 2 read', '1 of 2 read', '2 of 2 read' ],
		read: 'read',
	},
};

const LONG = '<p>' + 'A line of the text that makes it scroll. '.repeat( 160 ) + '</p>';

// The card as the theme prints it: the register form with its box, the one link, the meter and the one popup.
const PAGE = `<!doctype html><html lang="en"><head><meta charset="utf-8"><style>
.mizzey-policies__panel{overflow:auto;block-size:120px}
.mizzey-policies__panel[hidden]{display:none}
[hidden]{display:none!important}
</style></head><body><div class="woocommerce">
<div class="mizzey-auth" data-mizzey-auth data-messages='${ JSON.stringify( MESSAGES ).replace( /'/g, '&#39;' ) }'>
<form class="register" method="post" action="${ ORIGIN }/my-account/" novalidate data-mizzey-auth-form="register">
<input id="reg_email" name="email" type="email" required>
<input id="reg_password" name="password" type="password" required>
<div class="mizzey-strength" id="reg_password-strength" hidden data-mizzey-strength="reg_password" data-script="${ ORIGIN }/zxcvbn.js" data-words='["mizzey"]' data-min="10">
<span class="mizzey-strength__bar" role="img" aria-label="" data-mizzey-strength-bar><span class="mizzey-strength__segment"></span><span class="mizzey-strength__segment"></span><span class="mizzey-strength__segment"></span><span class="mizzey-strength__segment"></span></span>
<span class="mizzey-strength__words" aria-live="polite"><span data-mizzey-strength-level></span><span data-mizzey-strength-hint></span></span></div>
<label><input type="checkbox" id="reg_mizzey_terms" name="mizzey_terms" value="yes" required> I agree</label>
<a id="read" href="${ ORIGIN }/terms/" data-mizzey-policies>Read the terms and the privacy policy</a>
<dialog id="mizzey-policies" class="mizzey-overlay">
<header class="mizzey-overlay__header"><h2>Terms and privacy</h2><button type="button" id="policies-close" aria-label="Close">x</button></header>
<div role="tablist"><button type="button" role="tab" id="tab-terms" aria-selected="true" data-mizzey-policy-tab="terms"><span>Terms and conditions</span><span data-mizzey-policy-read></span></button>
<button type="button" role="tab" id="tab-privacy" aria-selected="false" tabindex="-1" data-mizzey-policy-tab="privacy"><span>Privacy policy</span><span data-mizzey-policy-read></span></button></div>
<div class="mizzey-policies__progress"><span data-mizzey-policy-progress></span></div>
<div class="mizzey-policies__panel" role="tabpanel" id="panel-terms" tabindex="0" data-mizzey-policy-text="terms">${ LONG }<p data-mizzey-policy-end>End of the terms</p></div>
<div class="mizzey-policies__panel" role="tabpanel" id="panel-privacy" tabindex="0" hidden data-mizzey-policy-text="privacy">${ LONG }<p data-mizzey-policy-end>End of the privacy policy</p></div>
<footer><p id="mizzey-policies-status" aria-live="polite"><span data-mizzey-policy-status></span> <span data-mizzey-policy-count></span></p>
<button type="button" id="next" hidden data-mizzey-policy-next="privacy">Privacy policy</button>
<button type="button" id="agree" disabled data-mizzey-policy-agree>I agree</button></footer>
</dialog>
<button type="submit" name="register" value="Register">Create account</button>
</form></div></div><script src="/account.js"></script></body></html>`;

// A stand-in for WordPress's zxcvbn: the score follows the value, and each call is kept for the checks.
const FAKE_ZXCVBN = `window.__zxcvbnCalls = [];
window.zxcvbn = function ( value, inputs ) {
	window.__zxcvbnCalls.push( { value: value, inputs: inputs } );
	var scores = { weakpassword1: 1, fairpassword1: 2, goodpassword1: 3, strongpassword1: 4, good1: 4 };
	return { score: scores[ value ] === undefined ? 0 : scores[ value ] };
};`;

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
	// A page of the card; `requests` collects what the browser asked for.
	const open = async ( options = {} ) => {
		const page = await browser.newPage( { viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce', javaScriptEnabled: false !== options.script } );
		const requests = [];
		await page.route( ORIGIN + '/**', ( route ) => {
			const url = new URL( route.request().url() );
			requests.push( url.pathname );
			if ( '/account.js' === url.pathname ) {
				return route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } );
			}
			if ( '/zxcvbn.js' === url.pathname ) {
				return route.fulfill( { status: 200, contentType: 'text/javascript', body: FAKE_ZXCVBN } );
			}
			return route.fulfill( { status: 200, contentType: 'text/html', body: options.html || PAGE } );
		} );
		await page.goto( ORIGIN + '/my-account/?tab=register' );
		return { page, requests };
	};
	const toEnd = ( page, kind ) => page.evaluate( ( id ) => {
		const text = document.getElementById( 'panel-' + id );
		text.scrollTop = text.scrollHeight;
	}, kind );
	const state = ( page ) => page.evaluate( () => ( {
		open: document.getElementById( 'mizzey-policies' ).open,
		agree: ! document.getElementById( 'agree' ).disabled,
		count: document.querySelector( '[data-mizzey-policy-count]' ).textContent,
		status: document.querySelector( '[data-mizzey-policy-status]' ).textContent,
		ticked: document.getElementById( 'reg_mizzey_terms' ).checked,
		active: document.activeElement && document.activeElement.id,
		selected: [ ...document.querySelectorAll( '[data-mizzey-policy-tab]' ) ].find( ( tab ) => 'true' === tab.getAttribute( 'aria-selected' ) ).dataset.mizzeyPolicyTab,
	} ) );
	// Reads both tabs to the end, as a shopper does: the terms, the button to the next tab, then the privacy policy.
	const readBoth = async ( page ) => {
		await toEnd( page, 'terms' );
		await page.waitForFunction( () => ! document.getElementById( 'next' ).hidden );
		await page.click( '#next' );
		await toEnd( page, 'privacy' );
		await page.waitForFunction( () => ! document.getElementById( 'agree' ).disabled );
	};

	try {
		// The popup.
		await check( 'popup: the one link opens one window on the Terms tab, I agree is disabled and nothing is read', async () => {
			const { page } = await open();
			assert.equal( ( await state( page ) ).open, false );
			await page.click( '#read' );
			const now = await state( page );
			assert.deepEqual( [ now.open, now.agree, now.selected, now.count, now.status ], [ true, false, 'terms', '0 of 2 read', MESSAGES.policies.start ] );
			assert.equal( await page.locator( '[data-mizzey-policy-tab]' ).count(), 2, 'two tabs' );
			await page.close();
		} );
		await check( 'popup: I agree stays disabled after the terms alone and after the privacy policy alone, and enables only after both ends', async () => {
			const { page } = await open();
			await page.click( '#read' );
			await toEnd( page, 'terms' );
			await page.waitForFunction( () => '1 of 2 read' === document.querySelector( '[data-mizzey-policy-count]' ).textContent );
			let now = await state( page );
			assert.deepEqual( [ now.agree, now.status ], [ false, MESSAGES.policies.terms ] );
			assert.equal( await page.locator( '#next' ).isVisible(), true, 'the button to the privacy policy shows once the terms are read' );
			await page.click( '#next' );
			assert.equal( ( await state( page ) ).selected, 'privacy' );
			assert.equal( ( await state( page ) ).agree, false, 'the privacy tab alone is not the end of both' );
			await toEnd( page, 'privacy' );
			await page.waitForFunction( () => ! document.getElementById( 'agree' ).disabled );
			now = await state( page );
			assert.deepEqual( [ now.agree, now.count, now.status ], [ true, '2 of 2 read', MESSAGES.policies.both ] );
			await page.close();
			// The other order: the privacy policy first, the terms unread.
			const second = await open();
			await second.page.click( '#read' );
			await second.page.click( '#tab-privacy' );
			await toEnd( second.page, 'privacy' );
			await second.page.waitForFunction( () => '1 of 2 read' === document.querySelector( '[data-mizzey-policy-count]' ).textContent );
			assert.equal( ( await state( second.page ) ).agree, false, 'the privacy policy read first still waits for the terms' );
			await second.page.close();
		} );
		await check( 'popup: I agree ticks the box, closes the window and the focus goes back to the box', async () => {
			const { page } = await open();
			await page.click( '#read' );
			await readBoth( page );
			await page.evaluate( () => {
				window.__changed = 0;
				document.getElementById( 'reg_mizzey_terms' ).addEventListener( 'change', () => { window.__changed += 1; } );
			} );
			await page.click( '#agree' );
			await page.waitForFunction( () => ! document.getElementById( 'mizzey-policies' ).open );
			// The close event (which moves the focus) follows the close by a task.
			await page.waitForFunction( () => 'reg_mizzey_terms' === document.activeElement.id, null, { timeout: 3000 } );
			const now = await state( page );
			assert.deepEqual( [ now.ticked, now.open, now.active ], [ true, false, 'reg_mizzey_terms' ] );
			assert.equal( await page.evaluate( () => window.__changed ), 1, 'the box announces its change once, so the form clears its message' );
			await page.close();
		} );
		await check( 'popup: pressing the box opens the window and leaves the box unticked until I agree', async () => {
			const { page } = await open();
			await page.click( '#reg_mizzey_terms' );
			const now = await state( page );
			assert.deepEqual( [ now.open, now.ticked ], [ true, false ] );
			await readBoth( page );
			await page.click( '#agree' );
			await page.waitForFunction( () => ! document.getElementById( 'mizzey-policies' ).open );
			assert.equal( ( await state( page ) ).ticked, true );
			// A ticked box is a normal box: pressing it unticks it and opens nothing.
			await page.click( '#reg_mizzey_terms' );
			const after = await state( page );
			assert.deepEqual( [ after.ticked, after.open ], [ false, false ] );
			await page.close();
		} );
		await check( 'popup: Escape closes without agreeing, the box stays unticked and the focus goes back to the link', async () => {
			const { page } = await open();
			await page.click( '#read' );
			await readBoth( page );
			await page.keyboard.press( 'Escape' );
			await page.waitForFunction( () => ! document.getElementById( 'mizzey-policies' ).open );
			const now = await state( page );
			assert.deepEqual( [ now.ticked, now.open, now.active ], [ false, false, 'read' ] );
			await page.close();
		} );
		await check( 'popup: the close button closes without agreeing and the focus goes back to the box that opened it', async () => {
			const { page } = await open();
			await page.click( '#reg_mizzey_terms' );
			await page.click( '#policies-close' );
			await page.waitForFunction( () => ! document.getElementById( 'mizzey-policies' ).open );
			const now = await state( page );
			assert.deepEqual( [ now.ticked, now.active ], [ false, 'reg_mizzey_terms' ] );
			await page.close();
		} );
		await check( 'popup: the focus stays inside the window while Tab is pressed', async () => {
			const { page } = await open();
			await page.click( '#read' );
			const outside = [];
			for ( let i = 0; i < 12; i += 1 ) {
				await page.keyboard.press( 'Tab' );
				const where = await page.evaluate( () => {
					const el = document.activeElement;
					return { inside: !! el.closest( '#mizzey-policies' ), body: el === document.body || el === document.documentElement, id: el.id };
				} );
				if ( ! where.inside && ! where.body ) {
					outside.push( where.id );
				}
			}
			assert.deepEqual( outside, [], 'no control behind the window took the focus' );
			await page.close();
		} );
		await check( 'popup: the tabs move with the arrow keys and show which text is read', async () => {
			const { page } = await open();
			await page.click( '#read' );
			await page.focus( '#tab-terms' );
			await page.keyboard.press( 'ArrowRight' );
			assert.equal( ( await state( page ) ).selected, 'privacy' );
			await page.keyboard.press( 'ArrowLeft' );
			assert.equal( ( await state( page ) ).selected, 'terms' );
			await toEnd( page, 'terms' );
			await page.waitForFunction( () => document.getElementById( 'tab-terms' ).classList.contains( 'is-read' ) );
			assert.match( await page.locator( '#tab-terms [data-mizzey-policy-read]' ).textContent(), /read/ );
			await page.close();
		} );
		await check( 'popup: without script the form is a plain box and link (the link keeps its address and opens the page)', async () => {
			// Review R7: this really runs with script switched off, so nothing of account.js can stand in.
			const { page, requests } = await open( { script: false } );
			assert.equal( await page.getAttribute( '#read', 'href' ), ORIGIN + '/terms/' );
			assert.equal( await page.isEnabled( '#reg_mizzey_terms' ), true, 'the box can be ticked without the popup' );
			assert.equal( await page.locator( '#mizzey-policies[open]' ).count(), 0 );
			await Promise.all( [ page.waitForURL( ORIGIN + '/terms/' ), page.click( '#read' ) ] );
			assert.equal( requests.includes( '/account.js' ), false, 'no script was run' );
			await page.close();
		} );

		// The meter.
		const meter = ( page ) => page.evaluate( () => {
			const box = document.getElementById( 'reg_password-strength' );
			return {
				hidden: box.hidden,
				level: box.dataset.level,
				on: [ ...box.querySelectorAll( '.mizzey-strength__segment.is-on' ) ].length,
				word: box.querySelector( '[data-mizzey-strength-level]' ).textContent,
				hint: box.querySelector( '[data-mizzey-strength-hint]' ).textContent,
				label: box.querySelector( '[data-mizzey-strength-bar]' ).getAttribute( 'aria-label' ),
			};
		} );
		await check( 'meter: the zxcvbn script is not asked for with the page, only on the first focus of the password field', async () => {
			const { page, requests } = await open();
			assert.equal( requests.includes( '/zxcvbn.js' ), false, 'not loaded with the page' );
			await page.fill( '#reg_email', 'nour@example.com' );
			assert.equal( requests.includes( '/zxcvbn.js' ), false, 'not loaded by another field' );
			assert.equal( ( await meter( page ) ).hidden, true, 'nothing shows before anything is typed' );
			await page.focus( '#reg_password' );
			await page.waitForFunction( () => !! window.zxcvbn );
			assert.equal( requests.filter( ( p ) => '/zxcvbn.js' === p ).length, 1 );
			await page.close();
		} );
		await check( 'meter: Weak, Fair, Good and Strong fill 1 to 4 segments, with the word, the bar name and its own hint', async () => {
			const { page } = await open();
			await page.focus( '#reg_password' );
			await page.waitForFunction( () => !! window.zxcvbn );
			const seen = [];
			for ( const [ value, level, filled ] of [ [ 'weakpassword1', 'weak', 1 ], [ 'fairpassword1', 'fair', 2 ], [ 'goodpassword1', 'good', 3 ], [ 'strongpassword1', 'strong', 4 ] ] ) {
				await page.fill( '#reg_password', value );
				const now = await meter( page );
				assert.deepEqual(
					[ now.hidden, now.level, now.on, now.word, now.hint, now.label ],
					[ false, level, filled, MESSAGES.strength[ level ], MESSAGES.hints[ level ], 'Password strength: ' + MESSAGES.strength[ level ] ]
				);
				seen.push( now.hint );
			}
			assert.equal( new Set( seen ).size, 4, 'one distinct hint line for each level' );
			await page.fill( '#reg_password', '' );
			assert.equal( ( await meter( page ) ).hidden, true, 'an emptied field hides the meter again' );
			await page.close();
		} );
		await check( 'meter: a password under ten characters is Weak whatever the score says', async () => {
			const { page } = await open();
			await page.focus( '#reg_password' );
			await page.waitForFunction( () => !! window.zxcvbn );
			await page.fill( '#reg_password', 'good1' );
			const now = await meter( page );
			assert.deepEqual( [ now.level, now.on ], [ 'weak', 1 ] );
			await page.close();
		} );
		await check( 'meter: the word mizzey and the typed email count against the password (sent to zxcvbn as user inputs)', async () => {
			const { page } = await open();
			await page.fill( '#reg_email', 'Nour.Hassan@example.com' );
			await page.focus( '#reg_password' );
			await page.waitForFunction( () => !! window.zxcvbn );
			await page.fill( '#reg_password', 'goodpassword1' );
			const calls = await page.evaluate( () => window.__zxcvbnCalls );
			const inputs = calls[ calls.length - 1 ].inputs;
			for ( const word of [ 'mizzey', 'nour.hassan@example.com', 'nour.hassan', 'nour', 'hassan' ] ) {
				assert.ok( inputs.includes( word ), word + ' is counted against the password: ' + JSON.stringify( inputs ) );
			}
			// An email typed after the password re-scores it.
			const before = calls.length;
			await page.fill( '#reg_email', 'other@example.com' );
			assert.ok( ( await page.evaluate( () => window.__zxcvbnCalls.length ) ) > before );
			await page.close();
		} );
		await check( 'meter: with no connection to the script the form still works and the meter stays hidden', async () => {
			const page = await browser.newPage();
			await page.route( ORIGIN + '/**', ( route ) => {
				const url = new URL( route.request().url() );
				if ( '/account.js' === url.pathname ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } );
				}
				return '/zxcvbn.js' === url.pathname ? route.abort() : route.fulfill( { status: 200, contentType: 'text/html', body: PAGE } );
			} );
			await page.goto( ORIGIN + '/my-account/?tab=register' );
			await page.focus( '#reg_password' );
			await page.fill( '#reg_password', 'whatever-password' );
			assert.equal( ( await meter( page ) ).hidden, true );
			await page.close();
		} );
	} finally {
		await browser.close();
	}
	if ( failures.length ) {
		process.exitCode = 1;
	}
} )();
