#!/usr/bin/env node
/**
 * The promotional strip and the brand's picture in a real browser (spec 066; SSC-09, SSC-05). Driven by t136, which makes
 * the fixture and passes a JSON plan as the only argument; prints one JSON object: { checks: [{ ok, what }] }.
 *
 * In Chromium and WebKit, in English and Arabic, at 360, 390, 768, 1024, 1440 and 1920 wide: the numbers of the pictures
 * the owner chose (A and 2), the button clear of the picture, long words, no page that scrolls sideways; at 390 with
 * touch, what a finger reaches and no ring after a tap; by keyboard, the ring; no layout shift as the picture arrives;
 * no serious or critical axe-core finding.
 *
 * Playwright is test tooling on the developer's machine, not a dependency of the site (see _theme-preview.cjs).
 */

const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const { answer } = require( './_answer.cjs' );

const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const checks = [];
const check = ( ok, what ) => checks.push( { ok: !! ok, what } );
const near = ( a, b, t = 1.5 ) => Number.isFinite( a ) && Math.abs( a - b ) <= t;
const r = ( n ) => ( Number.isFinite( n ) ? Math.round( n * 10 ) / 10 : 'none' );
const WIDTHS = [ 360, 390, 768, 1024, 1440, 1920 ];
const T = 120000;

const AXE = ( () => {
	const root = path.join( require( 'node:os' ).homedir(), 'AppData', 'Local', 'npm-cache', '_npx' );
	for ( const dir of fs.existsSync( root ) ? fs.readdirSync( root ) : [] ) {
		const file = path.join( root, dir, 'node_modules', 'axe-core', 'axe.min.js' );
		if ( fs.existsSync( file ) ) {
			return file;
		}
	}
	return process.env.AXE_PATH || null;
} )();

async function axe( page, selector, what ) {
	if ( ! AXE ) {
		check( false, `${ what }: axe-core was not found (set AXE_PATH)` );
		return;
	}
	await page.addScriptTag( { path: AXE } );
	const found = await page.evaluate( async ( s ) => ( await window.axe.run( s, { resultTypes: [ 'violations' ] } ) ).violations
		.filter( ( v ) => 'serious' === v.impact || 'critical' === v.impact ).map( ( v ) => `${ v.id }: ${ v.nodes.map( ( n ) => n.html.slice( 0, 80 ) ) }` ), selector );
	check( 0 === found.length, `${ what } K-5: no serious or critical axe-core finding (${ JSON.stringify( found ) })` );
}

/** The boxes of the strip or of the brand's card, each from the box's start edge, in the reading direction. */
const boxes = ( page, root, parts ) => page.evaluate( ( [ rootSel, list ] ) => {
	const el = document.querySelector( rootSel );
	if ( ! el ) {
		return null;
	}
	const rtl = 'rtl' === getComputedStyle( el ).direction;
	const R = el.getBoundingClientRect();
	const one = ( node ) => {
		if ( ! node ) {
			return null;
		}
		const b = node.getBoundingClientRect();
		const cs = getComputedStyle( node );
		return { start: rtl ? R.right - b.right : b.left - R.left, end: rtl ? R.right - b.left : b.right - R.left, top: b.top - R.top, bottom: b.bottom - R.top, w: b.width, h: b.height, fs: parseFloat( cs.fontSize ), lh: parseFloat( cs.lineHeight ), fw: cs.fontWeight, radius: parseFloat( cs.borderTopLeftRadius ), transform: cs.transform, fit: cs.objectFit, clipped: node.scrollWidth > node.clientWidth + 1 };
	};
	const out = { self: Object.assign( one( el ), { x: R.left, y: R.top + scrollY, bg: getComputedStyle( el ).backgroundColor, image: getComputedStyle( el ).backgroundImage } ), rtl };
	list.forEach( ( [ name, sel ] ) => {
		out[ name ] = one( el.querySelector( sel ) || document.querySelector( sel ) );
	} );
	return out;
}, [ root, parts ] );
const STRIP = [ [ 'title', '.mizzey-promo__title' ], [ 'text', '.mizzey-promo__text' ], [ 'button', '.mizzey-promo__button' ], [ 'art', '.mizzey-promo__art' ], [ 'img', '.mizzey-promo__image' ] ];
const CARD = [ [ 'logo', '.mizzey-term__logo' ], [ 'title', '.mizzey-term__title' ], [ 'text', '.mizzey-term__text' ], [ 'more', '.mizzey-term__more' ], [ 'picture', '.mizzey-term__picture' ], [ 'img', '.mizzey-term__picture img' ] ];
/** An element's words, not its box: what a short title really takes. */
const words = ( page, selector ) => page.evaluate( ( s ) => {
	const el = document.querySelector( s );
	if ( ! el ) {
		return null;
	}
	const range = document.createRange();
	range.selectNodeContents( el );
	const b = range.getBoundingClientRect();
	return { w: b.width, left: b.left, right: b.right };
}, selector );
const side = ( page ) => page.evaluate( () => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1 );
const gap = ( page, a, b ) => page.evaluate( ( [ x, y ] ) => {
	const one = document.querySelector( x );
	const two = document.querySelector( y );
	return one && two ? two.getBoundingClientRect().top - one.getBoundingClientRect().bottom : null;
}, [ a, b ] );

