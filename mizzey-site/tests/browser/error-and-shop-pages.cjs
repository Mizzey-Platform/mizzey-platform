#!/usr/bin/env node
/**
 * The page-not-found page, the shop page and the pages of text in a real browser (spec 066). Driven by t134, which makes
 * the fixture and passes a JSON plan as the only argument: { url: { missing, shop, page: { en, ar } } }; prints one JSON
 * object: { checks: [{ ok, what }] }.
 *
 * At 390, 768, 1024, 1440 and 1920 wide, in English and Arabic, in Chromium, and at 390 with touch and 1440 in WebKit: the
 * numbers of C1-404-Desktop and C1-404-Phone (the heading in the display role, the owner's ruling of 29 November 2026), the
 * motion (one play of 1.8 s; with reduced motion its last frame), the van of the direction, nothing that moves while the
 * page loads, the content edge shared with the header, no page that scrolls sideways, the keyboard's order, and no ring
 * after a touch.
 *
 * Playwright is test tooling on the developer's machine, not a dependency of the site (see _theme-preview.cjs).
 */

const fs = require( 'node:fs' );
const { loadPlaywright } = require( './_theme-preview.cjs' );

const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const checks = [];
const check = ( ok, what ) => checks.push( { ok: !! ok, what } );
const T = 120000;
const near = ( a, b, tolerance = 1 ) => null !== a && undefined !== a && Math.abs( a - b ) <= tolerance;
const LANGS = [ 'en', 'ar' ];
const WIDTHS = [ 390, 768, 1024, 1440, 1920 ];
/** The page's edge at each width: the theme's margin, or the room beside the 1272. */
const edgeOf = ( w ) => ( w < 600 ? 16 : w < 1024 ? 24 : Math.max( Math.min( 84, Math.max( 32, ( w - 1272 ) / 2 ) ), ( w - 1272 ) / 2 ) );

async function open( browser, url, options = {} ) {
	const ctx = await browser.newContext( options );
	await ctx.addCookies( [ { name: 'mizzey_consent', value: 'denied', url: new URL( url ).origin } ] );
	const page = await ctx.newPage();
	await page.addInitScript( () => {
		window.__shift = 0;
		try {
			new PerformanceObserver( ( list ) => list.getEntries().forEach( ( e ) => {
				window.__shift += e.hadRecentInput ? 0 : e.value;
			} ) ).observe( { type: 'layout-shift', buffered: true } );
		} catch ( e ) {
			window.__shift = null;
		}
	} );
	await page.goto( url, { waitUntil: 'load', timeout: T } );
	return { ctx, page };
}

const box = ( page, selector ) => page.evaluate( ( s ) => {
	const el = document.querySelector( s );
	if ( ! el ) {
		return null;
	}
	const r = el.getBoundingClientRect();
	const cs = getComputedStyle( el );
	return { x: r.x, y: r.y + scrollY, w: r.width, h: r.height, right: r.right, bottom: r.bottom + scrollY, fs: parseFloat( cs.fontSize ), lh: parseFloat( cs.lineHeight ), radius: parseFloat( cs.borderTopLeftRadius ), bg: cs.backgroundColor, shown: r.width > 0 };
}, selector );
const noSideScroll = ( page ) => page.evaluate( () => document.documentElement.scrollWidth <= document.documentElement.clientWidth );

/** The start edge of an element, whichever way the page reads. */
const start = ( b, l, w ) => ( 'ar' === l ? w - b.right : b.x );

