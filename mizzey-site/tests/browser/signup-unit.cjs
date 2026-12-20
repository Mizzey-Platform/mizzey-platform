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
// account.js imports the shared meter by the id WordPress registers it under (inc/account.php); the page maps that id to the file.
const METER = fs.readFileSync( path.join( THEME, 'assets', 'js', 'password-meter.js' ), 'utf8' );
const POLICIES = fs.readFileSync( path.join( THEME, 'assets', 'js', 'policies.js' ), 'utf8' );
const IMPORT_MAP = '<script type="importmap">{"imports":{"mizzey-theme/password-meter":"/password-meter.js","mizzey-theme/policies":"/policies.js"}}</script>';

// The words account.php prints as data-messages (the test owns both sides, so it checks the script's behaviour).
const MESSAGES = {
	strength: { weak: 'Weak', fair: 'Fair', good: 'Good', strong: 'Strong' },
	hints: { weak: 'Add another word.', fair: 'Getting there.', good: 'Good. One more word.', strong: 'Strong password.' },
	bar: 'Password strength: %s',
	short: 'Use at least 10 characters.',
	weak: 'Choose a stronger password.',
	choose: 'Choose a password.',
	login: 'Enter your email address.',
	first: 'Enter your first name.',
	last: 'Enter your last name.',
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
<aside class="mizzey-auth__aside"><div class="mizzey-auth__member" aria-hidden="true"><span class="mizzey-auth__member-name" dir="auto" data-mizzey-auth-card-name="Your name">Your name</span></div></aside>
<form class="register" method="post" action="${ ORIGIN }/my-account/" novalidate data-mizzey-auth-form="register">
<div class="mizzey-auth__names"><div class="mizzey-field"><input id="reg_mizzey_first_name" name="mizzey_first_name" type="text" required><p class="mizzey-field__message" id="reg_mizzey_first_name-message"></p></div>
<div class="mizzey-field"><input id="reg_mizzey_last_name" name="mizzey_last_name" type="text" required><p class="mizzey-field__message" id="reg_mizzey_last_name-message"></p></div></div>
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
</form></div></div>${ IMPORT_MAP }<script type="module" src="/account.js"></script></body></html>`;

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
			if ( '/policies.js' === url.pathname ) {
				return route.fulfill( { status: 200, contentType: 'text/javascript', body: POLICIES } );
			}
			if ( '/password-meter.js' === url.pathname ) {
				return route.fulfill( { status: 200, contentType: 'text/javascript', body: METER } );
			}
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
		// The owner's ruling of 19 December 2026: the name typed on Create an account shows on the card (reduced motion
		// here, so it appears at once), and "Your name" comes back when both boxes are emptied.
		await check( 'names on sign-up: the first and last name print on the card as they are typed, "Your name" when empty', async () => {
			const { page } = await open();
			const card = () => page.textContent( '.mizzey-auth__member-name' );
			assert.equal( ( await card() ).trim(), 'Your name' );
			await page.fill( '#reg_mizzey_first_name', 'Nour' );
			assert.equal( ( await card() ).trim(), 'Nour' );
			await page.fill( '#reg_mizzey_last_name', 'Hassan' );
			assert.equal( ( await card() ).trim(), 'Nour Hassan' );
			await page.fill( '#reg_email', 'n@example.com' );
			assert.equal( ( await card() ).trim(), 'Nour Hassan', 'the email never prints on the card' );
			await page.fill( '#reg_mizzey_first_name', '' );
			await page.fill( '#reg_mizzey_last_name', '' );
			assert.equal( ( await card() ).trim(), 'Your name' );
			await page.close();
		} );
		await check( 'names on sign-up: Complete your profile for a named account keeps the name printed on its card (no name boxes there)', async () => {
			const html = '<!doctype html><html lang="en" dir="ltr"><head><meta charset="utf-8"></head><body><main class="woocommerce">'
				+ '<div class="mizzey-confirmed mizzey-confirmed--profile" data-mizzey-confirmed><div class="mizzey-confirmed__card"><span class="mizzey-confirmed__name" data-mizzey-auth-card-name="Your name">Nour Hassan</span></div>'
				+ '<form class="mizzey-profile-step" method="post" action="/answer" data-mizzey-profile-step><input type="tel" id="mizzey_profile_phone" name="mizzey_profile_phone"><button type="submit">Save</button></form></div>'
				+ IMPORT_MAP + '<script type="module" src="/account.js"></script></main></body></html>';
			const { page } = await open( { html } );
			await page.waitForTimeout( 300 );
			assert.equal( ( await page.textContent( '.mizzey-confirmed__name' ) ).trim(), 'Nour Hassan' );
			await page.close();
		} );
		// The owner's ruling of 19 December 2026: the names typed on the sign-up form count against the password.
		await check( 'names on sign-up: the typed first and last names count against the password (sent to zxcvbn as user inputs)', async () => {
			const { page } = await open();
			await page.fill( '#reg_mizzey_first_name', 'Nour' );
			await page.fill( '#reg_mizzey_last_name', 'El Sayed' );
			await page.fill( '#reg_email', 'n@example.com' );
			await page.focus( '#reg_password' );
			await page.waitForFunction( () => !! window.zxcvbn );
			await page.fill( '#reg_password', 'goodpassword1' );
			const calls = await page.evaluate( () => window.__zxcvbnCalls );
			const inputs = calls[ calls.length - 1 ].inputs;
			for ( const word of [ 'nour', 'el sayed', 'nourelsayed' ] ) {
				assert.ok( inputs.includes( word ), word + ' is counted against the password: ' + JSON.stringify( inputs ) );
			}
			// A name typed after the password re-scores it.
			const before = calls.length;
			await page.fill( '#reg_mizzey_first_name', 'Mona' );
			assert.ok( ( await page.evaluate( () => window.__zxcvbnCalls.length ) ) > before );
			await page.close();
		} );
		await check( 'names on sign-up: Create account without the names is blocked in the browser, each name marked with its own sentence under it', async () => {
			const { page } = await open();
			await page.fill( '#reg_email', 'nour@example.com' );
			await page.fill( '#reg_password', 'goodpassword1' );
			await page.evaluate( () => {
				document.getElementById( 'reg_mizzey_terms' ).checked = true;
			} );
			const posted = page.waitForRequest( ( request ) => 'POST' === request.method(), { timeout: 1500 } ).then( () => true, () => false );
			await page.click( 'button[name="register"]' );
			assert.equal( await posted, false, 'nothing is posted without the names' );
			const seen = await page.evaluate( () => [ 'first', 'last' ].map( ( part ) => ( {
				invalid: document.getElementById( 'reg_mizzey_' + part + '_name' ).getAttribute( 'aria-invalid' ),
				text: document.getElementById( 'reg_mizzey_' + part + '_name-message' ).textContent.trim(),
			} ) ) );
			assert.deepEqual( seen, [ { invalid: 'true', text: 'Enter your first name.' }, { invalid: 'true', text: 'Enter your last name.' } ] );
			assert.equal( await page.evaluate( () => document.activeElement.id ), 'reg_mizzey_first_name', 'the focus goes to the first name' );
			await page.close();
		} );
		// Pass D item 8: the browser blocks Create account only on length; the level is shown, the server decides.
		const submitWith = async ( password ) => {
			const { page } = await open();
			await page.fill( '#reg_mizzey_first_name', 'Nour' );
			await page.fill( '#reg_mizzey_last_name', 'Hassan' );
			await page.fill( '#reg_email', 'nour@example.com' );
			await page.focus( '#reg_password' );
			await page.waitForFunction( () => !! window.zxcvbn );
			await page.fill( '#reg_password', password );
			await page.evaluate( () => {
				document.getElementById( 'reg_mizzey_terms' ).checked = true;
			} );
			const posted = page.waitForRequest( ( request ) => 'POST' === request.method(), { timeout: 1500 } ).then( () => true, () => false );
			await page.click( 'button[name="register"]' );
			const sent = await posted;
			const field = sent ? null : await page.evaluate( () => ( {
				invalid: document.getElementById( 'reg_password' ).getAttribute( 'aria-invalid' ),
				text: document.querySelector( '.woocommerce' ).textContent,
			} ) );
			await page.close();
			return { sent, field };
		};
		await check( 'item 8: Create account with a long password the meter calls Weak is sent; the server decides', async () => {
			const weak = await submitWith( 'weakpassword1' );
			assert.equal( weak.sent, true, 'a 13-character password at level Weak is posted, not blocked in the browser' );
			const fair = await submitWith( 'fairpassword1' );
			assert.equal( fair.sent, true, 'a password at level Fair is posted, not blocked in the browser' );
		} );
		await check( 'item 8: Create account with a password under ten characters is blocked in the browser and the field is marked', async () => {
			const short = await submitWith( 'good1' );
			assert.equal( short.sent, false, 'a 5-character password is not posted' );
			assert.equal( short.field.invalid, 'true', 'the password field is marked' );
		} );
		const tops = ( page ) => page.evaluate( () => ( {
			terms: document.getElementById( 'panel-terms' ).scrollTop,
			privacy: document.getElementById( 'panel-privacy' ).scrollTop,
		} ) );
		const halfway = ( page, id ) => page.evaluate( ( id ) => {
			const text = document.getElementById( 'panel-' + id );
			text.scrollTop = Math.round( ( text.scrollHeight - text.clientHeight ) / 2 );
		}, id );
		await check( 'item 6: the text starts at the top when the tab changes and when the popup opens, and the read ticks stay', async () => {
			const { page } = await open();
			await page.click( '#read' );
			await toEnd( page, 'terms' );
			await page.waitForFunction( () => ! document.getElementById( 'next' ).hidden );
			await page.click( '#tab-privacy' );
			await page.waitForTimeout( 100 );
			assert.equal( ( await tops( page ) ).privacy, 0, 'privacy opens at its top' );
			await halfway( page, 'privacy' );
			await page.click( '#tab-terms' );
			await page.waitForTimeout( 100 );
			assert.equal( ( await tops( page ) ).terms, 0, 'the terms, read to the end before, open at their top' );
			assert.equal( ( await state( page ) ).count, '1 of 2 read', 'the tick of the terms stays' );
			await halfway( page, 'terms' );
			await page.click( '#policies-close' );
			await page.click( '#read' );
			await page.waitForTimeout( 100 );
			assert.equal( ( await tops( page ) ).terms, 0, 'opened again, the text is at its top' );
			assert.equal( ( await state( page ) ).count, '1 of 2 read', 'and the tick stays' );
			await page.close();
		} );
		await check( 'item 6: with motion, two fast clicks inside the fade leave the chosen text shown at full opacity and at its top', async () => {
			const { page } = await open();
			await page.emulateMedia( { reducedMotion: 'no-preference' } );
			await page.addStyleTag( { content: ':root{--mizzey-motion-duration-2:120ms;--mizzey-motion-duration-4:320ms;--mizzey-motion-duration-7:450ms}' } );
			await page.click( '#read' );
			await halfway( page, 'terms' );
			for ( const order of [ [ 'privacy', 'terms' ], [ 'privacy', 'privacy' ], [ 'terms', 'privacy' ] ] ) {
				await page.click( '#tab-' + order[ 0 ] );
				await page.waitForTimeout( 40 );
				await page.click( '#tab-' + order[ 1 ] );
				await page.waitForTimeout( 900 );
				const shown = await page.evaluate( () => [ ...document.querySelectorAll( '.mizzey-policies__panel' ) ].filter( ( one ) => ! one.hidden ).map( ( one ) => [ one.dataset.mizzeyPolicyText, getComputedStyle( one ).opacity, one.scrollTop ] ) );
				assert.deepEqual( shown, [ [ order[ 1 ], '1', 0 ] ], order.join( ' then ' ) );
			}
			await page.close();
		} );
		// Complete your profile, answered "saved" (item 7): the notice arrives at 320 ms and takes its room then, not before.
		const PROFILE_PAGE = `<!doctype html><html lang="en"><head><meta charset="utf-8"><style>:root{--mizzey-motion-duration-6:320ms;--mizzey-motion-duration-account-card:300ms;--mizzey-motion-duration-7:450ms;--mizzey-motion-duration-8:600ms}</style></head><body><a class="mizzey-header__account" href="#" style="display:inline-block;inline-size:24px;block-size:24px">A</a><div class="woocommerce">
<section data-mizzey-confirmed><div class="mizzey-confirmed__card"><span data-mizzey-auth-card-name="Your name">Your name</span></div>
<form class="mizzey-profile-step" method="post" action="${ ORIGIN }/my-account/" novalidate data-mizzey-in-place data-mizzey-profile-step>
<div class="mizzey-profile-step__names"><input id="mizzey_first_name" name="first" value=""><input id="mizzey_last_name" name="last" value=""></div>
<p id="below">Below the names</p>
<button type="submit" name="choice" value="save" data-mizzey-busy="Updating"><span>Save and continue</span></button>
<template data-mizzey-profile-saved><div class="mizzey-notice" style="block-size:48px">Your profile is saved.</div></template>
</form></section></div>${ IMPORT_MAP }<script type="module" src="/account.js"></script></body></html>`;
		await check( 'item 7: the saved notice takes its room when it arrives (320 ms), so nothing below it moves before; item 10: Back resets Save', async () => {
			const page = await browser.newPage( { viewport: { width: 1440, height: 900 }, reducedMotion: 'no-preference' } );
			await page.route( ORIGIN + '/**', ( route ) => {
				const url = new URL( route.request().url() );
				if ( '/policies.js' === url.pathname ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: POLICIES } );
				}
				if ( '/password-meter.js' === url.pathname ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: METER } );
				}
				if ( '/account.js' === url.pathname ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } );
				}
				if ( 'POST' === route.request().method() ) {
					return route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { kind: 'navigate', address: ORIGIN + '/stay/', notice: 'Your profile is saved.' } ) } );
				}
				if ( '/stay/' === url.pathname ) {
					// My account answers late, so the card is still there to measure.
					return new Promise( ( done ) => setTimeout( done, 2500 ) ).then( () => route.fulfill( { status: 200, contentType: 'text/html', body: '<p>My account</p>' } ) ).catch( () => {} );
				}
				return route.fulfill( { status: 200, contentType: 'text/html', body: PROFILE_PAGE } );
			} );
			await page.goto( ORIGIN + '/my-account/' );
			await page.fill( '#mizzey_first_name', 'Nour' );
			const top = () => page.evaluate( () => Math.round( document.getElementById( 'below' ).getBoundingClientRect().top ) );
			const start = await top();
			await page.evaluate( () => {
				window.__moved = null;
				const below = document.getElementById( 'below' );
				const was = below.getBoundingClientRect().top;
				const t0 = performance.now();
				const watch = () => {
					if ( null === window.__moved && below.getBoundingClientRect().top !== was ) {
						window.__moved = performance.now() - window.__sent;
					}
					if ( performance.now() - t0 < 3000 ) {
						requestAnimationFrame( watch );
					}
				};
				requestAnimationFrame( watch );
				new MutationObserver( () => {
					if ( document.querySelector( 'button[value="save"].is-saved' ) && ! window.__sent ) {
						window.__sent = performance.now();
					}
				} ).observe( document.body, { subtree: true, attributes: true, attributeFilter: [ 'class' ] } );
			} );
			await page.click( 'button[value="save"]' );
			await page.waitForTimeout( 500 );
			const moved = await page.evaluate( () => window.__moved );
			assert.ok( ( await top() ) > start, 'the notice is in the form' );
			assert.ok( null !== moved && moved >= 280, 'the text below moved at ' + moved + ' ms after the answer, not before the notice arrives' );
			// Item 10: Back to this page kept by the browser (pageshow, persisted): Save and continue is a button again.
			const back = await page.evaluate( () => {
				window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) );
				const button = document.querySelector( 'button[value="save"]' );
				return { words: button.textContent.trim(), busy: button.getAttribute( 'aria-busy' ), saved: button.classList.contains( 'is-saved' ), form: document.querySelector( 'form' ).getAttribute( 'aria-busy' ) };
			} );
			assert.deepEqual( back, { words: 'Save and continue', busy: null, saved: false, form: null }, 'item 10: Back resets the busy button' );
			await page.close();
		} );
		// The code step after a wrong code (S1, S14): the row keeps the refused code, red, and focused by the answer.
		const CODE_PAGE = `<!doctype html><html lang="en"><head><meta charset="utf-8"></head><body><div class="woocommerce">
<form class="mizzey-code mizzey-code--default mizzey-code--wrong" method="post" action="${ ORIGIN }/my-account/" data-mizzey-code>
<label for="mizzey-code-input">6-digit code</label>
<div class="mizzey-code__boxes" dir="ltr"><span class="mizzey-code__box"></span><span class="mizzey-code__box"></span><span class="mizzey-code__box"></span><span class="mizzey-code__box"></span><span class="mizzey-code__box"></span><span class="mizzey-code__box"></span>
<input type="text" id="mizzey-code-input" class="mizzey-code__input" name="mizzey_code" value="111111" inputmode="numeric" aria-invalid="true" style="inline-size:240px"></div>
<button type="submit" name="mizzey_code_do" value="confirm">Confirm</button>
</form></div>${ IMPORT_MAP }<script type="module" src="/account.js"></script></body></html>`;
		const codePage = async () => {
			const opened = await open( { html: CODE_PAGE } );
			const posts = [];
			opened.page.on( 'request', ( request ) => {
				if ( 'POST' === request.method() ) {
					posts.push( request.url() + ' ' + ( request.postData() || '' ).slice( 0, 300 ) );
				}
			} );
			return { ...opened, posts };
		};
		const row = ( page ) => page.evaluate( () => ( {
			value: document.getElementById( 'mizzey-code-input' ).value,
			boxes: [ ...document.querySelectorAll( '.mizzey-code__box' ) ].map( ( box ) => box.textContent ).join( '' ),
			codeKey: document.querySelector( '.mizzey-code' ).hasAttribute( 'data-mizzey-code-key' ),
		} ) );
		await check( 'S1: the code row is ringed by its own mark, set only when Tab brought the focus, never by the form mark the header sets', async () => {
			const { page } = await codePage();
			await page.click( '#mizzey-code-input' );
			// header.js marks the form a focus is in (data-mizzey-key): the code row must not read it.
			await page.evaluate( () => document.querySelector( '.mizzey-code' ).setAttribute( 'data-mizzey-key', '' ) );
			assert.equal( ( await row( page ) ).codeKey, false, 'a click does not mark the row' );
			await page.keyboard.type( '9' );
			await page.focus( 'button[value="confirm"]' );
			await page.keyboard.press( 'Shift+Tab' );
			assert.equal( await page.evaluate( () => document.activeElement.id ), 'mizzey-code-input' );
			assert.equal( ( await row( page ) ).codeKey, true, 'Tab onto the row marks it' );
			const css = fs.readFileSync( path.join( THEME, 'assets', 'css', 'account.css' ), 'utf8' );
			assert.match( css, /\.mizzey-code\[data-mizzey-code-enhanced\]\[data-mizzey-code-key\]/, 'the ring rule reads the row\'s own mark' );
			assert.doesNotMatch( css, /\.mizzey-code\[[^\n{]*\[data-mizzey-key\]/, 'no code rule reads the form mark' );
			await page.close();
		} );
		await check( 'S14: after a wrong code, the next digit typed after a click in the row starts a new code from the first box', async () => {
			const { page, posts } = await codePage();
			await page.click( '.mizzey-code__boxes', { position: { x: 200, y: 8 } } );
			await page.keyboard.type( '2' );
			assert.deepEqual( await row( page ), { value: '2', boxes: '2', codeKey: false } );
			assert.equal( posts.length, 0, 'nothing is sent' );
			await page.keyboard.type( '34567' );
			await page.waitForTimeout( 200 );
			// The in-place answer posts the form (multipart); the stand-in page is no answer, so the form then posts itself.
			const codes = posts.map( ( body ) => ( body.match( /mizzey_code(?:=|"\r\n\r\n)(\d*)/ ) || [] )[ 1 ] );
			assert.ok( codes.length > 0 && codes.every( ( sent ) => '234567' === sent ), 'the new code is sent, the refused one never: ' + codes.join( ', ' ) );
			await page.close();
		} );
		await check( 'S14: the same wrong code is never sent again (typed or pasted back), so it never costs a try', async () => {
			const { page, posts } = await codePage();
			await page.click( '#mizzey-code-input' );
			await page.keyboard.press( 'Control+A' );
			await page.keyboard.press( 'Backspace' );
			await page.keyboard.type( '111111' );
			await page.waitForTimeout( 200 );
			assert.deepEqual( posts, [], 'the refused code typed again is not sent' );
			assert.equal( await page.evaluate( () => document.querySelector( '.mizzey-code' ).classList.contains( 'mizzey-code--wrong' ) ), true, 'it stays marked wrong' );
			await page.close();
		} );
		// 14 December finding 2: Confirm refused with the boxes empty or short answers the code step as a wrong code does,
		// red boxes and aria-invalid with the 6-digit sentence (t145 proves the server's answer); typing clears the red.
		// The page carries the theme's tokens and account.css, so the red is read from the boxes as painted.
		const CSS = [ 'tokens.css', 'account.css' ].map( ( name ) => fs.readFileSync( path.join( THEME, 'assets', 'css', name ), 'utf8' ) ).join( '\n' );
		const SENTENCE = { en: 'Enter the 6-digit code from the email.', ar: 'أدخل الرمز المكوّن من 6 أرقام الذي وصلك في البريد.' };
		// The card as code_card() prints it: the digits typed in the boxes; refused, red with the sentence and marked.
		const codeCard = ( lang, value, refused = true ) => `<div class="woocommerce">
<form class="mizzey-code mizzey-code--default${ refused ? ' mizzey-code--wrong' : '' }" method="post" action="${ ORIGIN }/my-account/" data-mizzey-code novalidate>
${ refused ? `<div class="mizzey-notice mizzey-notice--error" role="alert"><p class="mizzey-notice__text">${ SENTENCE[ lang ] }</p></div>` : '' }
<label class="mizzey-code__label" for="mizzey-code-input">6-digit code</label>
<div class="mizzey-code__boxes" dir="ltr">${ [ ...Array( 6 ).keys() ].map( ( i ) => `<span class="mizzey-code__box" aria-hidden="true">${ value.charAt( i ) }</span>` ).join( '' ) }
<input type="text" id="mizzey-code-input" class="mizzey-code__input" name="mizzey_code" value="${ value }" inputmode="numeric" autocomplete="one-time-code" required${ refused ? ' aria-invalid="true"' : '' }></div>
<button type="submit" name="mizzey_code_do" value="confirm">Confirm</button>
</form></div>`;
		const refusedPage = ( lang, value, refused = true ) => `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><link rel="stylesheet" href="/theme.css"></head><body>${ codeCard( lang, value, refused ) }${ IMPORT_MAP }<script type="module" src="/account.js"></script></body></html>`;
		// `options.answer`: the code the server keeps in its refused answer to a posted Confirm (as InPlace answers it,
		// the focus on the field marked aria-invalid); without it the page itself is the answer.
		const refusedOpen = async ( engine, lang, value, options = {} ) => {
			const context = await engine.newContext( { viewport: { width: options.touch ? 390 : 1440, height: 900 }, reducedMotion: 'reduce', hasTouch: !! options.touch } );
			const page = await context.newPage();
			const posts = [];
			page.on( 'request', ( request ) => 'POST' === request.method() && posts.push( request.url() ) );
			await page.route( ORIGIN + '/**', ( route ) => {
				const url = new URL( route.request().url() );
				if ( '/policies.js' === url.pathname ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: POLICIES } );
				}
				if ( '/password-meter.js' === url.pathname ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: METER } );
				}
				if ( '/account.js' === url.pathname ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } );
				}
				if ( '/theme.css' === url.pathname ) {
					return route.fulfill( { status: 200, contentType: 'text/css', body: CSS } );
				}
				if ( 'POST' === route.request().method() && undefined !== options.answer ) {
					const html = codeCard( lang, options.answer );
					return route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { kind: 'card', html, notice: SENTENCE[ lang ], focus: '#mizzey-code-input', address: ORIGIN + '/my-account/' } ) } );
				}
				return route.fulfill( { status: 200, contentType: 'text/html', body: refusedPage( lang, value, false !== options.refused ) } );
			} );
			await page.goto( ORIGIN + '/my-account/' );
			return { page, context, posts };
		};
		// What the shopper sees of the row: how many boxes are painted red, the marks, and the row's focus ring.
		const painted = ( page ) => page.evaluate( () => {
			const danger = document.createElement( 'span' );
			danger.style.color = 'var(--mizzey-color-feedback-danger)';
			document.body.append( danger );
			const red = getComputedStyle( danger ).color;
			danger.remove();
			const code = document.querySelector( '.mizzey-code' );
			const boxes = code.querySelector( '.mizzey-code__boxes' );
			return {
				red: [ ...code.querySelectorAll( '.mizzey-code__box' ) ].filter( ( box ) => getComputedStyle( box ).boxShadow.includes( red ) ).length,
				wrong: code.classList.contains( 'mizzey-code--wrong' ),
				invalid: document.getElementById( 'mizzey-code-input' ).getAttribute( 'aria-invalid' ),
				ring: getComputedStyle( boxes ).outlineStyle,
				key: code.hasAttribute( 'data-mizzey-code-key' ),
			};
		} );
		for ( const lang of [ 'en', 'ar' ] ) {
			await check( `finding 2 [${ lang }]: Confirm refused with the boxes empty or short leaves all six boxes red with the sentence, and typing a digit clears the red`, async () => {
				const { page, context, posts } = await refusedOpen( browser, lang, '' );
				assert.equal( await page.locator( '.mizzey-notice__text' ).textContent(), SENTENCE[ lang ] );
				assert.deepEqual( await painted( page ), { red: 6, wrong: true, invalid: 'true', ring: 'none', key: false }, 'the refused row before any focus' );
				await page.click( '.mizzey-code__boxes' );
				assert.equal( ( await painted( page ) ).red, 6, 'focused for typing, the box waiting for a digit stays red too' );
				await page.keyboard.type( '4' );
				assert.deepEqual( await painted( page ), { red: 0, wrong: false, invalid: null, ring: 'none', key: false }, 'one digit typed clears the red' );
				assert.deepEqual( posts, [], 'nothing is sent before six digits' );
				await context.close();
			} );
			await check( `finding 2 [${ lang }]: a wrong code stays red until a digit is typed, then the red clears`, async () => {
				const { page, context } = await refusedOpen( browser, lang, '111111' );
				assert.equal( ( await painted( page ) ).red, 6, 'the refused code is red' );
				await page.click( '#mizzey-code-input' );
				await page.keyboard.type( '2' );
				assert.deepEqual( await painted( page ), { red: 0, wrong: false, invalid: null, ring: 'none', key: false } );
				await context.close();
			} );
			await check( `review 4 [${ lang }]: a short code refused keeps its five digits in the boxes, all red, and an edit clears the red`, async () => {
				const { page, context, posts } = await refusedOpen( browser, lang, '12345' );
				assert.deepEqual( await row( page ), { value: '12345', boxes: '12345', codeKey: false }, 'the five digits are kept' );
				assert.equal( ( await painted( page ) ).red, 6, 'the short row is red' );
				await page.click( '#mizzey-code-input' );
				await page.keyboard.press( 'End' );
				await page.keyboard.press( 'Backspace' );
				assert.deepEqual( await row( page ), { value: '1234', boxes: '1234', codeKey: false } );
				assert.deepEqual( await painted( page ), { red: 0, wrong: false, invalid: null, ring: 'none', key: false }, 'an edit clears the red' );
				await page.keyboard.type( '56' );
				await page.waitForTimeout( 200 );
				assert.ok( posts.length > 0, 'the sixth digit typed sends the code' );
				await context.close();
			} );
			for ( const typed of [ '', '12345' ] ) {
				await check( `review 4 [${ lang }]: Confirm with the boxes ${ typed ? 'short' : 'empty' } answers in place with the digits kept, red, and the focus in the code field without a ring after a click`, async () => {
					const { page, context } = await refusedOpen( browser, lang, typed, { refused: false, answer: typed } );
					await page.click( 'button[value="confirm"]' );
					await page.waitForFunction( () => document.querySelector( '.mizzey-code' ).classList.contains( 'mizzey-code--wrong' ) );
					assert.equal( await page.evaluate( () => document.activeElement.id ), 'mizzey-code-input', 'the focus is in the code field' );
					assert.deepEqual( await row( page ), { value: typed, boxes: typed, codeKey: false } );
					assert.deepEqual( await painted( page ), { red: 6, wrong: true, invalid: 'true', ring: 'none', key: false } );
					await context.close();
				} );
			}
		}
		const webkit = await loaded.pw.webkit.launch( loaded.launch ).catch( () => null );
		for ( const lang of [ 'en', 'ar' ] ) {
			await check( `finding 2 [${ lang }] WebKit with touch: a tap on the refused row brings no focus ring, the red stays until a digit is typed`, async () => {
				assert.ok( webkit, 'WebKit is installed' );
				for ( const value of [ '', '111111' ] ) {
					const { page, context } = await refusedOpen( webkit, lang, value, { touch: true } );
					await page.locator( '.mizzey-code__boxes' ).tap();
					assert.equal( await page.evaluate( () => document.activeElement.id ), 'mizzey-code-input', 'the tap focuses the field' );
					assert.deepEqual( await painted( page ), { red: 6, wrong: true, invalid: 'true', ring: 'none', key: false }, `after a tap (${ value || 'empty' })` );
					await page.keyboard.type( '5' );
					assert.deepEqual( await painted( page ), { red: 0, wrong: false, invalid: null, ring: 'none', key: false }, `after a digit (${ value || 'empty' })` );
					await context.close();
				}
			} );
			await check( `review 4 [${ lang }] WebKit with touch: a tap on Confirm with the boxes short or empty gives the focus to the code field with no ring`, async () => {
				assert.ok( webkit, 'WebKit is installed' );
				for ( const typed of [ '', '12345' ] ) {
					const { page, context } = await refusedOpen( webkit, lang, typed, { touch: true, refused: false, answer: typed } );
					await page.locator( 'button[value="confirm"]' ).tap();
					await page.waitForFunction( () => document.querySelector( '.mizzey-code' ).classList.contains( 'mizzey-code--wrong' ) );
					assert.equal( await page.evaluate( () => document.activeElement.id ), 'mizzey-code-input', `the focus is in the code field (${ typed || 'empty' })` );
					assert.deepEqual( await painted( page ), { red: 6, wrong: true, invalid: 'true', ring: 'none', key: false }, `after the tap (${ typed || 'empty' })` );
					await context.close();
				}
			} );
		}
		if ( webkit ) {
			await webkit.close();
		}
		await check( 'meter: with no connection to the script the form still works and the meter stays hidden', async () => {
			const page = await browser.newPage();
			await page.route( ORIGIN + '/**', ( route ) => {
				const url = new URL( route.request().url() );
				if ( '/policies.js' === url.pathname ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: POLICIES } );
				}
				if ( '/password-meter.js' === url.pathname ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: METER } );
				}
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
