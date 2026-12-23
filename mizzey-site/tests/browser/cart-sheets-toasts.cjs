#!/usr/bin/env node
/**
 * The mini cart's opening and its delivery line, the bottom sheets' drag, the filters' price handles and the toasts
 * (the owner's staging comments 12, 19, 20 and 21 of 28 November; spec 066, slices 1, 4, 6, 12; CART-12, PLP-08,
 * PLP-22, PLP-04). Driven by t113, which passes a JSON plan; prints one JSON object: { checks, measured }.
 *
 * In Chromium and WebKit, English and Arabic:
 * - the panel's own edge in every frame while the mini cart opens: it starts outside the screen, only comes nearer,
 *   rests on the edge and never leaves a gap behind it; the delivery box's words and van are never shown with the
 *   loading rows, its place is held by a skeleton of its height, and then come the lines, its content, the track and
 *   the van, and the mark; between the header and the lines it measures as the concept page the client chose;
 * - at 390 with touch, a press on a price handle moved along or down moves the handle and neither the drawer nor the
 *   sheet; every sheet dragged down past 30% closes and gives the focus back with no ring, short of it springs back;
 *   what is scrolled scrolls first; Escape and the scrim still close; reduced motion closes at once;
 * - a toast stands 12 over the bar at the foot (or an open sheet's foot), 16 from the sides on a phone (the owner's
 *   ruling of 30 November 2026), and comes from below; 24 from the bottom and the
 *   end edge and from below on a desktop, above the cookie bar; it overlaps no bar, hides under an open overlay and
 *   returns, and is flicked away the way it came.
 *
 * The finger is the browser's own pointer stream (Playwright's mouse, which drags a native range in both engines) told
 * to the page as a touch: Playwright's WebKit has no touch-drag input. Chromium repeats the price drag with real touch
 * events (CDP).
 */

const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const { answer } = require( './_answer.cjs' );

const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const only = ( process.env.MIZZEY_PARTS || 'opening,box,price,sheets,toasts' ).split( ',' );
const checks = [];
const measured = {};
const check = ( ok, what ) => checks.push( { ok: !! ok, what } );
const near = ( a, b, t = 1 ) => Math.abs( a - b ) <= t;
const TIMEOUT = 90000;
const CART = '#mizzey-mini-cart';

/** The browser's mouse, seen by the page as a finger. */
const asTouch = () => {
	for ( const type of [ 'pointerdown', 'pointermove', 'pointerup', 'pointercancel' ] ) {
		window.addEventListener( type, ( e ) => Object.defineProperty( e, 'pointerType', { value: 'touch' } ), true );
	}
	// What only a mouse does with a press and a move: select text, and drag a link out.
	for ( const type of [ 'selectstart', 'dragstart' ] ) {
		window.addEventListener( type, ( e ) => e.preventDefault(), true );
	}
};

async function open( browser, url, width, { finger = false, reduced = false, share = false } = {} ) {
	const phone = width < 600;
	const context = await browser.newContext( { viewport: { width, height: 844 }, isMobile: phone, hasTouch: phone, reducedMotion: reduced ? 'reduce' : 'no-preference' } );
	const page = await context.newPage();
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( e.message ) );
	if ( finger ) {
		await page.addInitScript( asTouch );
	}
	if ( share ) {
		// A phone with no share sheet of its own, so the store's opens.
		await page.addInitScript( () => Object.defineProperty( Navigator.prototype, 'share', { value: undefined, configurable: true } ) );
	}
	await page.goto( url, { waitUntil: 'load', timeout: TIMEOUT } );
	await page.waitForSelector( 'html[data-mizzey-ready]', { state: 'attached', timeout: TIMEOUT } ).catch( () => {} );
	await page.waitForTimeout( 300 );
	return { context, page, errors };
}

/** Press the visible one of the elements a selector finds. */
async function press( page, selector, phone ) {
	for ( const el of await page.$$( selector ) ) {
		if ( await el.isVisible() ) {
			await el.evaluate( ( n ) => n.scrollIntoView( { block: 'center' } ) );
			await page.waitForTimeout( 150 );
			await ( phone ? el.tap() : el.click() );
			return true;
		}
	}
	return false;
}

const isOpen = ( page, sel ) => page.evaluate( ( s ) => !! document.querySelector( s ) && document.querySelector( s ).open, sel );
const opened = ( page, sel ) => page.waitForFunction( ( s ) => document.querySelector( s ) && document.querySelector( s ).open, sel, { timeout: 15000 } ).then( () => true, () => false );
/** The drag's module has come (it is fetched as the first overlay opens, and the test server answers one at a time). */
const ready = ( page ) => page.waitForFunction( () => performance.getEntriesByType( 'resource' ).some( ( r ) => r.name.includes( 'overlay-motion' ) && r.responseEnd > 0 ), null, { timeout: 30000 } ).catch( () => {} ).then( () => page.waitForTimeout( 100 ) );
const closed = ( page, sel ) => page.waitForFunction( ( s ) => ! document.querySelector( s ).open, sel, { timeout: 3000 } ).then( () => page.waitForTimeout( 150 ) ).then( () => true, () => false );

const add = ( page, rest, id ) => page.evaluate( async ( [ base, item ] ) => {
	const first = await fetch( base + 'cart', { credentials: 'same-origin' } );
	const r = await fetch( base + 'cart/add-item', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Nonce: first.headers.get( 'Nonce' ) }, body: JSON.stringify( { id: item, quantity: 1 } ) } );
	return r.status;
}, [ rest, id ] );

/* ---- The mini cart's opening ------------------------------------------------------------------------------------- */

function recordOpening() {
	const d = document.querySelector( '#mizzey-mini-cart' );
	const panel = d.querySelector( '.mizzey-minicart__panel' );
	const strip = d.querySelector( '.mizzey-minicart__delivery' );
	const shown = ( s ) => d.querySelector( s ).getClientRects().length > 0;
	const lineOpacity = () => {
		const l = d.querySelector( '.mizzey-minicart__list > .mizzey-minicart__line' );
		return l && l.offsetHeight ? parseFloat( getComputedStyle( l ).opacity ) : 0;
	};
	const frames = ( window.mzFrames = [] );
	const t0 = performance.now();
	const loop = () => {
		if ( d.open ) {
			const r = panel.getBoundingClientRect();
			frames.push( { t: Math.round( performance.now() - t0 ), left: r.left, right: window.innerWidth - r.right, top: r.top, bottom: window.innerHeight - r.bottom, loading: shown( '.mizzey-minicart__loading' ), list: shown( '.mizzey-minicart__list' ), space: strip.offsetHeight, strip: strip.offsetHeight > 0 && 'visible' === getComputedStyle( strip.querySelector( '.mizzey-minicart__track' ) ).visibility, skeleton: strip.offsetHeight > 0 && 'visible' === getComputedStyle( strip.querySelector( '.mizzey-minicart__delivery-skeleton' ) ).visibility, opacity: parseFloat( getComputedStyle( strip.querySelector( '.mizzey-minicart__track' ) ).opacity ), fill: strip.querySelector( '.mizzey-minicart__fill' ).offsetWidth, mark: parseFloat( getComputedStyle( strip.querySelector( strip.classList.contains( 'is-reached' ) ? '.mizzey-minicart__tick' : '.mizzey-minicart__free' ) ).opacity ), line: lineOpacity(), bodyTop: d.querySelector( '.mizzey-minicart__body' ).getBoundingClientRect().top - r.top } );
		}
		if ( performance.now() - t0 < 25000 && ! window.mzStop ) {
			requestAnimationFrame( loop );
		}
	};
	window.mzStop = false;
	loop();
}

