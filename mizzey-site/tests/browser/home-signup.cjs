#!/usr/bin/env node
/**
 * The home page's sign-up in a real browser (spec 066, slice 5; AC-3, HOME-09). Driven by t119, which prepares the
 * runtime and passes a JSON plan as the only argument; prints one JSON object: { checks, shots, signedUp }.
 *
 * In Chromium and WebKit, at 390 wide (a phone, touch) and 1440, in English and Arabic, on a page with the section:
 *
 * - the section as C1-Home-Phone, C1-Home-Desktop and C1-Home-Phone-Arabic measure it (frame A2): paddings, corners,
 *   the field, the box and the button, the gaps between them, the type sizes; the page never scrolls sideways;
 * - focus on the field: the edge turns Indigo and the 2 px line draws;
 * - an address that is not one (frame C2): the red ring and icon, the words in Ink saying how to fix it, 8 under the
 *   field, the box moved down by that line (28, or 30 with Arabic's taller line, as C1-Home-Phone-Arabic draws it), the focus on the field;
 * - the busy button while the server has not answered (the answer is held back here): the i-dot loader inside the
 *   button, its width unchanged, and no success shown yet;
 * - the success (frame C2): it replaces the form at the same height, nothing below moves, the focus is on the message,
 *   which names the address, without a ring;
 * - the letter's motion, frozen and moved to its moments: it starts as the field, with the address where the field
 *   shows it; the open flap is under the letter and the closed flap over it; the seal is on top; the words above are
 *   never covered on a phone; the height never changes; at the end nothing is left running and the state is the one
 *   reduced motion shows; a hidden tab ends it at once; it counts as no layout shift; its script is asked for only when
 *   the field gets the focus;
 * - when the site sends no welcome, the message claims none;
 * - two sections on one page share no id, and one's answer leaves the other alone;
 * - a second sign-up of the same address gets the same message;
 * - with JavaScript off, the same states come back from the server;
 * - the leave link opens the Arabic page, and its button leaves the list.
 *
 * Playwright is test tooling on the developer's machine, not a dependency of the site (see _theme-preview.cjs).
 */

const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright } = require( './_theme-preview.cjs' );

const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const checks = [];
const shots = [];
const signedUp = {};
const check = ( ok, what ) => checks.push( { ok: !! ok, what } );
const near = ( a, b, tolerance = 1 ) => typeof a === 'number' && Math.abs( a - b ) <= tolerance;
const TIMEOUT = 60000;
const INDIGO = 'rgb(38, 59, 115)';
const DANGER = 'rgb(205, 41, 73)';
const INK = 'rgb(30, 30, 30)';

/** The board's numbers (frame A2), per width; the Arabic type is Tajawal's larger sizes. */
const BOARD = {
	390: { padBlock: 24, padInline: 16, corner: 24, width: 358, field: 48, button: 52, box: 24, textToLabel: 16, labelToField: 8, fieldToBox: 8, boxToButton: 12, errorLine: { en: 28, ar: 32 }, h2: { en: 25, ar: 26 } },
	1440: { padBlock: 56, padInline: 56, corner: 24, width: 1272, field: 56, button: 56, box: 24, labelToField: 8, fieldToBox: 8, fieldToButton: 12, errorLine: { en: 28, ar: 32 }, height: { en: 248, ar: 250 }, h2: { en: 39, ar: 40 } },
};

async function measure( page ) {
	return page.evaluate( () => {
		const s = document.querySelector( '.mizzey-signup' );
		const r = ( el ) => el.getBoundingClientRect();
		const q = ( sel ) => s.querySelector( sel );
		const cs = getComputedStyle( s );
		const footer = document.querySelector( 'footer' );
		return {
			top: r( s ).top + scrollY,
			height: r( s ).height,
			width: r( s ).width,
			padBlock: parseFloat( cs.paddingTop ),
			padInline: parseFloat( cs.paddingInlineStart ),
			corner: parseFloat( cs.borderTopLeftRadius ),
			h2: parseFloat( getComputedStyle( q( '.mizzey-signup__heading' ) ).fontSize ),
			text: r( q( '.mizzey-signup__text' ) ),
			label: r( q( '.mizzey-signup__label' ) ),
			field: r( q( '.mizzey-signup__input' ) ),
			fieldRadius: parseFloat( getComputedStyle( q( '.mizzey-signup__input' ) ).borderTopLeftRadius ),
			fieldFont: parseFloat( getComputedStyle( q( '.mizzey-signup__input' ) ).fontSize ),
			fieldShadow: getComputedStyle( q( '.mizzey-signup__input' ) ).boxShadow,
			fieldOutline: getComputedStyle( q( '.mizzey-signup__input' ) ).outlineStyle,
			line: getComputedStyle( q( '.mizzey-signup__line' ) ).transform,
			lineColour: getComputedStyle( q( '.mizzey-signup__line' ) ).backgroundColor,
			box: r( q( '.mizzey-signup__optin' ) ),
			consent: r( q( '.mizzey-signup__consent' ) ),
			button: r( q( '.mizzey-signup__button' ) ),
			error: q( '.mizzey-signup__error' ).hidden ? null : r( q( '.mizzey-signup__error' ) ),
			errorText: q( '.mizzey-signup__error-text' ).textContent.trim(),
			errorColour: getComputedStyle( q( '.mizzey-signup__error' ) ).color,
			errorIcon: q( '.mizzey-signup__error-icon' ) ? getComputedStyle( q( '.mizzey-signup__error-icon' ) ).color : '',
			errorAnimation: getComputedStyle( q( '.mizzey-signup__error' ) ).animationName,
			invalid: q( '.mizzey-signup__input' ).getAttribute( 'aria-invalid' ),
			done: q( '.mizzey-signup__done' ).hidden ? null : r( q( '.mizzey-signup__done' ) ),
			doneText: q( '.mizzey-signup__done-words' ).textContent.replace( /\s+/g, ' ' ).trim(),
			formVisible: getComputedStyle( q( '.mizzey-signup__form' ) ).visibility,
			formShowing: [ ...q( '.mizzey-signup__form' ).querySelectorAll( '*' ) ].filter( ( el ) => getComputedStyle( el ).visibility === 'visible' && r( el ).width > 0 ).length,
			focus: document.activeElement === q( '.mizzey-signup__done' ) ? 'done' : document.activeElement === q( '.mizzey-signup__input' ) ? 'field' : ( document.activeElement && document.activeElement.className ) || '',
			below: footer ? r( footer ).top + scrollY : null,
			sideways: document.documentElement.scrollWidth > document.documentElement.clientWidth + 1,
			dir: getComputedStyle( s ).direction,
		};
	} );
}

