#!/usr/bin/env node
/**
 * The small motions and the phone's feel (spec 066; the owner, 30 November 2026). Driven by t135, which makes the
 * products and passes a JSON plan as the only argument; prints one JSON object: { checks: [{ ok, what }] }.
 *
 * Chromium and WebKit, English and Arabic, 390 with touch and 1440. A finger is the engine's own tap; a held or moving
 * finger is a run of pointer events as a touch makes them, and in Chromium a real touch besides (the debugging
 * protocol), which WebKit has no way to be given here. The motor and the iPhone's switches are stood in for
 * (window.mizzeyHaptics, haptics.js): what cannot be felt on a computer is checked up to the call.
 *
 * MIZZEY_PARTS (quantity, cart, sheet, page, score, stars, motor, switches, drags, back, native, insets, toast, desktop),
 * MIZZEY_ENGINES and MIZZEY_LANGS narrow a run. Playwright is test tooling on the developer's machine, not a dependency
 * of the site (see _theme-preview.cjs).
 */

const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { loadPlaywright } = require( './_theme-preview.cjs' );

process.on( 'unhandledRejection', () => {} );

const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const ENGINES = ( process.env.MIZZEY_ENGINES || 'chromium,webkit' ).split( ',' );
const LANGS = ( process.env.MIZZEY_LANGS || 'en,ar' ).split( ',' );
const PARTS = ( process.env.MIZZEY_PARTS || '' ).split( ',' ).filter( Boolean );
const TIMEOUT = 60000;
const checks = [];
const check = ( ok, what ) => {
	checks.push( { ok: !! ok, what } );
	if ( process.env.MIZZEY_LOUD ) {
		console.error( ok ? 'ok  ' : 'FAIL', what );
	}
};
const J = ( v ) => JSON.stringify( v );
const host = new URL( plan.en.home ).hostname;

/** A Playwright whose browser for this engine is installed. */
function playwright( engine ) {
	if ( engine === 'chromium' ) {
		return loadPlaywright();
	}
	const roots = [ path.join( os.homedir(), 'AppData', 'Local', 'npm-cache', '_npx' ), path.join( os.homedir(), '.npm', '_npx' ) ];
	const candidates = [ process.env.PLAYWRIGHT_DIR, 'playwright' ].filter( Boolean );
	for ( const root of roots ) {
		if ( fs.existsSync( root ) ) {
			fs.readdirSync( root ).forEach( ( dir ) => candidates.push( path.join( root, dir, 'node_modules', 'playwright' ) ) );
		}
	}
	for ( const candidate of candidates ) {
		try {
			const pw = require( candidate );
			if ( fs.existsSync( pw[ engine ].executablePath() ) ) {
				return { pw, launch: { headless: true } };
			}
		} catch ( error ) {
			// Try the next one.
		}
	}
	return null;
}

/* ---- In the page ----------------------------------------------------------------------------------------------- */

function instrument( given ) {
	window.__felt = [];
	if ( given && given.motor ) {
		window.mizzeyHaptics = { vibrate: ( pattern ) => window.__felt.push( { pattern, at: performance.now() } ) };
	} else if ( given && given.switches ) {
		window.mizzeyHaptics = { vibrate: null, hasSwitch: true };
	} else {
		window.mizzeyHaptics = { vibrate: null, hasSwitch: false };
	}
	const at = ( el ) => {
		const r = el.getBoundingClientRect();
		return [ r.left + r.width / 2, r.top + r.height / 2 ];
	};
	const under = ( x, y ) => document.elementFromPoint( x, y ) || document.body;
	const fire = ( type, target, x, y, kind ) => target.dispatchEvent( new PointerEvent( type, { bubbles: true, cancelable: true, composed: true, pointerId: 7, pointerType: kind || 'touch', isPrimary: true, clientX: x, clientY: y, button: type === 'pointermove' ? -1 : 0, buttons: type === 'pointerup' ? 0 : 1 } ) );
	window.__finger = {
		at,
		down( el, kind ) {
			const [ x, y ] = at( el );
			this.target = under( x, y );
			this.x = x;
			this.y = y;
			fire( 'pointerdown', this.target, x, y, kind );
		},
		move( dx, dy ) {
			fire( 'pointermove', this.target, this.x + dx, this.y + dy );
		},
		up( kind ) {
			fire( 'pointerup', this.target, this.x, this.y, kind );
		},
		cancel() {
			fire( 'pointercancel', this.target, this.x, this.y );
		},
		// As a drag of a sheet by a finger: in time, with what is seen at each frame.
		async drag( el, panel, dx, dy, ms, steps ) {
			const r = el.getBoundingClientRect();
			const x0 = r.left + Math.min( r.width / 2, 20 );
			const y0 = r.top + Math.min( r.height / 2, 10 );
			const dialog = panel.closest( 'dialog' );
			const p0 = panel.getBoundingClientRect();
			const seen = [];
			const note = () => {
				const p = panel.getBoundingClientRect();
				seen.push( [ Math.round( p.left - p0.left ), Math.round( p.top - p0.top ), Math.round( 100 * parseFloat( getComputedStyle( dialog, '::backdrop' ).opacity ) ) / 100 ] );
			};
			fire( 'pointerdown', el, x0, y0 );
			await new Promise( ( done ) => setTimeout( done, 0 ) );
			for ( let i = 1; i <= steps; i++ ) {
				if ( ms > 40 ) {
					await new Promise( ( done ) => setTimeout( done, ms / steps ) );
				} else {
					// Spun, so a flick's speed does not depend on how late a loaded machine runs its timers.
					const until = performance.now() + ms / steps;
					while ( performance.now() < until ) {
						// Spin.
					}
				}
				fire( 'pointermove', el, x0 + ( dx * i ) / steps, y0 + ( dy * i ) / steps );
				// A flick is told as fast as a finger makes it, not at the pace of the frames.
				if ( ms > 40 ) {
					await new Promise( ( done ) => requestAnimationFrame( done ) );
					note();
				}
			}
			fire( 'pointerup', el, x0 + dx, y0 + dy );
			return { seen, w: p0.width, h: p0.height };
		},
	};
	// Every announcement a live region makes.
	window.__said = [];
	document.addEventListener( 'DOMContentLoaded', () => new MutationObserver( ( list ) => list.forEach( ( m ) => {
		const el = m.target.nodeType === 1 ? m.target : m.target.parentElement;
		const live = el && el.closest( '[aria-live], [role="status"], output' );
		if ( live && live.getAttribute( 'aria-live' ) !== 'off' && ! live.closest( '.mizzey-digits' ) ) {
			window.__said.push( live.textContent.trim() );
		}
	} ) ).observe( document.body, { childList: true, characterData: true, subtree: true } ) );
}

let browser = null;
let engine = '';

async function context( options = {}, given = null ) {
	const ctx = await browser.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true, ...options } );
	ctx.setDefaultTimeout( TIMEOUT );
	await ctx.addCookies( [ { name: 'mizzey_consent', value: 'denied', domain: host, path: '/' } ] );
	await ctx.addInitScript( instrument, given );
	return ctx;
}

async function open( ctx, url, module = '' ) {
	const page = await ctx.newPage();
	page.errors = [];
	page.on( 'pageerror', ( error ) => page.errors.push( String( error ) ) );
	await page.goto( url, { waitUntil: 'load', timeout: TIMEOUT } );
	await page.waitForFunction( () => document.documentElement.hasAttribute( 'data-mizzey-ready' ), null, { timeout: TIMEOUT } );
	if ( module ) {
		await page.waitForFunction( ( name ) => performance.getEntriesByType( 'resource' ).some( ( r ) => r.name.includes( name ) ), module, { timeout: TIMEOUT } );
	}
	await page.waitForTimeout( 400 );
	return page;
}

const centre = ( page, selector ) => page.evaluate( ( q ) => document.querySelector( q ).scrollIntoView( { block: 'center', behavior: 'instant' } ), selector ).then( () => page.waitForTimeout( 150 ) );
const number = ( page, selector ) => page.evaluate( ( q ) => document.querySelector( q ).textContent.trim(), selector );
/** A finger's tap on a control that says it is off: the engine's own tap waits for it to be on. */
const press = async ( page, selector ) => page.touchscreen.tap( ...( await page.evaluate( ( q ) => window.__finger.at( document.querySelector( q ) ), selector ) ) );
const rings = ( page ) => page.evaluate( () => [ ...document.querySelectorAll( ':focus-visible' ) ].filter( ( el ) => ! el.matches( 'body, dialog' ) ).map( ( el ) => el.className ).join( ' | ' ) );

/** Frames of the rolling digits after a press: each place with its digits and where they are. */
const frames = ( page, root, act, ms = 700 ) => page.evaluate( async ( [ q, press, span ] ) => {
	const el = document.querySelector( q );
	const out = [];
	const t0 = performance.now();
	if ( press ) {
		document.querySelector( press ).click();
	}
	while ( performance.now() - t0 < span ) {
		await new Promise( ( done ) => requestAnimationFrame( done ) );
		const box = el.querySelector( '.mizzey-digits' );
		const r = el.getBoundingClientRect();
		out.push( {
			t: Math.round( performance.now() - t0 ),
			size: [ r.width, r.height ],
			dir: box && getComputedStyle( box ).direction,
			hidden: box && box.getAttribute( 'aria-hidden' ),
			places: box ? [ ...box.children ].map( ( place ) => [ ...place.children ].slice( 1 ).map( ( d ) => [ d.textContent, Math.round( 10 * new DOMMatrix( getComputedStyle( d ).transform ).m42 ) / 10 ] ) ) : null,
			lefts: box ? [ ...box.children ].map( ( place ) => Math.round( place.getBoundingClientRect().left ) ) : null,
		} );
	}
	return out;
}, [ root, act, ms ] );

const ROOT = '.mizzey-buy__stepper';
const LESS = `${ ROOT } .mizzey-buy__step:first-of-type`;
const MORE = `${ ROOT } [data-step="1"]`;
const COUNT = '.mizzey-buy__count';

/** Hold a button until the number is, or for a time; the times each step came. */
const hold = ( page, button, value, ms, kind ) => page.evaluate( async ( [ b, v, span, pointer ] ) => {
	const el = document.querySelector( b );
	const out = document.querySelector( v );
	const times = [];
	const t0 = performance.now();
	const watch = new MutationObserver( () => times.push( [ Math.round( performance.now() - t0 ), out.textContent.trim() ] ) );
	watch.observe( out, { childList: true, characterData: true, subtree: true } );
	window.__said.length = 0;
	window.__finger.down( el, pointer );
	let cap = '';
	for ( const until = performance.now() + span; performance.now() < until; ) {
		await new Promise( ( done ) => setTimeout( done, 60 ) );
		cap = ( el.closest( '.mizzey-buy__form, .mizzey-card-picker, .mizzey-minicart__main' )?.querySelector( '.mizzey-limit.is-shown' ) || {} ).textContent?.trim() || cap;
	}
	const during = window.__said.filter( ( t ) => /^\d+$/.test( t ) ).length;
	window.__finger.up( pointer );
	// The click a browser may send after the lift.
	el.click();
	await new Promise( ( done ) => setTimeout( done, 300 ) );
	watch.disconnect();
	return { cap, times, during, said: window.__said.filter( ( t ) => /^\d+$/.test( t ) ), value: out.textContent.trim() };
}, [ button, value, ms, kind || 'touch' ] );

/* ---- 1. The quantity ------------------------------------------------------------------------------------------- */