/** The free-delivery box against the concept's numbers, and its place between the header and the lines. */
async function box( page, where, lang, phone, state ) {
	const m = await page.evaluate( ( s ) => {
		const d = document.querySelector( s );
		const q = ( c ) => d.querySelector( `.mizzey-minicart__${ c }` );
		const el = q( 'delivery' );
		const b = el.getBoundingClientRect();
		const cs = getComputedStyle( el );
		const rtl = 'rtl' === document.dir;
		const r = ( n ) => {
			const x = n.getBoundingClientRect();
			return { w: x.width, h: x.height, start: rtl ? b.right - x.right : x.left - b.left, end: rtl ? x.left - b.left : b.right - x.right, foot: b.bottom - x.bottom, top: x.top - b.top };
		};
		const van = [ ...d.querySelectorAll( '.mizzey-minicart__van' ) ].find( ( v ) => v.getClientRects().length );
		const text = getComputedStyle( q( 'delivery-text' ) );
		return {
			first: q( 'head' ).nextElementSibling === el && el.nextElementSibling === q( 'body' ), above: b.top - q( 'head' ).getBoundingClientRect().bottom, bg: cs.backgroundColor, radius: cs.borderTopLeftRadius, pad: cs.padding, w: b.width, h: b.height,
			gap: q( 'list' ).getBoundingClientRect().top - b.bottom, side: rtl ? d.querySelector( '.mizzey-minicart__panel' ).getBoundingClientRect().right - b.right : b.left - d.querySelector( '.mizzey-minicart__panel' ).getBoundingClientRect().left, text: [ text.fontSize, text.lineHeight, text.fontWeight ].join(), textBox: r( q( 'delivery-text' ) ),
			track: r( q( 'track' ) ), rail: r( q( 'rail' ) ), fill: r( q( 'fill' ) ), van: r( van ), free: r( q( 'free' ) ), tick: r( q( 'tick' ) ), mark: q( 'delivery-tick' ).getBoundingClientRect().width, word: q( 'free' ).textContent, inView: b.bottom <= innerHeight,
		};
	}, CART );
	measured[ `${ where } box ${ state }` ] = m;
	const end = 'reached' === state ? 24 : 40;
	check( m.first && near( m.above, 16, 0.5 ) && near( m.gap, 16, 0.5 ) && near( m.side, phone ? 16 : 24, 0.5 ), `comment 19 ${ where } ${ state }: the free-delivery box is between the header and the lines, 16 from each, ${ phone ? 16 : 24 } from the sides (${ [ m.above, m.gap, m.side ].join( ', ' ) })` );
	check( m.bg === 'rgb(241, 244, 251)' && m.radius === '20px' && m.pad === '16px 16px 12px' && near( m.w, phone ? 358 : 372 ), `comment 19 ${ where } ${ state }: fill #F1F4FB, corners 20, padded 16 16 12, ${ phone ? 358 : 372 } wide (${ m.bg }, ${ m.radius }, ${ m.pad }, ${ m.w })` );
	check( m.text.startsWith( 'ar' === lang ? '14px' : '13px' ) && m.text.endsWith( '500' ) && ( near( parseFloat( m.text.split( ',' )[ 1 ] ), 'ar' === lang ? 24 : 20, 0.1 ) ), `comment 19 ${ where } ${ state }: the words in the label role, 13/20 medium (Arabic 14/24, the concept's type sizes of 29 November) (${ m.text })` );
	check( near( m.track.h, 37, 0.5 ) && near( m.track.top - m.textBox.top - m.textBox.h, 4, 0.5 ) && near( m.track.end, 16 + end, 0.5 ) && near( m.rail.h, 6, 0.1 ) && near( m.rail.foot, 16, 0.5 ), `comment 19 ${ where } ${ state }: the track's room 37 high, 4 under the words, ${ end } kept at its end; the track 6 high, 4 from its foot (${ JSON.stringify( [ m.track, m.rail ] ) })` );
	const at = 'reached' === state ? m.track.w - 52 : Math.max( 0, m.fill.w - 50 );
	check( near( m.van.w, 56, 0.1 ) && near( m.van.h, 27, 0.1 ) && near( m.van.foot, 21, 0.5 ) && near( m.van.start - 16, at, 1 ), `comment 19 ${ where } ${ state }: the van 56 by 27 on the filled end (${ JSON.stringify( m.van ) }, expected ${ at })` );
	check( 'reached' === state
		? near( m.tick.w, 20, 0.1 ) && near( m.tick.foot, 9, 0.5 ) && near( m.tick.end, 12, 0.5 ) && m.free.w === 0 && near( m.mark, 18, 0.1 )
		: near( m.free.w, 36, 0.1 ) && near( m.free.h, 24, 0.1 ) && near( m.free.foot, 7, 0.5 ) && near( m.free.end, 16, 0.5 ) && m.tick.w === 0 && m.mark === 0,
	`comment 19 ${ where } ${ state }: the end mark, ${ 'reached' === state ? 'the 20 tick disc, the 18 tick before the words' : '"Free", 36 by 24' } (${ JSON.stringify( [ m.free, m.tick, m.mark, m.word ] ) })` );
}