async function context( browser, width, touch ) {
	const ctx = await browser.newContext( { viewport: { width, height: width < 600 ? 844 : 900 }, hasTouch: touch, isMobile: touch && 'firefox' !== browser.browserType().name() } );
	await ctx.addCookies( [ { name: 'mizzey_consent', value: 'denied', url: new URL( plan.url.cat.en ).origin } ] );
	return ctx;
}

async function open( page, url ) {
	await page.goto( url, { waitUntil: 'load', timeout: T } );
	await page.waitForTimeout( 300 );
}

const LONG = {
	en: 'Wellness week is here again: up to 25% off every vitamin and all the home care we stock now',
	ar: 'أسبوع العافية عاد من جديد: خصم يصل إلى 25% على كل الفيتامينات وكل منتجات العناية بالمنزل لدينا',
};

async function strip( page, name, l, w ) {
	const what = `${ name } ${ l } ${ w }`;
	await open( page, plan.url.cat[ l ] );
	const b = await boxes( page, '.mizzey-listing .mizzey-promo', STRIP );
	if ( ! b ) {
		check( false, `${ what } A: the strip is there` );
		return;
	}
	const wide = w >= 1024;
	const content = Math.min( 1272, w - 2 * ( w >= 1024 ? Math.max( 32, Math.min( 84, ( w - 1272 ) / 2 ) ) : w >= 600 ? 24 : 16 ) );
	check( near( b.self.w, content ) && near( b.self.radius, 24 ), `${ what } A: the content's width, corners 24 (${ r( b.self.w ) } of ${ r( content ) }, ${ b.self.radius })` );
	const above = await gap( page, '.mizzey-listing__banner', '.mizzey-promo' );
	const below = await gap( page, '.mizzey-promo', wide ? '.mizzey-filters' : '.mizzey-listing__layout' );
	check( near( above, wide ? 24 : 16 ) && near( below, wide ? 24 : 16 ), `${ what } A: ${ wide ? 24 : 16 } under the title card and over the list (${ r( above ) }, ${ r( below ) })` );
	check( near( b.art.w, b.self.w * 0.46 ) && near( b.art.end, b.self.w ) && near( b.art.h, b.self.h ) && near( b.img.w, b.art.w ) && near( b.img.h, b.art.h ) && 'cover' === b.img.fit && ( 'ar' === l ? 'matrix(-1, 0, 0, 1, 0, 0)' : 'none' ) === b.img.transform, `${ what } A: the picture fills the last 46 in 100, at the reading end, turned in Arabic only (${ r( b.art.w ) } by ${ r( b.art.h ) })` );
	// Where the picture starts to show: 17 in 100 of its width on a desktop.
	const shows = b.art.start + b.art.w * 0.17;
	if ( wide ) {
		check( b.self.h >= 131.5, `${ what } A: 132 high at least (${ r( b.self.h ) })` );
		check( near( b.title.start, 32 ), `${ what } A: the words 32 in (${ r( b.title.start ) })` );
		check( b.button.end <= shows + 0.5, `${ what } A: the button ends before the picture shows (${ r( b.button.end ) } of ${ r( shows ) })` );
		check( near( b.button.h, 48 ) && 16 === b.button.fs - ( 'ar' === l ? 1 : 0 ), `${ what } A: the button 48 high, its words ${ b.button.fs }` );
		const at = await words( page, '.mizzey-promo__title' );
		const button = await page.$eval( '.mizzey-promo__button', ( e ) => e.getBoundingClientRect().toJSON() );
		const between = 'ar' === l ? at.left - button.right : button.left - at.right;
		check( between >= 31 || b.title.h > b.title.lh * 1.5, `${ what } A: the button beside the words, 32 from them (${ r( between ) })` );
	} else {
		check( near( b.title.start, 20 ) && near( b.title.top, 20 ) && near( b.self.h - b.button.bottom, 20 ), `${ what } A: 20 in on every side (${ r( b.title.start ) }, ${ r( b.title.top ) }, ${ r( b.self.h - b.button.bottom ) })` );
		check( b.title.end <= b.self.w * 0.66 + 1 && near( b.button.top - b.text.bottom, 12 ), `${ what } A: the words in 66 in 100, the button 12 under them (${ r( b.button.top - b.text.bottom ) })` );
		check( near( b.button.h, 36 ) && b.button.end <= b.self.w * 0.66 + 1, `${ what } A: the button 36 high, under the words (${ r( b.button.h ) })` );
	}
	if ( 'en' === l && ( 390 === w || 1440 === w ) ) {
		const type = 390 === w ? [ 20, 28, 13, 20 ] : [ 25, 32, 16, 24 ];
		check( near( b.title.fs, type[ 0 ], 0.2 ) && near( b.title.lh, type[ 1 ], 0.2 ) && '900' === b.title.fw && near( b.text.fs, type[ 2 ], 0.2 ) && near( b.text.lh, type[ 3 ], 0.2 ), `${ what } A: the title ${ type[ 0 ] }/${ type[ 1 ] } in 900, the line ${ type[ 2 ] }/${ type[ 3 ] } (${ b.title.fs }/${ b.title.lh }, ${ b.text.fs }/${ b.text.lh })` );
		check( near( b.text.top - b.title.bottom, 4, 0.6 ), `${ what } A: the line 4 under the title (${ r( b.text.top - b.title.bottom ) })` );
	}
	check( await side( page ), `${ what } A: the page does not scroll sideways` );
	if ( plan.shots ) {
		await page.screenshot( { path: path.join( plan.shots, `strip-${ name }-${ l }-${ w }.png` ) } ).catch( () => {} );
	}

	// A title of 90 characters: it wraps inside the words' own part, and the strip grows with it, never under 132.
	await page.$eval( '.mizzey-promo__title', ( e, t ) => {
		e.textContent = t;
	}, LONG[ l ] );
	const n = await boxes( page, '.mizzey-promo', STRIP );
	check( n.self.h >= ( wide ? 131.5 : 0 ) && n.title.top >= 15.5 && n.self.h - Math.max( n.text.bottom, n.button.bottom ) >= 15.5 && ! n.title.clipped && n.title.end <= shows + 0.5 || ( ! wide && n.title.end <= n.self.w * 0.66 + 1 ), `${ what } A: 90 characters wrap inside the strip (${ r( n.self.h ) } high, ${ Math.round( n.title.h / n.title.lh ) } lines)` );
	if ( wide ) {
		check( n.button.end <= shows + 0.5, `${ what } A: and the button is still clear of the picture (${ r( n.button.end ) } of ${ r( shows ) })` );
	}
	// No picture: the plain gradient, and on a desktop the button at the strip's end.
	await page.evaluate( ( [ t ] ) => {
		document.querySelector( '.mizzey-promo__art' ).remove();
		document.querySelector( '.mizzey-promo' ).classList.remove( 'has-picture' );
		document.querySelector( '.mizzey-promo__title' ).textContent = t;
	}, [ 'Short' ] );
	const p = await boxes( page, '.mizzey-promo', STRIP );
	check( /gradient/.test( p.self.image ) && ( wide ? near( p.self.w - p.button.end, 32 ) && near( p.self.h, 132 ) : near( p.button.start, 20 ) ), `${ what } A: no picture: the plain gradient, the button ${ wide ? 'at the end' : 'under the words' }` );
	// No link: no button; the words alone.
	await page.$eval( '.mizzey-promo__button', ( e ) => e.remove() );
	const q = await boxes( page, '.mizzey-promo', STRIP );
	check( near( q.title.start, wide ? 32 : 20 ) && ( ! wide || near( q.self.h, 132 ) ), `${ what } A: no link: the words alone, in the same frame` );
}