const LETTER = [ 'letter', 'stage', 'ground', 'back', 'flap-open', 'sheet', 'paper', 'pocket', 'flap', 'seal', 'done-words', 'done-title', 'done-text' ];

/** Holds every movement laid over a sign-up at its start, so a check can move it to a moment instead of waiting. */
async function hold( context ) {
	await context.addInitScript( () => {
		window.mizzeyHeld = [];
		const animate = Element.prototype.animate;
		Element.prototype.animate = function ( ...given ) {
			const animation = animate.apply( this, given );
			if ( this.closest( '.mizzey-signup' ) ) {
				animation.pause();
				window.mizzeyHeld.push( animation );
			}
			return animation;
		};
	} );
}

const seek = ( page, ms ) => page.evaluate( ( at ) => window.mizzeyHeld.forEach( ( animation ) => ( animation.currentTime = at ) ), ms );
const finish = ( page ) => page.evaluate( async () => {
	window.mizzeyHeld.forEach( ( animation ) => animation.finish() );
	await new Promise( ( next ) => setTimeout( next ) );
} );
/** The script's movements still on the section (not the stylesheet's own animations). */
const running = ( page ) => page.evaluate( () => document.querySelector( '.mizzey-signup' ).getAnimations( { subtree: true } ).filter( ( a ) => a.constructor === Animation ).length );

/** The settled state: where every part is in the panel, and how it shows. */
const settled = ( page ) => page.evaluate( ( parts ) => {
	const s = document.querySelector( '.mizzey-signup' );
	const panel = s.getBoundingClientRect();
	return JSON.stringify( parts.map( ( name ) => {
		const el = s.querySelector( `.mizzey-signup__${ name }` );
		const r = el.getBoundingClientRect();
		const cs = getComputedStyle( el );
		return [ name, Math.round( ( r.left - panel.left ) * 2 ) / 2, Math.round( ( r.top - panel.top ) * 2 ) / 2, Math.round( r.width * 2 ) / 2, Math.round( r.height * 2 ) / 2, cs.visibility, cs.opacity, cs.transform, cs.translate, cs.rotate, cs.scale ];
	} ) );
}, LETTER );

/** The letter's layers under a point given from its drawing (x, y of 172 by 116), from the nearest to the eye. */
const layersAt = ( page, name, x, y ) => page.evaluate( ( [ part, dx, dy ] ) => {
	const r = document.querySelector( `.mizzey-signup__${ part }` ).getBoundingClientRect();
	const layers = [ 'paper', 'back', 'flap-open', 'pocket', 'flap', 'seal' ];
	const hit = document.elementsFromPoint( r.left + r.width * dx, r.top + dy ).map( ( el ) => layers.find( ( layer ) => el.closest( `.mizzey-signup__${ layer }` ) ) ).filter( Boolean );
	return [ ...new Set( hit ) ];
}, [ name, x, y ] );
const over = ( layers, a, b ) => layers.includes( a ) && layers.includes( b ) && layers.indexOf( a ) < layers.indexOf( b );

/** Answers the form without the server, so a check of the page alone spends no sign-up. */
async function answerWith( page, answer ) {
	await page.route( '**/mizzey/v1/signup/token', ( route ) => route.fulfill( { json: { token: 'held' } } ) );
	await page.route( /mizzey\/v1\/signup(\?|$)/, ( route ) => route.fulfill( { json: answer } ) );
}

/** The form's token is refused within its first seconds (Security\SignupCheck), as a script would send it: wait them out. */
async function ripe( page ) {
	const age = await page.evaluate( () => performance.now() );
	await page.waitForTimeout( Math.max( 0, 3500 - age ) );
}

/** Without JavaScript the page's age is counted from when its load resolved (the form was rendered before that): wait out what is left of the 3.5 s. */
const ripeSince = ( page, since ) => page.waitForTimeout( Math.max( 0, 3500 - ( Date.now() - since ) ) );

async function press( page, touch, selector ) {
	const target = page.locator( selector );
	if ( touch ) {
		await target.tap();
	} else {
		await target.click();
	}
}

async function shoot( page, name ) {
	const file = path.join( plan.shots, `t119-${ name }.png` );
	await page.locator( '.mizzey-signup' ).screenshot( { path: file } ).catch( () => {} );
	shots.push( file );
}