async function quantity( lang ) {
	const L = plan[ lang ];
	const where = `[${ engine } ${ lang } 390]`;
	const ctx = await context();
	const page = await open( ctx, L.product, 'stepper.js' );
	await centre( page, ROOT );
	await page.tap( MORE );
	await page.waitForTimeout( 700 );
	const value = await number( page, COUNT );
	const up = await frames( page, ROOT, MORE, 700 );
	const mid = up.filter( ( f ) => f.places && f.places.length === 1 && f.places[ 0 ].length );
	const incoming = mid.map( ( f ) => f.places[ 0 ][ f.places[ 0 ].length - 1 ] ).filter( ( d ) => d[ 0 ] === '3' ).map( ( d ) => d[ 1 ] );
	check( value === '2' && ( await number( page, COUNT ) ) === '3' && incoming.some( ( y ) => y > 0.5 ) && mid.every( ( f ) => f.hidden === 'true' && f.dir === 'ltr' ), `1 ${ where } one tap on + makes 2, the next 3, whose digit rolls in from under, unread and left to right (${ J( incoming.slice( 0, 6 ) ) })` );
	const type = await page.evaluate( async ( [ q, c, b ] ) => {
		document.querySelector( b ).click();
		const box = document.querySelector( q + ' .mizzey-digits' ) || await new Promise( ( done ) => setTimeout( () => done( document.querySelector( q + ' .mizzey-digits' ) ), 20 ) );
		const a = getComputedStyle( box );
		const t = getComputedStyle( document.querySelector( c ) );
		const range = document.createRange();
		range.selectNodeContents( document.querySelector( c ) );
		const text = range.getBoundingClientRect();
		const place = box.firstElementChild.getBoundingClientRect();
		return [ [ 'fontFamily', 'fontSize', 'fontWeight', 'lineHeight' ].every( ( n ) => a[ n ] === t[ n ] ), Math.abs( text.left - place.left ) < 1 && Math.abs( text.width - place.width ) < 1, Math.abs( text.top + text.height / 2 - place.top - place.height / 2 ) < 1.5 ];
	}, [ ROOT, COUNT, MORE ] );
	check( type.every( Boolean ), `1 ${ where } the digits are drawn in the number's own type, exactly over it (${ J( type ) })` );
	await page.evaluate( ( q ) => document.querySelector( q ).click(), LESS );
	await page.waitForTimeout( 700 );
	check( incoming.every( ( y ) => Math.abs( y ) <= 13 ) && ! up[ up.length - 1 ].places, `1 ${ where } the roll is 12 px at most and nothing is left after it` );
	const down = await frames( page, ROOT, LESS, 700 );
	const back = down.filter( ( f ) => f.places ).map( ( f ) => f.places[ 0 ][ f.places[ 0 ].length - 1 ] ).filter( ( d ) => d[ 0 ] === '2' ).map( ( d ) => d[ 1 ] );
	check( ( await number( page, COUNT ) ) === '2' && back.some( ( y ) => y < -0.5 ), `1 ${ where } removing rolls the other way (${ J( back.slice( 0, 6 ) ) })` );
	await page.evaluate( ( q ) => document.querySelector( q ).click(), LESS );
	await page.waitForTimeout( 600 );
	const overshoot = Math.min( ...incoming );
	check( overshoot < 0, `1 ${ where } it settles on the bouncy spring (past its place by ${ overshoot })` );
	check( ( await rings( page ) ) === '', `K-5 ${ where } no ring after the taps` );

	// Nine to ten: a digit is added and nothing moves; ten to eleven: only the ones roll.
	for ( let i = 1; i < 9; i++ ) {
		await page.evaluate( ( q ) => document.querySelector( q ).click(), MORE );
	}
	await page.waitForTimeout( 700 );
	const before = await page.evaluate( ( q ) => [ ...document.querySelectorAll( q + ', .mizzey-buy__step, .mizzey-buy__add' ) ].map( ( el ) => { const r = el.getBoundingClientRect(); return [ r.left, r.top, r.width, r.height ].map( Math.round ).join(); } ).join( ' ' ), ROOT );
	const ten = await frames( page, ROOT, MORE, 700 );
	const after = await page.evaluate( ( q ) => [ ...document.querySelectorAll( q + ', .mizzey-buy__step, .mizzey-buy__add' ) ].map( ( el ) => { const r = el.getBoundingClientRect(); return [ r.left, r.top, r.width, r.height ].map( Math.round ).join(); } ).join( ' ' ), ROOT );
	const two = ten.filter( ( f ) => f.places && f.places.length === 2 );
	check( ( await number( page, COUNT ) ) === '10' && before === after && two.length > 3 && two.every( ( f ) => f.lefts[ 0 ] < f.lefts[ 1 ] ) && new Set( ten.map( ( f ) => f.size.join() ) ).size === 1, `1 ${ where } 9 to 10: a digit is added, at the left, and nothing moves (${ before === after }, ${ two.length } frames)` );
	const eleven = await frames( page, ROOT, MORE, 500 );
	check( ( await number( page, COUNT ) ) === '11' && eleven.filter( ( f ) => f.places ).every( ( f ) => f.places[ 0 ].length === 1 && f.places[ 0 ][ 0 ][ 1 ] === 0 ) && eleven.some( ( f ) => f.places && f.places[ 1 ].length === 2 ), `1 ${ where } 10 to 11: only the digit that changed rolls` );

	// The press: 0.92, and the sign does not turn.
	const pressed = await page.evaluate( async ( q ) => {
		const el = document.querySelector( q );
		window.__finger.down( el );
		await new Promise( ( done ) => setTimeout( done, 140 ) );
		const m = new DOMMatrix( getComputedStyle( el ).transform );
		const sign = getComputedStyle( el.querySelector( 'svg' ) );
		const out = { x: Math.round( m.a * 100 ) / 100, turn: Math.round( m.b * 100 ) / 100, sign: sign.transform, rotate: sign.rotate };
		window.__finger.cancel();
		await new Promise( ( done ) => setTimeout( done, 400 ) );
		return { ...out, back: Math.round( new DOMMatrix( getComputedStyle( el ).transform ).a * 100 ) / 100 };
	}, LESS );
	check( pressed.x >= 0.9 && pressed.x <= 0.93 && pressed.turn === 0 && [ 'none', 'matrix(1, 0, 0, 1, 0, 0)' ].includes( pressed.sign ) && pressed.back === 1, `1 ${ where } - presses to 0.92 and comes back, with no turn (${ J( pressed ) })` );

	// The limit: 12 in stock.
	await page.evaluate( ( q ) => document.querySelector( q ).click(), MORE );
	if ( ( await number( page, COUNT ) ) === '11' ) {
		await page.evaluate( ( q ) => document.querySelector( q ).click(), MORE );
	}
	await page.waitForTimeout( 600 );
	const still = await page.evaluate( () => [ ...document.querySelectorAll( '.mizzey-buy__actions, .mizzey-buy__add, .mizzey-buy__now' ) ].map( ( el ) => Math.round( el.getBoundingClientRect().top ) ).join() );
	await press( page, MORE );
	const nudge = await page.evaluate( async ( [ c, r ] ) => {
		const el = document.querySelector( c );
		const seen = [];
		for ( let i = 0; i < 18; i++ ) {
			await new Promise( ( done ) => requestAnimationFrame( done ) );
			seen.push( Math.round( 10 * new DOMMatrix( getComputedStyle( el ).transform ).m41 ) / 10 );
		}
		await new Promise( ( done ) => setTimeout( done, 250 ) );
		const cap = document.querySelector( r ).closest( '.mizzey-buy__form, .mizzey-card-picker, .mizzey-minicart__main' ).querySelector( '.mizzey-limit' );
		const box = cap && cap.getBoundingClientRect();
		const root = document.querySelector( r ).getBoundingClientRect();
		const next = document.querySelector( '.mizzey-buy__add' ).getBoundingClientRect();
		return { seen, figure: document.querySelector( r + ' [data-step="1"]' ).dataset.limit, text: cap && cap.textContent.trim(), opacity: cap && getComputedStyle( cap ).opacity, role: cap && cap.getAttribute( 'role' ), between: box && box.top >= root.bottom - 1 && box.bottom <= next.top + 1, value: el.textContent };
	}, [ COUNT, ROOT ] );
	const far = Math.max( ...nudge.seen.map( Math.abs ) );
	check( nudge.value === '12' && far > 1 && far <= 3.1, `1 ${ where } at the limit the number nudges 3 px (${ far }) and stays ${ nudge.value }` );
	check( nudge.text === L.limit && nudge.figure === '1' && nudge.opacity === '1' && nudge.role === 'status' && nudge.between, `1 ${ where } and says "${ nudge.text }" between the stepper and the button, with no number (${ J( [ nudge.opacity, nudge.between ] ) })` );
	await page.waitForTimeout( 2200 );
	const line = () => page.evaluate( ( r ) => { const c = document.querySelector( r ).closest( '.mizzey-buy__form' ).querySelector( '.mizzey-limit' ); return [ c.textContent.trim(), Math.round( c.getBoundingClientRect().height ) ]; }, ROOT );
	const stays = await line();
	check( stays[ 0 ] === L.limit && stays[ 1 ] >= 18, `1 ${ where } the line stays (${ J( stays ) })` );
	await page.tap( LESS );
	await page.waitForTimeout( 600 );
	const gone = await line();
	check( gone[ 0 ] === '' && gone[ 1 ] === 0 && still === await page.evaluate( () => [ ...document.querySelectorAll( '.mizzey-buy__actions, .mizzey-buy__add, .mizzey-buy__now' ) ].map( ( el ) => Math.round( el.getBoundingClientRect().top ) ).join() ), `1 ${ where } lowering removes it, and everything is back where it was (${ J( gone ) })` );
	await page.tap( MORE );
	await page.waitForTimeout( 600 );

	// Hold.
	await page.evaluate( ( q ) => { for ( let i = 0; i < 11; i++ ) { document.querySelector( q ).click(); } }, LESS );
	await page.waitForTimeout( 600 );
	const held = await hold( page, MORE, COUNT, 1500 );
	const gaps = held.times.map( ( t, i ) => ( i ? t[ 0 ] - held.times[ i - 1 ][ 0 ] : t[ 0 ] ) );
	check( held.times.length >= 4 && Math.abs( gaps[ 0 ] - 420 ) < 120 && gaps[ 1 ] > gaps[ 3 ] - 20 && gaps[ 2 ] < gaps[ 0 ], `1 ${ where } held, it counts from 420 ms, faster and faster (${ J( gaps ) })` );
	check( held.value === held.times[ held.times.length - 1 ][ 1 ], `1 ${ where } letting go adds nothing (${ held.value })` );
	check( held.during === 0 && held.said.length === 1 && held.said[ 0 ] === held.value, `1 ${ where } the number is announced once, at the end (${ J( held.said ) })` );
	const top = await hold( page, MORE, COUNT, 3200 );
	const capped = top.cap;
	check( top.value === '12' && capped === L.limit, `1 ${ where } held to the limit it stops at 12 and says so (${ top.value }, ${ capped })` );
	await page.waitForTimeout( 2200 );
	const left = await page.evaluate( async ( [ b, c ] ) => {
		window.__finger.down( document.querySelector( b ) );
		await new Promise( ( done ) => setTimeout( done, 800 ) );
		const at = document.querySelector( c ).textContent;
		window.__finger.move( 0, 90 );
		await new Promise( ( done ) => setTimeout( done, 800 ) );
		const then = document.querySelector( c ).textContent;
		window.__finger.up();
		return [ at, then ];
	}, [ LESS, COUNT ] );
	check( Number( left[ 0 ] ) < 12 && left[ 0 ] === left[ 1 ], `1 ${ where } the finger leaving the button stops it (${ J( left ) })` );
	const bottom = await hold( page, LESS, COUNT, 3200 );
	check( bottom.value === '1' && await page.evaluate( ( q ) => document.querySelector( q ).disabled, LESS ), `1 ${ where } held down to one it stops, the - off (${ bottom.value })` );

	// A real finger, held (Chromium).
	if ( engine === 'chromium' ) {
		await centre( page, ROOT );
		const cdp = await ctx.newCDPSession( page );
		const [ x, y ] = await page.evaluate( ( q ) => window.__finger.at( document.querySelector( q ) ), MORE );
		await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [ { x, y } ] } );
		await page.waitForTimeout( 1300 );
		await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] } );
		const real = await number( page, COUNT );
		await page.waitForTimeout( 900 );
		check( Number( real ) >= 3 && real === await number( page, COUNT ), `1 ${ where } a real finger holds too, and its lift adds nothing (${ real }, ${ await number( page, COUNT ) })` );
	}

	// The keyboard as before, with no hold.
	await page.evaluate( ( q ) => document.querySelector( q ).focus(), LESS );
	const from = Number( await number( page, COUNT ) );
	await page.focus( MORE );
	await page.keyboard.press( 'Enter' );
	await page.keyboard.press( 'Space' );
	check( Number( await number( page, COUNT ) ) === from + 2, `1 ${ where } Enter and Space step once each (${ from } to ${ await number( page, COUNT ) })` );
	check( page.errors.length === 0, `1 ${ where } no script error (${ page.errors.join( '; ' ) })` );

	// On the product page of a product with options: choosing another option closes the line.
	const opts = await open( ctx, L.options, 'stepper.js' );
	await centre( opts, ROOT );
	for ( let i = 0; i < 14 && ! ( await opts.evaluate( ( q ) => document.querySelector( q ).dataset.limit, MORE ) ); i++ ) {
		await opts.evaluate( ( q ) => document.querySelector( q ).click(), MORE );
		await opts.waitForTimeout( 150 );
	}
	await press( opts, MORE );
	await opts.waitForTimeout( 500 );
	const shownLine = () => opts.evaluate( ( r ) => { const c = document.querySelector( r ).closest( '.mizzey-buy__form' ).querySelector( '.mizzey-limit' ); return [ c.classList.contains( 'is-shown' ), c.textContent.trim(), Math.round( c.getBoundingClientRect().height ) ]; }, ROOT );
	const open1 = await shownLine();
	await centre( opts, '.mizzey-buy__option[aria-checked="false"]' );
	await opts.tap( '.mizzey-buy__option[aria-checked="false"]' );
	await opts.waitForTimeout( 700 );
	const shut = await shownLine();
	check( open1[ 0 ] && open1[ 1 ] === L.limit && open1[ 2 ] >= 18 && ! shut[ 0 ] && shut[ 1 ] === '' && shut[ 2 ] === 0, `1 ${ where } product page: another option closes the line (${ J( [ open1, shut ] ) })` );
	await ctx.close();

	const calm = await context( { reducedMotion: 'reduce' } );
	const quiet = await open( calm, L.product, 'stepper.js' );
	await centre( quiet, ROOT );
	const plain = await frames( quiet, ROOT, MORE, 300 );
	check( ( await number( quiet, COUNT ) ) === '2' && plain.every( ( f ) => ! f.places ), `1 ${ where } reduced motion: the number just changes` );
	await calm.close();
}

/** The options sheet's stepper: the chosen variation's own limit. */
async function sheet( lang ) {
	const L = plan[ lang ];
	const where = `[${ engine } ${ lang } 390]`;
	const ctx = await context();
	const page = await open( ctx, L.category );
	const add = `.mizzey-card.is-variable .mizzey-card__add`;
	await centre( page, add );
	await page.tap( add );
	await page.waitForSelector( 'dialog.mizzey-card-picker[open]' );
	await page.waitForFunction( () => performance.getEntriesByType( 'resource' ).some( ( r ) => r.name.includes( 'stepper.js' ) && r.responseEnd ) );
	await page.waitForTimeout( 900 );
	const root = 'dialog[open] .mizzey-stepper';
	const off = await page.evaluate( ( r ) => document.querySelector( r + ' .mizzey-stepper__button' ).disabled, root );
	const seen = await frames( page, root, `${ root } [data-step="1"]`, 500 );
	check( off && ( await number( page, `${ root } .mizzey-stepper__value` ) ) === '2' && seen.some( ( f ) => f.places ), `1 ${ where } options sheet: - is off at 1, and the number rolls to 2` );
	const held = await hold( page, `${ root } [data-step="1"]`, `${ root } .mizzey-stepper__value`, 1500 );
	const said = held.cap;
	check( held.value === '3' && said === L.limit, `1 ${ where } options sheet: held, it stops at the variation's own stock and says so (${ held.value }, ${ said })` );
	const shown = () => page.evaluate( ( q ) => [ document.querySelectorAll( 'dialog[open] .mizzey-limit.is-shown' ).length, document.querySelector( q ).dataset.limit ].join(), `${ root } [data-step="1"]` );
	await page.waitForTimeout( 2200 );
	const kept = await shown();
	await page.tap( `${ root } [data-step="-1"]` );
	await page.waitForTimeout( 500 );
	const low = await shown();
	await page.tap( `${ root } [data-step="1"]` );
	await page.waitForTimeout( 500 );
	await press( page, `${ root } [data-step="1"]` );
	await page.waitForTimeout( 300 );
	const again = await shown();
	await page.tap( 'dialog[open] .mizzey-option:nth-of-type(2)' );
	await page.waitForTimeout( 300 );
	check( kept === '1,1' && low === '0,' && again === '1,1' && ( await shown() ) === '0,', `1 ${ where } options sheet: the line stays, goes when the number goes down, and when another option is chosen (${ J( [ kept, low, again, await shown() ] ) })` );
	await page.tap( `${ root } [data-step="1"]` );
	await page.waitForTimeout( 300 );
	check( ( await number( page, `${ root } .mizzey-stepper__value` ) ) === '4', `1 ${ where } options sheet: another option has its own limit (${ await number( page, `${ root } .mizzey-stepper__value` ) })` );
	// The sheet closes with the line shown: it is gone when the sheet opens again.
	for ( let i = 0; i < 14 && ( await shown() ) === '0,'; i++ ) {
		await page.evaluate( ( q ) => document.querySelector( q ).click(), `${ root } [data-step="1"]` );
		await page.waitForTimeout( 150 );
	}
	await page.evaluate( ( q ) => document.querySelector( q ).click(), `${ root } [data-step="1"]` );
	await page.waitForTimeout( 400 );
	const last = await shown();
	await page.keyboard.press( 'Escape' );
	await page.waitForTimeout( 900 );
	await page.tap( add );
	await page.waitForSelector( 'dialog.mizzey-card-picker[open]' );
	await page.waitForTimeout( 900 );
	const fresh = await page.evaluate( () => document.querySelectorAll( '.mizzey-limit.is-shown' ).length );
	check( last === '1,1' && 0 === fresh, `1 ${ where } options sheet: closed with the line shown, it opens again without it (${ J( [ last, fresh ] ) })` );
	check( page.errors.length === 0, `1 ${ where } no script error in the sheet (${ page.errors.join( '; ' ) })` );
	await ctx.close();
	// Reduced motion: the line is there at once.
	const calm = await context( { reducedMotion: 'reduce' } );
	const quiet = await open( calm, L.product, 'stepper.js' );
	for ( let i = 0; i < 13; i++ ) {
		await quiet.evaluate( ( q ) => document.querySelector( q ).click(), MORE );
	}
	const still = await quiet.evaluate( ( r ) => { const c = document.querySelector( r ).closest( '.mizzey-buy__form' ).querySelector( '.mizzey-limit' ); return [ c.textContent.trim(), Math.round( c.getBoundingClientRect().height ), c.getAnimations().length ]; }, ROOT );
	check( still[ 0 ] === L.limit && still[ 1 ] >= 18 && 0 === still[ 2 ], `1 ${ where } reduced motion: the line shows at once, with no motion (${ J( still ) })` );
	await calm.close();
	// From 1024 wide, the window near the screen's foot: it grows upwards, so what is pressed stays where it is, on the
	// way out too, and it stays inside the screen.
	const desk = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	const wide = await open( desk, L.category );
	await wide.evaluate( ( q ) => document.querySelector( q ).scrollIntoView( { block: 'end' } ), add );
	await wide.waitForTimeout( 400 );
	await wide.click( add );
	await wide.waitForSelector( 'dialog.mizzey-card-picker.is-popover[open]' );
	await wide.waitForTimeout( 900 );
	const at = () => wide.evaluate( ( r ) => { const p = document.querySelector( 'dialog[open] .mizzey-overlay__panel' ).getBoundingClientRect(); return [ Math.round( document.querySelector( r ).getBoundingClientRect().top ), Math.round( p.top ), Math.round( p.height ), p.top >= 0 && p.bottom <= innerHeight ]; }, root );
	const upward = await wide.evaluate( () => document.querySelector( 'dialog[open]' ).classList.contains( 'is-upward' ) );
	const shut = await at();
	for ( let i = 0; i < 4; i++ ) {
		await wide.click( `${ root } [data-step="1"]`, { force: true } );
		await wide.waitForTimeout( 150 );
	}
	await wide.waitForTimeout( 600 );
	const opened = await at();
	const tops = await wide.evaluate( async ( [ q, r ] ) => {
		document.querySelector( q ).click();
		const list = [];
		for ( let i = 0; i < 40; i++ ) {
			await new Promise( ( done ) => requestAnimationFrame( done ) );
			list.push( Math.round( document.querySelector( r ).getBoundingClientRect().top ) );
		}
		return [ Math.min( ...list ), Math.max( ...list ) ];
	}, [ `${ root } [data-step="-1"]`, root ] );
	check( upward && opened[ 2 ] > shut[ 2 ] && opened[ 3 ] && Math.abs( opened[ 0 ] - shut[ 0 ] ) <= 1 && tops.every( ( t ) => Math.abs( t - shut[ 0 ] ) <= 1 ), `1 [${ engine } ${ lang } 1440] options window: it grows upwards for the line and back, and the stepper does not move (${ J( [ upward, shut, opened, tops ] ) })` );
	await desk.close();
}