async function opening( browser, engine, lang, width, reduced ) {
	const L = plan[ lang ];
	const phone = width < 600;
	const where = `[${ engine }, ${ lang }, ${ width }${ reduced ? ', reduced' : '' }]`;
	const { context, page, errors } = await open( browser, L.home, width, { reduced } );
	await add( page, L.rest, L.simple.id );
	// The header counts it, as after an add on the page: the box's space is held for a cart with something in it.
	await page.reload( { waitUntil: 'load', timeout: TIMEOUT } );
	await page.waitForFunction( () => [ ...document.querySelectorAll( '.mizzey-header__cart .mizzey-count' ) ].some( ( n ) => ! n.hidden ), null, { timeout: 20000 } ).catch( () => {} );
	// The loading rows stay for a moment before the server's answer is let through.
	await page.route( ( url ) => /wc\/store\/v1\/cart\/?$/.test( url.pathname ), async ( route ) => {
		await new Promise( ( r ) => setTimeout( r, 900 ) );
		await route.continue();
	} );
	for ( const turn of [ 1, 2 ] ) {
		await page.evaluate( recordOpening );
		await press( page, '.mizzey-header__cart', phone );
		await page.waitForFunction( ( s ) => document.querySelector( s ).dataset.state === 'ready' && document.querySelector( s + ' .mizzey-minicart__delivery' ).getClientRects().length, CART, { timeout: 20000 } ).catch( () => {} );
		await page.waitForTimeout( 2400 );
		const f = await page.evaluate( () => {
			window.mzStop = true;
			return window.mzFrames;
		} );
		const size = phone ? 788 : 420;
		// How far the panel still is from its edge (positive: outside; under 0: a gap behind it).
		const off = f.map( ( x ) => ( phone ? -x.bottom : 'ar' === lang ? -x.left : -x.right ) );
		const gap = Math.max( 0, ...off.map( ( v ) => -v ) );
		const last = off[ off.length - 1 ];
		const steps = off.slice( 1 ).map( ( v, i ) => v - off[ i ] );
		const moving = off.filter( ( v ) => v > 1 && v < size - 1 ).length;
		measured[ `${ where } open ${ turn }` ] = { first: Math.round( off[ 0 ] ), moving, gap, last, path: f.filter( ( x, i ) => i % 3 === 0 && off[ i ] > 0 ).slice( 0, 12 ).map( ( x ) => x.t ) };
		check( gap < 0.1 && near( last, 0, 0.1 ), `comment 19c ${ where } opening ${ turn }: no gap at the screen edge in any of ${ f.length } frames, at rest on it (gap ${ gap }, last ${ last })` );
		if ( reduced ) {
			check( moving === 0, `K-5 ${ where } opening ${ turn }: reduced motion, the panel is in place at once` );
		} else {
			check( ( 'webkit' === engine || ( off[ 0 ] > size * 0.2 && moving >= 3 ) ) && steps.every( ( s ) => s <= 0.1 ), `comment 19c ${ where } opening ${ turn }: the panel ${ 'webkit' === engine ? '' : 'starts outside the screen and ' }only comes nearer (first ${ Math.round( off[ 0 ] ) } of ${ size }, ${ moving } frames on the way, largest step back ${ Math.round( Math.max( ...steps ) * 100 ) / 100 })` );
		}
		const loading = f.filter( ( x ) => x.loading );
		const strip = f.filter( ( x ) => x.strip );
		check( loading.length > 3 && loading.every( ( x ) => ! x.strip ) && strip.length > 3 && strip.every( ( x ) => x.list ), `comment 19b ${ where } opening ${ turn }: the delivery line shows only with the loaded lines (${ loading.length } loading frames, the line in ${ loading.filter( ( x ) => x.strip ).length } of them)` );
		check( loading.every( ( x ) => x.skeleton && x.space === strip[ 0 ].space ) && f.every( ( x ) => Math.abs( x.bodyTop - f[ 0 ].bodyTop ) < 0.5 ), `comment 19 ${ where } opening ${ turn }: the box's space is held by its skeleton, ${ strip.length ? strip[ 0 ].space : '-' } high, and the lines' place never moves (${ [ ...new Set( f.map( ( x ) => x.space + '/' + Math.round( x.bodyTop ) ) ) ].join() })` );
		if ( reduced ) {
			check( strip.every( ( x ) => x.opacity === 1 && x.fill === strip[ 0 ].fill && ! x.skeleton ), `K-5 ${ where } opening ${ turn }: reduced motion, the box is at rest at once` );
		} else {
			const t = ( test ) => ( strip.find( test ) || {} ).t;
			const end = strip[ strip.length - 1 ] || {};
			const order = [ t( ( x ) => x.line > 0.99 ), t( ( x ) => x.opacity > 0.02 ), t( ( x ) => x.opacity > 0.99 ), t( ( x ) => x.fill > strip[ 0 ].fill + 1 ), t( ( x ) => x.fill >= end.fill - 1 ), t( ( x ) => x.mark > 0.02 ) ];
			measured[ `${ where } open ${ turn } order` ] = order.map( ( x ) => x - ( strip[ 0 ] || {} ).t );
			const [ lines, fade, faded, fillFrom, fillTo, mark ] = order;
			check( strip[ 0 ] && strip[ 0 ].opacity === 0 && ( strip[ 0 ].fill <= 1 || Math.abs( strip[ 0 ].fill / end.fill - 0.88 ) < 0.02 ) && fade >= lines - 120 && fillFrom >= faded - 60 && fillTo > fillFrom + 200 && mark > fillFrom + 400 && end.opacity === 1 && end.mark === 1 && ! end.skeleton, `comment 19 ${ where } opening ${ turn }: the lines, then the content, then the track and the van, then the mark (ms after the answer: ${ measured[ `${ where } open ${ turn } order` ].join( ', ' ) })` );
		}
		if ( turn === 1 && ! reduced ) {
			await box( page, where, lang, phone, 'part' );
			// Past the threshold, then back for the second opening.
			await page.unroute( () => true );
			for ( let i = 0; i < 3; i++ ) {
				await add( page, L.rest, L.simple.id );
			}
			await page.keyboard.press( 'Escape' );
			await closed( page, CART );
			await press( page, '.mizzey-header__cart', phone );
			await page.waitForSelector( `${ CART } .mizzey-minicart__delivery.is-reached`, { timeout: 20000 } );
			await page.waitForTimeout( 2200 );
			await box( page, where, lang, phone, 'reached' );
			if ( plan.shots ) {
				await page.screenshot( { path: path.join( plan.shots, `c28-cart-${ engine }-${ lang }-${ width }-reached.png` ) } );
			}
			await page.route( ( url ) => /wc\/store\/v1\/cart\/?$/.test( url.pathname ), async ( route ) => {
				await new Promise( ( r ) => setTimeout( r, 900 ) );
				await route.continue();
			} );
		}
		if ( turn === 2 && plan.shots ) {
			await page.screenshot( { path: path.join( plan.shots, `c28-cart-${ engine }-${ lang }-${ width }${ reduced ? '-reduced' : '' }.png` ) } );
		}
		await page.keyboard.press( 'Escape' );
		check( await closed( page, CART ), `NFR-11 ${ where } Escape closes it` );
	}
	check( errors.length === 0, `${ where } no script error (${ errors.join( ' | ' ) })` );
	await context.close();
}

/* ---- The box after the opening (the owner's ruling of 29 November on the mini cart, its points 4 and 5) ---------- */

/** Every frame of the box: its place, its track, its van, its words (window.mzBox; window.mzBoxStop ends it). */
function recordBox() {
	const d = document.querySelector( '#mizzey-mini-cart' );
	const q = ( s ) => d.querySelector( `.mizzey-minicart__${ s }` );
	const frames = ( window.mzBox = [] );
	window.mzBoxStop = false;
	const loop = () => {
		if ( d.open ) {
			const b = q( 'delivery' ).getBoundingClientRect();
			const van = [ ...d.querySelectorAll( '.mizzey-minicart__van' ) ].find( ( v ) => v.offsetWidth );
			frames.push( {
				box: q( 'delivery' ).offsetHeight ? [ b.left, b.top, b.width, b.height ].map( ( n ) => Math.round( n * 2 ) / 2 ).join() : '',
				fill: Math.round( q( 'fill' ).getBoundingClientRect().width ), van: van ? Math.round( van.getBoundingClientRect().left ) : 0,
				text: q( 'delivery-text' ).textContent.trim(), opacity: getComputedStyle( q( 'track' ) ).opacity,
				body: Math.round( q( 'body' ).getBoundingClientRect().top - q( 'panel' ).getBoundingClientRect().top ), answered: !! window.mzAnswered,
				loading: q( 'loading' ).getClientRects().length > 0, line: Math.round( ( d.querySelector( '.mizzey-minicart__list > .mizzey-minicart__line' ) || d ).getBoundingClientRect().top ),
			} );
		}
		if ( ! window.mzBoxStop ) {
			requestAnimationFrame( loop );
		}
	};
	loop();
}