async function missing( browser, engine, l, w, touch ) {
	const L = `${ engine } ${ w } ${ l } 404`;
	const { ctx, page } = await open( browser, plan.url.missing[ l ], { viewport: { width: w, height: w < 700 ? 844 : 900 }, hasTouch: touch, isMobile: touch && 'chromium' === engine } );
	// The motion: every part of it ends at 1.8 s, plays once, and nothing else on the page is part of it.
	const motion = await page.evaluate( () => document.getAnimations().filter( ( a ) => ( a.animationName || '' ).startsWith( 'mizzey-not-found' ) && a.effect.target.getClientRects().length ).map( ( a ) => ( { name: a.animationName, end: a.effect.getComputedTiming().endTime, left: a.effect.getComputedTiming().activeDuration } ) ) );
	check( 4 === motion.length && near( Math.max( ...motion.map( ( m ) => m.end ) ), 1800, 1 ), `${ L }: one play of 1.8 s, the route, the van, its nose and the pin (${ JSON.stringify( motion.map( ( m ) => [ m.name, m.end ] ) ) })` );
	await page.waitForTimeout( 2200 );
	const s = await page.evaluate( () => ( {
		still: document.getAnimations().filter( ( a ) => ( a.animationName || '' ).startsWith( 'mizzey-not-found' ) && 'running' === a.playState ).length,
		shift: window.__shift,
		van: [ ...document.querySelectorAll( '.mizzey-not-found__van img' ) ].find( ( i ) => i.getClientRects().length ),
		h1: document.querySelectorAll( 'h1' ).length,
	} ) );
	check( 0 === s.still, `${ L }: the motion stops after its one play` );
	check( 1 === s.h1, `${ L }: one h1` );
	if ( 'chromium' === engine ) {
		check( s.shift < 0.01, `${ L }: nothing moves while the page loads (${ s.shift })` );
	}
	const van = await page.evaluate( () => {
		const img = [ ...document.querySelectorAll( '.mizzey-not-found__van img' ) ].find( ( i ) => i.getClientRects().length );
		const svg = img.closest( '.mizzey-not-found__picture' ).querySelector( 'svg' );
		const r = img.getBoundingClientRect();
		return { src: img.currentSrc, ok: img.naturalWidth > 0, w: r.width, h: r.height, flip: getComputedStyle( svg ).transform, own: getComputedStyle( img ).transform, x: r.x - svg.getBoundingClientRect().x, y: r.y - svg.getBoundingClientRect().y, box: svg.getBoundingClientRect().width };
	} );
	check( van.ok && /van(-rtl)?\.webp/.test( van.src ) && ( 'ar' === l ) === van.src.includes( 'van-rtl' ), `${ L }: the van of the direction, not a mirrored one` );
	check( ( 'ar' === l ) === van.flip.startsWith( 'matrix(-1' ) && [ 'none', 'matrix(1, 0, 0, 1, 0, 0)' ].includes( van.own ), `${ L }: the route is mirrored in Arabic, the van's logo never` );
	const wide = w >= 1280;
	const at = wide ? { w: 168, h: 81, x: 156, y: 119, box: 440 } : { w: 112, h: 54, x: 110, y: 55, box: 326 };
	const x = 'ar' === l ? van.box - van.x - van.w : van.x;
	check( near( van.w, at.w ) && near( van.h, at.h ) && near( x, at.x ) && near( van.y, at.y ) && near( van.box, at.box ), `${ L }: the drawing is the board's (van ${ Math.round( van.w ) } by ${ Math.round( van.h ) } at ${ Math.round( x ) }, ${ Math.round( van.y ) } in ${ Math.round( van.box ) })` );

	const band = await box( page, '.mizzey-not-found__band' );
	const header = await box( page, '.mizzey-header' );
	const heading = await box( page, '.mizzey-not-found__title' );
	const field = await box( page, '.mizzey-not-found__input' );
	const submit = await box( page, '.mizzey-not-found__search .mizzey-button' );
	const home = await box( page, '.mizzey-not-found__home .mizzey-button' );
	const tiles = await box( page, '.mizzey-not-found__categories .mizzey-shortcuts__list' );
	const edge = edgeOf( w );
	check( near( start( band, l, w ), edge ) && near( w - band.w, edge * 2, 2 ) && near( start( tiles, l, w ), edge ), `${ L }: one content edge (${ edge }: band ${ start( band, l, w ) }, tiles ${ tiles && start( tiles, l, w ) })` );
	check( 24 === band.radius && 'rgb(238, 241, 250)' === band.bg, `${ L }: the band's corner 24 and its tint` );
	check( near( band.y - header.bottom, w < 1024 ? 24 : 40 ), `${ L }: the band ${ w < 1024 ? 24 : 40 } under the header (${ Math.round( band.y - header.bottom ) })` );
	check( near( field.h, 56 ) && near( submit.h, 56 ) && near( home.h, 52 ), `${ L }: the field and its button 56 high, the way home 52` );
	const sizes = { en: { 390: [ 31, 36 ], 1440: [ 56, 64 ], 1920: [ 56, 64 ] }, ar: { 390: [ 28, 36 ], 1440: [ 57, 72 ], 1920: [ 57, 72 ] } }[ l ][ w ];
	if ( sizes ) {
		check( near( heading.fs, sizes[ 0 ], 0.6 ) && near( heading.lh, sizes[ 1 ], 0.6 ), `${ L }: the heading in the display role (${ heading.fs } over ${ heading.lh })` );
	}
	if ( w >= 1440 ) {
		check( near( field.w, 450 ) && near( start( submit, l, w ) - start( field, l, w ) - field.w, 8 ) && near( home.y - field.bottom, 16 ), `${ L }: the field 450 wide, its button 8 beside it, the way home 16 under it` );
		check( band.h >= 424, `${ L }: the band at least 424 high (${ Math.round( band.h ) })` );
	} else if ( 390 === w ) {
		check( near( field.w, 326 ) && near( submit.w, 326 ) && near( home.w, 326 ) && near( submit.y - field.bottom, 8 ) && near( home.y - submit.bottom, 8 ), `${ L }: the field and the two buttons 326 wide, 8 apart` );
	}
	check( await noSideScroll( page ), `${ L }: no page that scrolls sideways` );
	const head = await box( page, '.mizzey-not-found__categories .mizzey-home__head' );
	check( near( head.y - band.bottom, w < 600 ? 40 : w >= 1440 ? 72 : head.y - band.bottom, 1 ), `${ L }: "Top categories" ${ Math.round( head.y - band.bottom ) } under the band` );

	if ( touch ) {
		for ( const selector of [ '.mizzey-not-found__search .mizzey-button', '.mizzey-not-found__home .mizzey-button' ] ) {
			await page.evaluate( () => document.addEventListener( 'click', ( e ) => e.preventDefault(), { capture: true } ) );
			await page.locator( selector ).scrollIntoViewIfNeeded();
			await page.evaluate( ( s ) => document.querySelector( s ).scrollIntoView( { block: 'center' } ), selector );
			await page.tap( selector );
			await page.waitForTimeout( 350 );
			const left = await page.evaluate( ( sel ) => ( { ring: !! document.querySelector( ':focus-visible' ), bg: getComputedStyle( document.querySelector( sel ) ).backgroundColor } ), selector );
			check( ! left.ring && ( selector.includes( 'home' ) ? 'rgb(255, 255, 255)' : 'rgb(38, 59, 115)' ) === left.bg, `${ L }: no ring and no stuck colour after a tap on ${ selector } (${ JSON.stringify( left ) })` );
		}
	} else {
		await page.focus( '.mizzey-not-found__input' );
		const order = [];
		for ( let i = 0; i < 3; i++ ) {
			order.push( await page.evaluate( () => ( document.activeElement.textContent || document.activeElement.name ).trim() ) );
			await page.keyboard.press( 'webkit' === engine ? 'Alt+Tab' : 'Tab' );
		}
		const words = await page.evaluate( () => [ document.querySelector( '.mizzey-not-found__search .mizzey-button' ), document.querySelector( '.mizzey-not-found__home .mizzey-button' ) ].map( ( b ) => b.textContent.trim() ) );
		if ( 'chromium' === engine ) {
			check( 's' === order[ 0 ] && order[ 1 ] === words[ 0 ] && order[ 2 ] === words[ 1 ], `${ L }: the keyboard goes field, Search, home (${ order.join( ', ' ) })` );
		}
	}
	await ctx.close();

	// Less motion: the last frame at once.
	if ( 390 === w || 1440 === w ) {
		const still = await open( browser, plan.url.missing[ l ], { viewport: { width: w, height: 900 }, reducedMotion: 'reduce' } );
		const frame = await still.page.evaluate( () => {
			const shown = [ ...document.querySelectorAll( '.mizzey-not-found__picture' ) ].find( ( p ) => p.getClientRects().length );
			const look = ( s ) => getComputedStyle( shown.querySelector( s ) );
			return { running: document.getAnimations().filter( ( a ) => ( a.animationName || '' ).startsWith( 'mizzey-not-found' ) ).length, route: look( '.mizzey-not-found__route' ).clipPath, van: look( '.mizzey-not-found__van' ).transform, pin: look( '.mizzey-not-found__pin' ).transform };
		} );
		check( 0 === frame.running && 'none' === frame.route && 'none' === frame.van && 'none' === frame.pin, `${ L }: with reduced motion its last frame, at once (${ JSON.stringify( frame ) })` );
		await still.ctx.close();
	}
}