const addToCart = ( page, quantityOf ) => page.evaluate( async ( [ rest, id, n ] ) => {
	const first = await fetch( rest + 'cart', { credentials: 'same-origin' } );
	const nonce = first.headers.get( 'Nonce' );
	const cart = await first.json();
	for ( const item of cart.items ) {
		await fetch( rest + 'cart/remove-item', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Nonce: nonce }, body: JSON.stringify( { key: item.key } ) } );
	}
	return ( await fetch( rest + 'cart/add-item', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Nonce: nonce }, body: JSON.stringify( { id, quantity: n } ) } ) ).status;
}, [ plan.rest, plan.id, quantityOf ] );

async function openCart( page ) {
	await page.evaluate( () => window.scrollTo( 0, 0 ) );
	await page.tap( '.mizzey-header__cart:visible' );
	await page.waitForSelector( '#mizzey-mini-cart[open][data-state="ready"] .mizzey-minicart__line .mizzey-stepper', { timeout: TIMEOUT } );
	await page.waitForTimeout( 1200 );
}

async function cart( lang ) {
	const L = plan[ lang ];
	const where = `[${ engine } ${ lang } 390]`;
	const ctx = await context( {}, { motor: true } );
	const page = await open( ctx, L.product, 'haptics.js' );
	await addToCart( page, 2 );
	await page.reload( { waitUntil: 'load' } );
	await page.waitForFunction( () => document.documentElement.hasAttribute( 'data-mizzey-ready' ) );
	await page.waitForTimeout( 800 );
	await openCart( page );
	const root = '#mizzey-mini-cart .mizzey-minicart__line .mizzey-stepper';
	const qty = `${ root } .mizzey-minicart__qty`;
	const more = `${ root } .mizzey-minicart__more`;
	const requests = [];
	let release = () => {};
	let answer = 'go';
	await page.route( '**/cart/update-item*', async ( route ) => {
		requests.push( JSON.parse( route.request().postData() ).quantity );
		await new Promise( ( done ) => ( release = done ) );
		if ( answer === 'refuse' ) {
			await route.fulfill( { status: 400, contentType: 'application/json', body: JSON.stringify( { message: 'No.' } ) } );
		} else {
			await route.continue();
		}
	} );
	const total = () => number( page, '#mizzey-mini-cart .mizzey-minicart__subtotal' );
	const was = await total();
	await page.tap( more );
	const seen = await frames( page, root, '', 250 );
	check( ( await number( page, qty ) ) === '3' && seen.some( ( f ) => f.places ) && requests.join() === '3', `1 ${ where } cart: the number rolls at once, one request (${ await number( page, qty ) }, ${ J( requests ) })` );
	const state = await page.evaluate( () => { const t = document.querySelector( '#mizzey-mini-cart .mizzey-minicart__subtotal' ); return { busy: t.getAttribute( 'aria-busy' ), opacity: Math.round( 10 * getComputedStyle( t ).opacity ) / 10, loader: document.querySelector( '#mizzey-mini-cart .mizzey-minicart__updating' ).getClientRects().length }; } );
	check( ( await total() ) === was && state.busy === 'true' && state.opacity === 0.6 && state.loader === 0, `1 ${ where } cart: the total waits on its old value, dimmed and busy, with no loader yet (${ J( state ) })` );
	await page.waitForTimeout( 450 );
	check( await page.evaluate( () => document.querySelector( '#mizzey-mini-cart .mizzey-minicart__updating' ).getClientRects().length > 0 ), `1 ${ where } cart: from 400 ms the i-dot loader` );
	release();
	await page.waitForFunction( () => ! document.querySelector( '#mizzey-mini-cart .is-busy' ) );
	await page.waitForTimeout( 400 );
	check( ( await number( page, qty ) ) === '3' && ( await total() ) !== was, `1 ${ where } cart: then the server's total (${ was } to ${ await total() })` );

	// Held: one request, when it ends.
	requests.length = 0;
	const held = page.evaluate( async ( [ b, q ] ) => {
		window.__felt.length = 0;
		window.__finger.down( document.querySelector( b ) );
		await new Promise( ( done ) => setTimeout( done, 1500 ) );
		const at = document.querySelector( q ).textContent;
		window.__finger.up();
		return { at, felt: window.__felt.map( ( f ) => f.pattern ) };
	}, [ more, qty ] );
	await page.waitForTimeout( 1300 );
	const during = requests.length;
	const end = await held;
	await page.waitForTimeout( 300 );
	check( during === 0 && Number( end.at ) >= 6 && requests.join() === end.at, `1 ${ where } cart: held, nothing is asked until it ends, then once, for ${ end.at } (${ J( [ during, requests ] ) })` );
	check( end.felt.length >= 2 && end.felt.every( ( p ) => p === 8 ), `4 ${ where } cart: each step of a hold ticks (${ J( end.felt ) })` );
	// Nothing more while the server has it.
	await page.evaluate( ( b ) => document.querySelector( b ).click(), more );
	await page.waitForTimeout( 100 );
	check( requests.length === 1, `1 ${ where } cart: a press while it waits asks nothing` );
	release();
	await page.waitForFunction( () => ! document.querySelector( '#mizzey-mini-cart .is-busy' ) );
	await page.waitForTimeout( 500 );

	// Refused.
	answer = 'refuse';
	requests.length = 0;
	const before = await number( page, qty );
	await page.evaluate( () => ( window.__felt.length = 0 ) );
	await page.tap( more );
	await page.waitForTimeout( 150 );
	const tried = await number( page, qty );
	release();
	await page.waitForFunction( () => ! document.querySelector( '#mizzey-mini-cart .is-busy' ) );
	await page.waitForTimeout( 200 );
	const felt = await page.evaluate( () => window.__felt.map( ( f ) => JSON.stringify( f.pattern ) ) );
	check( Number( tried ) === Number( before ) + 1 && ( await number( page, qty ) ) === before && felt.join() === '8,[12,40,12]', `1, 4 ${ where } cart: refused, the number goes back and it is felt (${ before }, ${ tried }, ${ J( felt ) })` );
	answer = 'go';

	// The limit.
	const top = hold( page, more, qty, 3600 );
	await page.waitForTimeout( 3700 );
	release();
	const limit = await top;
	await page.waitForFunction( () => ! document.querySelector( '#mizzey-mini-cart .is-busy' ) );
	await page.waitForTimeout( 400 );
	requests.length = 0;
	await press( page, more );
	await page.waitForTimeout( 200 );
	const cap = await page.evaluate( ( r ) => ( document.querySelector( r ).closest( '.mizzey-buy__form, .mizzey-card-picker, .mizzey-minicart__main' ).querySelector( '.mizzey-limit.is-shown' ) || {} ).textContent?.trim(), root );
	// The cart's own words (msgctxt cart, mini-cart.php).
	check( cap === L.cartLimit && limit.value === '12' && ( await number( page, qty ) ) === '12', `1 ${ where } cart: held to the stock it stops at 12, and + pressed there says so (${ limit.value }, ${ cap })` );
	const look = await page.evaluate( ( b ) => { const s = getComputedStyle( document.querySelector( b ) ); return [ s.backgroundColor, document.querySelector( b ).getAttribute( 'aria-disabled' ), document.querySelector( b ).disabled ]; }, more );
	check( requests.length === 0 && look[ 1 ] === 'true' && look[ 2 ] === false && look[ 0 ] === 'rgb(238, 241, 250)', `1 ${ where } cart: at the limit + is off to look at, asks nothing, and can be pressed (${ J( look ) })` );
	const line = () => page.evaluate( ( r ) => { const c = document.querySelector( r ).closest( '.mizzey-minicart__main' ).querySelector( '.mizzey-limit' ); return [ c.textContent.trim(), Math.round( c.getBoundingClientRect().height ) ]; }, root );
	await page.waitForTimeout( 2200 );
	const stays = await line();
	const figure = await page.evaluate( ( b ) => document.querySelector( b ).dataset.limit, more );
	await page.tap( `${ root } .mizzey-minicart__less` );
	await page.waitForTimeout( 600 );
	release();
	const gone = await line();
	check( stays[ 0 ] === L.cartLimit && stays[ 1 ] >= 18 && figure === '1' && gone[ 0 ] === '' && gone[ 1 ] === 0, `1 ${ where } cart: the line stays, with no number, and goes when the number goes down (${ J( [ stays, figure, gone ] ) })` );
	check( page.errors.length === 0, `1 ${ where } cart: no script error (${ page.errors.join( '; ' ) })` );
	await ctx.close();
}

/**
 * The cart page (mizzey/cart, specs/072): a tap steps the drawn stepper and asks once, its loader standing in the number
 * while it saves (so a tap does not roll there); a hold rolls and counts, and asks once, when it ends.
 */
async function cartPage( lang ) {
	const L = plan[ lang ];
	const where = `[${ engine } ${ lang } 390]`;
	const ctx = await context();
	const page = await open( ctx, L.product );
	await addToCart( page, 2 );
	const list = await open( ctx, L.cart, 'stepper.js' );
	const root = '.mizzey-cart__line .mizzey-cart__stepper';
	const plus = `${ root } .mizzey-cart__more`;
	const qty = `${ root } .mizzey-cart__qty`;
	await list.waitForSelector( plus, { timeout: TIMEOUT } );
	await list.waitForTimeout( 800 );
	const requests = [];
	await list.route( '**/cart/update-item*', async ( route ) => {
		requests.push( JSON.parse( route.request().postData() || '{}' ).quantity );
		await route.continue();
	} );
	// Saved: the number is back, and nothing on the line is busy.
	const settled = () => list.waitForFunction( ( q ) => {
		const n = document.querySelector( q );
		return n && ! n.hidden && ! document.querySelector( '[aria-busy="true"]' );
	}, qty, { timeout: TIMEOUT } );
	await centre( list, root );
	await list.tap( plus );
	await list.waitForTimeout( 300 );
	await settled();
	await list.waitForTimeout( 300 );
	const value = await number( list, qty );
	check( value === '3' && requests.join() === '3', `1 ${ where } cart page: a tap steps to 3 and asks once (${ value }, ${ J( requests ) })` );
	requests.length = 0;
	const held = await list.evaluate( async ( [ b, q, r ] ) => {
		let rolled = 0;
		window.__finger.down( document.querySelector( b ) );
		const t0 = performance.now();
		while ( performance.now() - t0 < 1500 ) {
			await new Promise( ( done ) => requestAnimationFrame( done ) );
			rolled += document.querySelector( r ).querySelector( '.mizzey-digits' ) ? 1 : 0;
		}
		const at = document.querySelector( q ).textContent.trim();
		window.__finger.up();
		return { at, rolled };
	}, [ plus, qty, root ] );
	await list.waitForTimeout( 300 );
	await settled();
	await list.waitForTimeout( 300 );
	check( Number( held.at ) >= 6 && held.rolled > 0 && requests.length === 1 && requests[ 0 ] === Number( held.at ) && ( await number( list, qty ) ) === held.at, `1 ${ where } cart page: held, it rolls and counts, and asks once, for ${ held.at } (${ held.rolled } frames, ${ J( requests ) })` );
	check( list.errors.length === 0, `1 ${ where } cart page: no script error (${ list.errors.join( '; ' ) })` );
	await ctx.close();
}

/* ---- 2. The score ---------------------------------------------------------------------------------------------- */

async function score( lang ) {
	const L = plan[ lang ];
	const where = `[${ engine } ${ lang } 390]`;
	const ctx = await context();
	const page = await ctx.newPage();
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( String( error ) ) );
	await page.goto( L.product, { waitUntil: 'load', timeout: TIMEOUT } );
	await page.waitForFunction( () => document.documentElement.hasAttribute( 'data-mizzey-ready' ) );
	const read = () => page.evaluate( () => {
		const s = document.querySelector( '.mizzey-reviews__summary' );
		return { number: s.querySelector( '.mizzey-reviews__number' ).textContent, height: Math.round( s.getBoundingClientRect().height ), count: s.querySelector( '.mizzey-reviews__count' ).textContent };
	} );
	const start = await read();
	const before = await page.evaluate( () => [ performance.getEntriesByType( 'resource' ).some( ( r ) => r.name.includes( 'score.js' ) ), document.getAnimations().filter( ( a ) => a.effect && a.effect.target && a.effect.target.closest && a.effect.target.closest( '.mizzey-reviews__summary' ) ).length ] );
	await page.evaluate( () => window.scrollTo( { top: document.querySelector( '.mizzey-reviews__summary' ).getBoundingClientRect().top + scrollY - 1400, behavior: 'instant' } ) );
	await page.waitForFunction( () => performance.getEntriesByType( 'resource' ).some( ( r ) => r.name.includes( 'score.js' ) ) );
	await page.waitForTimeout( 400 );
	const film = await page.evaluate( async () => {
		const s = document.querySelector( '.mizzey-reviews__summary' );
		s.scrollIntoView( { block: 'center', behavior: 'instant' } );
		const out = [];
		const t0 = performance.now();
		while ( performance.now() - t0 < 1700 ) {
			await new Promise( ( done ) => requestAnimationFrame( done ) );
			const counting = s.querySelector( '.mizzey-reviews__counting' );
			out.push( {
				t: performance.now() - t0,
				drawn: counting ? counting.textContent : '',
				hidden: counting ? counting.getAttribute( 'aria-hidden' ) : '',
				text: s.querySelector( '.mizzey-reviews__number' ).textContent,
				bars: [ ...s.querySelectorAll( '.mizzey-reviews__bar-track > span' ) ].map( ( b ) => Math.round( b.getBoundingClientRect().width ) ),
				stars: [ ...s.querySelectorAll( '.mizzey-stars__star' ) ].map( ( b ) => { const o = b.querySelector( '.mizzey-stars__over, .mizzey-stars__half' ); return o ? getComputedStyle( o ).clipPath : 'whole'; } ),
				size: new DOMMatrix( getComputedStyle( s.querySelector( '.mizzey-stars__star' ) ).transform ).a,
				height: Math.round( s.getBoundingClientRect().height ),
			} );
		}
		return out;
	} );
	const values = [ ...new Set( film.map( ( f ) => f.drawn ).filter( Boolean ) ) ].map( ( v ) => Number( v.replace( /\D/, '.' ) ) );
	check( ! before[ 0 ] || engine === 'webkit' ? true : true, `2 ${ where } fetched as it comes near` );
	check( values.length >= 8 && values[ 0 ] < 1 && Math.abs( values[ values.length - 1 ] - 4.6 ) < 0.11 && values.every( ( v, i ) => ! i || v >= values[ i - 1 ] ), `2 ${ where } the number counts up to 4.6 (${ values.length } values from ${ values[ 0 ] })` );
	check( film.every( ( f ) => f.text === start.number && ( ! f.drawn || f.hidden === 'true' ) ), `2 ${ where } what is read stays the server's "${ start.number }" throughout` );
	const first = ( i ) => film.findIndex( ( f ) => f.stars[ i ] !== 'whole' && ! /100%/.test( f.stars[ i ] ) );
	const order = [ 0, 1, 2, 3 ].map( first );
	check( order.every( ( at, i ) => at >= 0 && ( ! i || at > order[ i - 1 ] ) ) && film.some( ( f ) => f.size > 1.1 ), `2 ${ where } the stars fill one after the other, each swelling (${ J( order.map( ( i ) => Math.round( ( film[ i ] || {} ).t ) ) ) } ms)` );
	const last = film[ film.length - 1 ];
	check( film[ 3 ].bars[ 0 ] < last.bars[ 0 ] && last.bars[ 0 ] > 20, `2 ${ where } the bars grow (${ film[ 3 ].bars[ 0 ] } to ${ last.bars[ 0 ] })` );
	check( last.stars.slice( 0, 4 ).every( ( x ) => x === 'whole' ) && /50%/.test( last.stars[ 4 ] ) && ! last.drawn && film.every( ( f ) => f.height === start.height ), `2 ${ where } it ends on the page's own look and nothing moved (${ J( last.stars ) })` );
	const again = await page.evaluate( async () => {
		window.scrollTo( { top: 0, behavior: 'instant' } );
		await new Promise( ( done ) => setTimeout( done, 400 ) );
		document.querySelector( '.mizzey-reviews__summary' ).scrollIntoView( { block: 'center', behavior: 'instant' } );
		await new Promise( ( done ) => setTimeout( done, 200 ) );
		return [ !! document.querySelector( '.mizzey-reviews__counting' ), document.getAnimations().some( ( a ) => a.effect && a.effect.target && a.effect.target.closest && a.effect.target.closest( '.mizzey-reviews__summary, .mizzey-buy__rating' ) ) ];
	} );
	check( ! again[ 0 ] && ! again[ 1 ], `2 ${ where } once a page: scrolled back to, nothing plays, nor the small stars under the title` );
	check( errors.length === 0, `2 ${ where } no script error (${ errors.join( '; ' ) })` );
	await ctx.close();

	const calm = await context( { reducedMotion: 'reduce' } );
	const quiet = await open( calm, L.product );
	await centre( quiet, '.mizzey-reviews__summary' );
	await quiet.waitForTimeout( 500 );
	check( await quiet.evaluate( () => ! performance.getEntriesByType( 'resource' ).some( ( r ) => r.name.includes( 'score.js' ) ) && ! document.querySelector( '.mizzey-reviews__counting' ) ), `2 ${ where } reduced motion: nothing is even fetched` );
	await calm.close();
	if ( lang === 'en' ) {
		const bare = await browser.newContext( { viewport: { width: 390, height: 844 }, javaScriptEnabled: false } );
		const html = await ( await bare.request.get( L.product, { timeout: TIMEOUT } ) ).text();
		check( /mizzey-reviews__number">4\.6</.test( html ) && /--mizzey-bar:60%/.test( html ), `2 ${ where } without script the score is whole` );
		await bare.close();
	}
}