const boxFrames = ( page ) => page.evaluate( () => {
	window.mzBoxStop = true;
	return window.mzBox;
} );

/** (4) A quantity change moves only the track, the van and the words, after the answer, with no jump. */
async function change( browser, engine, lang, width, reduced ) {
	const L = plan[ lang ];
	const phone = width < 600;
	const where = `[${ engine }, ${ lang }, ${ width }${ reduced ? ', reduced' : '' }]`;
	const { context, page } = await open( browser, L.home, width, { reduced } );
	await add( page, L.rest, L.simple.id );
	await page.reload( { waitUntil: 'load', timeout: TIMEOUT } );
	await page.waitForSelector( 'html[data-mizzey-ready]', { state: 'attached', timeout: TIMEOUT } ).catch( () => {} );
	await press( page, '.mizzey-header__cart', phone );
	await page.waitForSelector( `${ CART } .mizzey-minicart__list > .mizzey-minicart__line`, { timeout: 20000 } );
	await page.waitForTimeout( 2400 );
	// The box has come in (a slow engine takes longer).
	await page.waitForFunction( ( s ) => ! document.querySelector( `${ s } .mizzey-minicart__delivery` ).getAnimations( { subtree: true } ).some( ( a ) => /-(fade|fill|van|pop)/.test( a.animationName ) && a.playState === 'running' ), CART, { timeout: 10000 } ).catch( () => {} );
	await page.waitForTimeout( 400 );
	// The server takes its time, and the page is told when it answers.
	await page.evaluate( () => {
		const ask = window.fetch;
		window.fetch = async ( ...args ) => {
			const answer = await ask( ...args );
			if ( /update-item/.test( String( args[ 0 ] ) ) ) {
				await new Promise( ( r ) => setTimeout( r, 700 ) );
				window.mzAnswered = true;
			}
			return answer;
		};
	} );
	for ( const step of [ 'more', 'less' ] ) {
		await page.evaluate( () => ( window.mzAnswered = false ) );
		await page.evaluate( recordBox );
		await page.locator( `${ CART } .mizzey-minicart__${ step }` ).first().click();
		await page.waitForFunction( () => window.mzAnswered, null, { timeout: 20000 } );
		await page.waitForTimeout( 1600 );
		const f = await boxFrames( page );
		const kinds = ( list, key ) => [ ...new Set( list.map( ( x ) => x[ key ] ) ) ];
		const before = f.filter( ( x ) => ! x.answered );
		const after = f.filter( ( x ) => x.answered );
		const still = [ 'fill', 'van', 'text' ].every( ( key ) => kinds( before, key ).length === 1 );
		check( before.length > 5 && still, `ruling mini cart 4 ${ where } ${ step }: until the server answers the track, the van and the words stay (${ before.length } frames, ${ JSON.stringify( [ 'fill', 'van', 'text' ].map( ( key ) => kinds( before, key ).slice( 0, 6 ) ) ) })` );
		check( [ 'box', 'body', 'opacity', 'line' ].every( ( key ) => kinds( f, key ).length === 1 ) && f[ 0 ].box !== '', `ruling mini cart 4 ${ where } ${ step }: the box and the lines never move or fade (${ JSON.stringify( [ 'box', 'body', 'opacity', 'line' ].map( ( key ) => kinds( f, key ) ) ) })` );
		const fills = after.map( ( x ) => x.fill );
		const end = fills[ fills.length - 1 ];
		const from = before[ 0 ].fill;
		check( kinds( f, 'text' ).length === 2 && Math.abs( end - from ) > 20, `ruling mini cart 4 ${ where } ${ step }: then the words and the track follow the answer (${ kinds( f, 'text' ).join( ' > ' ) }; ${ from } to ${ end })` );
		const jump = Math.max( ...fills.map( ( v, i ) => ( i ? Math.abs( v - fills[ i - 1 ] ) : Math.abs( v - from ) ) ) );
		const steps = new Set( fills ).size;
		check( reduced ? steps <= 2 : steps > 4 && jump < Math.abs( end - from ) * 0.7, `ruling mini cart 4 ${ where } ${ step }: ${ reduced ? 'reduced motion, at once' : 'the track runs to it, with no jump' } (${ steps } places, the largest step ${ jump })` );
	}
	await context.close();
}

/** (5) With no free-delivery rule, with one that counts items, and with an empty cart: no box, and no space held. */
async function noBox( browser, engine, lang, width ) {
	const L = plan[ lang ];
	const phone = width < 600;
	for ( const state of [ 'no rule', 'a rule that counts items', 'an empty cart' ] ) {
		const where = `[${ engine }, ${ lang }, ${ width }] ${ state }`;
		const { context, page } = await open( browser, L.home, width );
		if ( 'an empty cart' !== state ) {
			await add( page, L.rest, L.simple.id );
			// The store's answer as it is with such a rule: the page says no amount makes delivery free, and so does the cart.
			const none = { free: false, items_needed: 'no rule' === state ? null : 2, amount_needed: null };
			await page.route( ( url ) => /wc\/store\/v1\/cart\/?$/.test( url.pathname ), async ( route ) => {
				const answer = await route.fetch();
				const cart = await answer.json();
				cart.extensions.mizzey.free_shipping = none;
				await new Promise( ( r ) => setTimeout( r, 700 ) );
				await route.fulfill( { response: answer, json: cart } );
			} );
			// The page's state says the same, changed in place before the modules read it (readyState "interactive" comes
			// before deferred and module scripts run). Not a routed document: Chromium treats a fulfilled document as
			// public and its Private Network Access check then blocks every script and sheet it asks of this local site,
			// so the page never hydrated and the header cart stayed a plain link to the cart page.
			await page.addInitScript( () => document.addEventListener( 'readystatechange', () => {
				const data = document.getElementById( 'wp-script-module-data-@wordpress/interactivity' );
				if ( 'interactive' === document.readyState && data ) {
					data.textContent = data.textContent.replace( /"freeRule":true/g, '"freeRule":false' );
				}
			} ) );
			await page.goto( L.home, { waitUntil: 'load', timeout: TIMEOUT } );
			await page.waitForSelector( 'html[data-mizzey-ready]', { state: 'attached', timeout: TIMEOUT } ).catch( () => {} );
		}
		for ( const turn of [ 1, 2 ] ) {
			await page.evaluate( recordBox );
			await press( page, '.mizzey-header__cart', phone );
			// Through its loading rows to the answer.
			await page.waitForFunction( () => window.mzBox.some( ( x ) => x.loading ) && ! window.mzBox[ window.mzBox.length - 1 ].loading, null, { timeout: 30000 } ).catch( () => {} );
			await page.waitForTimeout( 1200 );
			const f = await boxFrames( page );
			check( f.length > 5 && f.some( ( x ) => x.loading ) && f.every( ( x ) => x.box === '' ) && new Set( f.map( ( x ) => x.body ) ).size === 1, `ruling mini cart 5 ${ where }, opening ${ turn }: no box and no space held, while it loads or after (${ f.length } frames, ${ f.filter( ( x ) => x.box !== '' ).length } with a box, the list at ${ [ ...new Set( f.map( ( x ) => x.body ) ) ] })` );
			await page.keyboard.press( 'Escape' );
			await closed( page, CART );
		}
		await page.unrouteAll( { behavior: 'ignoreErrors' } );
		await context.close();
	}
}