async function run( engineName, engine ) {
	// The cached page is answered by this script, not by the server, and Chromium lets no such page load files from this
	// machine (its local network check, for a store on a name that is not localhost): that one check is off here.
	const browser = await engine.launch( engineName === 'chromium' ? { ...playwright.launch, args: [ '--disable-features=LocalNetworkAccessChecks' ] } : { headless: true } );
	const ends = {};
	for ( const width of [ 390, 1440 ] ) {
		for ( const lang of [ 'en', 'ar' ] ) {
			const where = `${ engineName } ${ width } ${ lang }`;
			const touch = width === 390;
			const b = BOARD[ width ];
			const context = await browser.newContext( { viewport: { width, height: 900 }, hasTouch: touch, isMobile: touch && engineName === 'chromium' } );
			await hold( context );
			const page = await context.newPage();
			const asked = [];
			page.on( 'request', ( request ) => request.url().includes( '/assets/signup-letter.js' ) && asked.push( request.url() ) );
			await page.addInitScript( () => {
				window.mizzeyShift = 0;
				try {
					new PerformanceObserver( ( list ) => list.getEntries().forEach( ( entry ) => entry.sources.some( ( s ) => s.node && s.node.parentElement && s.node.parentElement.closest( '.mizzey-signup' ) ) && ( window.mizzeyShift += entry.value ) ) ).observe( { type: 'layout-shift', buffered: true } );
				} catch ( error ) {
					// WebKit reports no layout shifts.
				}
			} );
			await page.goto( plan[ lang ], { waitUntil: 'load', timeout: TIMEOUT } );
			await page.locator( '.mizzey-signup' ).scrollIntoViewIfNeeded();
			await page.waitForTimeout( 300 );

			// ---- A2, as the board measures it -----------------------------------------------------------------------
			const a = await measure( page );
			check( ! a.sideways, `K-1 [${ where }] the page does not scroll sideways` );
			check( lang === 'ar' ? a.dir === 'rtl' : a.dir === 'ltr', `K-2 [${ where }] the section reads ${ lang === 'ar' ? 'right to left' : 'left to right' }` );
			check( near( a.padBlock, b.padBlock ) && near( a.padInline, b.padInline ) && near( a.corner, b.corner ) && near( a.width, b.width ), `K-1 [${ where }] panel: padding ${ a.padBlock }/${ a.padInline } (board ${ b.padBlock }/${ b.padInline }), corner ${ a.corner } (24), width ${ a.width } (${ b.width })` );
			check( near( a.h2, b.h2[ lang ], 0.6 ), `K-1 [${ where }] heading ${ a.h2 } px (board ${ b.h2[ lang ] })` );
			check( near( a.field.height, b.field ) && a.fieldRadius >= a.field.height / 2 && a.fieldFont >= 16, `K-1 [${ where }] field ${ a.field.height } high (board ${ b.field }), a pill (radius ${ a.fieldRadius }), type ${ a.fieldFont } px (16 or more, so a phone does not zoom)` );
			check( near( a.button.height, b.button ), `K-1 [${ where }] button ${ a.button.height } high (board ${ b.button })` );
			check( near( a.box.height, b.box ) && near( a.box.width, b.box ) && a.consent.height >= 44, `K-1 [${ where }] the optional box is ${ a.box.width } x ${ a.box.height } (24) on a row ${ a.consent.height } high (44 or more)` );
			check( near( a.field.top - a.label.bottom, b.labelToField ) && near( a.consent.top - a.field.bottom, b.fieldToBox ), `K-1 [${ where }] label to field ${ ( a.field.top - a.label.bottom ).toFixed( 1 ) } (8), field to box ${ ( a.consent.top - a.field.bottom ).toFixed( 1 ) } (8)` );
			if ( width === 390 ) {
				check( near( a.label.top - a.text.bottom, b.textToLabel ) && near( a.button.top - a.consent.bottom, b.boxToButton ) && near( a.button.width, a.field.width ), `K-1 [${ where }] line to label ${ ( a.label.top - a.text.bottom ).toFixed( 1 ) } (16), box to button ${ ( a.button.top - a.consent.bottom ).toFixed( 1 ) } (12), the button as wide as the field` );
			} else {
				const gap = lang === 'ar' ? a.field.left - a.button.right : a.button.left - a.field.right;
				check( near( gap, b.fieldToButton ) && near( a.button.top, a.field.top ) && near( a.height, b.height[ lang ], 2 ), `K-1 [${ where }] the button beside the field, ${ gap.toFixed( 1 ) } apart (12), on its row; panel ${ a.height } high (${ b.height[ lang ] })` );
			}
			await shoot( page, `${ engineName }-${ width }-${ lang }-a2` );

			// ---- Focus: the edge turns Indigo and the line draws ----------------------------------------------------
			const askedBefore = asked.length;
			await press( page, touch, '.mizzey-signup__input' );
			await page.waitForTimeout( 600 );
			check( askedBefore === 0 && asked.length === 1, `K-6 [${ where }] the letter's script is asked for once, when the field gets the focus (${ askedBefore } before, ${ asked.length } after)` );
			const f = await measure( page );
			check( f.fieldShadow.includes( INDIGO ) && /matrix\(1, 0, 0, 1/.test( f.line ) && f.lineColour === INDIGO && f.fieldOutline === 'none', `C1-Motion [${ where }] focus: the edge turns Indigo and the 2 px line draws, with no second ring (${ f.line }, outline ${ f.fieldOutline })` );

			// ---- C2, invalid -----------------------------------------------------------------------------------------
			await page.fill( '.mizzey-signup__input', 'sara@example' );
			await press( page, touch, '.mizzey-signup__button' );
			await page.waitForTimeout( 400 );
			const e = await measure( page );
			const words = lang === 'ar' ? 'اكتب بريدًا إلكترونيًا مثل name@example.com.' : 'Enter an email address like name@example.com.';
			check( e.error && e.errorText === words && e.invalid === 'true' && e.focus === 'field', `HOME-09 [${ where }] invalid: the words say how to fix it ("${ e.errorText }"), the field is marked invalid and has the focus (${ e.focus })` );
			check( e.fieldShadow.includes( DANGER ) && e.errorIcon === DANGER && e.errorColour === INK, `C2 [${ where }] invalid: red ring and icon, the words in Ink (${ e.errorColour })` );
			check( e.error && near( e.error.top - e.field.bottom, 8 ) && near( e.consent.top - a.consent.top, b.errorLine[ lang ] ), `C2 [${ where }] the message sits 8 under the field (${ e.error ? ( e.error.top - e.field.bottom ).toFixed( 1 ) : '-' }) and the box moves down by its line (${ ( e.consent.top - a.consent.top ).toFixed( 1 ) }, board ${ b.errorLine[ lang ] })` );
			check( e.errorAnimation !== 'mizzey-nudge' && ! e.done, `C1-Motion [${ where }] the message fades in, nothing shakes, and nothing claims success` );
			await shoot( page, `${ engineName }-${ width }-${ lang }-invalid` );

			// ---- Busy, then success ----------------------------------------------------------------------------------
			const email = `${ plan.tag }-${ engineName }-${ width }-${ lang }@example.com`;
			let release;
			const held = new Promise( ( done ) => ( release = done ) );
			await page.route( '**/mizzey/v1/signup**', async ( route ) => {
				await held;
				await route.continue();
			} );
			await page.fill( '.mizzey-signup__input', email );
			if ( width === 1440 && lang === 'en' ) {
				await press( page, touch, '.mizzey-signup__optin' );
			}
			const before = await measure( page );
			const inset = await page.evaluate( () => parseFloat( getComputedStyle( document.querySelector( '.mizzey-signup__input' ) ).paddingInlineStart ) );
			const keyboard = width === 1440 && lang === 'ar';
			await ripe( page );
			if ( keyboard ) {
				await page.press( '.mizzey-signup__input', 'Enter' );
			} else {
				await press( page, touch, '.mizzey-signup__button' );
			}
			await page.waitForTimeout( 800 );
			const busy = await page.evaluate( () => {
				const button = document.querySelector( '.mizzey-signup__button' );
				const loader = button.querySelector( '.mizzey-loader' );
				const r = ( el ) => el.getBoundingClientRect();
				return {
					busy: button.getAttribute( 'aria-busy' ),
					width: r( button ).width,
					inside: !! loader && r( loader ).left >= r( button ).left && r( loader ).right <= r( button ).right && r( loader ).top >= r( button ).top && r( loader ).bottom <= r( button ).bottom,
					dots: loader ? loader.querySelectorAll( '.mizzey-loader__dot' ).length : 0,
					done: ! document.querySelector( '.mizzey-signup__done' ).hidden,
				};
			} );
			check( busy.busy === 'true' && busy.dots === 3 && busy.inside && near( busy.width, before.button.width ) && ! busy.done, `C1-Motion [${ where }] busy: the i-dot loader inside the button (${ busy.dots } dots, inside ${ busy.inside }), width kept ${ busy.width } (${ before.button.width }), no success before the server answers` );
			await shoot( page, `${ engineName }-${ width }-${ lang }-busy` );
			await page.evaluate( () => ( window.mizzeyShift = 0 ) );
			release();
			await page.locator( '.mizzey-signup__done' ).waitFor( { state: 'visible', timeout: TIMEOUT } );
			signedUp[ email ] = lang;

			// ---- The letter's motion, moment by moment ---------------------------------------------------------------
			await page.waitForTimeout( 700 );
			const started = await page.evaluate( () => ( { movements: window.mizzeyHeld.length, focus: document.activeElement.className, words: document.querySelector( '.mizzey-signup__done-text' ).textContent } ) );
			check( started.movements > 30 && started.focus === 'mizzey-signup__done' && started.words.includes( email ), `HOME-09 [${ where }] the message is written and has the focus before anything has moved (${ started.movements } movements held at their start)` );
			const heights = [];
			const at = async ( ms ) => {
				await seek( page, ms );
				const state = await measure( page );
				heights.push( state.height );
				return state;
			};
			const parts = () => page.evaluate( () => {
				const r = ( name ) => document.querySelector( `.mizzey-signup__${ name }` ).getBoundingClientRect().toJSON();
				const address = document.querySelector( '.mizzey-signup__paper-address' );
				const text = document.createRange();
				text.selectNodeContents( address );
				return { paper: r( 'paper' ), words: r( 'words' ), field: r( 'input' ), text: text.getBoundingClientRect().left, size: parseFloat( getComputedStyle( address ).fontSize ), dir: getComputedStyle( address ).direction, radius: parseFloat( getComputedStyle( document.querySelector( '.mizzey-signup__paper' ) ).borderTopLeftRadius ) };
			} );
			await at( 0 );
			const first = await parts();
			check( [ 'left', 'top', 'width', 'height' ].every( ( side ) => near( first.paper[ side ], first.field[ side ] ) ) && near( first.radius, first.field.height / 2 ), `HOME-09 [${ where }] the letter starts as the field: ${ [ 'left', 'top', 'width', 'height' ].map( ( side ) => `${ side } ${ first.paper[ side ].toFixed( 1 ) } (${ first.field[ side ].toFixed( 1 ) })` ).join( ', ' ) }, radius ${ first.radius }` );
			check( near( first.text, first.field.left + inset ) && near( first.size, before.fieldFont, 0.1 ) && first.dir === 'ltr', `HOME-09 [${ where }] its address starts where the field shows it, left to right (${ first.text.toFixed( 1 ) } of ${ ( first.field.left + inset ).toFixed( 1 ) }, ${ first.size } px)` );
			if ( width === 390 ) {
				const clear = [];
				for ( const ms of [ 320, 480, 700, 900, 1060, 1330 ] ) {
					await at( ms );
					const now = await parts();
					clear.push( now.paper.top - now.words.bottom );
				}
				check( Math.min( ...clear ) >= 4, `HOME-09 [${ where }] the letter never covers the words above it (clear by ${ Math.min( ...clear ).toFixed( 1 ) } or more)` );
			}
			await page.locator( '.mizzey-signup' ).scrollIntoViewIfNeeded();
			await at( 1330 );
			const open = await layersAt( page, 'paper', 0.5, 8 );
			check( over( open, 'paper', 'flap-open' ) && ! open.includes( 'flap' ), `HOME-09 [${ where }] while the letter slips in, the open flap is under it (${ open.join( ' over ' ) })` );
			await at( 1600 );
			const inside = await layersAt( page, 'back', 0.5, 100 );
			check( over( inside, 'pocket', 'paper' ) && over( inside, 'paper', 'back' ), `HOME-09 [${ where }] the letter is inside: the pocket over it, the back under it (${ inside.join( ' over ' ) })` );
			await at( 1734 );
			check( await page.evaluate( () => [ 'flap-open', 'flap' ].map( ( name ) => getComputedStyle( document.querySelector( `.mizzey-signup__${ name }` ) ).visibility ).join() ) === 'visible,hidden', `HOME-09 [${ where }] until it is upright the flap is the one behind the letter` );
			await at( 1736 );
			check( await page.evaluate( () => [ 'flap-open', 'flap' ].map( ( name ) => getComputedStyle( document.querySelector( `.mizzey-signup__${ name }` ) ).visibility ).join() ) === 'hidden,visible', `HOME-09 [${ where }] past upright it is the one in front` );
			await at( 1922 );
			const closed = await layersAt( page, 'back', 0.5, 40 );
			check( over( closed, 'flap', 'paper' ) && ! closed.includes( 'flap-open' ), `HOME-09 [${ where }] the closed flap is over the letter (${ closed.join( ' over ' ) })` );
			await at( 2500 );
			const sealed = await layersAt( page, 'seal', 0.5, 20 );
			check( over( sealed, 'seal', 'flap' ) && over( sealed, 'flap', 'pocket' ) && ! sealed.includes( 'paper' ), `HOME-09 [${ where }] the seal is on top of the flap (${ sealed.join( ' over ' ) })` );
			await shoot( page, `${ engineName }-${ width }-${ lang }-sealed` );
			await at( 2850 );
			const shift = await page.evaluate( () => window.mizzeyShift );
			check( heights.every( ( h ) => near( h, before.height, 0.5 ) ) && shift === 0, `HOME-09 [${ where }] the panel keeps its height at every moment (${ [ ...new Set( heights ) ].join( ', ' ) } of ${ before.height }) and nothing counts as a layout shift (${ shift })` );
			await finish( page );
			check( await running( page ) === 0, `HOME-09 [${ where }] at the end no movement is left on the section` );
			ends[ `${ width } ${ lang }` ] = { state: await settled( page ), email };

			const d = await measure( page );
			const ring = await page.evaluate( () => getComputedStyle( document.querySelector( '.mizzey-signup__done' ) ).outlineStyle );
			check( ring === 'none', `K-3 [${ where }] the message has the focus and no ring, after ${ keyboard ? 'the keyboard' : touch ? 'a tap' : 'a press' } (${ ring })` );
			const success = lang === 'ar' ? 'أنت على القائمة' : 'You are on the list';
			check( await page.evaluate( () => document.querySelector( '.mizzey-signup__done-title' ).tagName ) === 'H2', `C2 [${ where }] the success title is a heading, as the phone board draws it` );
			check( d.doneText.includes( success ) && d.doneText.includes( email ) && d.focus === 'done' && d.formVisible === 'hidden' && d.formShowing === 0, `HOME-09 [${ where }] success: "${ d.doneText.slice( 0, 60 ) }..." names the address, has the focus, and replaces the form (${ d.formShowing } parts of it still showing)` );
			check( near( d.height, before.height, 0.5 ) && near( d.below, before.below, 0.5 ), `C2 [${ where }] success keeps the panel's height (${ d.height } after ${ before.height }) and nothing below moves (${ d.below } after ${ before.below })` );
			if ( width === 1440 ) {
				check( d.done && d.done.left >= ( lang === 'ar' ? 0 : d.field.left - 1 ), `C2 [${ where }] on a desktop the message takes the form's place and the words stay` );
			}
			await shoot( page, `${ engineName }-${ width }-${ lang }-success` );
			await page.unroute( '**/mizzey/v1/signup**' );

			// ---- The same address again: the same answer ------------------------------------------------------------
			if ( width === 390 && lang === 'en' ) {
				await page.reload( { waitUntil: 'load' } );
				await page.fill( '.mizzey-signup__input', email );
				await ripe( page );
				await press( page, touch, '.mizzey-signup__button' );
				await page.locator( '.mizzey-signup__done' ).waitFor( { state: 'visible', timeout: TIMEOUT } );
				const again = await measure( page );
				check( again.doneText === d.doneText, `HOME-09 [${ where }] signing up again gives the same message, so it never says the address was already there` );
			}
			await context.close();
		}
	}

	// ---- No answer from the site: offline, closed for maintenance, a record that could not be written --------------
	{
		const context = await browser.newContext( { viewport: { width: 390, height: 900 }, hasTouch: true } );
		const page = await context.newPage();
		await page.goto( plan.en, { waitUntil: 'load', timeout: TIMEOUT } );
		const words = {
			offline: 'We could not reach Mizzey. Check your connection and try again.',
			unavailable: 'Sign-up is paused for a moment while we work on the site. Please try again shortly.',
			failed: 'We could not sign you up just now. Please try again in a few minutes.',
		};
		const answers = {
			offline: ( route ) => route.abort( 'internetdisconnected' ),
			unavailable: ( route ) => route.fulfill( { status: 503, contentType: 'text/html', body: '<p>maintenance</p>' } ),
			failed: ( route ) => route.fulfill( { status: 500, contentType: 'application/json', body: JSON.stringify( { state: 'failed', email: '' } ) } ),
		};
		for ( const [ state, answer ] of Object.entries( answers ) ) {
			await page.route( '**/mizzey/v1/signup**', answer );
			await page.fill( '.mizzey-signup__input', `${ plan.tag }-${ state }@example.com` );
			await page.locator( '.mizzey-signup__button' ).tap();
			await page.waitForFunction( () => ! document.querySelector( '.mizzey-signup__error' ).hidden && ! document.querySelector( '.mizzey-signup__button' ).hasAttribute( 'aria-busy' ), null, { timeout: TIMEOUT } );
			const shown = await measure( page );
			check( shown.errorText === words[ state ] && ! shown.done, `HOME-09 [${ engineName }] ${ state }: the form says so in its own words ("${ shown.errorText }") and claims no sign-up` );
			await page.unroute( '**/mizzey/v1/signup**' );
		}
		await shoot( page, `${ engineName }-390-en-failed` );
		await context.close();
	}

	// ---- A page from a shared cache: the same HTML, and so the same printed token, for every visitor ----------------
	{
		const probe = await browser.newContext();
		const cached = await ( await probe.request.get( plan.en ) ).text();
		await probe.close();
		// With JavaScript: two visitors in turn, each served exactly that HTML, both sign up.
		for ( const visitor of [ 'first', 'second' ] ) {
			const context = await browser.newContext( { viewport: { width: 390, height: 900 }, hasTouch: true } );
			const page = await context.newPage();
			await page.route( plan.en, ( route ) => ( route.request().method() === 'GET' ? route.fulfill( { status: 200, contentType: 'text/html; charset=UTF-8', body: cached } ) : route.continue() ) );
			const broken = [];
			page.on( 'requestfailed', ( request ) => broken.push( `${ request.url() } ${ request.failure()?.errorText }` ) );
			page.on( 'pageerror', ( error ) => broken.push( error.message ) );
			await page.goto( plan.en, { waitUntil: 'load', timeout: TIMEOUT } );
			// The page's scripts have taken the form over; a press before that is the no-script press, checked below.
			await page.waitForFunction( () => window.inPlaceNavigation?.register, null, { timeout: 15000 } ).catch( () => {
				throw new Error( `The cached page's scripts never started: ${ broken.join( '; ' ) || 'nothing failed to load' }` );
			} );
			const email = `${ plan.tag }-${ engineName }-cached-${ visitor }@example.com`;
			await page.locator( '.mizzey-signup__input' ).tap();
			await page.fill( '.mizzey-signup__input', email );
			await page.locator( '.mizzey-signup__button' ).tap();
			await page.locator( '.mizzey-signup__done' ).waitFor( { state: 'visible', timeout: TIMEOUT } );
			const done = await measure( page );
			signedUp[ email ] = 'en';
			check( done.doneText.includes( email ), `HOME-09 [${ engineName } cached page] the ${ visitor } visitor served the same cached HTML signs up (the script uses its own token)` );
			await context.close();
		}
		// Without JavaScript: a page every visitor is sent carries no token (NFR-02), so each visitor's first press is
		// answered with one more press asked for, the address kept, and that press signs up.
		const plainCached = cached;
		for ( const visitor of [ 'first', 'second' ] ) {
			const context = await browser.newContext( { viewport: { width: 390, height: 900 }, hasTouch: true, javaScriptEnabled: false } );
			const page = await context.newPage();
			let served = false;
			await page.route( plan.en, ( route ) => {
				if ( route.request().method() === 'GET' && ! served ) {
					served = true;
					return route.fulfill( { status: 200, contentType: 'text/html; charset=UTF-8', body: plainCached } );
				}
				return route.continue();
			} );
			await page.goto( plan.en, { waitUntil: 'load', timeout: TIMEOUT } );
			let loaded = Date.now();
			const email = `${ plan.tag }-${ engineName }-stale-${ visitor }@example.com`;
			await page.fill( '.mizzey-signup__input', email );
			await ripeSince( page, loaded );
			await Promise.all( [ page.waitForNavigation( { timeout: TIMEOUT } ), page.locator( '.mizzey-signup__button' ).tap() ] );
			loaded = Date.now();
			let shown = await measure( page );
			const kept = await page.inputValue( '.mizzey-signup__input' );
			check( ! shown.done && shown.errorText === 'Your address is kept. Press Sign up again to finish.' && kept === email && shown.invalid !== 'true', `HOME-09 [${ engineName } no script, cached page] the ${ visitor } visitor's first press comes back with the address kept (${ kept }) and the words to press Sign up again ("${ shown.errorText }"), the field not marked invalid` );
			if ( visitor === 'second' ) {
				await shoot( page, `${ engineName }-noscript-again` );
			}
			await ripeSince( page, loaded );
			await Promise.all( [ page.waitForNavigation( { timeout: TIMEOUT } ), page.locator( '.mizzey-signup__button' ).tap() ] );
			shown = await measure( page );
			signedUp[ email ] = 'en';
			check( shown.done && shown.doneText.includes( email ), `HOME-09 [${ engineName } no script, cached page] the ${ visitor } visitor ends signed up` );
			await context.close();
		}
	}

	// ---- Without JavaScript: the server answers in the same states -----------------------------------------------
	const context = await browser.newContext( { viewport: { width: 390, height: 900 }, hasTouch: true, javaScriptEnabled: false } );
	const page = await context.newPage();
	await page.goto( plan.en, { waitUntil: 'load', timeout: TIMEOUT } );
	await page.fill( '.mizzey-signup__input', 'sara@example' );
	await Promise.all( [ page.waitForNavigation( { timeout: TIMEOUT } ), page.locator( '.mizzey-signup__button' ).tap() ] );
	// The page carried no token; an address that is not one is still answered as such first (it is judged before the
	// token), and that answer, built for this visitor, carries the token the next press uses.
	const noscriptLoaded = Date.now();
	const n = await measure( page );
	check( n.error && n.errorText === 'Enter an email address like name@example.com.' && n.invalid === 'true' && n.fieldShadow.includes( DANGER ), `HOME-09 [${ engineName } no script] an invalid address comes back with the red field and the words` );
	const plainEmail = `${ plan.tag }-${ engineName }-noscript@example.com`;
	await page.fill( '.mizzey-signup__input', plainEmail );
	await ripeSince( page, noscriptLoaded );
	await Promise.all( [ page.waitForNavigation( { timeout: TIMEOUT } ), page.locator( '.mizzey-signup__button' ).tap() ] );
	const ns = await measure( page );
	signedUp[ plainEmail ] = 'en';
	check( ns.done && ns.doneText.includes( plainEmail ) && ns.formVisible === 'hidden', `HOME-09 [${ engineName } no script] the sign-up comes back as the success message with the address` );
	const land = await page.evaluate( () => {
		const header = document.querySelector( '.wp-block-template-part:has(> .mizzey-header)' );
		return { top: document.querySelector( '.mizzey-signup' ).getBoundingClientRect().top, under: header ? header.getBoundingClientRect().bottom : 0 };
	} );
	check( land.top >= land.under && land.top < 900, `HOME-09 [${ engineName } no script] the answer lands with the panel's top under the sticky header, not behind it (${ Math.round( land.top ) } >= ${ Math.round( land.under ) })` );
	await shoot( page, `${ engineName }-noscript-success` );
	await context.close();

	// ---- The leave page, in Arabic ------------------------------------------------------------------------------
	if ( plan.leave ) {
		const leave = await browser.newContext( { viewport: { width: 390, height: 900 }, hasTouch: true } );
		const lp = await leave.newPage();
		await lp.goto( plan.leave, { waitUntil: 'load', timeout: TIMEOUT } );
		const shown = await lp.evaluate( () => ( { lang: document.documentElement.lang, dir: document.documentElement.dir, state: ( document.querySelector( '[data-mizzey-leave]' ) || {} ).dataset?.mizzeyLeave, text: document.querySelector( '.mizzey-leave' )?.textContent.replace( /\s+/g, ' ' ).trim() || '', header: !! document.querySelector( 'header' ), footer: !! document.querySelector( 'footer' ) } ) );
		if ( engineName === 'chromium' ) {
			check( shown.state === 'ask' && shown.dir === 'rtl' && shown.text.includes( 'مغادرة قائمة ميزي' ) && shown.text.includes( plan.leaveEmail ) && shown.header && shown.footer, `HOME-09 [${ engineName }] the leave link opens a small Arabic page asking for one press (${ shown.text.slice( 0, 60 ) })` );
			await Promise.all( [ lp.waitForNavigation( { timeout: TIMEOUT } ), lp.locator( '.mizzey-leave__form button' ).tap() ] );
		}
		const left = await lp.evaluate( () => ( { state: document.querySelector( '[data-mizzey-leave]' )?.dataset.mizzeyLeave, text: document.querySelector( '.mizzey-leave' )?.textContent.replace( /\s+/g, ' ' ).trim() || '' } ) );
		check( left.state === 'left' && left.text.includes( 'لقد غادرت القائمة' ), `HOME-09 [${ engineName }] after the press the page confirms, in Arabic, that the address has left (${ left.state })` );
		const file = path.join( plan.shots, `t119-${ engineName }-leave-ar.png` );
		await lp.screenshot( { path: file, fullPage: true } );
		shots.push( file );
		await leave.close();
	}

	// ---- The same end with reduced motion, with nothing moved ------------------------------------------------------
	for ( const [ key, end ] of Object.entries( ends ) ) {
		const [ width, lang ] = key.split( ' ' );
		const context = await browser.newContext( { viewport: { width: +width, height: 900 }, hasTouch: +width === 390, isMobile: +width === 390 && engineName === 'chromium', reducedMotion: 'reduce' } );
		await hold( context );
		const still = await context.newPage();
		await answerWith( still, { state: 'ok', email: end.email, welcome: true } );
		await still.goto( plan[ lang ], { waitUntil: 'load', timeout: TIMEOUT } );
		await still.fill( '.mizzey-signup__input', end.email );
		await press( still, +width === 390, '.mizzey-signup__button' );
		await still.locator( '.mizzey-signup__done' ).waitFor( { state: 'visible', timeout: TIMEOUT } );
		const moved = await still.evaluate( () => window.mizzeyHeld.length );
		const state = await settled( still );
		const apart = JSON.parse( state ).filter( ( row, i ) => JSON.stringify( row ) !== JSON.stringify( JSON.parse( end.state )[ i ] ) );
		check( moved === 0 && apart.length === 0, `K-5 [${ engineName } ${ key }] with reduced motion the sealed letter and the words are simply there, in the state the motion ends in (${ moved } movements${ apart.length ? `, differs: ${ JSON.stringify( apart ) } against ${ end.state }` : '' })` );
		await context.close();
	}

	// ---- A hidden tab, and a panel that changes width, end the motion at once ---------------------------------------
	for ( const why of [ 'hidden', 'resized' ] ) {
		const context = await browser.newContext( { viewport: { width: 390, height: 900 }, hasTouch: true } );
		await hold( context );
		const page = await context.newPage();
		await answerWith( page, { state: 'ok', email: 'name@example.com', welcome: true } );
		await page.goto( plan.en, { waitUntil: 'load', timeout: TIMEOUT } );
		await page.fill( '.mizzey-signup__input', 'name@example.com' );
		await page.locator( '.mizzey-signup__button' ).tap();
		await page.waitForFunction( () => window.mizzeyHeld.length > 0, null, { timeout: TIMEOUT } );
		await seek( page, 900 );
		const during = await running( page );
		if ( why === 'hidden' ) {
			await page.evaluate( () => {
				Object.defineProperty( document, 'hidden', { configurable: true, get: () => true } );
				document.dispatchEvent( new Event( 'visibilitychange' ) );
			} );
		} else {
			await page.setViewportSize( { width: 700, height: 900 } );
			await page.waitForTimeout( 300 );
		}
		const state = JSON.parse( await settled( page ) );
		const shown = Object.fromEntries( state.map( ( [ name, , , , , visibility, opacity ] ) => [ name, `${ visibility } ${ opacity }` ] ) );
		check( during > 0 && await running( page ) === 0 && shown.flap === 'visible 1' && shown.seal === 'visible 1' && shown[ 'done-text' ] === 'visible 1' && shown.sheet === 'hidden 1' && shown[ 'flap-open' ] === 'hidden 1', `HOME-09 [${ engineName }] ${ why === 'hidden' ? 'a tab hidden half way' : 'a panel that changes width half way' } leaves the sealed letter and the words, nothing stuck (${ during } movements before)` );
		await context.close();
	}

	// ---- No welcome is sent: the message claims none; a long address; a browser without the animations API ----------
	for ( const [ width, lang ] of [ [ 390, 'en' ], [ 390, 'ar' ], [ 1024, 'en' ], [ 1024, 'ar' ] ] ) {
		const context = await browser.newContext( { viewport: { width, height: 900 }, hasTouch: width === 390 } );
		await context.addInitScript( () => delete Element.prototype.animate );
		const page = await context.newPage();
		const long = 'a-very-long-address-for-the-letter-to-carry.abcd@example.com';
		await answerWith( page, { state: 'ok', email: long, welcome: false } );
		await page.goto( plan[ lang ], { waitUntil: 'load', timeout: TIMEOUT } );
		await page.fill( '.mizzey-signup__input', long );
		const before = await measure( page );
		await press( page, width === 390, '.mizzey-signup__button' );
		await page.locator( '.mizzey-signup__done' ).waitFor( { state: 'visible', timeout: TIMEOUT } );
		const d = await measure( page );
		const words = lang === 'ar' ? `أنت على القائمة حفظنا ${ long }. يمكنك إلغاء الاشتراك في أي وقت من الرابط في كل رسالة.` : `You are on the list We saved ${ long }. You can leave any time from the link in every email.`;
		const said = await page.evaluate( () => [ ...document.querySelectorAll( '.mizzey-signup__done-title, .mizzey-signup__done-text' ) ].map( ( el ) => el.textContent.trim() ).join( ' ' ) );
		check( said === words && d.focus === 'done', `HOME-09 [${ engineName } ${ width } ${ lang }] when no welcome is sent the message says it is done and claims no email ("${ said }")` );
		const box = await page.evaluate( () => {
			const panel = document.querySelector( '.mizzey-signup' ).getBoundingClientRect();
			const text = document.querySelector( '.mizzey-signup__done-text' ).getBoundingClientRect();
			const letter = document.querySelector( '.mizzey-signup__letter' ).getBoundingClientRect();
			return { top: letter.top - panel.top, bottom: panel.bottom - text.bottom, side: Math.min( text.left - panel.left, panel.right - text.right ) };
		} );
		check( near( d.height, before.height, 0.5 ) && near( d.below, before.below, 0.5 ) && box.top >= 12 && box.bottom >= 12 && box.side >= 15, `HOME-09 [${ engineName } ${ width } ${ lang }] a 60 character address wraps inside the panel, which keeps its height, with no animations in the browser (${ d.height } of ${ before.height }; ${ box.top.toFixed( 1 ) } above, ${ box.bottom.toFixed( 1 ) } below)` );
		await context.close();
	}

	// ---- Two sections on one page ---------------------------------------------------------------------------------
	if ( plan.two ) {
		const context = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
		await hold( context );
		const page = await context.newPage();
		await answerWith( page, { state: 'ok', email: 'name@example.com', welcome: true } );
		await page.goto( plan.two, { waitUntil: 'load', timeout: TIMEOUT } );
		await page.locator( '.mizzey-signup__input' ).nth( 1 ).fill( 'name@example.com' );
		await page.locator( '.mizzey-signup__button' ).nth( 1 ).click();
		await page.waitForFunction( () => window.mizzeyHeld.length > 0, null, { timeout: TIMEOUT } );
		const two = await page.evaluate( () => {
			const sections = [ ...document.querySelectorAll( '.mizzey-signup' ) ];
			const ids = sections.flatMap( ( s ) => [ s.id, ...[ ...s.querySelectorAll( '[id]' ) ].map( ( el ) => el.id ) ] );
			const used = sections.map( ( s ) => [ ...s.querySelectorAll( '[fill^="url("]' ) ].every( ( el ) => s.querySelector( el.getAttribute( 'fill' ).slice( 4, -1 ) ) ) );
			return { sections: sections.length, ids: ids.length, unique: new Set( ids ).size, used, sent: sections.map( ( s ) => s.classList.contains( 'is-sent' ) ), moved: window.mizzeyHeld.every( ( a ) => sections[ 1 ].contains( a.effect.target ) ) };
		} );
		check( two.sections === 2 && two.ids === two.unique && two.used.every( Boolean ), `HOME-09 [${ engineName }] two sections on a page share no id (${ two.ids }, ${ two.unique } different) and each drawing uses its own` );
		check( two.sent.join() === 'false,true' && two.moved, `HOME-09 [${ engineName }] the second section's answer leaves the first alone` );
		await context.close();
	}

	// ---- Reduced motion: the message appears without movement ----------------------------------------------------
	const calm = await browser.newContext( { viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' } );
	const cp = await calm.newPage();
	await cp.goto( plan.en, { waitUntil: 'load', timeout: TIMEOUT } );
	await cp.fill( '.mizzey-signup__input', 'sara@example' );
	await cp.click( '.mizzey-signup__button' );
	const c = await measure( cp );
	check( c.error && c.errorAnimation === 'none', `K-5 [${ engineName }] under reduced motion the message appears without movement (${ c.errorAnimation })` );
	await calm.close();
	await browser.close();
}

const playwright = loadPlaywright();

/** Prints the answer and ends: after a step that failed, a browser still open would keep this script waiting for ever. */
const answer = ( more = {} ) => process.stdout.write( `${ JSON.stringify( { checks, shots, signedUp, ...more } ) }\n`, () => process.exit( 0 ) );

( async () => {
	if ( ! playwright ) {
		check( false, 'Playwright is not available' );
	} else {
		await run( 'chromium', playwright.pw.chromium );
		await run( 'webkit', playwright.pw.webkit );
	}
	answer();
} )().catch( ( error ) => answer( { error: String( error && error.stack ? error.stack : error ).slice( 0, 1500 ) } ) );