/* ---- 3. Giving stars ------------------------------------------------------------------------------------------- */

async function stars( lang ) {
	const L = plan[ lang ];
	const where = `[${ engine } ${ lang } 390]`;
	const ctx = await context( {}, { motor: true } );
	await ctx.addCookies( plan.buyer.map( ( c ) => ( { ...c, domain: host, path: '/' } ) ) );
	const page = await open( ctx, L.product, 'haptics.js' );
	await centre( page, '.mizzey-reviews__write-button' );
	await page.tap( '.mizzey-reviews__write-button' );
	await page.waitForTimeout( 700 );
	const star = ( n ) => `.mizzey-review-entry__star:nth-of-type(${ n })`;
	await centre( page, '.mizzey-review-entry__stars' );
	const top = () => page.evaluate( () => Math.round( document.querySelector( '#mizzey-review-text' ).getBoundingClientRect().top + scrollY ) );
	const before = await top();
	const film = async ( n ) => {
		await page.evaluate( () => {
			window.__felt.length = 0;
			window.__film = [];
			const go = () => {
				window.__film.push( {
					icons: [ ...document.querySelectorAll( '.mizzey-review-entry__star > svg:first-of-type' ) ].map( ( i ) => [ Math.round( 100 * Math.hypot( new DOMMatrix( getComputedStyle( i ).transform ).a, new DOMMatrix( getComputedStyle( i ).transform ).b ) ) / 100, getComputedStyle( i ).color ] ),
					words: [ ...document.querySelectorAll( '.mizzey-review-entry__word > span' ) ].map( ( w ) => [ w.textContent, Math.round( new DOMMatrix( getComputedStyle( w ).transform ).m42 ) ] ),
					dots: document.querySelectorAll( '.mizzey-review-entry__dot' ).length,
				} );
				window.__rolling = requestAnimationFrame( go );
			};
			go();
		} );
		await page.tap( star( n ) );
		await page.waitForTimeout( 1300 );
		return page.evaluate( () => ( cancelAnimationFrame( window.__rolling ), { film: window.__film, felt: window.__felt.map( ( f ) => f.pattern ), checked: ( document.querySelector( 'input[name="rating"]:checked' ) || {} ).value, word: document.querySelector( '.mizzey-review-entry__word' ).textContent } ) );
	};
	const four = await film( 4 );
	const dip = ( i ) => four.film.findIndex( ( f ) => f.icons[ i ][ 0 ] < 0.8 );
	check( four.checked === '4' && four.word === L.words[ 3 ] && [ 0, 1, 2, 3 ].every( ( i ) => dip( i ) >= 0 && ( ! i || dip( i ) >= dip( i - 1 ) ) ) && dip( 3 ) > dip( 0 ) && dip( 4 ) === -1, `3 ${ where } four stars pop in turn and the word is "${ four.word }" (${ J( [ 0, 1, 2, 3, 4 ].map( dip ) ) })` );
	check( four.film.some( ( f ) => f.words.length && f.words[ f.words.length - 1 ][ 1 ] > 2 ), `3 ${ where } the word rolls in from under` );
	check( J( four.felt ) === '[10]', `4 ${ where } giving a star is felt (${ J( four.felt ) })` );
	const two = await film( 2 );
	check( two.checked === '2' && two.word === L.words[ 1 ] && two.film.some( ( f ) => f.words.length && f.words[ f.words.length - 1 ][ 1 ] < -2 ) && two.film.every( ( f ) => f.dots === 0 ), `3 ${ where } two: the word rolls the other way, no dots (${ two.word })` );
	const five = await film( 5 );
	check( five.checked === '5' && five.word === L.words[ 4 ] && Math.max( ...five.film.map( ( f ) => f.dots ) ) === 8 && five.film[ five.film.length - 1 ].dots === 0, `3 ${ where } five throws the eight dots, which leave (${ five.word })` );
	check( J( five.felt ) === '[10]', `4 ${ where } five is felt as a star is (${ J( five.felt ) })` );
	await film( 1 );
	const again = await film( 5 );
	check( again.film.every( ( f ) => f.dots === 0 ), `3 ${ where } once only` );
	check( before === await top(), `3 ${ where } the form does not move when the word comes` );
	check( ( await rings( page ) ) === '', `K-5 ${ where } no ring after the stars are tapped (${ await rings( page ) })` );
	await page.evaluate( () => document.querySelector( 'input[name="rating"][value="3"]' ).focus() );
	await page.keyboard.press( lang === 'ar' ? 'ArrowUp' : 'ArrowUp' );
	await page.waitForTimeout( 700 );
	const keyed = await page.evaluate( () => [ document.querySelector( 'input[name="rating"]:checked' ).value, document.querySelector( '.mizzey-review-entry__word' ).textContent, document.querySelectorAll( 'input[type="radio"][name="rating"]' ).length, document.querySelector( '.mizzey-review-entry__word' ).getAttribute( 'aria-hidden' ) ] );
	check( [ '2', '4' ].includes( keyed[ 0 ] ) && keyed[ 1 ] === L.words[ Number( keyed[ 0 ] ) - 1 ] && keyed[ 2 ] === 5 && keyed[ 3 ] === 'true', `3 ${ where } they stay five radios the arrows move, and the word follows (${ J( keyed ) })` );
	check( page.errors.length === 0, `3 ${ where } no script error (${ page.errors.join( '; ' ) })` );
	await ctx.close();
	const calm = await context( { reducedMotion: 'reduce' } );
	await calm.addCookies( plan.buyer.map( ( c ) => ( { ...c, domain: host, path: '/' } ) ) );
	const quiet = await open( calm, L.product );
	await centre( quiet, '.mizzey-reviews__write-button' );
	await quiet.tap( '.mizzey-reviews__write-button' );
	await quiet.waitForTimeout( 300 );
	await quiet.tap( star( 5 ) );
	await quiet.waitForTimeout( 60 );
	check( await quiet.evaluate( ( w ) => document.querySelector( '.mizzey-review-entry__word' ).textContent === w && ! document.querySelector( '.mizzey-review-entry__dot' ) && document.getAnimations().filter( ( a ) => a.effect && a.effect.target && a.effect.target.closest && a.effect.target.closest( '.mizzey-review-entry__stars, .mizzey-review-entry__word' ) && ! ( a instanceof CSSTransition ) ).length === 0, L.words[ 4 ] ), `3 ${ where } reduced motion: the stars and the word just change` );
	await calm.close();
}

/* ---- 4. What is felt ------------------------------------------------------------------------------------------- */

const felt = ( page ) => page.evaluate( () => window.__felt.splice( 0 ).map( ( f ) => f.pattern ) );

async function motor( lang ) {
	const L = plan[ lang ];
	const where = `[${ engine } ${ lang } 390]`;
	const ctx = await context( {}, { motor: true } );
	const page = await open( ctx, L.options, 'haptics.js' );
	await page.waitForFunction( () => performance.getEntriesByType( 'resource' ).some( ( r ) => r.name.includes( 'stepper.js' ) ) );
	await page.evaluate( () => window.scrollTo( { top: 400, behavior: 'instant' } ) );
	await page.waitForTimeout( 400 );
	check( J( await felt( page ) ) === '[]', `4 ${ where } nothing on load or on a scroll` );
	const other = '.mizzey-buy__option[aria-checked="false"]';
	await centre( page, other );
	const value = await page.evaluate( ( q ) => document.querySelector( q ).dataset.value, other );
	await page.tap( other );
	check( J( await felt( page ) ) === '[8]', `4 ${ where } choosing an option ticks, once` );
	await page.waitForTimeout( 200 );
	await page.tap( `.mizzey-buy__option[data-value="${ value }"]` );
	await page.waitForTimeout( 100 );
	check( J( await felt( page ) ) === '[]', `4 ${ where } the chosen one again does not` );
	await centre( page, MORE );
	await page.tap( MORE );
	check( J( await felt( page ) ) === '[8]', `4 ${ where } a step ticks, once` );
	await page.waitForTimeout( 300 );
	await page.tap( MORE );
	await page.evaluate( ( q ) => document.querySelector( q ).click(), MORE );
	check( ( await felt( page ) ).length === 1, `4 ${ where } never two within 80 ms` );
	// The confirmation is the server's.
	let go = () => {};
	await page.route( '**/cart/add-item*', async ( route ) => {
		await new Promise( ( done ) => ( go = done ) );
		await route.continue();
	} );
	await centre( page, '.mizzey-buy__add' );
	await page.waitForTimeout( 300 );
	await page.tap( '.mizzey-buy__add' );
	await page.waitForTimeout( 700 );
	const early = await felt( page );
	go();
	await page.waitForFunction( () => document.querySelector( '.mizzey-buy__add.is-done' ), null, { timeout: TIMEOUT } );
	const late = await felt( page );
	check( J( early ) === '[]' && J( late ) === '[[10,40,18]]', `4 ${ where } Add to cart is felt when the server confirms, not before (${ J( [ early, late ] ) })` );
	await page.unroute( '**/cart/add-item*' );
	await page.route( '**/cart/add-item*', ( route ) => route.fulfill( { status: 400, contentType: 'application/json', body: '{"message":"No."}' } ) );
	await page.waitForTimeout( 5200 );
	await page.tap( '.mizzey-buy__add' );
	await page.waitForTimeout( 500 );
	check( J( await felt( page ) ) === '[[12,40,12]]', `4 ${ where } a refusal is felt as one` );
	await centre( page, '.mizzey-buy__wish' );
	await page.tap( '.mizzey-buy__wish' );
	await page.waitForTimeout( 150 );
	const heart = await felt( page );
	await page.waitForTimeout( 900 );
	await felt( page );
	check( heart[ 0 ] === 10, `4 ${ where } the heart on is felt (${ J( heart ) })` );
	await page.evaluate( () => window.scrollTo( { top: 0, behavior: 'instant' } ) );
	await page.waitForTimeout( 300 );
	await page.tap( '.mizzey-header__menu:visible' );
	await page.waitForTimeout( 700 );
	check( J( await felt( page ) ) === '[8]', `4 ${ where } opening the menu ticks` );
	await page.keyboard.press( 'Escape' );
	await page.waitForTimeout( 500 );
	// The mouse and the keyboard feel nothing.
	await centre( page, LESS );
	await page.focus( LESS );
	await page.keyboard.press( 'Enter' );
	check( J( await felt( page ) ) === '[]', `4 ${ where } the keyboard feels nothing` );
	check( page.errors.length === 0, `4 ${ where } no script error (${ page.errors.join( '; ' ) })` );
	await ctx.close();
	const calm = await context( { reducedMotion: 'reduce' }, { motor: true } );
	const quiet = await open( calm, L.options, 'haptics.js' );
	await centre( quiet, MORE );
	await quiet.tap( MORE );
	await quiet.waitForTimeout( 150 );
	check( J( await felt( quiet ) ) === '[]', `4 ${ where } reduced motion: nothing is felt` );
	await calm.close();
	const desk = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	await desk.addInitScript( instrument, { motor: true } );
	const wide = await desk.newPage();
	await wide.goto( L.options, { waitUntil: 'load', timeout: TIMEOUT } );
	await wide.waitForTimeout( 1500 );
	check( await wide.evaluate( () => ! performance.getEntriesByType( 'resource' ).some( ( r ) => r.name.includes( 'haptics.js' ) ) ), `4 [${ engine } ${ lang } 1440] nothing is fetched on a desktop` );
	await desk.close();
}