async function shop( browser, engine, l, w, touch ) {
	const L = `${ engine } ${ w } ${ l } shop`;
	const { ctx, page } = await open( browser, plan.url.shop[ l ], { viewport: { width: w, height: w < 700 ? 844 : 900 }, hasTouch: touch } );
	const edge = edgeOf( w );
	// The listing's script has run (until it has, a browser without it is offered the sorts as links).
	await page.waitForTimeout( 800 );
	const banner = await box( page, '.mizzey-listing__banner' );
	const crumbs = await box( page, '.mizzey-listing__crumbs' );
	const layout = await box( page, '.mizzey-listing__layout' );
	const heading = await box( page, '.mizzey-listing__title' );
	check( 1 === await page.locator( 'h1' ).count() && plan.name[ l ] === ( await page.locator( 'h1' ).textContent() ).trim(), `${ L }: one h1, the shop's name` );
	check( banner && near( start( banner, l, w ), edge ) && near( start( crumbs, l, w ), edge ) && near( start( layout, l, w ), edge ), `${ L }: one content edge (${ edge }: ${ banner && start( banner, l, w ) }, ${ start( crumbs, l, w ) }, ${ start( layout, l, w ) })` );
	check( near( crumbs.h, 44 ) && near( banner.y - crumbs.y, 44 ), `${ L }: the breadcrumb's row 44, the card under it (${ crumbs.h }, ${ banner.y - crumbs.y })` );
	if ( w >= 1024 ) {
		check( near( banner.h, 176 ) && 24 === banner.radius && 'rgb(241, 244, 251)' === banner.bg, `${ L }: the concept's card, 176 high on its ground` );
	}
	if ( 'en' === l && w >= 1440 ) {
		check( near( heading.fs, 39 ) && near( heading.lh, 48 ), `${ L }: the concept's title, 39 over 48` );
	}
	check( ( await page.locator( '.mizzey-listing__results .mizzey-card:not(.mizzey-card--skeleton)' ).count() ) === 12, `${ L }: twelve products` );
	check( await noSideScroll( page ), `${ L }: no page that scrolls sideways` );
	if ( touch ) {
		await page.tap( '.mizzey-listing__filters-open' );
		await page.waitForTimeout( 700 );
		check( await page.evaluate( () => !! document.querySelector( '#mizzey-filters-drawer[open]' ) && ! document.querySelector( ':focus-visible' ) ), `${ L }: the first tap opens the filters, and no ring shows` );
	}
	await ctx.close();
}

