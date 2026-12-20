/**
 * Database-free checks of the account motion the boards draw (C1-Account-Motion-Additions 5.4 and 5.6,
 * C1-Motion-Moments 4.10 and 4.11, C1-Terms-Popup), in a real browser with the theme's own CSS and account.js:
 * the box tick that draws, I agree held back until both tabs are read and then faded in, a pasted code filling the
 * six boxes 40 ms apart, the saved ring at 14% Indigo, the order number's copy press, tick and Copied, the wrong-code
 * shake and the .96 press with its release. Each also under reduced motion (a fade or nothing).
 * The pages are served by Playwright's request routing on a made-up address, so no site and no database are touched.
 * Run: node mizzey-site/tests/browser/account-motion-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const tick = ( size ) => `<svg class="mizzey-icon mizzey-icon--tick" viewBox="0 0 24 24" width="${ size }" height="${ size }" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>`;
const icon = ( name, d ) => `<svg class="mizzey-icon mizzey-icon--${ name }" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${ d }"/></svg>`;
const primary = ( label, extra = '' ) => `<button type="button" class="mizzey-button mizzey-button--primary"${ extra }><span class="mizzey-button__label">${ label }</span></button>`;

const messages = JSON.stringify( { policies: { both: 'You have read both.', terms: 'Terms read. Now the privacy policy.', start: 'Read to the end of both to agree', count: [ '0 of 2 read', '1 of 2 read', '2 of 2 read' ], read: 'read', comma: ', ' } } ).replace( /"/g, '&quot;' );
const para = '<p>' + 'A line of the text that makes it scroll. '.repeat( 60 ) + '</p>';
const ptab = ( kind, label, first ) => `<button type="button" role="tab" class="mizzey-policies__tab" id="tab-${ kind }" aria-selected="${ first }" tabindex="${ first ? 0 : -1 }" data-mizzey-policy-tab="${ kind }"><span class="mizzey-policies__tick" aria-hidden="true">${ tick( 12 ) }</span><span>${ label }</span><span class="mizzey-visually-hidden" data-mizzey-policy-read></span></button>`;
const ppanel = ( kind, first ) => `<div role="tabpanel" class="mizzey-policies__panel" id="panel-${ kind }" tabindex="0"${ first ? '' : ' hidden' } data-mizzey-policy-text="${ kind }"><div class="mizzey-policies__text">${ para.repeat( 6 ) }</div><p class="mizzey-policies__end" data-mizzey-policy-end>End</p></div>`;

// The pages, as the theme prints them (account.php, account-order.php, orders and tracking).
const BODY = {
	check: `<div class="mizzey-auth"><label class="mizzey-check"><input type="checkbox" class="mizzey-check__box" id="box"><span class="mizzey-check__tick" aria-hidden="true">${ tick( 20 ) }</span><span>Keep me signed in</span></label>
${ primary( 'Sign in', ' id="sign-in"' ) }</div>`,
	popup: `<div class="mizzey-auth" data-mizzey-auth data-messages="${ messages }"><div class="mizzey-auth__terms"><label class="mizzey-check"><input type="checkbox" class="mizzey-check__box" name="mizzey_terms" id="terms" value="1"><span class="mizzey-check__tick" aria-hidden="true">${ tick( 20 ) }</span><span>I agree to the terms</span></label><a id="read" href="/terms" data-mizzey-policies>Read the terms and the privacy policy</a></div></div>
<dialog id="mizzey-policies" class="mizzey-overlay mizzey-overlay--dialog" aria-labelledby="mizzey-policies-title"><div class="mizzey-overlay__panel"><div class="mizzey-overlay__header"><h2 class="mizzey-overlay__title" id="mizzey-policies-title">Terms and privacy</h2><button type="button" class="mizzey-button mizzey-button--icon" aria-label="Close">x</button></div>
<div class="mizzey-overlay__body"><div class="mizzey-policies__tabs" role="tablist">${ ptab( 'terms', 'Terms and conditions', true ) }${ ptab( 'privacy', 'Privacy policy', false ) }</div><div class="mizzey-policies__progress" aria-hidden="true"><span class="mizzey-policies__progress-fill" data-mizzey-policy-progress></span></div><div class="mizzey-policies__panels">${ ppanel( 'terms', true ) }${ ppanel( 'privacy', false ) }</div></div>
<div class="mizzey-overlay__footer"><p class="mizzey-policies__status" id="mizzey-policies-status" aria-live="polite"><span><span data-mizzey-policy-status>Read to the end of both to agree</span> <span class="mizzey-policies__count" data-mizzey-policy-count>0 of 2 read</span></span></p><button type="button" id="next" class="mizzey-button mizzey-button--secondary" hidden data-mizzey-policy-next="privacy"><span class="mizzey-button__label">Privacy policy</span></button><button type="button" id="agree" class="mizzey-button mizzey-button--primary" hidden disabled data-mizzey-policy-agree aria-describedby="mizzey-policies-status"><span class="mizzey-button__label">I agree</span></button></div></div></dialog>`,
	code: ( wrong ) => `<form class="mizzey-code${ wrong ? ' mizzey-code--wrong' : '' }" method="post" action="${ ORIGIN }/answer/code" data-mizzey-code>
<div class="mizzey-code__boxes"><input class="mizzey-code__input" id="mizzey_code" name="mizzey_code" inputmode="numeric" autocomplete="one-time-code" maxlength="64" value="${ wrong ? '493871' : '' }"${ wrong ? ' aria-invalid="true"' : '' }>${ '<span class="mizzey-code__box" aria-hidden="true"></span>'.repeat( 6 ) }</div>
<button type="submit" id="confirm" class="mizzey-button mizzey-button--primary" name="mizzey_code_do" value="confirm" data-mizzey-code-busy="Checking"><span class="mizzey-button__label">Confirm</span></button></form>`,
	profile: `<div class="mizzey-confirmed mizzey-confirmed--profile" data-mizzey-confirmed><form class="mizzey-profile-step" method="post" action="${ ORIGIN }/answer/profile">
<input class="mizzey-field__control" type="text" id="mizzey_first_name" name="mizzey_first_name" value="Mona">
<button type="submit" id="save" class="mizzey-button mizzey-button--primary" name="mizzey_profile_choice" value="save"><span class="mizzey-button__label">Save and continue</span></button></form></div>`,
	order: `<div class="mizzey-account mizzey-account--order"><header class="mizzey-order__head"><h1>Order #1042</h1><button type="button" id="copy" class="mizzey-order__copy" data-mizzey-copy-order="#1042" aria-label="Copy order number">${ icon( 'copy', 'M9 9h10v10H9zM5 15V5h10' ) }${ icon( 'check', 'm6 12.5 4 4 8-9' ) }<span class="mizzey-order__copied" hidden>Copied</span></button></header>
<section class="mizzey-order__panel">${ primary( 'Track order', ' id="track"' ) }</section></div>`,
	orders: `<div class="mizzey-orders"><div class="mizzey-orders__page-links">${ primary( 'Next', ' id="page-next"' ) }</div></div>`,
	tracking: `<div class="mizzey-tracking">${ primary( 'Track order', ' id="track-it"' ) }</div>`,
	sealed: `<div class="mizzey-confirmed mizzey-confirmed--profile" data-mizzey-confirmed><div class="mizzey-confirmed__card" id="sealed"><span class="mizzey-confirmed__label">Mizzey member</span></div></div>`,
	carried: `<div class="mizzey-auth" style="color:rgb(20,24,40)"><div class="mizzey-auth__member" id="member"><span class="mizzey-auth__member-label">Mizzey member</span><span class="mizzey-auth__member-name">Mona</span></div></div>
<div class="mizzey-confirmed" style="color:rgb(20,24,40)"><div class="mizzey-confirmed__card" id="ticket"><span>Mona</span></div></div>`,
	signin: `<header><a class="mizzey-header__account" id="entry" href="/account/" style="display:inline-block;inline-size:40px;block-size:40px">Account</a></header>
<div class="mizzey-auth" data-mizzey-auth><div class="mizzey-auth__member" id="member"><span class="mizzey-auth__member-label">Mizzey member</span><span class="mizzey-auth__member-name">Your name</span></div>
<form method="post" action="${ ORIGIN }/signed-in/" data-mizzey-auth-form="sign-in"><input name="username" value="mona@example.com"><button type="submit" id="go" class="mizzey-button mizzey-button--primary"><span class="mizzey-button__label">Sign in</span></button></form></div>`,
};
const STYLES = { order: [ 'account-order' ], orders: [ 'account-orders' ], tracking: [ 'account-tracking' ] };

const page = ( kind, body ) => `<!doctype html><html lang="en" dir="ltr"><head><meta charset="utf-8">
${ [ 'tokens', 'base', 'components', 'account', 'policies', 'password-meter', ...( STYLES[ kind ] || [] ) ].map( ( file ) => `<link rel="stylesheet" href="/css/${ file }.css">` ).join( '' ) }
<style>.mizzey-policies__panel{overflow:auto;block-size:160px}</style></head>
<body><main class="woocommerce">${ body }</main><script type="importmap">{"imports":{"mizzey-theme/password-meter":"/js/password-meter.js","mizzey-theme/policies":"/js/policies.js"}}</script><script type="module" src="/js/account.js"></script></body></html>`;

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
	const open = async ( kind, options = {} ) => {
		const tab = await browser.newPage( { viewport: { width: 1280, height: 800 }, reducedMotion: options.reduced ? 'reduce' : 'no-preference' } );
		await tab.route( ORIGIN + '/**', ( route ) => {
			const url = new URL( route.request().url() );
			const asset = url.pathname.match( /^\/(css|js)\/([\w-]+\.(?:css|js))$/ );
			if ( asset ) {
				return route.fulfill( { status: 200, contentType: 'css' === asset[ 1 ] ? 'text/css' : 'text/javascript', body: fs.readFileSync( path.join( THEME, 'assets', asset[ 1 ], asset[ 2 ] ), 'utf8' ) } );
			}
			if ( '/signed-in/' === url.pathname ) {
				return route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { kind: 'navigate', address: ORIGIN + '/opened/', member: { name: 'Mona', since: 'Member since December 2026' } } ) } );
			}
			if ( '/opened/' === url.pathname ) {
				return route.fulfill( { status: 200, contentType: 'text/html', body: '<!doctype html><title>Opened</title>' } );
			}
			if ( url.pathname.startsWith( '/answer/' ) ) {
				return new Promise( ( done ) => setTimeout( () => done( route.abort() ), 3000 ) );
			}
			const body = 'function' === typeof BODY[ kind ] ? BODY[ kind ]( options.wrong ) : BODY[ kind ];
			return route.fulfill( { status: 200, contentType: 'text/html', body: page( kind, body ) } );
		} );
		await tab.goto( ORIGIN + '/my-account/' );
		await tab.waitForLoadState( 'networkidle' );
		return tab;
	};
	const style = ( tab, selector, ...names ) => tab.evaluate( ( [ css, keys ] ) => {
		const computed = getComputedStyle( document.querySelector( css ) );
		return Object.fromEntries( keys.map( ( key ) => [ key, computed[ key ] ] ) );
	}, [ selector, names ] );
	// The scale of an element held down, once the press transition has run.
	const held = async ( tab, selector ) => {
		const box = await tab.locator( selector ).boundingBox();
		await tab.mouse.move( box.x + box.width / 2, box.y + box.height / 2 );
		await tab.mouse.down();
		await tab.waitForTimeout( 250 );
		const now = await style( tab, selector, 'transform', 'backgroundColor', 'transitionDuration' );
		// Let go away from it, so the press sends nothing.
		await tab.mouse.move( 0, 0 );
		await tab.mouse.up();
		return now;
	};
	const scale = ( transform ) => ( 'none' === transform ? 1 : Number( transform.match( /matrix\(([^,]+)/ )[ 1 ] ) );
	const alpha = ( colour ) => {
		const found = colour.match( /\/\s*([\d.]+)\)/ ) || colour.match( /rgba\([^)]*,\s*([\d.]+)\)/ );
		return found ? Number( found[ 1 ] ) : 1;
	};
	const readBoth = async ( tab ) => {
		// The window has opened (its entrance has run) before the reading starts.
		await tab.waitForTimeout( 700 );
		await tab.evaluate( () => {
			const text = document.getElementById( 'panel-terms' );
			text.scrollTop = text.scrollHeight;
		} );
		await tab.waitForFunction( () => ! document.getElementById( 'next' ).hidden );
		const between = await tab.evaluate( () => ( { hidden: document.getElementById( 'agree' ).hidden, shown: 0 < document.getElementById( 'agree' ).getBoundingClientRect().width } ) );
		await tab.click( '#next' );
		// The privacy tab slides in; the reader scrolls it to the end once it is there.
		await tab.waitForFunction( () => {
			const text = document.getElementById( 'panel-privacy' );
			text.scrollTop = text.scrollHeight;
			return ! document.getElementById( 'agree' ).disabled;
		}, null, { polling: 100 } );
		return between;
	};
	// Pastes a code into the row and notes when each box got its digit and when the form was sent.
	const paste = ( tab, text ) => tab.evaluate( ( pasted ) => new Promise( ( resolve ) => {
		const boxes = [ ...document.querySelectorAll( '.mizzey-code__box' ) ];
		const start = performance.now();
		const at = boxes.map( () => -1 );
		let sent = -1;
		let sentBoxes = '';
		new MutationObserver( () => boxes.forEach( ( box, index ) => {
			if ( at[ index ] < 0 && '' !== box.textContent ) {
				at[ index ] = performance.now() - start;
			}
		} ) ).observe( document.querySelector( '.mizzey-code__boxes' ), { subtree: true, childList: true, characterData: true } );
		document.addEventListener( 'submit', () => {
			sent = performance.now() - start;
			sentBoxes = boxes.map( ( box ) => box.textContent ).join( '' );
		}, true );
		const data = new DataTransfer();
		data.setData( 'text', pasted );
		const input = document.getElementById( 'mizzey_code' );
		input.focus();
		input.dispatchEvent( new ClipboardEvent( 'paste', { clipboardData: data, bubbles: true, cancelable: true } ) );
		const synchronous = boxes.map( ( box ) => box.textContent ).join( '' );
		setTimeout( () => resolve( { at, sent, sentBoxes, synchronous, value: input.value } ), 600 );
	} ), text );

	try {
		// 5. The box's tick (C1-Sign-In, C1-Terms-Popup): checking the box draws the tick, from hidden to whole.
		await check( '5 checkbox: ticking the box draws the tick from a dash offset of 24 to 0', async () => {
			const tab = await open( 'check' );
			await tab.click( '#box' );
			const drawn = await tab.evaluate( () => {
				const line = document.querySelector( '.mizzey-check__tick path' );
				const [ draw ] = line.getAnimations();
				draw.pause();
				draw.currentTime = 0;
				const from = getComputedStyle( line ).strokeDashoffset;
				draw.finish();
				return { name: draw.animationName, from, to: getComputedStyle( line ).strokeDashoffset };
			} );
			assert.deepEqual( drawn, { name: 'mizzey-draw', from: '24px', to: '0px' } );
			await tab.close();
		} );
		await check( '5 checkbox, reduced motion: the tick shows whole at once', async () => {
			const tab = await open( 'check', { reduced: true } );
			await tab.click( '#box' );
			assert.deepEqual( await style( tab, '.mizzey-check__tick path', 'strokeDashoffset', 'animationName' ), { strokeDashoffset: '0px', animationName: 'none' } );
			await tab.close();
		} );

		// 6. I agree (C1-Account-Motion-Additions 5.6): not shown until both tabs are read, then fades in over 320 ms
		// from 200 ms, and lets one ring go; reduced motion fades it in with the tick and the sentence in 200 ms.
		await check( '6 I agree is not shown at 0 or 1 of 2 read, then fades in over 320 ms after 200 ms and rings once', async () => {
			const tab = await open( 'popup' );
			await tab.click( '#read' );
			assert.equal( await tab.evaluate( () => document.getElementById( 'agree' ).getBoundingClientRect().width ), 0, 'hidden at 0 of 2' );
			const between = await readBoth( tab );
			assert.deepEqual( between, { hidden: true, shown: false }, 'hidden at 1 of 2' );
			const ready = await tab.evaluate( () => {
				const agree = document.getElementById( 'agree' );
				const plays = agree.getAnimations().map( ( one ) => {
					const timing = one.effect.getComputedTiming();
					one.pause();
					one.currentTime = 0;
					const opacity = getComputedStyle( agree ).opacity;
					return { name: one.animationName, duration: timing.duration, delay: timing.delay, opacity };
				} );
				return { hidden: agree.hidden, plays };
			} );
			assert.equal( ready.hidden, false );
			const fade = ready.plays.find( ( one ) => 'mizzey-policies-appear' === one.name );
			assert.ok( fade, 'a fade plays: ' + JSON.stringify( ready.plays ) );
			assert.deepEqual( [ fade.duration, fade.delay, fade.opacity ], [ 320, 200, '0' ] );
			const ring = ready.plays.find( ( one ) => 'mizzey-policies-ring' === one.name );
			assert.ok( ring && 520 === ring.delay, 'the ring follows at 520 ms' );
			await tab.close();
		} );
		await check( '6 I agree, reduced motion: shown after both, a 200 ms fade only', async () => {
			const tab = await open( 'popup', { reduced: true } );
			await tab.click( '#read' );
			const between = await readBoth( tab );
			assert.deepEqual( between, { hidden: true, shown: false } );
			const plays = await tab.evaluate( () => document.getElementById( 'agree' ).getAnimations().map( ( one ) => [ one.animationName, one.effect.getComputedTiming().duration, one.effect.getComputedTiming().delay ] ) );
			assert.deepEqual( plays, [ [ 'mizzey-policies-appear', 200, 0 ] ] );
			await tab.close();
		} );

		// 7. A pasted code (C1-Motion-Moments 4.11 frame 2): the boxes fill from the first to the last, 40 ms apart, and
		// the code goes once the last box holds its digit; reduced motion fills them all at once.
		await check( '7 paste fills the six boxes 40 ms apart, first to last, and sends after the last', async () => {
			const tab = await open( 'code' );
			const result = await paste( tab, 'Your code is 493 871' );
			assert.equal( result.value, '493871' );
			assert.equal( result.synchronous, '4', 'only the first box at once' );
			for ( let index = 1; index < 6; index++ ) {
				const late = result.at[ index ] - index * 40;
				assert.ok( late >= -15 && late <= 40, `box ${ index + 1 } at about ${ index * 40 } ms: ${ JSON.stringify( result.at ) }` );
			}
			assert.equal( result.sentBoxes, '493871', 'sent with all six boxes drawn' );
			// The observer notes the last box a moment after the same task sends the form; the boxes at sending prove it.
			assert.ok( result.sent >= 185, 'sent once the last box is shown, at about 200 ms: ' + result.sent );
			await tab.close();
		} );
		await check( '7 paste, reduced motion: all six boxes at once', async () => {
			const tab = await open( 'code', { reduced: true } );
			const result = await paste( tab, '493871' );
			assert.equal( result.synchronous, '493871' );
			assert.equal( result.sentBoxes, '493871' );
			await tab.close();
		} );

		// 8. The saved ring (C1-Account-Motion-Additions 5.4): a 4 px ring of Indigo at 14%.
		await check( '8 the saved field ring is Indigo at 14%', async () => {
			const tab = await open( 'profile' );
			const ring = await tab.evaluate( () => {
				const input = document.getElementById( 'mizzey_first_name' );
				input.classList.add( 'is-saved' );
				const [ play ] = input.getAnimations();
				play.pause();
				play.currentTime = 200;
				return getComputedStyle( input ).boxShadow;
			} );
			assert.match( ring, /4px/ );
			assert.equal( alpha( ring ), 0.14, ring );
			await tab.close();
		} );

		// 9. Copy the order number (C1-Motion-Moments 4.10): pressed at .94 on a 12% Indigo wash, the green tick draws,
		// Copied fades in; reduced motion shows the tick whole and no press.
		await check( '9 copy: pressed at .94 on a 12% Indigo wash', async () => {
			const tab = await open( 'order' );
			const now = await held( tab, '#copy' );
			assert.equal( scale( now.transform ), 0.94 );
			assert.equal( alpha( now.backgroundColor ), 0.12, now.backgroundColor );
			await tab.close();
		} );
		await check( '9 copy: the tick draws and Copied fades in', async () => {
			const tab = await open( 'order' );
			const shown = await tab.evaluate( () => {
				const copy = document.getElementById( 'copy' );
				copy.classList.add( 'is-copied' );
				copy.querySelector( '.mizzey-order__copied' ).hidden = false;
				const line = copy.querySelector( '.mizzey-icon--check path' );
				const note = copy.querySelector( '.mizzey-order__copied' );
				const read = ( element ) => element.getAnimations().map( ( one ) => {
					one.pause();
					one.currentTime = 0;
					return { name: one.animationName, duration: one.effect.getComputedTiming().duration, offset: getComputedStyle( element ).strokeDashoffset, opacity: getComputedStyle( element ).opacity };
				} );
				return { line: read( line ), note: read( note ) };
			} );
			assert.deepEqual( shown.line.map( ( one ) => [ one.name, one.offset ] ), [ [ 'mizzey-draw', '24px' ] ] );
			assert.deepEqual( shown.note.map( ( one ) => [ one.name, one.opacity ] ), [ [ 'mizzey-confirmed-appear', '0' ] ] );
			await tab.close();
		} );
		await check( '9 copy, reduced motion: the tick shows whole, no press', async () => {
			const tab = await open( 'order', { reduced: true } );
			await tab.evaluate( () => document.getElementById( 'copy' ).classList.add( 'is-copied' ) );
			assert.deepEqual( await style( tab, '#copy .mizzey-icon--check path', 'strokeDashoffset', 'animationName' ), { strokeDashoffset: '0px', animationName: 'none' } );
			assert.equal( scale( ( await held( tab, '#copy' ) ).transform ), 1 );
			await tab.close();
		} );

		// 11. The wrong code shakes once in 300 ms, ease-in-out, 3 px each way (C1-Motion-Moments 4.11).
		await check( '11 wrong code: the boxes shake once over 300 ms, ease-in-out', async () => {
			const tab = await open( 'code', { wrong: true } );
			assert.deepEqual( await style( tab, '.mizzey-code__boxes', 'animationName', 'animationDuration', 'animationTimingFunction', 'animationIterationCount' ),
				{ animationName: 'mizzey-code-shake', animationDuration: '0.3s', animationTimingFunction: 'cubic-bezier(0.42, 0, 0.58, 1)', animationIterationCount: '1' } );
			await tab.close();
		} );
		await check( '11 wrong code, reduced motion: no shake', async () => {
			const tab = await open( 'code', { wrong: true, reduced: true } );
			const shake = await style( tab, '.mizzey-code__boxes', 'animationName', 'animationDuration' );
			assert.ok( 'none' === shake.animationName || '0s' === shake.animationDuration, JSON.stringify( shake ) );
			await tab.close();
		} );

		// 11. The boards' .pr press: scale .96 in 80 ms, released over 450 ms on the account release curve.
		const pressed = [ [ 'check', '#sign-in' ], [ 'code', '#confirm' ], [ 'profile', '#save' ], [ 'order', '#track' ], [ 'orders', '#page-next' ], [ 'tracking', '#track-it' ] ];
		for ( const [ kind, selector ] of pressed ) {
			await check( `11 press .96 and the 450 ms release: ${ kind } ${ selector }`, async () => {
				const tab = await open( kind );
				const now = await held( tab, selector );
				assert.equal( scale( now.transform ), 0.96, kind );
				const resting = await style( tab, selector, 'transitionProperty', 'transitionDuration', 'transitionTimingFunction' );
				const properties = resting.transitionProperty.split( ', ' );
				const index = properties.indexOf( 'transform' );
				assert.ok( index >= 0, JSON.stringify( resting ) );
				assert.equal( resting.transitionDuration.split( ', ' )[ index ], '0.45s' );
				assert.match( resting.transitionTimingFunction, /linear\(0 0%, 0\.033/ );
				await tab.close();
			} );
			await check( `11 press, reduced motion: no scale on ${ kind } ${ selector }`, async () => {
				const tab = await open( kind, { reduced: true } );
				assert.equal( scale( ( await held( tab, selector ) ).transform ), 1 );
				await tab.close();
			} );
		}
		await check( '5.3 on desktop: the card stays at full size, turned -4 degrees, and only straightens from 800 to 1,400 ms', async () => {
			const tab = await open( 'sealed' );
			const at = () => tab.evaluate( () => {
				const card = document.getElementById( 'sealed' );
				const style = getComputedStyle( card );
				return { rotate: style.rotate, width: card.offsetWidth };
			} );
			const early = await at();
			await tab.waitForTimeout( 1600 );
			const late = await at();
			assert.equal( early.rotate, '-4deg', 'turned at the start ' + JSON.stringify( early ) );
			assert.ok( [ 'none', '0deg' ].includes( late.rotate ), 'straight after 1,400 ms ' + JSON.stringify( late ) );
			assert.ok( Math.abs( early.width - late.width ) < 1, 'no glide: the same size ' + JSON.stringify( [ early, late ] ) );
			await tab.close();
		} );

		await check( '4.4c and 5.3 f7: a carried card keeps its own padding, colour and frame in the top layer', async () => {
			const tab = await open( 'carried' );
			const keys = [ 'paddingTop', 'paddingLeft', 'color', 'backgroundImage', 'borderTopWidth' ];
			for ( const id of [ 'member', 'ticket' ] ) {
				const resting = await style( tab, '#' + id, ...keys );
				await tab.evaluate( ( card ) => {
					const node = document.getElementById( card );
					node.popover = 'manual';
					node.showPopover();
				}, id );
				assert.deepEqual( await style( tab, '#' + id, ...keys ), resting, id );
			}
			await tab.close();
		} );
		// The owner's ruling of 19 December 2026: the name and Member since fill over 0 to 400 ms, the card holds still
		// until 1,200 ms so the name reads, flies 1,200 to 1,800 ms into the account entry, and the page opens at about 1,800.
		await check( '4.4c signed in: fill 0 to 400 ms, hold still to 1,200, fly 1,200 to 1,800, go into the entry by 1,960, then open', async () => {
			const tab = await open( 'signin' );
			const resting = await tab.evaluate( () => document.getElementById( 'member' ).getBoundingClientRect().toJSON() );
			const opened = tab.waitForURL( ORIGIN + '/opened/', { timeout: 6000 } ).then( () => Date.now() );
			const frames = tab.evaluate( () => new Promise( ( resolve ) => {
				const card = document.getElementById( 'member' );
				const seen = [];
				let start = null;
				new MutationObserver( () => {
					if ( null === start && card.querySelector( '.mizzey-auth__member-since' ) ) {
						start = performance.now();
						// The card as the page is left: what the shopper sees while the next page loads.
						addEventListener( 'beforeunload', () => sessionStorage.setItem( 'leftAt', String( getComputedStyle( card ).opacity ) ) );
						[ 500, 1100, 1500 ].forEach( ( at ) => setTimeout( () => {
							const box = card.getBoundingClientRect();
							seen.push( { at, x: box.x, y: box.y, width: box.width, name: card.querySelector( '.mizzey-auth__member-name' ).textContent } );
							if ( 3 === seen.length ) {
								resolve( seen );
							}
						}, at ) );
					}
				} ).observe( card, { childList: true, subtree: true } );
			} ) );
			const pressed = Date.now();
			await tab.click( '#go' );
			const seen = await frames;
			const [ filled, holding, flying ] = seen;
			assert.equal( filled.name, 'Mona' );
			const near = ( a, b ) => Math.abs( a - b ) < 1.5;
			assert.ok( near( filled.x, resting.x ) && near( filled.y, resting.y ), 'still in place at 500 ms ' + JSON.stringify( [ resting, filled ] ) );
			assert.ok( near( holding.x, resting.x ) && near( holding.y, resting.y ) && near( holding.width, resting.width ), 'still holding at 1,100 ms ' + JSON.stringify( holding ) );
			assert.ok( ! near( flying.width, resting.width ), 'flying at 1,500 ms ' + JSON.stringify( flying ) );
			const after = ( await opened ) - pressed;
			// Nothing hangs over the header while the next page loads: landed, the card has gone into the entry.
			const left = Number( await tab.evaluate( () => sessionStorage.getItem( 'leftAt' ) ) );
			assert.ok( left < 0.05, 'the card has gone into the entry before the page is left (opacity ' + left + ')' );
			assert.ok( after >= 1750 && after < 2600, 'the page opens at about 1,800 ms (' + after + ')' );
			await tab.close();
		} );
		await check( '4.4c signed in, reduced motion: the page opens at once', async () => {
			const tab = await open( 'signin', { reduced: true } );
			const opened = tab.waitForURL( ORIGIN + '/opened/', { timeout: 6000 } ).then( () => Date.now() );
			const pressed = Date.now();
			await tab.click( '#go' );
			assert.ok( ( await opened ) - pressed < 700, 'opens at once' );
			await tab.close();
		} );
		await check( '11 press .96: I agree, once shown', async () => {
			const tab = await open( 'popup' );
			await tab.click( '#read' );
			await readBoth( tab );
			await tab.waitForTimeout( 1000 );
			assert.equal( scale( ( await held( tab, '#agree' ) ).transform ), 0.96 );
			await tab.close();
		} );
	} finally {
		await browser.close();
	}
	if ( failures.length ) {
		console.log( `${ failures.length } failed` );
		process.exitCode = 1;
	} else {
		console.log( 'all passed' );
	}
} )();