/* ---- A finger ----------------------------------------------------------------------------------------------------- */

const panelAt = ( page, sel ) => page.evaluate( ( s ) => {
	const r = document.querySelector( s + ' .mizzey-overlay__panel' ).getBoundingClientRect();
	return [ r.left, r.top, r.height ];
}, sel );

/** Press at a point, move by (dx, dy) in steps, and let go; what the panel did on the way. */
async function finger( page, sel, x, y, dx, dy, { steps = 10, wait = 40 } = {} ) {
	const from = await panelAt( page, sel );
	await page.mouse.move( x, y );
	await page.mouse.down();
	const seen = [];
	for ( let i = 1; i <= steps; i++ ) {
		await page.mouse.move( x + ( dx * i ) / steps, y + ( dy * i ) / steps );
		await page.waitForTimeout( wait );
		const at = await panelAt( page, sel );
		seen.push( [ Math.round( at[ 0 ] - from[ 0 ] ), Math.round( at[ 1 ] - from[ 1 ] ) ] );
	}
	await page.mouse.up();
	return seen;
}

const still = ( seen ) => seen.every( ( [ x, y ] ) => Math.abs( x ) <= 1 && Math.abs( y ) <= 1 );

/* ---- The price handles in the phone's filters ---------------------------------------------------------------------- */

async function price( browser, engine, lang ) {
	const where = `[${ engine }, ${ lang }, 390]`;
	const { context, page, errors } = await open( browser, plan[ lang ].category, 390, { finger: true } );
	const D = '.mizzey-listing__drawer';
	const id = await page.evaluate( ( s ) => document.querySelector( s ).id, D );
	await press( page, `[aria-controls="${ id }"]`, true );
	check( await opened( page, D ), `PLP-22 ${ where } the filters open` );
	await ready( page );
	await page.waitForTimeout( 800 );
	// Where each handle's middle is, from the input's own value.
	const thumbs = () => page.evaluate( ( s ) => [ ...document.querySelectorAll( s + ' .mizzey-price__input' ) ].map( ( i ) => {
		i.closest( '.mizzey-price__track' ).scrollIntoView( { block: 'center' } );
		const r = i.getBoundingClientRect();
		const thumb = parseFloat( getComputedStyle( document.documentElement ).getPropertyValue( '--mizzey-control-choice' ) ) || 24;
		const share = ( i.value - i.min ) / ( i.max - i.min );
		const along = thumb / 2 + share * ( r.width - thumb );
		return { x: 'rtl' === getComputedStyle( i ).direction ? r.right - along : r.left + along, y: r.top + r.height / 2, value: Number( i.value ) };
	} ), D );
	const sign = 'ar' === lang ? -1 : 1;
	let t = await thumbs();
	check( t.length === 2, `PLP-08 ${ where } the drawer has the two price handles (${ t.length })` );
	if ( t.length === 2 ) {
		// The low handle inward and back, then the high handle inward and back, then a drag that goes down from a handle.
		for ( const [ which, dx, dy, name ] of [ [ 0, 90 * sign, 6, 'low handle inward' ], [ 0, -60 * sign, 4, 'low handle outward' ], [ 1, -110 * sign, 6, 'high handle inward' ], [ 1, 60 * sign, 4, 'high handle outward' ], [ 1, -20 * sign, 160, 'high handle, the finger wandering down' ] ] ) {
			if ( ! await isOpen( page, D ) ) {
				await press( page, `[aria-controls="${ id }"]`, true );
				await opened( page, D );
				await page.waitForTimeout( 800 );
			}
			const was = ( await thumbs() )[ which ];
			const seen = await finger( page, D, was.x, was.y, dx, dy );
			await page.waitForTimeout( 500 );
			const now = ( await thumbs() )[ which ];
			const okDir = Math.abs( dx ) < 30 || Math.sign( now.value - was.value ) === Math.sign( dx * sign );
			check( await isOpen( page, D ) && still( seen ) && okDir, `PLP-08 PLP-22 ${ where } ${ name }: the handle moves (${ was.value } to ${ now.value }), the drawer stays open and in place (${ JSON.stringify( seen[ seen.length - 1 ] ) })` );
		}
		if ( 'chromium' === engine && await isOpen( page, D ) ) {
			// Real touch events, so the browser's own pointer events, range and touch-action apply.
			t = await thumbs();
			const cdp = await context.newCDPSession( page );
			const from = await panelAt( page, D );
			await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [ { x: t[ 1 ].x, y: t[ 1 ].y } ] } );
			let moved = 0;
			for ( let i = 1; i <= 10; i++ ) {
				await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [ { x: t[ 1 ].x - ( 80 * sign * i ) / 10, y: t[ 1 ].y } ] } );
				await page.waitForTimeout( 30 );
				moved = Math.max( moved, Math.abs( ( await panelAt( page, D ) )[ 0 ] - from[ 0 ] ) );
			}
			await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] } );
			await page.waitForTimeout( 400 );
			const now = ( await thumbs() )[ 1 ];
			check( await isOpen( page, D ) && moved <= 1 && now.value < t[ 1 ].value, `PLP-08 PLP-22 ${ where } real touch events on the high handle move it (${ t[ 1 ].value } to ${ now.value }) and not the drawer (${ moved })` );
		}
		if ( plan.shots ) {
			await page.screenshot( { path: path.join( plan.shots, `c28-price-${ engine }-${ lang }-390.png` ) } );
		}
		// The drawer itself still closes by a drag toward its edge, from its header.
		if ( await isOpen( page, D ) ) {
			const head = await page.locator( `${ D } .mizzey-overlay__title` ).boundingBox();
			await finger( page, D, head.x + head.width / 2, head.y + head.height / 2, -200 * sign, 2 );
			check( await closed( page, D ), `PLP-22 ${ where } dragged by its header toward its edge, the drawer still closes` );
		}
	}
	check( errors.length === 0, `${ where } price: no script error (${ errors.join( ' | ' ) })` );
	await context.close();
}

/* ---- Every bottom sheet -------------------------------------------------------------------------------------------- */