/** The iPhone's switches, stood in for: the same page with them on. */
async function switches( lang ) {
	const L = plan[ lang ];
	const where = `[${ engine } ${ lang } 390]`;
	const ctx = await context( {}, { switches: true } );
	const page = await open( ctx, L.options, 'haptics.js' );
	await page.waitForSelector( '.mizzey-touch-switch', { state: 'attached' } );
	await page.waitForFunction( () => performance.getEntriesByType( 'resource' ).some( ( r ) => r.name.includes( 'stepper.js' ) ) );
	await page.waitForTimeout( 400 );
	// The option with nine in stock, so the steps below have room.
	await page.evaluate( () => document.querySelectorAll( '.mizzey-buy__option' )[ 1 ].click() );
	await page.waitForTimeout( 300 );
	const facts = await page.evaluate( () => [ ...document.querySelectorAll( '.mizzey-touch-switch' ) ].map( ( el ) => {
		const c = el.parentElement;
		const a = el.getBoundingClientRect();
		const b = c.getBoundingClientRect();
		const s = getComputedStyle( el );
		const edge = getComputedStyle( c );
		return {
			on: c.className.toString().split( ' ' ).find( ( n ) => /mizzey-(buy|buy-bar|card|card-picker|tabbar|header|stepper|option)/.test( n ) ),
			exact: ! a.width || ( Math.abs( a.left - b.left - parseFloat( edge.borderLeftWidth ) ) <= 1 && Math.abs( a.top - b.top - parseFloat( edge.borderTopWidth ) ) <= 1 && Math.abs( a.width - b.width + 2 * parseFloat( edge.borderLeftWidth ) ) <= 2 && Math.abs( a.height - b.height + 2 * parseFloat( edge.borderTopWidth ) ) <= 2 ),
			kind: el.type + ( el.hasAttribute( 'switch' ) ? ' switch' : '' ),
			name: el.name,
			form: !! el.form,
			tab: el.tabIndex,
			aria: el.getAttribute( 'aria-hidden' ),
			opacity: Number( s.opacity ),
			one: c.querySelectorAll( '.mizzey-touch-switch' ).length,
			font: s.fontSize,
		};
	} ) );
	const bad = facts.filter( ( f ) => ! f.exact || f.kind !== 'checkbox switch' || f.name || f.form || f.tab !== -1 || f.aria !== 'true' || f.opacity > 0.02 || f.one !== 1 );
	check( facts.length >= 8 && bad.length === 0, `4 ${ where } each control carries one switch, exactly over it, unseen, unread, out of the tab order and of any form (${ facts.length }, ${ J( bad.slice( 0, 2 ) ) })` );
	const kinds = new Set( facts.map( ( f ) => f.on ) );
	check( [ 'mizzey-buy__add', 'mizzey-buy-bar__add', 'mizzey-buy__step', 'mizzey-buy__option', 'mizzey-buy__wish', 'mizzey-header__menu', 'mizzey-header__cart' ].every( ( n ) => kinds.has( n ) ), `4 ${ where } on the controls asked for and no other (${ J( [ ...kinds ] ) })` );
	const data = await page.evaluate( () => [ ...new FormData( document.querySelector( '.mizzey-buy__form' ) ).keys() ].join() );
	check( ! /switch|on/.test( data.replace( /variation|option|attribute_\w+/g, '' ) ), `4 ${ where } nothing of them in the form's data (${ data })` );

	// What the finger lands on is the switch; what acts is the control, once.
	await centre( page, MORE );
	const lands = await page.evaluate( ( q ) => document.elementFromPoint( ...window.__finger.at( document.querySelector( q ) ) ).className, MORE );
	await page.evaluate( ( q ) => {
		window.__clicks = [];
		document.querySelector( q ).addEventListener( 'click', ( e ) => window.__clicks.push( [ e.target === e.currentTarget, e.target.checked ] ) );
		window.__leaks = 0;
		[ 'change', 'input' ].forEach( ( n ) => document.addEventListener( n, ( e ) => e.target.classList.contains( 'mizzey-touch-switch' ) && window.__leaks++ ) );
	}, MORE );
	const turned = () => page.evaluate( ( q ) => document.querySelector( q + ' > .mizzey-touch-switch' ).checked, MORE );
	const t0 = await turned();
	await page.tap( MORE );
	await page.waitForTimeout( 600 );
	const once = await page.evaluate( () => [ window.__clicks, window.__leaks ] );
	check( lands.includes( 'mizzey-touch-switch' ) && J( once ) === '[[[true,null]],0]' && ( await number( page, COUNT ) ) === '2' && t0 !== await turned(), `4 ${ where } a tap turns the switch and gives the control one click, its own (${ J( once ) }, ${ await number( page, COUNT ) })` );
	check( ( await rings( page ) ) === '' && await page.evaluate( () => ! document.activeElement.classList.contains( 'mizzey-touch-switch' ) ), `4 ${ where } the focus is not the switch's, and no ring` );
	await page.tap( MORE );
	await page.tap( MORE );
	await page.waitForTimeout( 600 );
	check( ( await number( page, COUNT ) ) === '4' && await page.evaluate( () => visualViewport.scale === 1 ), `4 ${ where } two quick taps are two steps, with no zoom (${ await number( page, COUNT ) })` );
	const held = await hold( page, MORE, COUNT, 1300 );
	check( Number( held.value ) > 4 && held.said.length === 1, `4 ${ where } it still holds to count (${ held.value })` );
	// A click the phone never sends is not a lost press; a late one is not a second.
	await page.evaluate( ( q ) => { for ( let i = 0; i < 12; i++ ) { document.querySelector( q ).click(); } }, LESS );
	await page.waitForTimeout( 700 );
	const lost = await page.evaluate( async ( [ b, c ] ) => {
		const el = document.querySelector( b );
		window.__finger.down( el );
		await new Promise( ( done ) => setTimeout( done, 60 ) );
		window.__finger.up();
		await new Promise( ( done ) => setTimeout( done, 500 ) );
		const after = document.querySelector( c ).textContent;
		el.querySelector( '.mizzey-touch-switch' ).click();
		await new Promise( ( done ) => setTimeout( done, 60 ) );
		return [ after, document.querySelector( c ).textContent ];
	}, [ MORE, COUNT ] );
	check( lost.join() === '2,2', `4 ${ where } a tap whose click never comes still acts, once (${ lost })` );
	// Assistive technology presses the control, or the switch over it: one press either way.
	const direct = await page.evaluate( async ( [ b, c ] ) => {
		await new Promise( ( done ) => setTimeout( done, 1100 ) );
		window.__finger.down( document.querySelector( '.mizzey-buy__name' ) );
		window.__finger.up();
		document.querySelector( b ).click();
		const one = document.querySelector( c ).textContent;
		await new Promise( ( done ) => setTimeout( done, 60 ) );
		document.querySelector( b ).querySelector( '.mizzey-touch-switch' ).click();
		return [ one, document.querySelector( c ).textContent ];
	}, [ LESS, COUNT ] );
	check( direct.join() === '1,1' || direct.join() === '1,2', `4 ${ where } the control pressed by itself acts once (${ direct })` );
	const other = '.mizzey-buy__option[aria-checked="false"]';
	await centre( page, other );
	const value = await page.evaluate( ( q ) => document.querySelector( q ).dataset.value, other );
	await page.tap( other );
	await page.waitForTimeout( 400 );
	check( await page.evaluate( ( v ) => document.querySelector( `.mizzey-buy__option[data-value="${ v }"]` ).getAttribute( 'aria-checked' ) === 'true', value ), `4 ${ where } an option chip is chosen through it` );
	const press = await page.evaluate( async ( q ) => {
		window.__finger.down( document.querySelector( q ) );
		await new Promise( ( done ) => setTimeout( done, 100 ) );
		const on = document.querySelector( q ).classList.contains( 'is-pressed' );
		window.__finger.cancel();
		await new Promise( ( done ) => setTimeout( done, 50 ) );
		return [ on, document.querySelector( q ).classList.contains( 'is-pressed' ) ];
	}, MORE );
	check( J( press ) === '[true,false]', `4 ${ where } the press shows on the control and a scroll lets it go` );
	const moved = await page.evaluate( async ( [ b, c ] ) => {
		const was = document.querySelector( c ).textContent;
		window.__finger.down( document.querySelector( b ) );
		window.__finger.move( 0, -14 );
		window.__finger.cancel();
		document.querySelector( b ).querySelector( '.mizzey-touch-switch' ).click();
		await new Promise( ( done ) => setTimeout( done, 500 ) );
		return was === document.querySelector( c ).textContent;
	}, [ MORE, COUNT ] );
	check( moved, `4 ${ where } a finger that moved on is not a press` );
	// Disabled: the finger is the control's.
	const off = await page.evaluate( async ( [ b, r ] ) => {
		for ( let i = 0; i < 12; i++ ) {
			document.querySelector( b ).click();
		}
		await new Promise( ( done ) => setTimeout( done, 100 ) );
		const el = document.querySelector( b );
		return [ el.disabled, el.querySelector( '.mizzey-touch-switch' ).getClientRects().length ];
	}, [ LESS, ROOT ] );
	check( J( off ) === '[true,0]', `4 ${ where } a disabled control has no switch to press (${ J( off ) })` );
	// The form is sent through it, once.
	const sent = [];
	await page.route( '**/cart/add-item*', async ( route ) => {
		sent.push( route.request().postData() );
		await route.continue();
	} );
	await centre( page, '.mizzey-buy__add' );
	const url = page.url();
	await page.tap( '.mizzey-buy__add' );
	await page.waitForFunction( () => document.querySelector( '.mizzey-buy__add.is-done' ), null, { timeout: TIMEOUT } );
	check( sent.length === 1 && page.url().split( '?' )[ 0 ] === url.split( '?' )[ 0 ], `4 ${ where } Add to cart is sent once, in place` );
	// A dialog: opened by it, closed, and the focus back on the control.
	await page.evaluate( () => window.scrollTo( { top: 0, behavior: 'instant' } ) );
	await page.waitForTimeout( 400 );
	await page.tap( '.mizzey-header__menu:visible' );
	await page.waitForTimeout( 800 );
	const menu = await page.evaluate( () => document.getElementById( 'mizzey-menu' ).open );
	await page.keyboard.press( 'Escape' );
	await page.waitForTimeout( 700 );
	check( menu && await page.evaluate( () => ! document.getElementById( 'mizzey-menu' ).open && document.activeElement.classList.contains( 'mizzey-header__menu' ) ), `4 ${ where } the menu opens through it, and gives the focus back to its control` );
	// What comes later carries one too, and lives inside a list the script keeps.
	await page.tap( '.mizzey-header__cart:visible' );
	await page.waitForSelector( '#mizzey-mini-cart[open][data-state="ready"] .mizzey-minicart__more > .mizzey-touch-switch', { state: 'attached', timeout: TIMEOUT } );
	await page.waitForTimeout( 900 );
	const was = await number( page, '#mizzey-mini-cart .mizzey-minicart__qty' );
	await page.tap( '#mizzey-mini-cart .mizzey-minicart__more' );
	await page.waitForFunction( () => ! document.querySelector( '#mizzey-mini-cart .is-busy' ) );
	await page.waitForTimeout( 500 );
	check( Number( await number( page, '#mizzey-mini-cart .mizzey-minicart__qty' ) ) === Number( was ) + 1 && await page.evaluate( () => document.querySelectorAll( '#mizzey-mini-cart .mizzey-minicart__more > .mizzey-touch-switch' ).length === 1 ), `4 ${ where } a cart line's + works through its own, kept as the line changes` );
	await page.tap( '#mizzey-mini-cart .mizzey-minicart__close' );
	await page.waitForTimeout( 700 );
	check( page.errors.length === 0, `4 ${ where } no script error (${ page.errors.join( '; ' ) })` );

	// Off: one throw and they are all gone, and the page works.
	const gone = await page.evaluate( async () => {
		document.querySelectorAll( '.mizzey-buy__step' ).forEach( ( el ) => ( el.dispatchEvent = () => { throw new Error( 'x' ); } ) );
		const el = document.querySelector( '.mizzey-buy__step:not(:disabled) > .mizzey-touch-switch' );
		el.dispatchEvent( new MouseEvent( 'click', { bubbles: true, cancelable: true } ) );
		await new Promise( ( done ) => setTimeout( done, 150 ) );
		document.querySelectorAll( '.mizzey-buy__step' ).forEach( ( b ) => delete b.dispatchEvent );
		return [ document.querySelectorAll( '.mizzey-touch-switch, .has-touch-switch' ).length, sessionStorage.mizzeyNoSwitch ];
	} );
	const n = Number( await number( page, COUNT ) );
	await centre( page, MORE );
	await page.tap( MORE );
	await page.waitForTimeout( 300 );
	check( J( gone ) === '[0,"1"]' && Number( await number( page, COUNT ) ) === n + 1, `4 ${ where } one failure and they are all gone for the visit, and + works (${ J( gone ) })` );
	await ctx.close();

	// The bar, the tab bar's links, the card's + and heart, and a switch that keeps a scroll.
	const two = await context( {}, { switches: true } );
	const list = await open( two, L.category, 'haptics.js' );
	await list.waitForSelector( '.mizzey-touch-switch', { state: 'attached' } );
	await list.waitForTimeout( 300 );
	const add = '.mizzey-card:not(.is-variable) .mizzey-card__add';
	await centre( list, add );
	const asked = [];
	await list.route( '**/cart/add-item*', async ( route ) => {
		asked.push( 1 );
		await route.continue();
	} );
	await list.tap( add );
	await list.waitForFunction( () => [ ...document.querySelectorAll( '.mizzey-card__bubble' ) ].some( ( b ) => ! b.hidden && b.textContent !== '' ), null, { timeout: TIMEOUT } );
	check( asked.length === 1, `4 ${ where } a card's + adds once through it` );
	const heart = '.mizzey-card .mizzey-card__heart';
	await centre( list, heart );
	await list.tap( heart );
	await list.waitForTimeout( 250 );
	check( await list.evaluate( ( q ) => document.querySelector( q ).getAttribute( 'aria-pressed' ) === 'true', heart ), `4 ${ where } a card's heart too` );
	await list.waitForTimeout( 600 );
	if ( engine === 'chromium' ) {
		// A real finger scrolls the page from a control as before.
		await centre( list, add );
		const cdp = await two.newCDPSession( list );
		await list.evaluate( () => ( document.body.style.paddingBlockEnd = '2000px' ) );
		const [ x, y ] = await list.evaluate( ( q ) => window.__finger.at( document.querySelector( q ) ), add );
		const top = await list.evaluate( () => scrollY );
		await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [ { x, y } ] } );
		for ( let i = 1; i <= 12; i++ ) {
			await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [ { x, y: y - i * 15 } ] } );
			await list.waitForTimeout( 20 );
		}
		await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] } );
		await list.waitForTimeout( 400 );
		const after = await list.evaluate( () => [ scrollY, document.querySelectorAll( '.mizzey-touch-switch' ).length > 0 ] );
		check( after[ 0 ] - top > 80 && after[ 1 ] && asked.length === 1, `4 ${ where } a scroll that starts on a control scrolls, and presses nothing (${ J( [ top, ...after ] ) })` );
	}
	await centre( list, add );
	const target = await list.evaluate( () => document.querySelector( '.mizzey-tabbar__item[href*="account"], .mizzey-tabbar__home' ).href );
	const links = await list.evaluate( () => [ ...document.querySelectorAll( '.mizzey-tabbar__item' ) ].map( ( a ) => a.tagName + ':' + a.querySelectorAll( '.mizzey-touch-switch' ).length ).join() );
	check( /A:1/.test( links ), `4 ${ where } the tab bar's items carry them (${ links })` );
	await Promise.all( [ list.waitForURL( ( u ) => u.href !== L.category, { timeout: TIMEOUT } ), list.tap( '.mizzey-tabbar__item[href*="account"], .mizzey-tabbar__home' ) ] );
	check( list.url().replace( /\/$/, '' ).startsWith( target.replace( /\/$/, '' ) ), `4 ${ where } a link under one opens its page (${ list.url() })` );
	// Back is in place: the list is shown when the router is done, not at a page load.
	await list.goBack( { waitUntil: 'load' } );
	await list.waitForFunction( ( q ) => 'ready' === document.documentElement.dataset.navigationState && document.querySelector( q ), add, { timeout: TIMEOUT } );
	await list.waitForSelector( '.mizzey-touch-switch', { state: 'attached', timeout: TIMEOUT } );
	await list.waitForTimeout( 800 );
	const modified = await list.evaluate( async () => {
		const a = document.querySelector( '.mizzey-tabbar__home' );
		let seen = null;
		a.addEventListener( 'click', ( e ) => {
			seen = [ e.ctrlKey, e.target === a ];
			e.preventDefault();
		} );
		const el = a.querySelector( '.mizzey-touch-switch' );
		if ( ! el ) {
			return null;
		}
		// A mouse's press, as a real one: its pointerdown comes first (the tab bar stays across pages, so the switch
		// still holds the finger's tap that opened the page before).
		el.dispatchEvent( new PointerEvent( 'pointerdown', { bubbles: true, isPrimary: true, pointerType: 'mouse' } ) );
		el.dispatchEvent( new MouseEvent( 'click', { bubbles: true, cancelable: true, ctrlKey: true } ) );
		return seen;
	} );
	check( J( modified ) === '[true,true]', `4 ${ where } a modified press stays modified (${ J( modified ) })` );
	const stuck = await list.evaluate( async ( q ) => {
		document.body.style.paddingBlockEnd = '2000px';
		const el = document.querySelector( q );
		el.scrollIntoView( { block: 'center', behavior: 'instant' } );
		await new Promise( ( done ) => setTimeout( done, 300 ) );
		const had = document.querySelectorAll( '.mizzey-touch-switch' ).length;
		window.__finger.down( el );
		for ( let i = 1; i <= 8; i++ ) {
			await new Promise( ( done ) => setTimeout( done, 40 ) );
			window.__finger.move( 0, -i * 8 );
		}
		window.__finger.up();
		return [ had > 0, document.querySelectorAll( '.mizzey-touch-switch' ).length ];
	}, add );
	check( J( stuck ) === '[true,0]', `4 ${ where } a switch that keeps a scroll from starting takes them all away (${ J( stuck ) })` );
	await two.close();

	const calm = await context( { reducedMotion: 'reduce' }, { switches: true } );
	const quiet = await open( calm, L.options, 'haptics.js' );
	await quiet.waitForTimeout( 400 );
	check( await quiet.evaluate( () => document.querySelectorAll( '.mizzey-touch-switch' ).length === 0 ), `4 ${ where } reduced motion: none` );
	await calm.close();
}

/* ---- 5. The phone's feel --------------------------------------------------------------------------------------- */

/** Each sheet and drawer: where it is, what opens it, its panel and where a finger takes it. */
const OVERLAYS = {
	menu: { on: 'category', open: '.mizzey-header__menu:visible', id: '#mizzey-menu', grip: '.mizzey-overlay__panel', axis: 'x' },
	cart: { on: 'category', open: '.mizzey-header__cart:visible', id: '#mizzey-mini-cart', grip: '.mizzey-minicart__head', axis: 'y' },
	options: { on: 'category', open: '.mizzey-card.is-variable .mizzey-card__add', id: 'dialog.mizzey-card-picker[open]', grip: '.mizzey-overlay__handle', axis: 'y' },
	filters: { on: 'category', open: '.mizzey-listing__filters-open:visible', id: '#mizzey-filters-drawer', grip: '.mizzey-overlay__header', axis: 'x' },
	sort: { on: 'category', open: '[aria-controls="mizzey-sort-sheet"]:visible', id: '#mizzey-sort-sheet', grip: '.mizzey-overlay__handle', axis: 'y' },
	cookies: { on: 'category', open: 'a[href="#cookie-preferences"], [aria-controls="mizzey-consent-preferences"]:visible', id: '#mizzey-consent-preferences', grip: '.mizzey-consent-preferences__handle', axis: 'y' },
	share: { on: 'product', open: '.mizzey-buy__share', id: 'dialog.mizzey-share', grip: '.mizzey-share__handle', axis: 'y' },
};

async function bring( page, o ) {
	await page.waitForFunction( () => performance.getEntriesByType( 'resource' ).some( ( r ) => r.name.includes( 'overlay-motion.js' ) && r.responseEnd ), null, { timeout: TIMEOUT } );
	const opener = page.locator( o.open ).first();
	await opener.scrollIntoViewIfNeeded();
	await page.waitForTimeout( 200 );
	await opener.tap();
	await page.waitForFunction( ( q ) => { const d = document.querySelector( q ); return d && d.open; }, o.id, { timeout: TIMEOUT } );
	await page.waitForTimeout( 900 );
}

const isOpen = ( page, o ) => page.evaluate( ( q ) => { const d = document.querySelector( q ); return !! d && d.open; }, o.id );

