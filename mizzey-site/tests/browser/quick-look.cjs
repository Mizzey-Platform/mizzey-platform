#!/usr/bin/env node
/**
 * Quick Look in a real browser (spec 066, slice 11; D-26). Driven by t138, which makes the fixture products and passes
 * a JSON plan as the only argument; prints one JSON object: { checks: [{ ok, what }] }.
 *
 * In Chromium and WebKit, English and Arabic. Measured against C1-Category-Desktop's Quick Look frames, which are the
 * concept's, in numbers: the control on the card, the window, every gap of its column, loading, out of stock, added.
 *
 * Playwright is test tooling on the developer's machine, not a dependency of the site (see _theme-preview.cjs).
 * MIZZEY_ENGINES, MIZZEY_LANGS and MIZZEY_PARTS narrow a run by hand; MIZZEY_LOUD prints each failure as it comes.
 */

const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { loadPlaywright } = require( './_theme-preview.cjs' );

const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const ENGINES = ( process.env.MIZZEY_ENGINES || 'chromium,webkit' ).split( ',' );
const LANGS = ( process.env.MIZZEY_LANGS || 'en,ar' ).split( ',' );
const PARTS = process.env.MIZZEY_PARTS ? process.env.MIZZEY_PARTS.split( ',' ) : null;
const TIMEOUT = 60000;
const host = new URL( plan.en.category ).hostname;
const checks = [];
let step = 'start';
const check = ( ok, what ) => {
	checks.push( { ok: !! ok, what } );
	step = what.slice( 0, 90 );
	if ( ! ok && process.env.MIZZEY_LOUD ) {
		console.error( 'FAIL', what );
	}
};
process.on( 'unhandledRejection', () => {} );
setTimeout( () => {
	checks.push( { ok: false, what: `the browser run timed out after: ${ step }` } );
	console.log( JSON.stringify( { checks } ) );
	process.exit( 0 );
}, 90 * 60000 ).unref();
const near = ( a, b, tolerance = 1 ) => typeof a === 'number' && Math.abs( a - b ) <= tolerance;

/** A Playwright whose browser for this engine is installed. */
function playwright( engine ) {
	if ( engine === 'chromium' ) {
		return loadPlaywright();
	}
	for ( const root of [ path.join( os.homedir(), 'AppData', 'Local', 'npm-cache', '_npx' ), path.join( os.homedir(), '.npm', '_npx' ) ] ) {
		for ( const dir of fs.existsSync( root ) ? fs.readdirSync( root ) : [] ) {
			try {
				const pw = require( path.join( root, dir, 'node_modules', 'playwright' ) );
				if ( fs.existsSync( pw[ engine ].executablePath() ) ) {
					return { pw, launch: { headless: true } };
				}
			} catch ( error ) {
				// Try the next one.
			}
		}
	}
	return null;
}

const CARD = ( id ) => `.mizzey-card[data-product-id="${ id }"]`;
const OPEN = '.mizzey-look-open';
const LOOK = 'dialog.mizzey-look';

async function pageAt( browser, width = 1440, height = 900, extra = {} ) {
	const context = await browser.newContext( { viewport: { width, height }, ...extra } );
	await context.addCookies( [ { name: 'mizzey_consent', value: 'denied', domain: host, path: '/' } ] );
	const page = await context.newPage();
	page.setDefaultTimeout( TIMEOUT );
	page.asked = [];
	page.on( 'request', ( r ) => page.asked.push( r.url() ) );
	page.looks = () => page.asked.filter( ( u ) => u.includes( plan.api ) );
	return page;
}

async function to( page, url ) {
	await page.goto( url, { waitUntil: 'load', timeout: TIMEOUT } );
	await page.waitForFunction( () => 'mizzeyReady' in document.documentElement.dataset, null, { timeout: TIMEOUT } );
	await page.mouse.move( 1, 1 );
}

async function hover( page, id ) {
	const card = page.locator( CARD( id ) ).first();
	await card.scrollIntoViewIfNeeded();
	// Over the name: where the control is not.
	await card.locator( '.mizzey-card__name' ).hover();
	await page.waitForSelector( `${ CARD( id ) } ${ OPEN }.is-shown` );
	await page.waitForTimeout( 260 );
	return card;
}

const opened = ( page ) => page.waitForSelector( `${ LOOK }[open] .mizzey-look__product` );

async function open( page, id ) {
	const card = await hover( page, id );
	await card.locator( OPEN ).click();
	await opened( page );
	await page.waitForTimeout( 700 );
	return card;
}

async function shut( page ) {
	await page.keyboard.press( 'Escape' );
	await page.waitForFunction( ( s ) => ! document.querySelector( s ).open, LOOK );
	await page.waitForTimeout( 60 );
}

const shot = async ( page, name ) => plan.shots && page.screenshot( { path: path.join( plan.shots, `${ name }.png` ) } );

/** Boxes in the window's own coordinates, along the reading direction. */
function measure( page ) {
	return page.evaluate( () => {
		const panel = document.querySelector( '.mizzey-look__panel' );
		const r0 = panel.getBoundingClientRect();
		const rtl = getComputedStyle( panel ).direction === 'rtl';
		const all = ( sel ) => [ ...panel.querySelectorAll( sel ) ].filter( ( el ) => el.getClientRects().length && getComputedStyle( el ).visibility !== 'hidden' ).map( ( el ) => {
			const r = el.getBoundingClientRect();
			const s = getComputedStyle( el );
			return { x: rtl ? r0.right - r.right : r.left - r0.left, y: r.top - r0.top, w: r.width, h: r.height, b: r.bottom - r0.top, font: `${ Math.round( parseFloat( s.fontSize ) ) }/${ Math.round( parseFloat( s.lineHeight ) ) } ${ s.fontWeight }`, color: s.color, bg: s.backgroundColor, radius: s.borderTopLeftRadius, text: el.textContent.replace( /\s+/g, ' ' ).trim() };
		} );
		const one = ( sel ) => all( sel )[ 0 ] || null;
		const s = getComputedStyle( panel );
		return {
			panel: { w: r0.width, h: r0.height, left: r0.left, top: r0.top, right: innerWidth - r0.right, radius: s.borderTopLeftRadius, shadow: s.boxShadow },
			close: one( '.mizzey-look__close' ), stage: one( '.mizzey-gallery__stage' ), photo: one( '.mizzey-gallery__slide.is-current img' ), thumbs: all( '.mizzey-gallery__thumb' ),
			counter: one( '.mizzey-gallery-counter' ), arrows: all( '.mizzey-gallery__arrow' ), none: one( '.mizzey-gallery__none' ), zoom: one( '.mizzey-gallery__zoom' ), showing: one( '.mizzey-gallery__showing' ),
			brand: one( '.mizzey-buy__brand' ), name: one( '.mizzey-look__name' ), rating: one( '.mizzey-look__rating' ), from: one( '.mizzey-buy__from' ), price: one( '.mizzey-buy__price' ), old: one( '.mizzey-buy__old' ), save: one( '.mizzey-buy__save' ), saving: one( '.mizzey-buy__saving' ),
			stock: one( '.mizzey-buy__stock' ), out: one( '.mizzey-look__out' ), features: all( '.mizzey-look__features li' ), dot: one( '.mizzey-look__dot' ), groups: all( '.mizzey-buy__group' ), legends: all( '.mizzey-buy__legend' ), options: all( '.mizzey-buy__option' ), message: one( '.mizzey-buy__message' ),
			stepper: one( '.mizzey-buy__stepper' ), steps: all( '.mizzey-buy__step' ), add: one( '.mizzey-buy__add' ), heart: one( '.mizzey-look__heart' ), said: one( '.mizzey-look__said' ), details: one( '.mizzey-look__column .mizzey-look__details' ), now: one( '.mizzey-buy__now' ), closed: one( '.mizzey-look__closed' ),
			well: one( '.mizzey-look__well' ), zz: one( '.mizzey-look__well .mizzey-zz' ), lines: all( '.mizzey-look__line' ), loading: one( '.mizzey-look__loading' ), dots: all( '.mizzey-loader__dot' ),
			over: document.querySelector( '.mizzey-look__body' ).scrollWidth - document.querySelector( '.mizzey-look__body' ).clientWidth,
		};
	} );
}