async function brand( page, name, l, w ) {
	const what = `${ name } ${ l } ${ w }`;
	const wide = w >= 1024;
	await open( page, plan.url.brand[ l ] );
	const b = await boxes( page, '.mizzey-term--brand', CARD );
	const t = await words( page, '.mizzey-term__title' );
	const card = await page.$eval( '.mizzey-term--brand', ( e ) => e.getBoundingClientRect().toJSON() );
	const end = 'ar' === l ? card.right - t.left : t.right - card.left;
	check( b && near( b.picture.end, b.self.w ) && near( b.picture.h, b.self.h ) && near( b.img.w, b.picture.w ) && near( b.img.h, b.picture.h ) && ( 'ar' === l ? 'matrix(-1, 0, 0, 1, 0, 0)' : 'none' ) === b.img.transform, `${ what } 2: the picture fills the card's end, as high as the card, turned in Arabic only (${ r( b && b.picture.w ) } by ${ r( b && b.picture.h ) })` );
	if ( 390 === w || 1440 === w ) {
		check( near( b.picture.w, b.self.w * 0.56, 2 ), `${ what } 2: 56 in 100 of it (${ r( b.picture.w / b.self.w * 100 ) })` );
	}
	check( end <= b.self.w * 0.55 && ( ! wide || end <= b.picture.start + 0.16 * b.picture.w ), `${ what } 2: the name stands on the plain part (${ r( end ) } of ${ r( b.self.w ) })` );
	check( b.logo.end <= b.picture.start + 1 || ! wide, `${ what } 2: the logo too` );
	check( await side( page ), `${ what } 2: the page does not scroll sideways` );
	const high = b.self.h;
	// The same card without its picture: as high.
	await page.evaluate( () => {
		document.querySelector( '.mizzey-term__picture' ).remove();
		document.querySelector( '.mizzey-term--brand' ).classList.remove( 'has-picture', 'is-long' );
	} );
	const bare = await boxes( page, '.mizzey-term--brand', CARD );
	check( near( bare.self.h, high ), `${ what } 2: the card is as high as without a picture (${ r( high ) }, ${ r( bare.self.h ) })` );

	// A long name and a text.
	await open( page, plan.url.wide[ l ] );
	await page.waitForTimeout( 300 );
	const n = await boxes( page, '.mizzey-term--brand', CARD );
	const under = wide ? n.title.end <= n.picture.start + 1 && n.text.end <= n.picture.start + 1 : n.title.top >= n.picture.bottom - 24 && n.text.top >= n.picture.bottom;
	check( n && under && near( n.title.h / n.title.lh, Math.min( 2, Math.round( n.title.h / n.title.lh ) ), 0.1 ), `${ what } 2: a long name and its text stand on the plain part, the name in two lines at most (${ Math.round( n.title.h / n.title.lh ) })` );
	const fades = await page.$eval( '.mizzey-term__picture img', ( e ) => ( getComputedStyle( e ).maskImage.match( /linear-gradient/g ) || [] ).length );
	check( fades === ( wide ? 1 : 2 ), `${ what } 2: the long brand's picture fades to the side${ wide ? '' : ' and over the words under it' } (${ fades })` );
	if ( plan.shots ) {
		await page.screenshot( { path: path.join( plan.shots, `brand-long-${ name }-${ l }-${ w }.png` ) } ).catch( () => {} );
	}
	if ( 360 === w || 1440 === w ) {
		const more = await page.$eval( '.mizzey-term__more', ( e ) => ! e.hidden );
		check( more && near( n.text.h / n.text.lh, 2, 0.1 ), `${ what } 2: its text is two lines with Read more` );
		await page.click( '.mizzey-term__more' );
		const o = await boxes( page, '.mizzey-term--brand', CARD );
		check( o.text.h > n.text.h + 10 && o.self.h > n.self.h && o.self.h - o.text.bottom >= 15 && ( ! wide || o.text.end <= o.picture.start + 1 ), `${ what } 2: opened, the whole text stands on the plain part (${ r( o.text.h ) } high)` );
	}
	check( await side( page ), `${ what } 2: and that page does not scroll sideways` );
}