async function sheetChecks( page, where, name, sel, opener, reduced ) {
	const show = async () => {
		await opener();
		const ok = await opened( page, sel );
		await ready( page );
		await page.waitForTimeout( 700 );
		return ok;
	};
	if ( ! await show() ) {
		check( false, `comment 21 ${ where } ${ name }: opens` );
		return;
	}
	const at = await page.evaluate( ( s ) => {
		const r = document.querySelector( s + ' .mizzey-overlay__panel > [class*="__handle"]' ).getBoundingClientRect();
		return { x: r.left + r.width / 2, y: r.top + r.height / 2, h: r.height };
	}, sel );
	const [ left, , h ] = await panelAt( page, sel );
	check( at.h > 0 && near( left, 0 ), `comment 21 ${ where } ${ name }: a sheet across the screen, showing its handle` );
	if ( reduced ) {
		const seen = await finger( page, sel, at.x, at.y, 0, h * 0.4 );
		check( still( seen ) && await closed( page, sel ), `K-5 ${ where } ${ name }: reduced motion, it does not follow and closes at once past 30%` );
		return;
	}
	const small = await finger( page, sel, at.x, at.y, 0, h * 0.15, { wait: 60 } );
	await page.waitForTimeout( 500 );
	const back = await panelAt( page, sel );
	check( small[ small.length - 1 ][ 1 ] > h * 0.15 - 4 && await isOpen( page, sel ) && near( back[ 1 ], 844 - h, 1 ), `comment 21 ${ where } ${ name }: it follows the finger and springs back from 15% (${ small[ small.length - 1 ][ 1 ] } of ${ Math.round( h ) })` );
	await finger( page, sel, at.x, at.y, 0, h * 0.4 );
	const gone = await closed( page, sel );
	const focus = await page.evaluate( ( s ) => ( { rings: document.querySelectorAll( ':focus-visible' ).length, in: !! document.activeElement && document.activeElement !== document.body && ! document.activeElement.closest( s ), on: document.activeElement.className } ), sel );
	check( gone, `comment 21 ${ where } ${ name }: dragged down 40% by its handle, it closes` );
	check( focus.rings === 0 && focus.in, `K-5 ${ where } ${ name }: focus is back on its opener with no ring (${ JSON.stringify( focus ) })` );
	if ( ! await show() ) {
		check( false, `comment 21 ${ where } ${ name }: opens again` );
		return;
	}
	check( near( ( await panelAt( page, sel ) )[ 1 ], 844 - h, 1 ), `comment 21 ${ where } ${ name }: opened again it comes in whole` );
	// Nothing measured on the way: a flick is over in a few frames.
	await page.mouse.move( at.x, at.y );
	await page.mouse.down();
	await page.mouse.move( at.x, at.y + Math.max( 50, h * 0.2 ), { steps: 3 } );
	await page.mouse.up();
	check( await closed( page, sel ), `comment 21 ${ where } ${ name }: a flick down closes it` );
	await show();
	await page.keyboard.press( 'Escape' );
	check( await closed( page, sel ), `NFR-11 ${ where } ${ name }: Escape closes it` );
	await show();
	await page.mouse.click( 195, 20 );
	check( await closed( page, sel ), `NFR-11 ${ where } ${ name }: the scrim closes it` );
}

async function sheets( browser, engine, lang, reduced ) {
	const L = plan[ lang ];
	const where = `[${ engine }, ${ lang }, 390${ reduced ? ', reduced' : '' }]`;

	let o = await open( browser, L.category, 390, { finger: true, reduced } );
	await sheetChecks( o.page, where, 'Sort by', '.mizzey-listing__sheet', async () => press( o.page, `[aria-controls="${ await o.page.evaluate( () => document.querySelector( '.mizzey-listing__sheet' ).id ) }"]`, true ), reduced );
	await sheetChecks( o.page, where, 'Choose options', `.mizzey-card[data-product-id="${ L.variable }"] .mizzey-card-picker`, () => press( o.page, `.mizzey-card[data-product-id="${ L.variable }"] .mizzey-card__add`, true ), reduced );
	if ( await o.page.$( '.mizzey-consent-preferences dialog' ) ) {
		await sheetChecks( o.page, where, 'Cookie preferences', '.mizzey-consent-preferences dialog', () => press( o.page, 'footer a[href$="#cookie-preferences"], .mizzey-consent__preferences', true ), reduced );
	}
	await add( o.page, L.rest, L.simple.id );
	await add( o.page, L.rest, L.variation.id );
	await sheetChecks( o.page, where, 'Mini cart', CART, () => press( o.page, '.mizzey-header__cart', true ), reduced );
	if ( ! reduced ) {
		// The cart's own scroll comes first; at its top, a drag in the list closes.
		await press( o.page, '.mizzey-header__cart', true );
		await opened( o.page, CART );
		await o.page.waitForSelector( `${ CART } .mizzey-minicart__list .mizzey-minicart__line`, { timeout: 20000 } );
		await o.page.waitForTimeout( 1200 );
		const top = await o.page.evaluate( ( s ) => {
			const body = document.querySelector( s + ' .mizzey-minicart__body' );
			const filler = document.createElement( 'div' );
			filler.className = 'mz-filler';
			filler.style.cssText = 'block-size:2000px;flex:none';
			body.appendChild( filler );
			body.scrollTop = 120;
			return body.scrollTop;
		}, CART );
		const held = await finger( o.page, CART, 195, 420, 0, 300 );
		check( top === 120 && still( held ) && await isOpen( o.page, CART ), `comment 21 ${ where } Mini cart: with its list scrolled down, a drag there is the list's (${ JSON.stringify( held[ held.length - 1 ] ) })` );
		await o.page.evaluate( ( s ) => ( document.querySelector( s + ' .mizzey-minicart__body' ).scrollTop = 0 ), CART );
		await finger( o.page, CART, 195, 420, 0, 330 );
		check( await closed( o.page, CART ), `comment 21 ${ where } Mini cart: with its list at the top, a drag there closes it` );
	}
	check( o.errors.length === 0, `${ where } sheets: no script error (${ o.errors.join( ' | ' ) })` );
	await o.context.close();

	o = await open( browser, L.product, 390, { finger: true, reduced, share: true } );
	await sheetChecks( o.page, where, 'Share', '.mizzey-share', () => press( o.page, '.mizzey-buy__share', true ), reduced );
	if ( ! reduced ) {
		await press( o.page, '.mizzey-buy__share', true );
		await opened( o.page, '.mizzey-share' );
		await o.page.waitForTimeout( 500 );
		await o.page.locator( '.mizzey-share__close' ).tap();
		check( await closed( o.page, '.mizzey-share' ), `comment 21 ${ where } Share: its close button closes it` );
		if ( plan.shots ) {
			await press( o.page, '.mizzey-buy__share', true );
			await o.page.waitForTimeout( 700 );
			await o.page.screenshot( { path: path.join( plan.shots, `c28-share-${ engine }-${ lang }-390.png` ) } );
		}
	}
	check( o.errors.length === 0, `${ where } share: no script error (${ o.errors.join( ' | ' ) })` );
	await o.context.close();
}