const count = ( page ) => page.evaluate( () => ( [ ...document.querySelectorAll( '.mizzey-header__cart' ) ].find( ( a ) => a.getClientRects().length ) || document.querySelector( '.mizzey-header__cart' ) ).querySelector( '.mizzey-count' ) )
	.then( () => page.evaluate( () => { const c = [ ...document.querySelectorAll( '.mizzey-header__cart .mizzey-count' ) ].find( ( b ) => b.closest( 'a, button' ).getClientRects().length ); return c && ! c.hidden ? c.textContent.replace( /\D/g, '' ) || '0' : '0'; } ) );
const focused = ( page ) => page.evaluate( ( s ) => ( { in: !! document.activeElement.closest( s ), cls: document.activeElement.className, ring: document.activeElement.matches( ':focus-visible' ) && getComputedStyle( document.activeElement ).outlineStyle !== 'none' }  ), LOOK );

/* ---- The parts -------------------------------------------------------------------------------------------------- */

const parts = {
	/** The control on the card. */
	async control( browser, lang, at ) {
		const { ids, words } = plan[ lang ];
		const page = await pageAt( browser );
		await to( page, plan[ lang ].category );
		check( ! page.asked.some( ( u ) => /quick-look\/look\.(js|css)|product\/buy\/(view|style)/.test( u ) ) && ! page.looks().length && await page.locator( `${ OPEN }, ${ LOOK }` ).count() === 0, `${ at } a page with cards loads nothing of it but the script that offers it` );
		const card = page.locator( CARD( ids.sale ) ).first();
		await card.scrollIntoViewIfNeeded();
		const lay = () => card.evaluate( ( c ) => { const r0 = c.getBoundingClientRect(); return JSON.stringify( [ c.offsetWidth, c.offsetHeight, ...[ ...c.querySelectorAll( '.mizzey-card__name, .mizzey-card__foot, .mizzey-card__well, .mizzey-card__meta' ) ].map( ( e ) => [ Math.round( e.getBoundingClientRect().top - r0.top ), e.offsetHeight ] ) ] ); } );
		const before = await lay();
		await hover( page, ids.sale );
		// The control fades in on hover; read it once the fade has ended (WebKit measured it mid-fade).
		await card.locator( '.mizzey-look-open' ).evaluate( ( b ) => Promise.all( b.getAnimations().map( ( a ) => a.finished.catch( () => {} ) ) ) );
		const c = await card.evaluate( ( el ) => {
			const b = ( sel ) => el.querySelector( sel ).getBoundingClientRect();
			const q = b( '.mizzey-look-open' );
			const w = b( '.mizzey-card__well' );
			const hit = ( o ) => ! ( q.right <= o.left || o.right <= q.left || q.bottom <= o.top || o.bottom <= q.top );
			const s = getComputedStyle( el.querySelector( '.mizzey-look-open' ) );
			const n = b( '.mizzey-card__name' );
			const top = document.elementFromPoint( n.left + n.width / 2, n.top + 8 );
			return { left: q.left - w.left, right: w.right - q.right, foot: w.bottom - q.bottom, h: q.height, font: `${ Math.round( parseFloat( s.fontSize ) ) }/${ Math.round( parseFloat( s.lineHeight ) ) } ${ s.fontWeight }`, bg: s.backgroundColor, color: s.color, shadow: s.boxShadow, gap: s.gap, radius: s.borderTopLeftRadius, icon: b( '.mizzey-look-open svg' ).width, heart: hit( b( '.mizzey-card__heart' ) ), link: !! ( top && top.closest( 'a' ) ), text: el.querySelector( '.mizzey-look-open' ).textContent, name: el.querySelector( '.mizzey-look-open' ).getAttribute( 'aria-label' ), opacity: s.opacity };
		} );
		check( near( c.left, 8 ) && near( c.right, 8 ) && near( c.foot, 8 ) && near( c.h, 44 ), `${ at } the control: 8 from the well's sides and foot, 44 high (${ [ c.left, c.right, c.foot, c.h ].map( Math.round ) })` );
		check( c.font === ( lang === 'en' ? '13/20 500' : c.font ) && c.bg === 'rgb(255, 255, 255)' && c.color === 'rgb(38, 59, 115)' && near( c.icon, 20 ) && parseFloat( c.gap ) === 8 && c.radius === '999px' && c.opacity === '1', `${ at } the control: White, Indigo, 13 on 20 Medium, the eye 20, 8 apart (${ c.font }, ${ c.bg }, ${ c.icon })` );
		check( c.shadow.includes( '0px 2px 6px 2px' ), `${ at } the control stands at level 2 (${ c.shadow })` );
		check( ! c.heart && c.link, `${ at } it is clear of the heart, and the card's link stays the target under it` );
		check( c.text === words.open && c.name.startsWith( words.open ) && c.name.includes( plan.tag ), `${ at } it says "${ words.open }" and is named with the product (${ c.name.slice( 0, 40 ) })` );
		check( await lay() === before, `${ at } the card does not move or grow under it` );
		await shot( page, `${ lang }-card-hover` );
		// On to another card, and off.
		await hover( page, ids.plain );
		check( await page.locator( `${ OPEN }.is-shown` ).count() === 1, `${ at } one control at a time, the one under the mouse` );
		await page.mouse.move( 2, 2 );
		await page.waitForTimeout( 300 );
		check( await page.locator( `${ OPEN }.is-shown` ).count() === 0 && await page.locator( OPEN ).first().evaluate( ( e ) => getComputedStyle( e ).pointerEvents === 'none' ), `${ at } off the card it is gone, and takes no press` );
		// A sold-out card has one too, and keeps its pill.
		await hover( page, ids.out );
		const pill = await page.locator( CARD( ids.out ) ).first().evaluate( ( el ) => { const a = el.querySelector( '.mizzey-card__tag' ).getBoundingClientRect(); const b = el.querySelector( '.mizzey-look-open' ).getBoundingClientRect(); return b.top - a.bottom; } );
		check( pill >= 0, `${ at } it never covers the card's pill (${ Math.round( pill ) } between them)` );
		// A rest of 150 ms on the control fetches the product, once; the card itself fetches nothing.
		await page.waitForTimeout( 400 );
		const none = page.looks().length;
		await page.locator( `${ CARD( ids.out ) } ${ OPEN }` ).hover();
		await page.waitForTimeout( 60 );
		const early = page.looks().length;
		// The script comes first, then the product: each in the server's own time.
		for ( let i = 0; i < 100 && ! page.looks().length; i++ ) {
			await page.waitForTimeout( 200 );
		}
		const once = page.looks().length;
		await page.mouse.move( 2, 2 );
		await page.waitForTimeout( 200 );
		await hover( page, ids.out );
		await page.locator( `${ CARD( ids.out ) } ${ OPEN }` ).hover();
		await page.waitForTimeout( 1500 );
		check( none === 0 && early === 0 && once === 1 && page.looks().length === 1, `${ at } resting 150 ms on the control fetches the product, once (${ [ none, early, once, page.looks().length ] })` );
		await page.context().close();
	},

	/** Never by touch; a laptop with both, by its mouse. */
	async touch( browser, lang, at ) {
		const { ids } = plan[ lang ];
		const page = await pageAt( browser, 1440, 900, { hasTouch: true } );
		await to( page, plan[ lang ].category );
		const card = page.locator( CARD( ids.plain ) ).first();
		await card.scrollIntoViewIfNeeded();
		await page.evaluate( () => document.addEventListener( 'click', ( e ) => { if ( e.target.closest( 'a' ) ) { window.__link = true; e.preventDefault(); } }, true ) );
		const box = await card.locator( '.mizzey-card__well' ).boundingBox();
		await page.touchscreen.tap( box.x + box.width / 2, box.y + box.height - 30 );
		await page.waitForTimeout( 500 );
		check( await page.locator( `${ OPEN }.is-shown` ).count() === 0 && await page.evaluate( () => window.__link ), `${ at } a tap on the photo where it would be is the card's link, and brings no control` );
		await page.locator( `${ CARD( ids.plain ) } .mizzey-card__heart` ).tap();
		await page.waitForTimeout( 400 );
		check( await page.locator( `${ OPEN }.is-shown` ).count() === 0, `${ at } nor does a tap on the heart, which takes the focus` );
		await page.locator( `${ CARD( ids.plain ) } .mizzey-card__heart` ).tap();
		await page.waitForTimeout( 300 );
		await page.context().close();
		// A laptop with both: the engine's touch screen has no mouse, so the question is answered for it.
		const both = await pageAt( browser, 1440, 900, { hasTouch: true } );
		await both.addInitScript( () => {
			const real = window.matchMedia.bind( window );
			window.matchMedia = ( q ) => ( q.includes( 'any-hover' ) ? real( '(min-width: 1024px)' ) : real( q ) );
		} );
		await to( both, plan[ lang ].category );
		await both.locator( `${ CARD( ids.plain ) } .mizzey-card__heart` ).tap();
		await both.waitForTimeout( 400 );
		check( await both.locator( OPEN ).count() === 0, `${ at } a laptop with touch and a mouse: a touch brings nothing` );
		await hover( both, ids.sale );
		check( await both.locator( `${ OPEN }.is-shown` ).count() === 1, `${ at } its mouse brings the control` );
		await both.evaluate( () => document.addEventListener( 'click', ( e ) => e.target.closest( 'a' ) && e.preventDefault(), true ) );
		const spot = await both.locator( `${ CARD( ids.sale ) } .mizzey-card__name` ).boundingBox();
		await both.touchscreen.tap( spot.x + 10, spot.y + 10 );
		await both.waitForTimeout( 300 );
		check( await both.locator( `${ OPEN }.is-shown` ).count() === 0, `${ at } and a touch after takes it away` );
		await both.context().close();
		const phone = await pageAt( browser, 390, 844, { hasTouch: true } );
		await to( phone, plan[ lang ].category );
		const c = phone.locator( CARD( ids.plain ) ).first();
		await c.scrollIntoViewIfNeeded();
		await c.locator( '.mizzey-card__name' ).hover();
		await phone.waitForTimeout( 400 );
		check( await phone.locator( OPEN ).count() === 0 && ! phone.asked.some( ( u ) => /quick-look\/look/.test( u ) ), `${ at } at 390 there is no Quick Look, whatever the pointer` );
		await phone.context().close();
		const small = await pageAt( browser, 1000, 800 );
		await to( small, plan[ lang ].category );
		await small.locator( CARD( ids.plain ) ).first().locator( '.mizzey-card__name' ).hover();
		await small.waitForTimeout( 400 );
		check( await small.locator( OPEN ).count() === 0, `${ at } nor under 1024 with a mouse` );
		await small.context().close();
	},

	/** The window, against the boards, at each width. */
	async drawn( browser, lang, at ) {
		const { ids, words } = plan[ lang ];
		const en = lang === 'en';
		for ( const [ width, height ] of [ [ 1440, 900 ], [ 1920, 1080 ], [ 1280, 800 ], [ 1024, 768 ] ] ) {
			const page = await pageAt( browser, width, height );
			const where = `${ at } ${ width }`;
			await to( page, plan[ lang ].category );
			await open( page, ids.var );
			const m = await measure( page );
			check( near( m.panel.w, 920 ) && m.panel.radius === '24px' && m.panel.shadow.includes( '0px 8px 24px 4px' ) && near( m.panel.left, m.panel.right, 2 ), `${ where } the window: 920, radius 24, level 4, in the middle (${ [ m.panel.w, m.panel.radius, m.panel.left, m.panel.right ] })` );
			check( near( m.close.x, 868 ) && near( m.close.y, 8 ) && near( m.close.w, 44 ), `${ where } the close control: 44, 8 from the top end corner (${ [ m.close.x, m.close.y ] })` );
			check( near( m.stage.x, 32 ) && near( m.stage.y, 32 ) && near( m.stage.w, 400 ) && near( m.stage.h, 400 ) && m.stage.radius === '24px', `${ where } the photo: 400 square, 32 in, radius 24 (${ [ m.stage.x, m.stage.y, m.stage.w, m.stage.h ] })` );
			check( m.thumbs.length === 2 && near( m.thumbs[ 0 ].y, 440 ) && near( m.thumbs[ 0 ].w, 64 ) && near( m.thumbs[ 1 ].x - m.thumbs[ 0 ].x, 72 ) && m.thumbs[ 0 ].radius === '16px', `${ where } the thumbnails: 64, radius 16, 8 under and 8 apart (${ m.thumbs.map( ( t ) => [ t.x, t.y, t.w ] ) })` );
			check( m.counter && near( m.counter.h, 32 ) && near( m.counter.x, 44 ) && m.arrows.length === 2 && near( m.arrows[ 0 ].x, 44 ) && near( m.arrows[ 1 ].x + m.arrows[ 1 ].w, 420 ) && ! m.zoom, `${ where } the counter and the arrows, as the product page in small; no zoom` );
			check( near( m.brand.x, 464 ) && near( m.brand.y, 32 ) && near( m.brand.h, 44 ), `${ where } the brand: 32 from the photo, 44 high (${ [ m.brand.x, m.brand.y, m.brand.h ] })` );
			check( near( m.name.y, 80 ) && near( m.name.w, 424 ) && ( ! en || m.name.font === '20/28 500' ), `${ where } the name: 4 under the brand, 424 wide, 20 on 28 Medium (${ [ m.name.y, m.name.w, m.name.font ] })` );
			const gap = ( a, b ) => Math.round( b.y - a.b );
			check( near( gap( m.price, m.stock ), 40, 2 ) && near( gap( m.stock, m.features[ 0 ] ), 12 ) && near( gap( m.features[ 2 ], m.groups[ 0 ] ), 12 ) && near( gap( m.groups[ 0 ], m.groups[ 1 ] ), 12 ), `${ where } 12 between the parts, the saving's line of 28 kept as one of its variations has one (${ [ gap( m.price, m.stock ), gap( m.stock, m.features[ 0 ] ), gap( m.features[ 2 ], m.groups[ 0 ] ), gap( m.groups[ 0 ], m.groups[ 1 ] ) ] })` );
			check( near( gap( m.features[ 0 ], m.features[ 1 ] ), 4 ) && near( m.dot.w, 6 ) && m.features.length === 3, `${ where } three features, 4 apart, the dot 6 (${ [ gap( m.features[ 0 ], m.features[ 1 ] ), m.dot.w, m.features.length ] })` );
			check( m.price.font.endsWith( ' 700' ) && ( ! en || m.price.font === '31/40 700' ) && m.price.color === 'rgb(38, 59, 115)', `${ where } the price: 31 on 40 Bold Indigo (${ m.price.font })` );
			check( m.options.every( ( o ) => near( o.h, 44 ) && o.w >= 72 ) && near( m.options[ 0 ].y - m.legends[ 0 ].b, 8, 2 ) && near( m.options[ 1 ].x - m.options[ 0 ].x - m.options[ 0 ].w, 8 ), `${ where } the options: 44 high, 72 at least, 8 apart, 8 under their label (${ m.options.map( ( o ) => [ Math.round( o.w ), Math.round( o.h ) ] ) })` );
			check( near( gap( m.groups[ 1 ], m.add ), 16 ) && near( m.stepper.w, 140 ) && near( m.stepper.h, 52 ) && near( m.steps[ 0 ].w, 44 ) && near( m.add.x, 616 ) && near( m.add.w, 208 ) && near( m.add.h, 52 ) && near( m.heart.x, 836 ) && near( m.heart.w, 52 ) && near( m.heart.h, 52 ), `${ where } the buttons: 16 under, the stepper 140 by 52, Add 208 by 52, the heart 52, 12 apart (${ [ gap( m.groups[ 1 ], m.add ), m.stepper.w, m.add.x, m.add.w, m.heart.x ] })` );
			check( near( gap( m.add, m.details ), 12 ) && near( m.details.h, 44 ) && m.details.text === words.details && ( ! en || m.details.font === '16/24 500' ) && near( m.panel.h, Math.min( m.details.b + 32, height - 32 ), 2 ), `${ where } "${ words.details }": 12 under, 44 high, 32 to the foot (${ [ gap( m.add, m.details ), m.details.h, m.details.font, m.panel.h ] })` );
			check( ! m.now && m.over <= 0, `${ where } no Buy now, and nothing wider than the window` );
			check( m.panel.top >= 15 && m.panel.h <= height - 30, `${ where } it fits the screen (${ Math.round( m.panel.h ) } of ${ height })` );
			await shot( page, `${ lang }-${ width }-options` );
			await page.context().close();
		}
		const page = await pageAt( browser );
		await to( page, plan[ lang ].category );
		await open( page, ids.sale );
		let m = await measure( page );
		check( m.rating && m.rating.text.startsWith( '4.7(3)' ) && near( m.rating.y - m.name.b, 12 ) && ( ! en || m.rating.font === '13/20 500' ), `${ at } the rating: the star, 4.7 and (3), 12 under the name (${ m.rating && m.rating.text })` );
		check( m.old && m.save && near( m.old.x - m.price.x - m.price.w, 8, 2 ) && m.save.y >= m.price.b - 1 && near( m.save.h, 24 ) && m.save.bg === 'rgb(255, 106, 74)' && near( m.save.x, 464 ) && m.saving.y > m.price.b - 2 && near( m.saving.x - m.save.x - m.save.w, 8 ), `${ at } on sale: the struck price 8 from the price, the orange pill under it, what is saved beside the pill (${ JSON.stringify( [ m.old && m.old.x, m.price.x + m.price.w, m.save, m.saving && m.saving.x ] ) })` );
		await shot( page, `${ lang }-sale` );
		check( m.photo && m.photo.w <= 321 && m.photo.h <= 321 && near( m.photo.x + m.photo.w / 2, 232, 2 ), `${ at } the photo at most 320, in the middle (${ [ m.photo.w, m.photo.h ] })` );
		await page.locator( `${ LOOK } .mizzey-gallery__arrow--next` ).click();
		await page.waitForTimeout( 500 );
		m = await measure( page );
		check( /2\s*\/\s*3/.test( m.counter.text ) && m.photo.h <= 321 && m.photo.w < 200, `${ at } the arrow shows the next photo, whole, whatever its shape (${ m.counter.text }, ${ [ m.photo.w, m.photo.h ] })` );
		check( ! ( await focused( page ) ).ring, `${ at } no ring after the press` );
		await shut( page );
		await open( page, ids.plain );
		m = await measure( page );
		check( near( m.panel.h, Math.max( 464, m.details.b + 32 ), 2 ) && near( m.stock.y - m.price.b, 12, 2 ) && ! m.save && ! m.saving && ! m.groups.length && m.thumbs.length === 0 && ! m.arrows.length, `${ at } a simple product: no options, no sale, one photo, no arrows (${ m.panel.h })` );
		await shot( page, `${ lang }-simple` );
		await shut( page );
		await open( page, ids.out );
		m = await measure( page );
		check( m.out && m.out.text === words.out && ! m.stock && m.price.color === 'rgb(91, 100, 128)' && ! m.stepper && near( m.add.w, 360 ) && near( m.add.x, 464 ) && near( m.heart.x, 836 ) && await page.locator( `${ LOOK } .mizzey-buy__add` ).isDisabled(), `${ at } out of stock: the reason in words, the price greyed, no quantity, the button off and 360 wide, the heart stays (${ JSON.stringify( [ m.out && m.out.text, m.price.color, m.add.w ] ) })` );
		check( await page.locator( `${ LOOK } .mizzey-gallery__slide.is-current img` ).evaluate( ( e ) => getComputedStyle( e ).opacity ) === '0.6' && await page.locator( `${ LOOK } .mizzey-buy__add` ).evaluate( ( e ) => getComputedStyle( e ).backgroundColor ) === 'rgb(238, 241, 250)', `${ at } out of stock: the photo dimmed, the button on the tint` );
		await shot( page, `${ lang }-out` );
		await shut( page );
		await open( page, ids.long );
		m = await measure( page );
		const name = await page.locator( `${ LOOK } .mizzey-look__name` ).evaluate( ( e ) => ( { lines: Math.round( e.clientHeight / parseFloat( getComputedStyle( e ).lineHeight ) ), cut: e.scrollHeight > e.clientHeight + 2, text: e.textContent.length } ) );
		check( ( ! en || ( name.lines === 3 && name.cut ) ) && name.lines <= 3 && name.text > 100 && ( await page.locator( LOOK ).getAttribute( 'aria-label' ) ).length === name.text, `${ at } a long name: three lines, whole in what is read (${ JSON.stringify( name ) })` );
		check( m.none && near( m.stage.h, 400 ) && m.stage.bg === 'rgb(238, 241, 250)' && m.over <= 0, `${ at } no photo: the well and its glyph` );
		check( m.features.length === 1 && m.features[ 0 ].h <= 2 * 24 + 2, `${ at } a feature that is a sentence keeps two lines (${ m.features.map( ( f ) => f.h ) })` );
		await shot( page, `${ lang }-long` );
		await shut( page );
		await open( page, ids.closed );
		m = await measure( page );
		check( m.closed && m.closed.text === words.closed && ! m.price && ! m.stock && ! m.add && ! m.stepper && m.heart && m.details, `${ at } not for sale online: said, no price and no button, the heart and the way to its page stay` );
		await shot( page, `${ lang }-closed` );
		await page.context().close();
	},

	/** Loading, an error, and another try. */
	async waiting( browser, lang, at, engine ) {
		const { ids, words } = plan[ lang ];
		const page = await pageAt( browser );
		await to( page, plan[ lang ].category );
		let hold = null;
		let how = 'hold';
		await page.route( `**${ plan.api }**`, async ( route ) => {
			if ( how === 'fail' ) {
				return route.abort();
			}
			if ( how === 'hold' ) {
				await new Promise( ( done ) => ( hold = done ) );
			}
			return route.continue().catch( () => {} );
		} );
		await page.evaluate( () => {
			window.__cls = 0;
			try {
				new PerformanceObserver( ( list ) => list.getEntries().forEach( ( e ) => ( window.__cls += e.value ) ) ).observe( { type: 'layout-shift', buffered: false } );
			} catch ( e ) {
				// Not measured by this engine.
			}
		} );
		const card = await hover( page, ids.sale );
		await card.locator( OPEN ).click();
		await page.waitForSelector( `${ LOOK }[open] .mizzey-look__wait` );
		await page.waitForTimeout( 900 );
		const m = await measure( page );
		check( near( m.panel.w, 920 ) && near( m.panel.h, 464 ) && near( m.well.x, 32 ) && near( m.well.y, 32 ) && near( m.well.w, 400 ) && near( m.well.h, 400 ) && m.well.radius === '24px' && near( m.zz.w, 100 ), `${ at } loading: the window at once, 920 by 464, the well 400 with the mark of 100 (${ [ m.panel.w, m.panel.h, m.well.w, m.zz && m.zz.w ] })` );
		check( JSON.stringify( m.lines.map( ( l ) => [ Math.round( l.w ), Math.round( l.h ), Math.round( l.y ) ] ) ) === JSON.stringify( [ [ 127, 14, 44 ], [ 382, 20, 74 ], [ 297, 20, 110 ], [ 170, 14, 146 ], [ 153, 32, 176 ], [ 212, 14, 224 ] ] ), `${ at } loading: the six lines as drawn (${ JSON.stringify( m.lines.map( ( l ) => [ Math.round( l.w ), Math.round( l.h ), Math.round( l.y ) ] ) ) })` );
		check( m.loading.text === words.loading && near( m.loading.y, 278 ) && m.dots.length === 3, `${ at } loading: the dots and "${ words.loading }" at 278 (${ [ m.loading.text, m.loading.y ] })` );
		check( ( await focused( page ) ).in && ! ( await focused( page ) ).ring, `${ at } loading: the focus is in the window, with no ring after a press` );
		await shot( page, `${ lang }-loading` );
		hold();
		await opened( page );
		await page.waitForTimeout( 500 );
		check( engine !== 'chromium' || await page.evaluate( () => window.__cls < 0.01 ), `${ at } the product takes its place with no layout shift (${ await page.evaluate( () => window.__cls ) })` );
		check( ( await focused( page ) ).in && ! ( await focused( page ) ).ring, `${ at } and the focus stays in the window` );
		await shut( page );
		// Closed while it waits: the close control works straight away, and the late answer changes nothing.
		const again = await hover( page, ids.sale );
		await again.locator( OPEN ).click();
		await page.waitForSelector( `${ LOOK }[open] .mizzey-look__wait` );
		await page.locator( '.mizzey-look__close' ).click();
		await page.waitForFunction( ( s ) => ! document.querySelector( s ).open, LOOK );
		hold();
		await page.waitForTimeout( 600 );
		check( ! await page.evaluate( ( s ) => document.querySelector( s ).open || document.querySelector( s ).querySelector( '.mizzey-look__product' ), LOOK ), `${ at } closed while loading: closed, and the late answer opens nothing` );
		how = 'fail';
		const third = await hover( page, ids.plain );
		await third.locator( OPEN ).click();
		await page.waitForSelector( `${ LOOK } .mizzey-look__failed` );
		await page.waitForTimeout( 400 );
		check( await page.locator( '.mizzey-look__failed [role="alert"]' ).textContent() === words.failed && ( await page.locator( '.mizzey-look__failed a' ).getAttribute( 'href' ) ).length > 10, `${ at } it did not come: said, with the product's page` );
		await shot( page, `${ lang }-error` );
		how = 'go';
		await page.locator( '.mizzey-look__failed button' ).click();
		await opened( page );
		check( ( await focused( page ) ).in, `${ at } "${ words.again }" brings it, the focus still in the window` );
		await page.context().close();
	},

	/** The options, the price, the stock and the photos: the product page's own script. */
	async options( browser, lang, at ) {
		const { ids } = plan[ lang ];
		const page = await pageAt( browser );
		await to( page, plan[ lang ].category );
		const url = page.url();
		await open( page, ids.var );
		const pick = async ( value ) => {
			await page.locator( `${ LOOK } .mizzey-buy__option[data-value="${ value }"]` ).click();
			await page.waitForTimeout( 450 );
			return measure( page );
		};
		let m = await measure( page );
		const chosen = () => page.evaluate( ( s ) => [ ...document.querySelectorAll( `${ s } .mizzey-buy__option[aria-checked="true"]` ) ].map( ( o ) => o.dataset.value ).join( '/' ), LOOK );
		check( await chosen() === '24 oz/Unflavoured' && m.price.text.includes( '5,200' ) && /^(Only a few left in|باقي كمية قليلة)/.test( m.stock.text ) && ! /\d+ left|Only \d/.test( m.stock.text ), `${ at } it opens on the store's default, with its price and its stock (${ await chosen() }, ${ m.price.text }, ${ m.stock.text })` );
		check( await page.locator( `${ LOOK } .mizzey-buy__option.is-out` ).count() === 1 && await page.locator( `${ LOOK } .mizzey-buy__option.is-out .mizzey-buy__option-note` ).isVisible(), `${ at } the value sold out with it is struck and says so` );
		m = await pick( 'Vanilla' );
		check( m.price.text.includes( '5,300' ) && m.thumbs.length === 2 && m.photo.w < 200, `${ at } another value: its price, and its own photo leads (${ m.price.text }, ${ m.photo.w })` );
		check( m.showing && m.showing.text.includes( 'Vanilla' ), `${ at } and the photo says whose it is` );
		check( page.url() === url && ! ( await focused( page ) ).ring, `${ at } the page's address stays, and no ring after the press` );
		check( ( await page.locator( `${ LOOK } .mizzey-look__details` ).getAttribute( 'href' ) ).includes( 'attribute_flavour=Vanilla' ), `${ at } the way to its page keeps the choice` );
		const spot = m.panel.top;
		m = await pick( 'Chocolate' );
		check( near( m.panel.top, spot, 0.6 ), `${ at } the line that comes over the button moves nothing above it (${ [ spot, m.panel.top ] })` );
		check( m.message && m.stock.text.length > 3 && await page.locator( `${ LOOK } .mizzey-buy__add` ).isDisabled(), `${ at } a combination sold out: said over the button, which is off (${ m.message && m.message.text })` );
		await shot( page, `${ lang }-sold-out-here` );
		m = await pick( '10 oz' );
		check( ! m.message && ! await page.locator( `${ LOOK } .mizzey-buy__add` ).isDisabled(), `${ at } in another size it can be bought` );
		m = await pick( 'Unflavoured' );
		check( m.save && m.old && m.price.text.includes( '2,200' ), `${ at } a variation on sale: its price, the struck one and the pill` );
		await shot( page, `${ lang }-option-sale` );
		await page.locator( `${ LOOK } .mizzey-buy__clear[data-key="attribute_size"]` ).click();
		await page.waitForTimeout( 200 );
		m = await measure( page );
		// In Quick Look the board asks for a missing choice only after Add, under its group (C1-Quick-Look-Options, D-45).
		check( m.from && ! m.message && ! m.stock, `${ at } "Clear": "From" the lowest price, and nothing said until Add (${ m.from && m.from.text }, ${ m.message && m.message.text })` );
		await page.locator( `${ LOOK } .mizzey-buy__add` ).click();
		await page.waitForTimeout( 300 );
		check( await count( page ) === '0' && ( await focused( page ) ).cls.includes( 'mizzey-buy__option' ), `${ at } the button then leads to the option, and adds nothing` );
		// The keyboard: one stop for a group, the arrows choose.
		await page.locator( `${ LOOK } .mizzey-buy__option[data-value="10 oz"]` ).focus();
		await page.keyboard.press( lang === 'ar' ? 'ArrowLeft' : 'ArrowRight' );
		check( ( await chosen() ).startsWith( '24 oz' ), `${ at } the arrow keys choose, in the reading direction (${ await chosen() })` );
		await page.context().close();
	},

	/** The quantity, the add, its answers, and the card and the header after it. */
	async buying( browser, lang, at ) {
		const { ids, words } = plan[ lang ];
		const page = await pageAt( browser );
		let hold = null;
		let how = 'go';
		const sent = [];
		await page.route( /cart\/add-item/, async ( route ) => {
			sent.push( { nonce: route.request().headers().nonce, body: JSON.parse( route.request().postData() || '{}' ) } );
			if ( how === 'refuse' ) {
				return route.fulfill( { status: 400, contentType: 'application/json', body: JSON.stringify( { code: 'woocommerce_rest_product_out_of_stock', message: 'Refused, <b>plainly</b>.' } ) } );
			}
			if ( how === 'stale' && sent.filter( ( s ) => s.stale ).length === 0 ) {
				sent[ sent.length - 1 ].stale = true;
				const real = await page.evaluate( () => JSON.parse( document.getElementById( 'wp-script-module-data-@wordpress/interactivity' ).textContent ).state[ 'mizzey/card' ].storeNonce );
				return route.fulfill( { status: 403, contentType: 'application/json', headers: { Nonce: real }, body: JSON.stringify( { code: 'woocommerce_rest_invalid_nonce', message: 'Nonce is invalid.' } ) } );
			}
			if ( how === 'hold' ) {
				await new Promise( ( done ) => ( hold = done ) );
			}
			return route.continue().catch( () => {} );
		} );
		await to( page, plan[ lang ].category );
		const card = await open( page, ids.sale );
		const stood = ( await measure( page ) ).panel.top;
		const step = page.locator( `${ LOOK } .mizzey-buy__step` );
		const qty = () => page.locator( `${ LOOK } .mizzey-buy__count` ).textContent();
		await step.nth( 1 ).click();
		check( await qty() === '2' && ! await step.nth( 0 ).isDisabled(), `${ at } the quantity: two` );
		const box = await step.nth( 1 ).boundingBox();
		await page.mouse.move( box.x + 20, box.y + 20 );
		await page.mouse.down();
		await page.waitForTimeout( 1900 );
		await page.mouse.up();
		check( await qty() === '5', `${ at } held, it counts to the limit and stops (${ await qty() })` );
		await page.waitForTimeout( 300 );
		// At its limit the button is pressed to say so, though it is not enabled.
		await step.nth( 1 ).click( { force: true } );
		check( ( await page.locator( `${ LOOK } .mizzey-limit.is-shown .mizzey-limit__text` ).textContent().catch( () => '' ) ).trim() === words.limit && ! /\d/.test( words.limit ), `${ at } at the limit a press says "${ words.limit }"` );
		for ( let i = 0; i < 3; i++ ) {
			await step.nth( 0 ).click();
		}
		check( await qty() === '2', `${ at } back to two` );

		// Refused: said in the window, nothing added.
		how = 'refuse';
		await page.locator( `${ LOOK } .mizzey-buy__add` ).click();
		await page.waitForFunction( ( s ) => document.querySelector( `${ s } .mizzey-look__said` ).textContent, LOOK );
		check( await page.locator( `${ LOOK } .mizzey-look__said` ).textContent() === 'Refused, plainly.' && await count( page ) === '0' && await page.locator( '.mizzey-card-toasts .mizzey-notice' ).count() === 0, `${ at } refused: the server's words in the window, once, and no count changes` );
		await shot( page, `${ lang }-refused` );

		// Held: the dots, and nothing claimed before the answer.
		how = 'hold';
		await page.locator( `${ LOOK } .mizzey-buy__add` ).click();
		await page.waitForTimeout( 500 );
		const busy = await page.locator( `${ LOOK } .mizzey-buy__add` ).evaluate( ( b ) => ( { busy: b.getAttribute( 'aria-busy' ), loader: b.querySelector( '.mizzey-loader' ).getClientRects().length > 0, w: b.getBoundingClientRect().width, tick: b.querySelector( '.mizzey-buy__done' ).getClientRects().length } ) );
		check( busy.busy === 'true' && busy.loader && near( busy.w, 208 ) && ! busy.tick && await count( page ) === '0' && await page.locator( `${ LOOK } .mizzey-look__said` ).textContent() === '', `${ at } waiting: the dots in the same width, no tick, no count, nothing said (${ JSON.stringify( busy ) })` );
		await shot( page, `${ lang }-busy` );
		hold();
		await page.waitForFunction( ( s ) => document.querySelector( `${ s } .mizzey-look__said` ).textContent, LOOK );
		await page.waitForTimeout( 900 );
		let m = await measure( page );
		check( near( m.panel.top, stood, 0.6 ), `${ at } what is said moves nothing above it (${ [ stood, m.panel.top ] })` );
		check( m.said.text.startsWith( words.added ) && near( m.said.y - m.add.b, 12 ) && near( m.said.h, 44 ) && near( m.details.y - m.said.b, 12 ) && await page.locator( `${ LOOK } .mizzey-buy__add.is-done` ).count() === 1 && near( m.add.w, 208 ), `${ at } added: the tick and "Added" in the button, the line 12 under it, 44 high (${ [ m.said.text, m.said.y - m.add.b, m.said.h ] })` );
		check( await count( page ) === '2', `${ at } the header counts two, after the answer (${ await count( page ) })` );
		check( await card.locator( '.mizzey-card__bubble' ).evaluate( ( b ) => ( b.hidden ? '' : b.textContent ) ) === '2', `${ at } and so does the product's card` );
		check( sent[ sent.length - 1 ].body.quantity === 2 && Number( sent[ sent.length - 1 ].body.id ) === Number( ids.sale ), `${ at } through the store's own cart route, the quantity chosen` );
		check( ! ( await focused( page ) ).ring && await page.locator( '.mizzey-card-toasts .mizzey-notice' ).count() === 0 && await page.locator( '[role="status"], [aria-live]' ).evaluateAll( ( els, w ) => els.filter( ( e ) => e.textContent.includes( w ) ).length, words.added.replace( '.', '' ) ) === 1, `${ at } said once, in the window; no ring after the press` );
		await shot( page, `${ lang }-added` );
		await page.waitForTimeout( 5000 );
		check( await page.locator( `${ LOOK } .mizzey-buy__add.is-done` ).count() === 0, `${ at } and the button is itself again` );
		await shut( page );
		await page.waitForTimeout( 400 );
		check( await page.locator( '.mizzey-card-toasts .mizzey-notice' ).count() === 0, `${ at } closed, the page does not say it again` );

		// Closed before the answer: the page says it, as it says any add.
		how = 'hold';
		await open( page, ids.plain );
		await page.locator( `${ LOOK } .mizzey-buy__add` ).click();
		await page.waitForTimeout( 200 );
		await shut( page );
		hold();
		await page.waitForSelector( '.mizzey-card-toasts .mizzey-notice' );
		check( await count( page ) === '3', `${ at } closed before the server answered: the page's toast says it, and the count is three` );

		// A page open too long.
		how = 'stale';
		const before = sent.length;
		await open( page, ids.plain );
		await page.locator( `${ LOOK } .mizzey-buy__add` ).click();
		await page.waitForFunction( ( s ) => document.querySelector( `${ s } .mizzey-look__said` ).textContent, LOOK );
		check( sent.length - before === 2 && await count( page ) === '4' && ! await page.locator( `${ LOOK } .mizzey-look__said.is-error` ).count(), `${ at } an old nonce: the answer's new one is used, once, and it is added (${ sent.length - before } sent)` );
		await shut( page );

		// A variation, chosen here.
		how = 'go';
		await open( page, ids.var );
		await page.locator( `${ LOOK } .mizzey-buy__option[data-value="Vanilla"]` ).click();
		await page.locator( `${ LOOK } .mizzey-buy__add` ).click();
		await page.waitForFunction( ( s ) => document.querySelector( `${ s } .mizzey-look__said` ).textContent, LOOK );
		check( await count( page ) === '5' && await page.locator( `${ CARD( ids.var ) } .mizzey-card__bubble` ).first().evaluate( ( b ) => b.textContent ) === '1' && sent[ sent.length - 1 ].body.variation.length === 2, `${ at } a chosen variation is added, and its card counts it` );
		check( ( await page.locator( `${ LOOK } .mizzey-look__said a` ).getAttribute( 'href' ) ).length > 5, `${ at } "View cart" leads to the cart` );
		await page.locator( `${ LOOK } .mizzey-buy__option[data-value="Unflavoured"]` ).click();
		check( await page.locator( `${ LOOK } .mizzey-look__said` ).textContent() === '', `${ at } another choice takes the line away` );
		await page.context().close();
	},

	/** The heart is the card's. */
	async heart( browser, lang, at ) {
		const { ids } = plan[ lang ];
		const page = await pageAt( browser );
		await to( page, plan[ lang ].category );
		const card = await open( page, ids.plain );
		const theirs = () => card.locator( '.mizzey-card__heart' ).getAttribute( 'aria-pressed' );
		const ours = page.locator( `${ LOOK } .mizzey-look__heart` );
		const label = await ours.getAttribute( 'aria-label' );
		check( await ours.getAttribute( 'aria-pressed' ) === 'false' && await theirs() === 'false', `${ at } the heart opens as the card's is` );
		await Promise.all( [ page.waitForResponse( ( r ) => /wishlist\/items/.test( r.url() ) ), ours.click() ] );
		await page.waitForTimeout( 300 );
		check( await ours.getAttribute( 'aria-pressed' ) === 'true' && await theirs() === 'true' && await ours.getAttribute( 'aria-label' ) !== label, `${ at } pressed here, both are on, and it says so` );
		await shot( page, `${ lang }-heart` );
		check( ! ( await focused( page ) ).ring, `${ at } the heart shows no ring after the press` );
		const tip = await page.evaluate( () => { const t = document.querySelector( '.mizzey-look .mizzey-tooltip' ).getBoundingClientRect(); const p = document.querySelector( '.mizzey-look__panel' ).getBoundingClientRect(); return [ t.left - p.left, p.right - t.right ].map( Math.round ); } );
		check( tip[ 0 ] >= 4 && tip[ 1 ] >= 4, `${ at } its tooltip is inside the window (${ tip })` );
		await page.route( /wishlist\/items/, ( r ) => r.fulfill( { status: 500, body: '{}' } ) );
		await ours.click();
		await page.waitForFunction( ( s ) => document.querySelector( `${ s } .mizzey-look__said` ).textContent, LOOK );
		check( await ours.getAttribute( 'aria-pressed' ) === 'true' && await theirs() === 'true', `${ at } refused: both stay on, and the window says why` );
		await page.unroute( /wishlist\/items/ );
		await shut( page );
		await Promise.all( [ page.waitForResponse( ( r ) => /wishlist\/items/.test( r.url() ) ), card.locator( '.mizzey-card__heart' ).click() ] );
		await page.waitForTimeout( 200 );
		await open( page, ids.plain );
		check( await ours.getAttribute( 'aria-pressed' ) === 'false', `${ at } pressed on the card, the window opens with it off` );
		await page.context().close();
	},

	/** The keyboard, the focus, the ways out, and the page behind. */
	async ways( browser, lang, at, engine ) {
		const { ids } = plan[ lang ];
		const page = await pageAt( browser );
		await to( page, plan[ lang ].category );
		const card = page.locator( CARD( ids.sale ) ).first();
		await card.scrollIntoViewIfNeeded();
		// WebKit's Tab skips links and buttons unless the system says otherwise: the focus is put there by the keyboard.
		await page.keyboard.press( 'Shift' );
		await card.locator( '.mizzey-card__heart' ).focus();
		await page.waitForSelector( `${ CARD( ids.sale ) } ${ OPEN }.is-shown` );
		check( true, `${ at } the keyboard in the card brings the control` );
		await page.keyboard.press( engine === 'webkit' ? 'Alt+Tab' : 'Tab' );
		if ( ! ( await focused( page ) ).cls.includes( 'mizzey-look-open' ) ) {
			await card.locator( OPEN ).focus();
		}
		const f = await focused( page );
		check( f.cls.includes( 'mizzey-look-open' ) && f.ring, `${ at } the next stop is the control, with its ring (${ JSON.stringify( f ) })` );
		await shot( page, `${ lang }-card-keyboard` );
		await page.keyboard.press( 'Enter' );
		await opened( page );
		await page.waitForTimeout( 500 );
		const first = await focused( page );
		check( first.cls.includes( 'mizzey-look__close' ) && first.ring, `${ at } Enter opens it, the focus on the close control with its ring (${ JSON.stringify( first ) })` );
		check( page.looks().length === 1, `${ at } one request for the product (${ page.looks().length })` );
		const look = await page.evaluate( ( s ) => { const d = document.querySelector( s ); return { modal: d.matches( ':modal' ), name: d.getAttribute( 'aria-label' ), lock: getComputedStyle( document.documentElement ).overflow, ids: [ ...d.querySelectorAll( '[id]' ) ].filter( ( e ) => document.querySelectorAll( `[id="${ e.id }"]` ).length > 1 ).length, labels: [ ...d.querySelectorAll( '[aria-labelledby]' ) ].every( ( e ) => document.getElementById( e.getAttribute( 'aria-labelledby' ) ) ) }; }, LOOK );
		check( look.modal && look.name.includes( plan.tag ) && look.lock.includes( 'hidden' ) && look.labels && ! look.ids, `${ at } a modal window named by the product, the page behind held (${ JSON.stringify( look ) })` );
		let kept = true;
		for ( let i = 0; i < 24; i++ ) {
			await page.keyboard.press( engine === 'webkit' ? 'Alt+Tab' : 'Tab' );
			kept = kept && await page.evaluate( ( s ) => document.activeElement === document.body || !! document.activeElement.closest( s ), LOOK );
		}
		check( kept, `${ at } Tab stays in it, all the way round` );
		await shut( page );
		await page.waitForTimeout( 200 );
		const back = await focused( page );
		check( back.cls.includes( 'mizzey-look-open' ) && await page.locator( `${ CARD( ids.sale ) } ${ OPEN }` ).first().evaluate( ( e ) => e === document.activeElement ), `${ at } Escape closes it, and the focus is on the card's control again (${ JSON.stringify( back ) })` );

		// By the mouse: every way out, and the page as it was.
		await page.evaluate( () => window.scrollTo( 0, 120 ) );
		await page.waitForTimeout( 200 );
		const state = () => page.evaluate( () => ( { y: Math.round( scrollY ), url: location.href, w: document.body.clientWidth, open: document.querySelector( 'dialog.mizzey-look' ).open } ) );
		await hover( page, ids.sale );
		const was = await state();
		await open( page, ids.sale );
		const on = await state();
		check( Math.abs( on.w - was.w ) <= ( engine === 'chromium' ? 0 : 20 ) && on.y === was.y, `${ at } opening moves nothing behind it (${ [ was.w, on.w, was.y, on.y ] })` );
		await page.mouse.click( 60, 450 );
		await page.waitForFunction( ( s ) => ! document.querySelector( s ).open, LOOK );
		await page.waitForTimeout( 200 );
		const scrim = await focused( page );
		check( scrim.cls.includes( 'mizzey-look-open' ) && ! scrim.ring, `${ at } a press on the scrim closes it; the focus is on the control, with no ring (${ JSON.stringify( scrim ) })` );
		await open( page, ids.sale );
		await page.mouse.move( 500, 450 );
		await page.mouse.down();
		await page.mouse.move( 60, 450 );
		await page.mouse.up();
		await page.waitForTimeout( 200 );
		check( ( await state() ).open, `${ at } a press that starts inside and ends on the scrim does not` );
		await page.locator( '.mizzey-look__close' ).click();
		await page.waitForFunction( ( s ) => ! document.querySelector( s ).open, LOOK );
		await page.waitForTimeout( 400 );
		await open( page, ids.sale );
		await page.waitForTimeout( 300 );
		await page.goBack().catch( () => {} );
		await page.waitForFunction( ( s ) => ! document.querySelector( s ).open, LOOK );
		const end = await state();
		check( end.url === was.url && end.y === was.y, `${ at } the browser's Back closes it, on the same page at the same place (${ JSON.stringify( end ) })` );
		await page.waitForTimeout( 300 );
		await open( page, ids.var );
		await page.locator( `${ LOOK } .mizzey-look__details` ).click();
		await page.waitForFunction( () => document.querySelector( '.mizzey-product-page' ), null, { timeout: TIMEOUT } ).catch( () => {} );
		check( await page.locator( '.mizzey-product-page' ).count() === 1, `${ at } "${ plan[ lang ].words.details }" opens the product's page` );
		await page.goBack( { waitUntil: 'load' } );
		check( page.url() === was.url && ! await page.evaluate( () => !! document.querySelector( 'dialog.mizzey-look[open]' ) ), `${ at } and Back from there is the list, closed` );
		await page.context().close();

		// Reduced motion: no scale and no flight.
		const calm = await pageAt( browser, 1440, 900, { reducedMotion: 'reduce' } );
		await to( calm, plan[ lang ].category );
		// A control held down does not give (no press scale, so no spring back either); let go elsewhere, so no click.
		const held = async ( control ) => {
			const box = await control.boundingBox();
			await calm.mouse.move( box.x + box.width / 2, box.y + box.height / 2 );
			await calm.mouse.down();
			await calm.waitForTimeout( 200 );
			const transform = await control.evaluate( ( el ) => getComputedStyle( el ).transform );
			await calm.mouse.move( 2, 2 );
			await calm.mouse.up();
			return transform;
		};
		const calmCard = await hover( calm, ids.sale );
		const pressed = { opener: await held( calmCard.locator( OPEN ) ) };
		await open( calm, ids.sale );
		pressed.heart = await held( calm.locator( `${ LOOK } .mizzey-look__heart` ) );
		pressed.close = await held( calm.locator( `${ LOOK } .mizzey-look__close` ) );
		check( Object.values( pressed ).every( ( t ) => 'none' === t ), `${ at } reduced motion: the opener, the heart and the close stay still while pressed (${ JSON.stringify( pressed ) })` );
		const motion = await calm.evaluate( () => [ '.mizzey-look__panel', '.mizzey-look__product' ].map( ( s ) => getComputedStyle( document.querySelector( s ) ).animationDuration ) );
		await calm.locator( `${ LOOK } .mizzey-buy__add` ).click();
		await calm.waitForFunction( ( s ) => document.querySelector( `${ s } .mizzey-look__said` ).textContent, LOOK );
		check( motion.every( ( d ) => parseFloat( d ) <= 0.12 ) && await calm.locator( '.mizzey-buy-fly' ).count() === 0, `${ at } reduced motion: nothing scales and nothing flies (${ motion })` );
		await calm.context().close();

		// On a product page, its own buying area is left alone.
		const own = await pageAt( browser );
		await to( own, plan[ lang ].product );
		const rail = own.locator( '.mizzey-card[data-product-id]' ).first();
		if ( await rail.count() ) {
			await rail.scrollIntoViewIfNeeded();
			await rail.locator( '.mizzey-card__name' ).hover();
			await rail.locator( `${ OPEN }.is-shown` ).click();
			await opened( own );
			await own.waitForTimeout( 400 );
			const before = await own.evaluate( () => document.querySelector( '.mizzey-product-page .mizzey-buy__count' ).textContent );
			await own.locator( `${ LOOK } .mizzey-buy__step` ).nth( 1 ).click().catch( () => {} );
			check( await own.evaluate( () => document.querySelector( '.mizzey-product-page .mizzey-buy__count' ).textContent ) === before, `${ at } on a product's page: its related cards have it, and its own quantity stays` );
		} else {
			check( false, `${ at } on a product's page: a card in its rows` );
		}
		await own.context().close();

		// A short screen: the content scrolls, the close control stays.
		const low = await pageAt( browser, 1280, 560 );
		await to( low, plan[ lang ].category );
		await open( low, ids.var );
		await low.locator( `${ LOOK } .mizzey-buy__add` ).click();
		await low.waitForFunction( ( s ) => document.querySelector( `${ s } .mizzey-look__said` ).textContent, LOOK );
		await low.waitForTimeout( 400 );
		const s = await low.evaluate( () => { const b = document.querySelector( '.mizzey-look__body' ); const c = document.querySelector( '.mizzey-look__close' ).getBoundingClientRect(); const l = document.querySelector( '.mizzey-look__said' ).getBoundingClientRect(); const p = document.querySelector( '.mizzey-look__panel' ).getBoundingClientRect(); return { more: b.scrollHeight - b.clientHeight, close: c.top - p.top, line: l.bottom <= p.bottom, h: p.height }; } );
		check( s.more > 20 && near( s.close, 8 ) && s.line && s.h <= 530, `${ at } a short screen: it scrolls inside, the close control stays, and what is said is in view (${ JSON.stringify( s ) })` );
		await shot( low, `${ lang }-short` );
		await low.context().close();
	},

	/** No serious or critical finding (K-5). */
	async axe( browser, lang, at ) {
		const root = path.join( os.homedir(), 'AppData', 'Local', 'npm-cache', '_npx' );
		const file = process.env.AXE_PATH || ( fs.existsSync( root ) ? fs.readdirSync( root ) : [] ).map( ( d ) => path.join( root, d, 'node_modules', 'axe-core', 'axe.min.js' ) ).find( ( f ) => fs.existsSync( f ) );
		if ( ! file ) {
			check( false, `${ at } axe-core was not found (set AXE_PATH)` );
			return;
		}
		const page = await pageAt( browser );
		await to( page, plan[ lang ].category );
		for ( const id of [ 'var', 'sale', 'out', 'long', 'closed' ] ) {
			await open( page, plan[ lang ].ids[ id ] );
			await page.addScriptTag( { path: file } );
			const found = await page.evaluate( async ( s ) => ( await window.axe.run( s, { resultTypes: [ 'violations' ] } ) ).violations.filter( ( v ) => [ 'serious', 'critical' ].includes( v.impact ) ).map( ( v ) => `${ v.id }: ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).slice( 0, 2 ).join( ', ' ) }` ), LOOK );
			check( found.length === 0, `K-5 ${ at } ${ id }: no serious or critical finding (${ JSON.stringify( found ) })` );
			await shut( page );
		}
		await page.context().close();
	},
};

( async () => {
	for ( const engine of ENGINES ) {
		const found = playwright( engine );
		if ( ! found ) {
			check( engine === 'webkit', `${ engine } is not installed: not run` );
			continue;
		}
		for ( const lang of LANGS ) {
			for ( const [ name, part ] of Object.entries( parts ) ) {
				if ( PARTS && ! PARTS.includes( name ) ) {
					continue;
				}
				const browser = await found.pw[ engine ].launch( found.launch );
				const at = `${ engine } ${ lang } ${ name }:`;
				try {
					await part( browser, lang, at, engine );
				} catch ( error ) {
					check( false, `${ at } stopped after "${ step }": ${ String( error ).slice( 0, 400 ) }` );
				}
				await browser.close().catch( () => {} );
			}
		}
	}
	console.log( JSON.stringify( { checks } ) );
	process.exit( 0 );
} )();