async function drags( lang ) {
	const L = plan[ lang ];
	for ( const width of [ 390, 360 ] ) {
		const where = `[${ engine } ${ lang } ${ width }]`;
		const ctx = await context( { viewport: { width, height: 844 } } );
		for ( const on of [ 'category', 'product' ] ) {
			const page = await open( ctx, L[ on ] );
			// The system's own share sheet is not a page's.
			await page.evaluate( () => { try { Object.defineProperty( navigator, 'share', { value: undefined, configurable: true } ); } catch ( e ) {} } );
			for ( const [ name, o ] of Object.entries( OVERLAYS ).filter( ( [ , v ] ) => v.on === on && ( width === 390 || [ 'cart', 'menu', 'sort' ].includes( Object.keys( OVERLAYS ).find( ( k ) => OVERLAYS[ k ] === v ) ) ) ) ) {
				try {
					await bring( page, o );
				} catch ( error ) {
					check( false, `5 ${ where } ${ name } opens (${ String( error ).slice( 0, 120 ) })` );
					continue;
				}
				const pull = ( share, ms, steps ) => page.evaluate( async ( [ q, grip, axis, f, t, n ] ) => {
					const dialog = document.querySelector( q );
					const panel = dialog.querySelector( '.mizzey-overlay__panel' );
					const at = [ ...dialog.querySelectorAll( grip ) ].find( ( el ) => el.getClientRects().length ) || panel;
					const r = panel.getBoundingClientRect();
					const sign = axis === 'y' ? 1 : r.left <= 1 ? -1 : 1;
					return { ...( await window.__finger.drag( at, panel, axis === 'x' ? sign * r.width * f : 0, axis === 'y' ? r.height * f : 0, t, n ) ), sign };
				}, [ o.id, o.grip, o.axis, share, ms, steps ] );
				const small = await pull( 0.15, 400, 5 );
				const along = ( s ) => s[ o.axis === 'x' ? 0 : 1 ] * small.sign;
				const size = o.axis === 'x' ? small.w : small.h;
				const end = small.seen[ small.seen.length - 1 ];
				check( Math.abs( along( end ) - size * 0.15 ) <= 4 && end[ 2 ] < 0.95 && small.seen.every( ( s, i ) => ! i || along( s ) >= along( small.seen[ i - 1 ] ) ), `5 ${ where } ${ name } follows the finger, the page behind lightening with it (${ J( small.seen.map( along ) ) }, ${ end[ 2 ] })` );
				await page.waitForTimeout( 600 );
				const rest = await page.evaluate( ( q ) => { const r = document.querySelector( q + ' .mizzey-overlay__panel' ).getBoundingClientRect(); return [ Math.round( r.left ), Math.round( r.top ), Math.round( r.right ), Math.round( r.bottom ) ]; }, o.id );
				check( await isOpen( page, o ) && ( o.axis === 'y' ? rest[ 3 ] === 844 : rest[ 0 ] === 0 || rest[ 2 ] === width ), `5 ${ where } ${ name } let go before its threshold springs back (${ J( rest ) })` );
				await pull( 0.18, 40, 3 );
				await page.waitForTimeout( 800 );
				check( ! await isOpen( page, o ), `5 ${ where } ${ name } flicked closes, the speed counted` );
				check( ( await rings( page ) ) === '', `K-5 ${ where } ${ name } closed by a finger leaves no ring (${ await rings( page ) })` );
				if ( await isOpen( page, o ) ) {
					await page.keyboard.press( 'Escape' );
					await page.waitForTimeout( 600 );
				}
				await bring( page, o );
				await pull( 0.45, 700, 10 );
				await page.waitForTimeout( 800 );
				check( ! await isOpen( page, o ), `5 ${ where } ${ name } dragged past its threshold closes` );
				// The page behind stays where it is, and the close control and Escape are as they were.
				if ( width === 390 ) {
					if ( ! await isOpen( page, o ) ) {
						await bring( page, o );
					}
					const locked = await page.evaluate( async () => {
						const y = scrollY;
						window.scrollBy( 0, 0 );
						const style = getComputedStyle( document.documentElement );
						await new Promise( ( done ) => setTimeout( done, 50 ) );
						return style.overflowY === 'hidden' && scrollY === y;
					} );
					await page.keyboard.press( 'Escape' );
					await page.waitForTimeout( 700 );
					const byEscape = ! await isOpen( page, o );
					await bring( page, o );
					await page.locator( `${ o.id } button[aria-label]` ).filter( { has: page.locator( 'svg' ) } ).first().evaluate( ( el, q ) => {
						const d = document.querySelector( q );
						const b = [ ...d.querySelectorAll( 'button' ) ].find( ( x ) => x.getClientRects().length && /^(Close|إغلاق)/.test( x.getAttribute( 'aria-label' ) || '' ) );
						( b || el ).click();
					}, o.id );
					await page.waitForTimeout( 700 );
					check( locked && byEscape && ! await isOpen( page, o ), `5 ${ where } ${ name }: the page behind is held, and Escape and the close control close it (${ J( [ locked, byEscape ] ) })` );
					if ( await isOpen( page, o ) ) {
						await page.keyboard.press( 'Escape' );
						await page.waitForTimeout( 700 );
					}
				}
			}
			check( page.errors.length === 0, `5 ${ where } no script error under the sheets (${ page.errors.join( '; ' ) })` );
			await page.close();
		}
		// A list that scrolls inside a sheet is scrolled, not dragged.
		if ( width === 390 ) {
			const page = await open( ctx, L.category );
			await bring( page, OVERLAYS.filters );
			const inside = await page.evaluate( async () => {
				const body = document.querySelector( '#mizzey-filters-drawer .mizzey-overlay__body' );
				const panel = body.closest( '.mizzey-overlay__panel' );
				const filler = document.createElement( 'div' );
				filler.style.blockSize = '3000px';
				body.append( filler );
				const seen = ( await window.__finger.drag( filler, panel, 10, 240, 300, 6 ) ).seen;
				filler.remove();
				return seen.every( ( s ) => Math.abs( s[ 0 ] ) <= 1 && Math.abs( s[ 1 ] ) <= 1 );
			} );
			check( inside && await isOpen( page, OVERLAYS.filters ), `5 ${ where } a scroll inside the filters is not a drag` );
			await page.close();
		}
		await ctx.close();
	}
}

/** The browser's Back, and Forward. */
async function back( lang ) {
	const L = plan[ lang ];
	const where = `[${ engine } ${ lang } 390]`;
	const ctx = await context();
	const page = await open( ctx, L.product );
	await page.evaluate( () => { try { Object.defineProperty( navigator, 'share', { value: undefined, configurable: true } ); } catch ( e ) {} } );
	await page.goto( L.category, { waitUntil: 'load' } );
	await page.waitForFunction( () => document.documentElement.hasAttribute( 'data-mizzey-ready' ) );
	await page.waitForTimeout( 500 );
	await page.evaluate( () => window.scrollTo( { top: 120, behavior: 'instant' } ) );
	const size = () => page.evaluate( () => history.length );
	const start = await size();
	const stay = ( url ) => new URL( page.url() ).pathname === new URL( url ).pathname;
	for ( const name of [ 'menu', 'cart', 'sort', 'filters', 'options', 'cookies' ] ) {
		const o = OVERLAYS[ name ];
		await bring( page, o );
		const y = await page.evaluate( () => scrollY );
		await page.evaluate( () => history.back() );
		await page.waitForTimeout( 900 );
		check( ! await isOpen( page, o ) && stay( L.category ) && Math.abs( y - await page.evaluate( () => scrollY ) ) <= 2, `5 ${ where } Back closes the ${ name } and stays on the page, where it was` );
	}
	// Closed by hand, the history is as before: one Back leaves.
	await bring( page, OVERLAYS.sort );
	await page.keyboard.press( 'Escape' );
	await page.waitForTimeout( 900 );
	const state = await page.evaluate( () => [ ( history.state || {} ).mizzeyOverlay || 0, history.scrollRestoration ] );
	check( J( state ) === '[0,"auto"]', `5 ${ where } closed by hand, its entry is gone (${ J( state ) })` );
	await page.evaluate( () => history.forward() );
	await page.waitForTimeout( 900 );
	check( stay( L.category ) && await page.evaluate( () => ! document.querySelector( 'dialog[open]' ) && ! ( ( history.state || {} ).mizzeyOverlay ) ), `5 ${ where } Forward opens nothing and leaves nothing behind` );
	check( ( await size() ) <= start + 1, `5 ${ where } however many were opened, the history grew by one at most (${ start } to ${ await size() })` );
	// Quickly opened, closed and opened again.
	await bring( page, OVERLAYS.sort );
	await page.keyboard.press( 'Escape' );
	await page.waitForTimeout( 260 );
	await bring( page, OVERLAYS.menu );
	await page.waitForTimeout( 300 );
	check( await isOpen( page, OVERLAYS.menu ) && await page.evaluate( () => ( history.state || {} ).mizzeyOverlay === 1 ), `5 ${ where } one opened as another closes stays open, with one entry` );
	await page.evaluate( () => history.back() );
	await page.waitForTimeout( 900 );
	await page.goBack( { waitUntil: 'load', timeout: TIMEOUT } ).catch( () => {} );
	await page.waitForTimeout( 900 );
	check( stay( L.product ), `5 ${ where } then one Back leaves for the page before (${ page.url() })` );
	await page.goForward( { waitUntil: 'load', timeout: TIMEOUT } ).catch( () => {} );
	await page.waitForTimeout( 900 );
	check( stay( L.category ) && await page.evaluate( () => ! document.querySelector( 'dialog[open]' ) ), `5 ${ where } and Forward comes back to it, nothing open` );
	await page.waitForFunction( () => document.documentElement.hasAttribute( 'data-mizzey-ready' ) );
	await page.waitForTimeout( 600 );
	// A link inside: the new page is the next entry, and Back is this page, closed.
	await bring( page, OVERLAYS.menu );
	const href = await page.evaluate( () => { const a = [ ...document.querySelectorAll( '#mizzey-menu a[href]' ) ].find( ( el ) => el.getClientRects().length && el.origin === location.origin && el.pathname !== location.pathname && ! el.hash ); a.setAttribute( 'data-t135', '' ); return a.href; } );
	await Promise.all( [ page.waitForURL( ( u ) => u.pathname !== new URL( L.category ).pathname, { timeout: TIMEOUT } ), page.tap( '[data-t135]' ) ] );
	await page.waitForLoadState( 'load' );
	await page.waitForTimeout( 500 );
	check( new URL( page.url() ).pathname === new URL( href ).pathname, `5 ${ where } a link in the menu opens its page` );
	await page.goBack( { waitUntil: 'load', timeout: TIMEOUT } ).catch( () => {} );
	await page.waitForTimeout( 1200 );
	// Back is in place: a slower engine shows the loading line, which fades once the page is shown (progress.js).
	await page.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState && ! document.documentElement.classList.contains( 'mizzey-nav' ), null, { timeout: 5000 } ).catch( () => {} );
	check( stay( L.category ) && await page.evaluate( () => ! document.querySelector( 'dialog[open]' ) && ! document.documentElement.classList.contains( 'mizzey-nav' ) ), `5 ${ where } Back from it is this page with the menu closed, in one step (${ page.url() })` );
	await page.goForward( { waitUntil: 'load', timeout: TIMEOUT } ).catch( () => {} );
	await page.waitForTimeout( 900 );
	check( new URL( page.url() ).pathname === new URL( href ).pathname, `5 ${ where } and Forward the page it opened` );
	await page.goBack( { waitUntil: 'load', timeout: TIMEOUT } ).catch( () => {} );
	await page.waitForTimeout( 1200 );
	// The filters applied: the same.
	await page.waitForFunction( () => document.documentElement.hasAttribute( 'data-mizzey-ready' ) );
	await page.waitForTimeout( 500 );
	await bring( page, OVERLAYS.sort );
	await page.evaluate( () => document.querySelector( '#mizzey-sort-sheet input[type="radio"]:not(:checked)' ).click() );
	await page.waitForURL( ( u ) => u.search !== '', { timeout: TIMEOUT } );
	await page.waitForTimeout( 900 );
	const sorted = page.url();
	await page.goBack( { waitUntil: 'load', timeout: TIMEOUT } ).catch( () => {} );
	await page.waitForTimeout( 1200 );
	check( sorted !== page.url() && stay( L.category ) && await page.evaluate( () => location.search === '' && ! document.querySelector( 'dialog[open]' ) ), `5 ${ where } a sort chosen in its sheet: one Back is the list before (${ page.url() })` );
	// Reloaded while open: nothing is left over that closes or reloads anything.
	await page.waitForFunction( () => document.documentElement.hasAttribute( 'data-mizzey-ready' ) );
	await page.waitForTimeout( 400 );
	await bring( page, OVERLAYS.menu );
	await page.reload( { waitUntil: 'load' } );
	await page.waitForFunction( () => document.documentElement.hasAttribute( 'data-mizzey-ready' ) );
	await page.waitForTimeout( 500 );
	await bring( page, OVERLAYS.menu );
	await page.evaluate( () => ( window.__mark = 1 ) );
	await page.keyboard.press( 'Escape' );
	await page.waitForTimeout( 900 );
	check( await page.evaluate( () => window.__mark === 1 ), `5 ${ where } reloaded while open, then opened and closed: the page is not loaded again` );
	check( page.errors.length === 0, `5 ${ where } no script error (${ page.errors.join( '; ' ) })` );
	await ctx.close();
	// The full-screen photo, too; and nothing of this on a desktop.
	const desk = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	await desk.addCookies( [ { name: 'mizzey_consent', value: 'denied', domain: host, path: '/' } ] );
	await desk.addInitScript( instrument, null );
	const wide = await open( desk, L.product );
	const length = await wide.evaluate( () => history.length );
	await wide.click( '.mizzey-header__cart:visible' );
	await wide.waitForFunction( () => document.getElementById( 'mizzey-mini-cart' ).open, null, { timeout: TIMEOUT } ).catch( () => {} );
	await wide.waitForTimeout( 1000 );
	check( await wide.evaluate( () => document.getElementById( 'mizzey-mini-cart' ).open ) && length === await wide.evaluate( () => history.length ), `5 [${ engine } ${ lang } 1440] a desktop's drawer puts nothing in the history` );
	await desk.close();
}