/** From 1024 Share is still the popover under its button, its end edge on the button's. */
async function sharePopover( browser, engine, lang ) {
	const where = `[${ engine }, ${ lang }, 1440]`;
	const { context, page } = await open( browser, plan[ lang ].product, 1440 );
	await press( page, '.mizzey-buy__share', false );
	await opened( page, '.mizzey-share' );
	await page.waitForFunction( () => ! document.querySelector( '.mizzey-share' ).classList.contains( 'is-placing' ) );
	await page.waitForTimeout( 200 );
	// The popover is placed from the button at rest, and the button comes back from its press for about 320 ms
	// (specs/071 FR-018), so it is measured at rest too. One that stays pressed fails the check below.
	await page.waitForFunction( () => 'none' === getComputedStyle( document.querySelector( '.mizzey-buy__share' ) ).scale, null, { timeout: 3000 } ).catch( () => {} );
	const g = await page.evaluate( () => {
		const b = document.querySelector( '.mizzey-buy__share' ).getBoundingClientRect();
		const p = document.querySelector( '.mizzey-share__panel' ).getBoundingClientRect();
		return { end: 'rtl' === document.dir ? p.left - b.left : b.right - p.right, below: p.top - b.bottom, above: b.top - p.bottom, w: p.width, h: p.height };
	} );
	check( near( g.end, 0 ) && ( near( g.below, 8 ) || near( g.above, 8 ) ) && g.w < 500, `PDP-21 ${ where } Share is the popover 8 from its button, its end edge on the button's (${ JSON.stringify( g ) })` );
	await page.mouse.click( 20, 600 );
	check( await closed( page, '.mizzey-share' ), `PDP-21 ${ where } a press outside closes the popover` );
	await context.close();
}

/* ---- Toasts ---------------------------------------------------------------------------------------------------------- */

const NOTICE = ':is(.mizzey-card-toasts, .mizzey-buy-toasts) .mizzey-notice';

/** Watch for the next toast: where its first frames stand against its place at rest. */
const watchToast = ( page ) => page.evaluate( ( sel ) => {
	const rec = ( window.mzToast = { ys: [] } );
	document.querySelectorAll( sel ).forEach( ( n ) => n.remove() );
	const loop = () => {
		const n = document.querySelector( sel );
		if ( n ) {
			rec.ys.push( n.getBoundingClientRect().top );
		}
		if ( rec.ys.length < 90 ) {
			requestAnimationFrame( loop );
		}
	};
	loop();
}, NOTICE );

const toastAt = ( page ) => page.evaluate( ( sel ) => {
	const n = document.querySelector( sel );
	if ( ! n ) {
		return null;
	}
	const r = n.getBoundingClientRect();
	const hits = [ '.mizzey-tabbar', '.mizzey-buy-bar.is-shown', '.mizzey-consent:not([hidden])' ].filter( ( s ) => {
		const el = document.querySelector( s );
		const b = el && el.getClientRects().length ? el.getBoundingClientRect() : null;
		return b && r.left < b.right && r.right > b.left && r.top < b.bottom && r.bottom > b.top;
	} );
	const bar = document.querySelector( '.mizzey-consent:not([hidden])' );
	const top = bar && bar.getClientRects().length ? bar.getBoundingClientRect().top : null;
	const under = [ ...document.querySelectorAll( '.mizzey-tabbar, .mizzey-buy-bar.is-shown, .mizzey-consent:not([hidden])' ) ].filter( ( el ) => el.getClientRects().length ).map( ( el ) => el.getBoundingClientRect().top );
	return { over: ( under.length ? Math.min( ...under ) : window.innerHeight ) - r.bottom, top: r.top, bottom: window.innerHeight - r.bottom, left: r.left, right: document.documentElement.clientWidth - r.right, w: r.width, hits, overBar: top === null ? null : top - r.bottom, first: window.mzToast.ys[ 0 ], animation: getComputedStyle( n ).animationName, ms: parseFloat( getComputedStyle( n ).animationDuration ) };
}, NOTICE );