/** The page never moves as the strip's picture arrives late. */
async function still( browser, name ) {
	const ctx = await context( browser, 390, true );
	const page = await ctx.newPage();
	await page.route( /-art/, async ( route ) => {
		await new Promise( ( done ) => setTimeout( done, 1500 ) );
		await route.continue();
	} );
	await page.goto( plan.url.cat.en, { waitUntil: 'domcontentloaded', timeout: T } );
	await page.waitForSelector( '.mizzey-promo__art' );
	await page.evaluate( () => document.fonts.ready );
	await page.waitForTimeout( 500 );
	const before = await boxes( page, '.mizzey-promo', STRIP );
	await page.waitForTimeout( 2500 );
	const after = await boxes( page, '.mizzey-promo', STRIP );
	check( near( before.self.h, after.self.h, 0.5 ) && near( before.self.y, after.self.y, 0.5 ), `${ name } A: nothing moves as the picture arrives (${ r( before.self.h ) }, ${ r( after.self.h ) })` );
	await ctx.close();
}

async function touch( browser, name ) {
	const ctx = await context( browser, 390, true );
	const page = await ctx.newPage();
	for ( const [ what, url, selector ] of [ [ 'the strip\'s button', plan.url.cat.en, '.mizzey-promo__button' ], [ 'the brand\'s picture', plan.url.wide.en, 'a.mizzey-term__picture' ] ] ) {
		await open( page, url );
		await page.evaluate( ( s ) => document.querySelector( s ).addEventListener( 'click', ( e ) => {
			e.preventDefault();
			window.tapped = true;
		} ), selector );
		// 44 high for a finger, wherever it lands in it.
		const reach = await page.evaluate( ( s ) => {
			const el = document.querySelector( s );
			const b = el.getBoundingClientRect();
			const x = b.left + b.width * 0.5;
			const hit = ( y ) => !! document.elementFromPoint( x, y ) && !! document.elementFromPoint( x, y ).closest( s );
			return hit( b.top + b.height / 2 - 21 ) && hit( b.top + b.height / 2 + 21 );
		}, selector );
		check( reach, `${ name } ${ what }: what a finger reaches is 44 high` );
		await page.tap( selector );
		await page.waitForTimeout( 900 );
		const state = await page.evaluate( ( s ) => ( { tapped: true === window.tapped, ring: !! document.querySelector( ':focus-visible' ), hover: getComputedStyle( document.querySelector( s ) ).backgroundColor, scale: getComputedStyle( document.querySelector( s ) ).scale } ), selector );
		check( state.tapped && ! state.ring, `${ name } ${ what }: one tap acts, and leaves no ring` );
		check( ( 'a.mizzey-term__picture' === selector || 'rgb(255, 255, 255)' === state.hover ) && [ 'none', '1' ].includes( state.scale ), `${ name } ${ what }: no highlight stays after the tap (${ state.hover }, ${ state.scale })` );
	}
	await ctx.close();
}