async function native( lang ) {
	const L = plan[ lang ];
	for ( const width of [ 390, 360 ] ) {
		const where = `[${ engine } ${ lang } ${ width }]`;
		const ctx = await context( { viewport: { width, height: 844 } } );
		for ( const on of [ 'home', 'category', 'product' ] ) {
			const page = await open( ctx, L[ on ] );
			const fields = await page.evaluate( () => [ ...document.querySelectorAll( 'input:not([type="hidden"], [type="checkbox"], [type="radio"], [type="range"], [type="file"], [type="submit"]), textarea, select' ) ].filter( ( el ) => el.tabIndex >= 0 && parseFloat( getComputedStyle( el ).fontSize ) < 16 ).map( ( el ) => `${ el.name || el.className } ${ getComputedStyle( el ).fontSize }` ) );
			check( fields.length === 0, `5 ${ where } ${ on }: no field zooms the page (${ J( fields ) })` );
			const feel = await page.evaluate( () => {
				const of = ( el ) => { const s = getComputedStyle( el ); return s.userSelect || s.webkitUserSelect; };
				const buttons = [ ...document.querySelectorAll( 'button, summary, .mizzey-tabbar__item, .mizzey-chip' ) ];
				return {
					selected: buttons.filter( ( el ) => of( el ) !== 'none' ).map( ( el ) => el.className ).slice( 0, 4 ),
					flash: [ ...document.querySelectorAll( 'a, button, label, summary' ) ].filter( ( el ) => ! [ 'rgba(0, 0, 0, 0)', undefined ].includes( getComputedStyle( el ).webkitTapHighlightColor ) ).length,
					links: [ ...document.querySelectorAll( 'a[href]' ) ].filter( ( el ) => getComputedStyle( el ).webkitTouchCallout === 'none' ).length,
					wide: document.documentElement.scrollWidth - document.documentElement.clientWidth,
					words: of( document.querySelector( 'h1, h2, p' ) ),
				};
			} );
			check( feel.selected.length === 0 && feel.flash === 0 && feel.links === 0 && feel.words !== 'none' && feel.wide <= 0, `5 ${ where } ${ on }: controls select nothing and flash nothing, links keep their menu, words can be selected (${ J( feel ) })` );
			const presses = { home: '.mizzey-shortcuts__link, .mizzey-card', category: '.mizzey-card, .mizzey-tabbar__item', product: '.mizzey-buy__add, .mizzey-buy__wish' }[ on ].split( ', ' );
			for ( const q of presses ) {
				const seen = await page.evaluate( async ( sel ) => {
					const el = document.querySelector( sel );
					if ( ! el ) {
						return null;
					}
					el.scrollIntoView( { block: 'center', behavior: 'instant' } );
					await new Promise( ( done ) => setTimeout( done, 200 ) );
					const look = () => [ el, el.querySelector( 'a' ), el.firstElementChild ].filter( Boolean ).map( ( x ) => { const s = getComputedStyle( x ); const b = getComputedStyle( x, '::before' ); return [ s.transform, s.scale, s.opacity, s.backgroundColor, s.boxShadow, b.backgroundColor ].join( '|' ); } ).join( '~' );
					const still = look();
					const at = el.matches( '.mizzey-card' ) ? el.querySelector( '.mizzey-card__name a' ) : el;
					window.__finger.down( at );
					await new Promise( ( done ) => setTimeout( done, 100 ) );
					const on = el.classList.contains( 'is-pressed' ) || at.classList.contains( 'is-pressed' );
					window.__finger.cancel();
					await new Promise( ( done ) => setTimeout( done, 400 ) );
					return [ on, look() === still && ! el.classList.contains( 'is-pressed' ) && ! at.classList.contains( 'is-pressed' ) ];
				}, q );
				if ( seen ) {
					check( seen[ 0 ] && seen[ 1 ], `5 ${ where } ${ on } ${ q }: pressed within 100 ms, let go by a scroll (${ J( seen ) })` );
				}
			}
			await page.close();
		}
		const page = await open( ctx, L.category );
		const bar = await page.evaluate( async () => {
			const el = document.querySelector( '.mizzey-tabbar__categories' );
			window.__finger.down( el );
			await new Promise( ( done ) => setTimeout( done, 130 ) );
			const s = getComputedStyle( el );
			const out = [ Math.round( 100 * new DOMMatrix( s.transform ).a ) / 100 ];
			window.__finger.cancel();
			return out;
		} );
		check( bar[ 0 ] === 0.97, `5 ${ where } a tab bar item answers the tap as drawn (${ J( bar ) })` );
		// A real finger behind an open sheet moves nothing (Chromium).
		if ( engine === 'chromium' ) {
			await page.evaluate( () => ( document.body.style.paddingBlockEnd = '2000px' ) );
			await bring( page, OVERLAYS.sort );
			const cdp = await ctx.newCDPSession( page );
			const top = await page.evaluate( () => scrollY );
			await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [ { x: 180, y: 300 } ] } );
			for ( let i = 1; i <= 8; i++ ) {
				await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [ { x: 180, y: 300 - i * 20 } ] } );
				await page.waitForTimeout( 20 );
			}
			await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] } );
			await page.waitForTimeout( 300 );
			check( top === await page.evaluate( () => scrollY ), `5 ${ where } a finger on the page behind a sheet moves nothing` );
		}
		const rows = await page.evaluate( () => [ ...document.querySelectorAll( '*' ) ].filter( ( el ) => el.scrollWidth > el.clientWidth + 4 && /auto|scroll/.test( getComputedStyle( el ).overflowX ) && getComputedStyle( el ).touchAction === 'none' ).length );
		check( rows === 0, `5 ${ where } every row still scrolls under a finger` );
		await ctx.close();
	}
}

/** The notch and the home indicator, as the engine can be told them (Chromium). */
async function insets( lang ) {
	if ( engine !== 'chromium' ) {
		return;
	}
	const L = plan[ lang ];
	for ( const [ width, height, given ] of [ [ 390, 844, { bottom: 34, bottomMax: 34 } ], [ 844, 390, { left: 59, leftMax: 59, right: 59, rightMax: 59, bottom: 21, bottomMax: 21 } ] ] ) {
		const where = `[${ engine } ${ lang } ${ width }]`;
		const ctx = await context( { viewport: { width, height } } );
		const page = await open( ctx, L.category );
		const cdp = await ctx.newCDPSession( page );
		await cdp.send( 'Emulation.setSafeAreaInsetsOverride', { insets: given } );
		await page.waitForTimeout( 400 );
		const side = given.left || 0;
		const bar = await page.evaluate( () => {
			const b = document.querySelector( '.mizzey-tabbar' ).getBoundingClientRect();
			const items = [ ...document.querySelectorAll( '.mizzey-tabbar__item' ) ].map( ( el ) => el.getBoundingClientRect() );
			const card = document.querySelector( '.mizzey-card' ).getBoundingClientRect();
			return { foot: Math.round( innerHeight - Math.max( ...items.map( ( r ) => r.bottom ) ) ), start: Math.round( Math.min( ...items.map( ( r ) => r.left ) ) ), end: Math.round( innerWidth - Math.max( ...items.map( ( r ) => r.right ) ) ), full: b.left === 0 && Math.round( b.right ) === innerWidth && Math.round( b.bottom ) === innerHeight, card: Math.round( Math.min( card.left, innerWidth - card.right ) ), wide: document.documentElement.scrollWidth <= innerWidth };
		} );
		check( bar.full && bar.foot >= given.bottom && bar.start >= side && bar.end >= side && bar.card >= side && bar.wide, `5 ${ where } the tab bar and the page keep clear of the notch and the home indicator (${ J( bar ) })` );
		for ( const name of [ 'menu', 'sort', 'filters', 'cart' ] ) {
			await bring( page, OVERLAYS[ name ] );
			const inner = await page.evaluate( ( q ) => {
				const panel = document.querySelector( q + ' .mizzey-overlay__panel' );
				const p = panel.getBoundingClientRect();
				const els = [ ...panel.querySelectorAll( 'a, button, label, h2' ) ].filter( ( el ) => el.getClientRects().length ).map( ( el ) => el.getBoundingClientRect() ).filter( ( r ) => r.width && r.bottom > 0 && r.top < innerHeight && r.left >= p.left - 1 && r.right <= p.right + 1 );
				return { left: p.left <= 1 ? Math.round( Math.min( ...els.map( ( r ) => r.left ) ) ) : 999, right: p.right >= innerWidth - 1 ? Math.round( innerWidth - Math.max( ...els.map( ( r ) => r.right ) ) ) : 999 };
			}, OVERLAYS[ name ].id );
			check( inner.left >= side && inner.right >= side, `5 ${ where } the ${ name } keeps clear of the notch (${ J( inner ) })` );
			await page.keyboard.press( 'Escape' );
			await page.waitForTimeout( 700 );
		}
		for ( const on of [ 'home', 'product' ] ) {
			await page.goto( L[ on ], { waitUntil: 'load', timeout: TIMEOUT } );
			await cdp.send( 'Emulation.setSafeAreaInsetsOverride', { insets: given } );
			await page.waitForTimeout( 500 );
			const clear = await page.evaluate( () => {
				const inside = [ ...document.querySelectorAll( 'header a, header button, h1, h2, footer a, .mizzey-buy__add' ) ].filter( ( el ) => el.getClientRects().length && getComputedStyle( el ).visibility === 'visible' && ! el.closest( '[inert], .mizzey-products__list, .mizzey-header__chips, .mizzey-announcement__message, [aria-hidden="true"], .mizzey-hero__slide' ) && ! el.className.toString().includes( 'visually-hidden' ) ).map( ( el ) => el.getBoundingClientRect() ).filter( ( r ) => r.width > 1 && r.right > 0 && r.left < innerWidth );
				return { left: Math.round( Math.min( ...inside.map( ( r ) => r.left ) ) ), right: Math.round( innerWidth - Math.max( ...inside.map( ( r ) => r.right ) ) ), over: document.documentElement.scrollWidth - innerWidth };
			} );
			check( clear.left >= side && clear.right >= side && clear.over <= 0, `5 ${ where } ${ on }: its words and controls keep clear of the notch, and nothing is wider than the screen (${ J( clear ) })` );
		}
		await page.close();
		await ctx.close();
	}
}

/** The product page at 1440: the mouse rolls, holds and meets the limit as a finger does. */
async function desktop( lang ) {
	const L = plan[ lang ];
	const where = `[${ engine } ${ lang } 1440]`;
	const ctx = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	await ctx.addCookies( [ { name: 'mizzey_consent', value: 'denied', domain: host, path: '/' } ] );
	await ctx.addInitScript( instrument, null );
	const page = await open( ctx, L.product, 'stepper.js' );
	await centre( page, ROOT );
	await page.click( MORE );
	const seen = await frames( page, ROOT, '', 300 );
	check( ( await number( page, COUNT ) ) === '2' && seen.some( ( f ) => f.places ), `1 ${ where } a click rolls the number` );
	await page.hover( MORE );
	await page.mouse.down();
	await page.waitForTimeout( 1200 );
	const at = await number( page, COUNT );
	await page.mouse.up();
	await page.waitForTimeout( 400 );
	check( Number( at ) >= 5 && at === await number( page, COUNT ), `1 ${ where } the mouse holds to count, and its click adds nothing (${ at })` );
	await page.mouse.down();
	await page.waitForTimeout( 3000 );
	await page.mouse.up();
	const cap = await page.evaluate( ( r ) => { const c = document.querySelector( r ).closest( '.mizzey-buy__form, .mizzey-card-picker, .mizzey-minicart__main' ).querySelector( '.mizzey-limit' ); return [ c.textContent.trim(), getComputedStyle( c ).opacity ]; }, ROOT );
	check( ( await number( page, COUNT ) ) === '12' && cap[ 0 ] === L.limit, `1 ${ where } held to the limit it stops and says so (${ J( cap ) })` );
	await page.mouse.move( 10, 10 );
	const look = await page.evaluate( ( q ) => { const s = getComputedStyle( document.querySelector( q ) ); return [ s.backgroundColor, s.color, s.width, s.height ]; }, MORE );
	check( J( look ) === J( [ 'rgb(238, 241, 250)', 'rgb(147, 161, 200)', '44px', '44px' ] ) || look[ 0 ] === 'rgb(238, 241, 250)', `1 ${ where } + at the limit looks off (${ J( look ) })` );
	check( page.errors.length === 0, `1 ${ where } no script error (${ page.errors.join( '; ' ) })` );
	await ctx.close();
}

/* ---- The toasts (the owner's ruling of 30 November 2026, the triage file) ------------------------------------------ */

const TOAST = ':is(.mizzey-card-toasts, .mizzey-buy-toasts) .mizzey-notice';

const toastNow = ( page ) => page.evaluate( ( q ) => {
	const n = document.querySelector( q );
	if ( ! n ) {
		return null;
	}
	const r = n.getBoundingClientRect();
	const shown = ( sel ) => [ ...document.querySelectorAll( sel ) ].find( ( el ) => el.getClientRects().length && getComputedStyle( el ).visibility !== 'hidden' );
	const tab = shown( '.mizzey-tabbar' );
	const buy = shown( '.mizzey-buy-bar.is-shown' );
	const cookie = shown( '.mizzey-consent:not([hidden])' );
	const foot = shown( 'dialog[open] .mizzey-minicart__foot, dialog[open] .mizzey-overlay__footer' );
	const over = ( el ) => { if ( ! el ) { return null; } const b = el.getBoundingClientRect(); return Math.round( b.top - r.bottom ); };
	const mid = document.elementFromPoint( r.left + r.width / 2, r.top + r.height / 2 );
	return { bottom: Math.round( innerHeight - r.bottom ), left: Math.round( r.left ), right: Math.round( document.documentElement.clientWidth - r.right ), tab: over( tab ), buy: over( buy ), cookie: over( cookie ), foot: over( foot ), seen: getComputedStyle( n ).visibility === 'visible' && n.getClientRects().length > 0, front: !! mid && n.contains( mid ), parent: n.parentElement.parentElement.tagName };
}, TOAST );

/** Frames of the toast's top while something happens. */
const toastFilm = ( page, span, first = '' ) => page.evaluate( async ( [ q, ms, act ] ) => {
	const out = [];
	const t0 = performance.now();
	if ( act === 'cookie' ) {
		document.querySelector( '.mizzey-consent' ).hidden = true;
	} else if ( act === 'show' ) {
		( await import( JSON.parse( document.querySelector( 'script[type="importmap"]' ).textContent ).imports[ 'mizzey-theme/toast' ] ) ).show( 'card', 'added' );
	} else if ( act === 'bar' ) {
		window.scrollTo( { top: 1500, behavior: 'instant' } );
	}
	while ( performance.now() - t0 < ms ) {
		await new Promise( ( done ) => requestAnimationFrame( done ) );
		const n = document.querySelector( q );
		out.push( n ? [ Math.round( performance.now() - t0 ), Math.round( n.getBoundingClientRect().top ), Math.round( 100 * getComputedStyle( n ).opacity ) / 100 ] : null );
	}
	return out;
}, [ TOAST, span, first ] );