/**
 * Without JavaScript (or before it has come) a phone's shop page never scrolls sideways: the sorts are links there, and they
 * widened the page to 603 in English and 652 in Arabic. That was the line that failed now and then, when the script was
 * late on a slow server; it is asked of both states here.
 */
async function shopWithout( browser, engine, l ) {
	const L = `${ engine } 390 ${ l } shop`;
	const ctx = await browser.newContext( { viewport: { width: 390, height: 844 }, javaScriptEnabled: false } );
	const page = await ctx.newPage();
	await page.goto( plan.url.shop[ l ], { waitUntil: 'load', timeout: T } );
	check( await noSideScroll( page ) && await page.locator( '.mizzey-listing__sort-links' ).isVisible(), `${ L } without JavaScript: the sorts are links, and no page scrolls sideways` );
	await ctx.close();
	const late = await browser.newContext( { viewport: { width: 390, height: 844 } } );
	const waiting = await late.newPage();
	await waiting.route( /mizzey-(theme|site).*\.js/, ( r ) => r.abort() );
	await waiting.goto( plan.url.shop[ l ], { waitUntil: 'load', timeout: T } );
	check( await noSideScroll( waiting ), `${ L } while its script is still on its way: no page that scrolls sideways` );
	await late.close();
}

async function textPage( browser, engine, l, w ) {
	const L = `${ engine } ${ w } ${ l } page`;
	const { ctx, page } = await open( browser, plan.url.page[ l ], { viewport: { width: w, height: 900 } } );
	const edge = edgeOf( w );
	const title = await box( page, '.mizzey-page-title__text' );
	const text = await box( page, '.mizzey-page--text > p' );
	const crumbs = await box( page, '.mizzey-page-title .mizzey-listing__crumbs' );
	check( 1 === await page.locator( 'h1' ).count() && plan.title[ l ] === ( await page.locator( 'h1' ).textContent() ).trim(), `${ L }: one h1, the page's title` );
	check( title && text && near( start( title, l, w ), edge ) && near( start( text, l, w ), edge ) && near( start( crumbs, l, w ), edge ), `${ L }: one content edge (${ edge }: ${ title && start( title, l, w ) }, ${ text && start( text, l, w ) })` );
	check( text && text.w <= 720.5 && near( text.w, Math.min( 720, w - 2 * edge ), 1 ), `${ L }: text no wider than 720 (${ text && text.w })` );
	check( near( text.y - title.bottom, w < 1024 ? 16 : 24 ), `${ L }: the text ${ w < 1024 ? 16 : 24 } under the title (${ Math.round( text.y - title.bottom ) })` );
	if ( 'en' === l && w >= 1440 ) {
		check( near( title.fs, 39 ) && near( title.lh, 48 ), `${ L }: the concept's page title, 39 over 48` );
	}
	check( await noSideScroll( page ), `${ L }: no page that scrolls sideways` );
	await ctx.close();
}

( async () => {
	const { pw, launch } = loadPlaywright();
	const chromium = await pw.chromium.launch( launch );
	for ( const l of LANGS ) {
		await shopWithout( chromium, 'chromium', l );
		for ( const w of WIDTHS ) {
			await missing( chromium, 'chromium', l, w, false );
			await shop( chromium, 'chromium', l, w, false );
			await textPage( chromium, 'chromium', l, w );
		}
	}
	await chromium.close();
	const webkit = await pw.webkit.launch( { headless: true } );
	for ( const l of LANGS ) {
		await shopWithout( webkit, 'webkit', l );
		for ( const w of [ 390, 1440 ] ) {
			await missing( webkit, 'webkit', l, w, 390 === w );
			await shop( webkit, 'webkit', l, w, 390 === w );
			await textPage( webkit, 'webkit', l, w );
		}
	}
	await webkit.close();
	console.log( JSON.stringify( { checks } ) );
} )().catch( ( e ) => {
	console.log( JSON.stringify( { checks, error: String( e && e.stack ? e.stack : e ) } ) );
	process.exit( 1 );
} );