async function keyboard( browser, name ) {
	const ctx = await context( browser, 1440, false );
	const page = await ctx.newPage();
	for ( const [ what, url, selector ] of [ [ 'the strip\'s button', plan.url.cat.en, '.mizzey-promo__button' ], [ 'the brand\'s picture', plan.url.wide.en, 'a.mizzey-term__picture' ] ] ) {
		await open( page, url );
		await page.evaluate( ( s ) => document.querySelector( s ).focus( { focusVisible: true } ), selector );
		await page.keyboard.press( 'Shift' );
		const ring = await page.evaluate( ( s ) => {
			const cs = getComputedStyle( document.querySelector( s ) );
			return cs.outlineStyle + ' ' + cs.outlineWidth + ' ' + cs.outlineColor;
		}, selector );
		check( /^solid [1-9]/.test( ring ) && ( 'a.mizzey-term__picture' === selector || /255, 255, 255/.test( ring ) ), `${ name } ${ what }: by keyboard it shows its ring (${ ring })` );
	}
	await ctx.close();
}

( async () => {
	const { pw, launch } = loadPlaywright();
	for ( const name of [ 'chromium', 'webkit' ] ) {
		const browser = 'webkit' === name ? await pw.webkit.launch( { headless: true } ) : await pw.chromium.launch( launch );
		for ( const w of WIDTHS ) {
			const ctx = await context( browser, w, w < 600 );
			const page = await ctx.newPage();
			for ( const l of [ 'en', 'ar' ] ) {
				try {
					await strip( page, name, l, w );
					await brand( page, name, l, w );
				} catch ( error ) {
					check( false, `${ name } ${ l } ${ w }: ${ String( error.message ).slice( 0, 300 ) }` );
				}
			}
			await ctx.close();
		}
		try {
			await still( browser, name );
			await touch( browser, name );
			await keyboard( browser, name );
			if ( 'chromium' === name ) {
				const ctx = await context( browser, 1440, false );
				const page = await ctx.newPage();
				for ( const [ url, selector ] of [ [ plan.url.cat.en, '.mizzey-promos' ], [ plan.url.home.ar, '.mizzey-promos' ], [ plan.url.page.en, '.mizzey-promos' ], [ plan.url.wide.en, '.mizzey-term' ], [ plan.url.brand.ar, '.mizzey-term' ] ] ) {
					await open( page, url );
					await axe( page, selector, `${ selector } ${ decodeURIComponent( url ).slice( -40 ) }` );
				}
				// The strip stands on the page's own edges wherever it is.
				for ( const w of [ 390, 1440 ] ) {
					await page.setViewportSize( { width: w, height: 900 } );
					for ( const where of [ 'home', 'page' ] ) {
						for ( const l of [ 'en', 'ar' ] ) {
							await open( page, plan.url[ where ][ l ] );
							const b = await boxes( page, '.mizzey-promo', STRIP );
							check( b && near( b.self.w, 390 === w ? 358 : 1272 ) && near( b.self.x, 390 === w ? 16 : 84 ) && await side( page ), `${ where } ${ l } ${ w }: the strip on the page's own edges (${ r( b && b.self.w ) } at ${ r( b && b.self.x ) })` );
						}
					}
				}
				await ctx.close();
			}
		} catch ( error ) {
			check( false, `${ name }: ${ String( error.message ).slice( 0, 300 ) }` );
		}
		await browser.close();
	}
	answer( { checks } );
} )().catch( ( error ) => {
	answer( { checks, error: String( error.stack ) }, 1 );
} );