async function toasts( browser, engine, lang, width, reduced ) {
	const L = plan[ lang ];
	const phone = width < 600;
	const where = `[${ engine }, ${ lang }, ${ width }${ reduced ? ', reduced' : '' }]`;
	const start = ( t ) => ( 'ar' === lang ? t.left : t.right );
	// On a phone at the foot, 12 over whatever bar is there (the owner's ruling of 30 November 2026, the triage file; it
	// replaces "from the top on a phone" of 29 November).
	const placed = ( t ) => ( phone ? near( t.over, 12 ) && near( t.left, 16 ) && near( t.right, 16 ) : near( start( t ), 24 ) && near( t.w, 400 ) && ( t.overBar === null ? near( t.bottom, 24 ) : near( t.overBar, 24, 1.5 ) ) );
	const places = [ [ 'card', L.category, `.mizzey-card[data-product-id="${ L.simple.id }"] .mizzey-card__add` ], [ 'product page', L.product, '.mizzey-buy__add' ] ];
	for ( const [ name, url, button ] of places ) {
		const { context, page, errors } = await open( browser, url, width, { finger: phone, reduced } );
		if ( phone && 'product page' === name ) {
			// On a phone the product page confirms an add in the button; its toast is the refusal's.
			await page.route( '**/wc/store/v1/cart/add-item**', ( r ) => r.fulfill( { status: 400, contentType: 'application/json', body: JSON.stringify( { code: 'x', message: 'We do not have that many of this item. Please choose a lower quantity.' } ) } ) );
		}
		const show = async () => {
			await page.waitForFunction( () => ! document.querySelector( '.mizzey-card.is-busy' ) ).catch( () => {} );
			await watchToast( page );
			await press( page, button, phone );
			await page.waitForSelector( NOTICE, { timeout: 30000 } );
			await page.waitForTimeout( 700 );
			return toastAt( page );
		};
		// The cookie bar as a first visit has it, then answered.
		const bar = await page.evaluate( () => {
			const b = document.querySelector( '.mizzey-consent' );
			if ( b ) {
				b.hidden = false;
			}
			return !! b;
		} );
		let t = await show();
		measured[ `${ where } ${ name } toast` ] = t;
		check( t && placed( t ) && t.hits.length === 0, `comment 20 ${ where } ${ name }${ bar ? ', cookie bar shown' : '' }: ${ phone ? '12 over the bar at the foot, 16 from the sides' : '24 from the end edge, 24 over the bar or the bottom' }, over no bar (${ JSON.stringify( t ) })` );
		if ( reduced ) {
			check( t && near( t.first, t.top, 0.5 ), `K-5 ${ where } ${ name }: reduced motion, the toast is in place at once` );
		} else {
			check( t && t.first > t.top + 2 && near( t.ms, 0.5, 0.01 ), `comment 20 ${ where } ${ name }: it comes up from below over 500 ms (first ${ t && Math.round( t.first ) }, at rest ${ t && Math.round( t.top ) }, ${ t && t.ms } s)` );
		}
		if ( plan.shots ) {
			await page.screenshot( { path: path.join( plan.shots, `c28-toast-${ name.split( ' ' )[ 0 ] }-${ engine }-${ lang }-${ width }.png` ) } );
		}
		if ( bar ) {
			await page.evaluate( () => ( document.querySelector( '.mizzey-consent' ).hidden = true ) );
			await page.waitForTimeout( 300 );
			t = await show();
			check( t && placed( t ), `comment 20 ${ where } ${ name }, no cookie bar: ${ phone ? '12 over the tab bar, or the foot' : '24 from the bottom' } (${ JSON.stringify( t && { top: t.top, bottom: t.bottom } ) })` );
		}
		if ( 'card' === name && ! reduced ) {
			t = await show();
			// On a phone it stands in the open cart, 12 over its foot (30 November), and its life goes on; from 1024 wide
			// it is not shown under an open overlay, and waits.
			await press( page, '.mizzey-header__cart', phone );
			await opened( page, CART );
			const under = await page.evaluate( ( sel ) => [ ...document.querySelectorAll( sel ) ].filter( ( n ) => n.getClientRects().length ).length, NOTICE );
			if ( phone ) {
				// However long the cart took to open: another, made where it stands now.
				await page.evaluate( async () => ( await import( JSON.parse( document.querySelector( 'script[type="importmap"]' ).textContent ).imports[ 'mizzey-theme/toast' ] ) ).show( 'card', 'added' ) );
				await page.waitForTimeout( 700 );
			}
			const inCart = await page.evaluate( ( [ sel, cart ] ) => { const n = document.querySelector( sel ); const foot = document.querySelector( cart + ' .mizzey-minicart__foot' ); return !! n && !! n.closest( cart ) && Math.round( foot.getBoundingClientRect().top - n.getBoundingClientRect().bottom ); }, [ NOTICE, CART ] );
			if ( ! phone ) {
				await page.waitForTimeout( 5200 );
			}
			await page.keyboard.press( 'Escape' );
			await closed( page, CART );
			const back = await page.evaluate( ( sel ) => [ ...document.querySelectorAll( sel ) ].filter( ( n ) => n.getClientRects().length ).length, NOTICE );
			check( phone ? inCart === 12 && back === 1 : under === 0 && back === 1, `comment 20 ${ where } ${ phone ? 'in an open mini cart the toast stands 12 over its foot' : 'an open mini cart hides the toast, and it is there when the cart closes' } (${ under }, ${ back }, ${ inCart })` );
			if ( phone ) {
				await show();
				await page.evaluate( () => new Promise( ( r ) => setTimeout( r, 300 ) ) );
				const at = await page.locator( NOTICE ).boundingBox();
				const flick = async ( dx, dy, steps, wait ) => {
					await page.mouse.move( at.x + 120, at.y + 28 );
					await page.mouse.down();
					for ( let i = 1; i <= steps; i++ ) {
						await page.mouse.move( at.x + 120 + ( dx * i ) / steps, at.y + 28 + ( dy * i ) / steps );
						await page.waitForTimeout( wait );
					}
					const y = await page.evaluate( ( s ) => document.querySelector( s ).getBoundingClientRect().top, NOTICE );
					await page.mouse.up();
					await page.waitForTimeout( 450 );
					return { gone: await page.locator( NOTICE ).count() === 0, y };
				};
				const up = await flick( 0, -60, 6, 30 );
				check( ! up.gone && near( at.y - up.y, 15, 3 ), `comment 20 ${ where } pulled up, it only gives a little and stays (${ Math.round( up.y - at.y ) } for -60)` );
				const down = await flick( 0, 40, 5, 20 );
				check( down.gone && down.y > at.y + 20, `comment 20 ${ where } flicked down, the way it came, it goes (${ Math.round( down.y - at.y ) })` );
				await show();
				check( ( await flick( 'ar' === lang ? -190 : 190, 4, 8, 20 ) ).gone, `owner 25 Nov ${ where } flicked sideways it still goes` );
				const rings = await page.evaluate( () => document.querySelectorAll( ':focus-visible' ).length );
				check( rings === 0, `K-5 ${ where } no ring after the touches (${ rings })` );
			}
		}
		if ( 'product page' === name && phone ) {
			// The buy bar up: the toast is 12 over it.
			await page.evaluate( () => window.scrollTo( 0, 1400 ) );
			await page.waitForTimeout( 700 );
			const shown = await page.evaluate( () => !! document.querySelector( '.mizzey-buy-bar.is-shown' ) );
			if ( shown ) {
				await watchToast( page );
				await page.locator( '.mizzey-buy-bar__add' ).tap();
				await page.waitForSelector( NOTICE, { timeout: 30000 } );
				await page.waitForTimeout( 700 );
				t = await toastAt( page );
				check( t && near( t.over, 12 ) && t.hits.length === 0, `comment 20 ${ where } with the buy bar up, the toast is 12 over it and covers no bar (${ JSON.stringify( t ) })` );
			}
		}
		check( errors.length === 0, `${ where } ${ name }: no script error (${ errors.join( ' | ' ) })` );
		await context.close();
	}
}

async function guarded( name, fn ) {
	try {
		await fn();
	} catch ( e ) {
		check( false, `${ name } ran to the end: ${ String( e.message ).split( '\n' ).slice( 0, 2 ).join( ' ' ) }` );
	}
}

( async () => {
	const found = loadPlaywright();
	if ( ! found ) {
		throw new Error( 'Playwright was not found. Set PLAYWRIGHT_DIR.' );
	}
	for ( const engine of ( process.env.MIZZEY_ENGINES || 'chromium,webkit' ).split( ',' ) ) {
		const browser = await found.pw[ engine ].launch( 'chromium' === engine ? found.launch : { headless: true } );
		for ( const lang of ( process.env.MIZZEY_LANGS || 'en,ar' ).split( ',' ) ) {
			const tag = `${ engine } ${ lang }`;
			if ( only.includes( 'opening' ) ) {
				for ( const width of [ 1440, 390 ] ) {
					await guarded( `${ tag } opening ${ width }`, () => opening( browser, engine, lang, width, false ) );
				}
				await guarded( `${ tag } opening reduced`, () => opening( browser, engine, lang, 390, true ) );
			}
			if ( only.includes( 'box' ) ) {
				for ( const width of [ 1440, 390 ] ) {
					await guarded( `${ tag } box ${ width }`, () => change( browser, engine, lang, width, false ) );
					await guarded( `${ tag } no box ${ width }`, () => noBox( browser, engine, lang, width ) );
				}
				await guarded( `${ tag } box reduced`, () => change( browser, engine, lang, 390, true ) );
			}
			if ( only.includes( 'price' ) ) {
				await guarded( `${ tag } price`, () => price( browser, engine, lang ) );
			}
			if ( only.includes( 'sheets' ) ) {
				await guarded( `${ tag } sheets`, () => sheets( browser, engine, lang, false ) );
				await guarded( `${ tag } sheets reduced`, () => sheets( browser, engine, lang, true ) );
				await guarded( `${ tag } share popover`, () => sharePopover( browser, engine, lang ) );
			}
			if ( only.includes( 'toasts' ) ) {
				for ( const width of [ 1440, 390 ] ) {
					await guarded( `${ tag } toasts ${ width }`, () => toasts( browser, engine, lang, width, false ) );
				}
				await guarded( `${ tag } toasts reduced`, () => toasts( browser, engine, lang, 390, true ) );
			}
		}
		await browser.close();
	}
	answer( { checks, measured } );
} )().catch( ( error ) => {
	answer( { error: String( error && error.stack ? error.stack : error ), checks, measured } );
} );