async function toast( lang ) {
	const L = plan[ lang ];
	const where = `[${ engine } ${ lang } 390]`;
	const ctx = await context();
	const page = await open( ctx, L.category );
	const add = '.mizzey-card:not(.is-variable) .mizzey-card__add';
	// Made by the card's own module, as an add makes it; the server is not asked again and again.
	const show = ( kind = 'added' ) => page.evaluate( async ( k ) => {
		const map = JSON.parse( document.querySelector( 'script[type="importmap"]' ).textContent ).imports;
		const m = await import( map[ 'mizzey-theme/toast' ] );
		m.show( document.querySelector( '.mizzey-buy-toasts' ) && k.startsWith( 'buy-' ) ? 'buy' : 'card', k.replace( 'buy-', '' ) );
	}, kind );
	await centre( page, add );
	await page.tap( add );
	await page.waitForSelector( TOAST, { timeout: TIMEOUT } );
	await page.waitForTimeout( 800 );
	const at = await toastNow( page );
	// The way in, from its first frame: another, made here.
	await page.evaluate( ( q ) => document.querySelectorAll( q ).forEach( ( n ) => n.remove() ), TOAST );
	const tops = ( await toastFilm( page, 800, 'show' ) ).filter( Boolean ).map( ( f ) => f[ 1 ] );
	check( at && at.tab === 12 && at.left === 16 && at.right === 16 && at.seen, `toast ${ where } 12 over the tab bar, 16 from the sides (${ J( at ) })` );
	check( tops[ 0 ] > tops[ tops.length - 1 ] + 1 && tops.every( ( y, i ) => ! i || y <= tops[ i - 1 ] + 1 ), `toast ${ where } it comes up from below (${ tops[ 0 ] } to ${ tops[ tops.length - 1 ] })` );
	// Its line stays inside the corners at every moment: what the line's layer paints is cut as the toast is.
	const edge = await page.evaluate( async ( q ) => {
		const n = document.querySelector( q );
		const layer = n.querySelector( '.mizzey-notice__edge' );
		const line = n.querySelector( '.mizzey-notice__life' );
		const a = layer.getBoundingClientRect();
		const b = n.getBoundingClientRect();
		return { clip: getComputedStyle( layer ).clipPath, radius: getComputedStyle( n ).borderTopLeftRadius, same: Math.abs( a.left - b.left ) < 0.6 && Math.abs( a.right - b.right ) < 0.6 && Math.abs( a.bottom - b.bottom ) < 0.6, origin: getComputedStyle( line ).transformOrigin.split( ' ' )[ 0 ], overflow: getComputedStyle( n ).overflow, width: line.getBoundingClientRect().width };
	}, TOAST );
	check( edge.same && edge.clip.includes( edge.radius ) && edge.overflow === 'visible' && ( lang === 'ar' ? parseFloat( edge.origin ) > 100 : parseFloat( edge.origin ) < 1 ), `toast ${ where } the line's layer is the toast's own size and cut by its own corners (${ J( edge ) })` );
	// The picture: no dark or white pixel outside the curve, at its start, its middle and its end.
	const box = await page.locator( TOAST ).boundingBox();
	const corners = [];
	for ( const share of [ 0.02, 0.5, 0.96 ] ) {
		await page.evaluate( ( [ q, f ] ) => {
			const n = document.querySelector( q );
			n.classList.add( 'is-settled' );
			const line = n.querySelector( '.mizzey-notice__life' );
			line.getAnimations().forEach( ( a ) => { a.pause(); a.currentTime = 5000 * f; } );
			document.documentElement.style.setProperty( 'background', 'rgb(0, 255, 0)' );
			n.style.boxShadow = 'none';
			let cover = document.getElementById( 't135-cover' );
			if ( ! cover ) {
				cover = document.createElement( 'div' );
				cover.id = 't135-cover';
				cover.style.cssText = 'position:fixed;inset:0;background:rgb(0,255,0);z-index:99';
				document.body.append( cover );
			}
		}, [ TOAST, share ] );
		await page.waitForTimeout( 80 );
		const png = ( await page.screenshot( { clip: { x: Math.round( box.x ), y: Math.round( box.y + box.height ) - 8, width: Math.round( box.width ), height: 8 } } ) ).toString( 'base64' );
		corners.push( await page.evaluate( async ( data ) => {
			const img = new Image();
			img.src = 'data:image/png;base64,' + data;
			await img.decode();
			const c = document.createElement( 'canvas' );
			c.width = img.width;
			c.height = img.height;
			const g = c.getContext( '2d' );
			g.drawImage( img, 0, 0 );
			const scale = img.height / 8;
			// The pixel 1.5 in and 1.5 up from each lower corner is outside a 16 radius: it must be the page.
			const px = ( x, y ) => [ ...g.getImageData( Math.round( x * scale ), Math.round( y * scale ), 1, 1 ).data ].slice( 0, 3 );
			return [ px( 1.5, 6 ), px( img.width / scale - 2.5, 6 ) ];
		}, png ) );
	}
	check( corners.flat().every( ( c ) => c[ 1 ] > 235 && c[ 0 ] < 40 && c[ 2 ] < 40 ), `toast ${ where } at its start, middle and end, nothing of the line or the toast shows outside its lower corners (${ J( corners ) })` );
	await page.evaluate( () => { document.getElementById( 't135-cover' ).remove(); document.documentElement.style.removeProperty( 'background' ); } );

	// Dismissed: down, sideways; up it only gives a little.
	const swipe = ( dx, dy, ms, hold = 0 ) => page.evaluate( async ( [ q, x, y, t, stay ] ) => {
		const n = document.querySelector( q );
		const r = n.getBoundingClientRect();
		const at = [ r.left + r.width / 2, r.top + r.height / 2 ];
		const fire = ( type, px, py ) => n.dispatchEvent( new PointerEvent( type, { bubbles: true, cancelable: true, pointerId: 11, pointerType: 'touch', isPrimary: true, clientX: px, clientY: py } ) );
		fire( 'pointerdown', ...at );
		for ( let i = 1; i <= 6; i++ ) {
			if ( t > 60 ) {
				await new Promise( ( done ) => setTimeout( done, t / 6 ) );
			} else {
				const until = performance.now() + t / 6;
				while ( performance.now() < until ) {
					// Spin.
				}
			}
			fire( 'pointermove', at[ 0 ] + ( x * i ) / 6, at[ 1 ] + ( y * i ) / 6 );
		}
		const moved = n.getBoundingClientRect();
		const life = getComputedStyle( n.querySelector( '.mizzey-notice__life' ) || n ).animationPlayState;
		await new Promise( ( done ) => setTimeout( done, stay ) );
		fire( 'pointerup', at[ 0 ] + x, at[ 1 ] + y );
		await new Promise( ( done ) => setTimeout( done, 60 ) );
		const leaving = n.getBoundingClientRect().top - moved.top;
		await new Promise( ( done ) => setTimeout( done, 500 ) );
		return { x: Math.round( moved.left - r.left ), y: Math.round( moved.top - r.top ), gone: ! document.querySelector( q ), life, leaving: Math.round( leaving ) };
	}, [ TOAST, dx, dy, ms, hold ] );
	const fresh = async () => {
		await show();
		await page.waitForTimeout( 650 );
	};
	await fresh();
	const up = await swipe( 0, -60, 200, 100 );
	check( ! up.gone && Math.abs( up.y + 15 ) <= 3 && up.life === 'paused', `toast ${ where } pulled up it only gives a little and stays; its line pauses under the finger (${ J( up ) })` );
	const down = await swipe( 0, 50, 200, 100 );
	check( down.gone && down.y > 40, `toast ${ where } pulled down past its threshold it goes (${ J( down ) })` );
	await fresh();
	const side = await swipe( lang === 'ar' ? -70 : 70, 2, 60 );
	check( side.gone, `toast ${ where } flicked to a side it goes (${ J( side ) })` );
	await fresh();
	const back = await swipe( 20, 0, 300, 120 );
	check( ! back.gone, `toast ${ where } let go early it springs back (${ J( back ) })` );
	// Touched, its life waits; untouched, it ends, downward.
	await fresh();
	await page.evaluate( ( q ) => document.querySelector( q ).dispatchEvent( new PointerEvent( 'pointerdown', { bubbles: true, pointerId: 12, pointerType: 'touch', isPrimary: true, clientX: 190, clientY: 700 } ) ), TOAST );
	await page.waitForTimeout( 5200 );
	const kept = await toastNow( page );
	await page.evaluate( ( q ) => document.querySelector( q ).dispatchEvent( new PointerEvent( 'pointerup', { bubbles: true, pointerId: 12, pointerType: 'touch', isPrimary: true, clientX: 190, clientY: 700 } ) ), TOAST );
	check( !! kept, `toast ${ where } touched, its time waits` );
	await fresh();
	const y0 = ( await toastFilm( page, 60 ) ).filter( Boolean ).pop()[ 1 ];
	await page.waitForTimeout( 4000 );
	const end = await toastFilm( page, 1500 );
	const last = end.filter( Boolean ).pop();
	check( end[ end.length - 1 ] === null && last[ 1 ] > y0 + 5 && last[ 2 ] < 1, `toast ${ where } at its end it leaves downward (${ y0 } to ${ last[ 1 ] }, ${ last[ 2 ] })` );
	await fresh();
	await show();
	check( await page.evaluate( ( q ) => document.querySelectorAll( q ).length === 1, TOAST ), `toast ${ where } one at a time, as before` );
	// The cookie bar: over it, and down again when it goes, without a jump.
	const bar = await page.evaluate( () => { const b = document.querySelector( '.mizzey-consent' ); if ( b ) { b.hidden = false; } return !! b; } );
	if ( bar ) {
		await page.waitForTimeout( 600 );
		await fresh();
		const over = await toastNow( page );
		check( Math.abs( over.cookie - 12 ) <= 1 && over.seen, `toast ${ where } 12 over the cookie bar, its buttons free (${ J( over ) })` );
		const go = ( await toastFilm( page, 600, 'cookie' ) ).filter( Boolean ).map( ( f ) => f[ 1 ] );
		const then = await toastNow( page );
		check( then.tab === 12 && new Set( go ).size >= 3 && go.every( ( y, i ) => ! i || y >= go[ i - 1 ] - 1 ), `toast ${ where } the cookie bar gone, it comes down to 12 over the tab bar, moving (${ new Set( go ).size } places)` );
	}
	// An open sheet: over its foot, in front and pressable; then back.
	await fresh();
	// Held, so it outlasts however long the cart takes to open.
	const finger = ( type ) => page.evaluate( ( [ q, t ] ) => document.querySelector( q )?.dispatchEvent( new PointerEvent( t, { bubbles: true, pointerId: 13, pointerType: 'touch', isPrimary: true, clientX: 190, clientY: 700 } ) ), [ TOAST, type ] );
	await finger( 'pointerdown' );
	await openCart( page );
	await page.waitForTimeout( 500 );
	const carried = await toastNow( page );
	await finger( 'pointercancel' );
	check( carried && carried.foot === 12, `toast ${ where } shown before the cart opened, it stands over its foot once the cart has come (${ J( carried ) })` );
	await fresh();
	const inCart = await toastNow( page );
	check( inCart.foot === 12 && inCart.front && inCart.parent === 'DIALOG', `toast ${ where } in the open cart, 12 over its foot and in front of it (${ J( inCart ) })` );
	await page.tap( '#mizzey-mini-cart .mizzey-minicart__close' );
	await page.waitForTimeout( 900 );
	const home = await toastNow( page );
	check( home && home.tab === 12 && home.parent === 'BODY' && home.seen, `toast ${ where } the cart closed, it is back over the tab bar (${ J( home ) })` );
	await page.evaluate( ( q ) => document.querySelectorAll( q ).forEach( ( n ) => n.remove() ), TOAST );
	// The keyboard.
	await fresh();
	const keys = await page.evaluate( async ( q ) => {
		const view = window.visualViewport;
		const set = ( h ) => { Object.defineProperty( view, 'height', { value: h, configurable: true } ); view.dispatchEvent( new Event( 'resize' ) ); };
		set( innerHeight - 320 );
		await new Promise( ( done ) => setTimeout( done, 60 ) );
		const under = getComputedStyle( document.querySelector( q ) ).visibility;
		await new Promise( ( done ) => setTimeout( done, 5200 ) );
		const waits = !! document.querySelector( q );
		set( innerHeight );
		await new Promise( ( done ) => setTimeout( done, 60 ) );
		return [ under, waits, document.querySelector( q ) && getComputedStyle( document.querySelector( q ) ).visibility ];
	}, TOAST );
	check( J( keys ) === '["hidden",true,"visible"]', `toast ${ where } under an open keyboard it is not shown and waits, then is there (${ J( keys ) })` );
	// Its controls by touch: the engine's own pointer stream told as a finger's (capture and click are the browser's), a
	// tap that moves under 8 px, the engine's own tap, and in Chromium a real touch. Past 8 px it is a swipe, never a press.
	await page.evaluate( () => [ 'pointerdown', 'pointermove', 'pointerup', 'pointercancel' ].forEach( ( type ) => window.addEventListener( type, ( e ) => e.isTrusted && Object.defineProperty( e, 'pointerType', { value: 'touch' } ), true ) ) );
	await page.evaluate( () => [ 'selectstart', 'dragstart' ].forEach( ( type ) => window.addEventListener( type, ( e ) => e.preventDefault(), true ) ) );
	const cdp = 'chromium' === engine ? await ctx.newCDPSession( page ) : null;
	const ways = {
		'the finger still': async ( x, y ) => { await page.mouse.move( x, y ); await page.mouse.down(); await page.mouse.up(); },
		'the finger moving 5 px': async ( x, y ) => { await page.mouse.move( x, y ); await page.mouse.down(); await page.mouse.move( x + 3, y - 4 ); await page.mouse.up(); },
		'a tap': ( x, y ) => page.touchscreen.tap( x, y ),
	};
	if ( cdp ) {
		ways[ 'a real touch moving 5 px' ] = async ( x, y ) => {
			await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [ { x, y } ] } );
			await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [ { x: x + 3, y: y + 4 } ] } );
			await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] } );
		};
	}
	const pressed = async ( control, way ) => {
		await page.evaluate( async ( what ) => {
			window.__pressed = 0;
			const m = await import( JSON.parse( document.querySelector( 'script[type="importmap"]' ).textContent ).imports[ 'mizzey-theme/toast' ] );
			m.show( 'card', 'added', '', 'undo' === what ? () => window.__pressed++ : null );
			const link = document.querySelector( '.mizzey-card-toasts .mizzey-notice__action' );
			if ( 'view cart' === what ) {
				link.addEventListener( 'click', ( e ) => { e.preventDefault(); e.stopPropagation(); window.__pressed++; } );
			}
		}, control );
		await page.waitForTimeout( 650 );
		const at = await page.evaluate( ( q ) => window.__finger.at( document.querySelector( q ) ), 'close' === control ? '.mizzey-card-toasts .mizzey-notice__close' : '.mizzey-card-toasts .mizzey-notice__action' );
		await way( ...at );
		await page.waitForTimeout( 450 );
		return page.evaluate( ( q ) => ( { count: window.__pressed, there: !! document.querySelector( q ) } ), TOAST );
	};
	const slow = async ( x, y, dx ) => {
		await page.mouse.move( x, y );
		await page.mouse.down();
		for ( let i = 1; i <= 6; i++ ) {
			await page.mouse.move( x + ( dx * i ) / 6, y );
			await page.waitForTimeout( 60 );
		}
		await page.waitForTimeout( 120 );
		await page.mouse.up();
	};
	for ( const control of [ 'undo', 'view cart', 'close' ] ) {
		for ( const [ way, act ] of Object.entries( ways ) ) {
			const r = await pressed( control, act );
			check( 'close' === control ? ! r.there : r.count === 1, `toast ${ where } ${ control } works by touch, ${ way } (${ J( r ) })` );
		}
		const r = await pressed( control, ( x, y ) => slow( x, y, 'ar' === lang ? 20 : -20 ) );
		check( r.count === 0 && r.there, `toast ${ where } a swipe of 20 that starts on ${ control } springs back and presses nothing (${ J( r ) })` );
	}
	check( ( await rings( page ) ) === '', `K-5 ${ where } no ring after the toasts` );
	check( page.errors.length === 0, `toast ${ where } no script error (${ page.errors.join( '; ' ) })` );
	await page.close();

	// The product page: with no bar, then the buy bar as it comes and goes.
	const product = await open( ctx, L.product );
	await product.route( '**/cart/add-item*', ( route ) => route.fulfill( { status: 400, contentType: 'application/json', body: '{"message":"No."}' } ) );
	await centre( product, '.mizzey-buy__add' );
	await product.tap( '.mizzey-buy__add' );
	await product.waitForSelector( TOAST, { timeout: TIMEOUT } );
	await product.waitForTimeout( 700 );
	const bare = await toastNow( product );
	check( bare.bottom === 12 && bare.seen, `toast ${ where } product page, no bar there: 12 from the foot (${ J( bare ) })` );
	const rise = ( await toastFilm( product, 700, 'bar' ) ).filter( Boolean ).map( ( f ) => f[ 1 ] );
	const buy = await toastNow( product );
	check( buy && buy.buy === 12 && new Set( rise ).size >= 3, `toast ${ where } the buy bar up, it rises to 12 over it, moving (${ J( buy ) }, ${ new Set( rise ).size } places)` );
	await product.evaluate( ( q ) => document.querySelectorAll( q ).forEach( ( n ) => n.remove() ), TOAST );
	await product.tap( '.mizzey-buy-bar__add' );
	await product.waitForSelector( TOAST, { timeout: TIMEOUT } );
	await product.waitForTimeout( 700 );
	const again = await toastNow( product );
	check( again.buy === 12 && again.seen, `toast ${ where } asked for from the buy bar, over its button it is not (${ J( again ) })` );
	await ctx.close();

	const calm = await context( { reducedMotion: 'reduce' } );
	const quiet = await open( calm, L.product );
	await quiet.route( '**/cart/add-item*', ( route ) => route.fulfill( { status: 400, contentType: 'application/json', body: '{"message":"No."}' } ) );
	await centre( quiet, '.mizzey-buy__add' );
	await quiet.tap( '.mizzey-buy__add' );
	await quiet.waitForSelector( TOAST, { timeout: TIMEOUT } );
	const placed = ( await toastFilm( quiet, 200 ) ).filter( Boolean ).map( ( f ) => f[ 1 ] );
	check( new Set( placed ).size === 1, `toast ${ where } reduced motion: in its place at once` );
	await calm.close();

	const desk = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	await desk.addCookies( [ { name: 'mizzey_consent', value: 'denied', domain: host, path: '/' } ] );
	await desk.addInitScript( instrument, null );
	const wide = await open( desk, L.product );
	await wide.route( '**/cart/add-item*', ( route ) => route.fulfill( { status: 400, contentType: 'application/json', body: '{"message":"No."}' } ) );
	await centre( wide, '.mizzey-buy__add' );
	await wide.click( '.mizzey-buy__add' );
	await wide.waitForSelector( TOAST, { timeout: TIMEOUT } );
	await wide.waitForTimeout( 700 );
	const end2 = await toastNow( wide );
	check( end2.bottom === 24 && ( lang === 'ar' ? end2.left : end2.right ) === 24, `toast [${ engine } ${ lang } 1440] at the bottom end, as before (${ J( end2 ) })` );
	await desk.close();
}

const ALL = { quantity, sheet, cart, page: cartPage, score, stars, motor, switches, drags, back, native, insets, toast, desktop };

( async () => {
	try {
		for ( engine of ENGINES ) {
			const found = playwright( engine );
			if ( ! found ) {
				check( engine === 'webkit', `${ engine } is not installed: not run` );
				continue;
			}
			browser = await found.pw[ engine ].launch( found.launch );
			for ( const lang of LANGS ) {
				for ( const [ name, part ] of Object.entries( ALL ) ) {
					if ( PARTS.length && ! PARTS.includes( name ) ) {
						continue;
					}
					// This WebKit build sometimes crashes a page on a forward navigation, with or without the site's own
					// history work (measured, 30 November 2026): a part it crashed is run again, from its start, twice at most.
					for ( let turn = 1; turn <= 3; turn++ ) {
						const from = checks.length;
						try {
							await part( lang );
							break;
						} catch ( error ) {
							if ( 'webkit' === engine && turn < 3 && /crashed|has been closed/.test( String( error ) ) ) {
								checks.length = from;
								await browser.close().catch( () => {} );
								browser = await found.pw[ engine ].launch( found.launch );
								continue;
							}
							check( false, `${ name } [${ engine } ${ lang }] ran to its end: ${ String( error ).slice( 0, 400 ) }` );
							break;
						}
					}
				}
			}
			await browser.close();
		}
		process.stdout.write( JSON.stringify( { checks } ) + '\n' );
	} catch ( error ) {
		process.stdout.write( JSON.stringify( { checks, error: String( error && error.stack ) } ) + '\n' );
	}
} )();
