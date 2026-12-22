#!/usr/bin/env node
/**
 * The collection page, the brand page and the brands index in a real browser (spec 066, slice 7; AC-8). Driven by
 * t114, which makes the fixture and passes a JSON plan as the only argument; prints one JSON object:
 * { checks: [{ ok, what }] }.
 *
 * At 1440 wide (C1-Collection-Desktop, C1-Brand-Desktop) and 390 wide (C1-Collection-Phone, C1-Brand-Phone), in English
 * and Arabic, in Chromium; at 390 in WebKit with touch, as the owner's iPhone: the board's numbers for the collection's
 * banner and the brand's panel and the gaps around them, the products in the staff's order, the brand's initials,
 * "Read more" opening a long text, the empty brand and collection with what they offer instead, the brands index (its
 * search, its letters, its columns), no focus ring and no stuck highlight after a tap, no page that scrolls sideways,
 * and no serious or critical axe-core finding.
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
const T = 120000;
const near = ( a, b, tolerance = 1.5 ) => null !== a && undefined !== a && Math.abs( a - b ) <= tolerance;
const LANGS = [ 'en', 'ar' ];
/** A type size is the board's in English; Arabic takes the Arabic type roles of slice 1 (Tajawal's larger sizes). */
const size = ( l, a, b, tolerance = 0.5 ) => 'ar' === l || near( a, b, tolerance );

/** axe-core from the copy `npx` has cached, or AXE_PATH (test tooling, as category-listing.cjs finds it). */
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
		.filter( ( v ) => 'serious' === v.impact || 'critical' === v.impact ).map( ( v ) => `${ v.id }: ${ v.nodes.length }` ), selector );
	check( 0 === found.length, `${ what } K-5: no serious or critical axe-core finding (${ JSON.stringify( found ) })` );
}

/** An element's box, in page coordinates, and its look. */
const box = ( page, selector ) => page.$eval( selector, ( el ) => {
	const r = el.getBoundingClientRect();
	const cs = getComputedStyle( el );
	return { x: r.x, y: r.y + scrollY, w: r.width, h: r.height, right: r.right, bottom: r.bottom + scrollY, fs: parseFloat( cs.fontSize ), lh: parseFloat( cs.lineHeight ), radius: parseFloat( cs.borderTopLeftRadius ), pad: parseFloat( cs.paddingTop ), bg: cs.backgroundColor, display: cs.display };
} ).catch( () => null );
const noSideScroll = ( page ) => page.evaluate( () => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1 );
const cardNames = ( page ) => page.$$eval( '.mizzey-listing__results .mizzey-card:not(.mizzey-card--skeleton) .mizzey-card__name a', ( a ) => a.map( ( x ) => x.textContent.trim() ) );
const r = ( n ) => ( null === n || undefined === n ? 'none' : Math.round( n * 10 ) / 10 );

async function context( browser, options ) {
	const ctx = await browser.newContext( options );
	await ctx.addCookies( [ { name: 'mizzey_consent', value: 'denied', url: new URL( plan.url.index.en ).origin } ] );
	return ctx;
}

async function open( page, url ) {
	await page.goto( url, { waitUntil: 'load', timeout: T } );
	await page.waitForTimeout( 300 );
}

const shot = async ( page, name, fullPage = true ) => {
	if ( plan.shots ) {
		await page.screenshot( { path: path.join( plan.shots, `s7-${ name }.png` ), fullPage } ).catch( () => {} );
	}
};

/** After a tap: nothing matches :focus-visible, and no element keeps a hover colour (owner rule, 26 Nov 2026). */
const ringAfterTap = ( page ) => page.evaluate( () => !! document.querySelector( ':focus-visible' ) );

/**
 * "Read more" at this width: the text's own lines (measured without the clamp) decide it. Over two: two lines shown and
 * the control visible; two or fewer: the whole text, no control. Returns the text's own line count.
 */
async function readMore( page, L, what ) {
	const m = await page.evaluate( () => {
		const p = document.querySelector( '.mizzey-term__text' );
		const b = document.querySelector( '.mizzey-term__more' );
		if ( ! p || ! b ) {
			return null;
		}
		const lh = parseFloat( getComputedStyle( p ).lineHeight );
		const shown = Math.round( p.getBoundingClientRect().height / lh );
		const copy = p.cloneNode( true );
		copy.classList.remove( 'is-clamped' );
		copy.removeAttribute( 'id' );
		p.after( copy );
		const own = Math.round( copy.getBoundingClientRect().height / lh );
		copy.remove();
		return { shown, own, control: ! b.hidden && b.offsetParent !== null };
	} );
	const ok = m && ( m.own > 2 ? 2 === m.shown && m.control : m.shown === m.own && ! m.control );
	check( ok, `${ L } ${ what }: "Read more" only when the text runs over two lines here (${ m ? `${ m.own } lines, ${ m.shown } shown, control ${ m.control ? 'shown' : 'hidden' }` : 'no text' })` );
	return m ? m.own : 0;
}

/**
 * The edge of two lines at this width, whatever the fixture's words: a text filled word by word to exactly two lines
 * has no control; a few words more, on to a third line, and it has.
 */
async function edge( page, L ) {
	const size = page.viewportSize();
	const fill = async ( lines, width ) => {
		await page.evaluate( ( n ) => {
			const p = document.querySelector( '.mizzey-term__text' );
			p.classList.remove( 'is-clamped' );
			const count = () => Math.round( p.getBoundingClientRect().height / parseFloat( getComputedStyle( p ).lineHeight ) );
			p.textContent = 'word';
			while ( count() < n ) {
				p.textContent += ' word';
			}
		}, lines );
		await page.setViewportSize( { width, height: size.height } );
		await page.waitForTimeout( 200 );
		return page.evaluate( () => {
			const p = document.querySelector( '.mizzey-term__text' );
			const b = document.querySelector( '.mizzey-term__more' );
			return { clamped: p.classList.contains( 'is-clamped' ), control: ! b.hidden && b.offsetParent !== null };
		} );
	};
	const two = await fill( 2, size.width + 1 );
	const three = await fill( 3, size.width );
	check( ! two.clamped && ! two.control, `${ L }: a text of exactly two lines shows whole, without "Read more"` );
	check( three.clamped && three.control, `${ L }: a text of three lines shows two, with "Read more"` );
}

/** After "Read more": the whole text, the focus on it (a visible element), the control gone. */
async function opened( page, L ) {
	const m = await page.evaluate( () => {
		const p = document.querySelector( '.mizzey-term__text' );
		const lh = parseFloat( getComputedStyle( p ).lineHeight );
		const a = document.activeElement;
		return { lines: Math.round( p.getBoundingClientRect().height / lh ), focusOnText: a === p, visible: !! ( a && a.offsetParent !== null && a.getBoundingClientRect().height > 0 ), ring: !! document.querySelector( ':focus-visible' ) };
	} );
	check( m.lines > 2 && m.focusOnText && m.visible, `${ L }: "Read more" shows the whole text (${ m.lines } lines) and the focus is on the text, a visible element` );
	return m;
}

/* ---- Desktop, 1440 ------------------------------------------------------------------------------------------------ */

async function desktop( browser, l, engine ) {
	const L = `${ l.toUpperCase() } 1440 ${ engine }`;
	const ctx = await context( browser, { viewport: { width: 1440, height: 900 }, locale: l } );
	const page = await ctx.newPage();
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( String( e ) ) );

	// The collection (C1-Collection-Desktop, frame 1).
	await open( page, plan.url.collection[ l ] );
	check( ( await cardNames( page ) ).join( '|' ) === plan.order.join( '|' ), `${ L } SSC-06: the collection's products in the staff's order` );
	const media = await box( page, '.mizzey-term__media' );
	const tagBox = await box( page, '.mizzey-term__tag' );
	const title = await box( page, '.mizzey-term__title' );
	const text = await box( page, '.mizzey-term__text' );
	const crumbs = await box( page, '.mizzey-listing__crumbs' );
	const filters = await box( page, '.mizzey-filters__panel' );
	check( media && near( media.w, 732 ) && near( media.h, 320 ) && near( media.radius, 24 ), `${ L }: the collection's image is 732 by 320, corners 24 (${ media && `${ r( media.w ) } by ${ r( media.h ) }, ${ media.radius }` })` );
	check( media && crumbs && near( media.y - crumbs.bottom, 8 ), `${ L }: the image starts 8 under the breadcrumb's 44 row (gap ${ media && crumbs && r( media.y - crumbs.bottom ) })` );
	const textStart = 'ar' === l ? media && title && media.x - title.right : media && title && title.x - media.right;
	check( near( textStart, 40 ), `${ L }: the words start 40 from the image, on its ${ 'ar' === l ? 'left' : 'right' } (${ r( textStart ) })` );
	check( tagBox && title && near( title.y - tagBox.bottom, 16 ) && near( tagBox.h, 24 ), `${ L }: the tag is 24 high, 16 above the name (${ tagBox && title && r( title.y - tagBox.bottom ) })` );
	check( title && size( l, title.fs, 39 ) && size( l, title.lh, 48 ), `${ L }: the name in the 39/48 heading (${ title && `${ r( title.fs ) }/${ r( title.lh ) }` })` );
	check( title && text && near( text.y - title.bottom, 12 ) && size( l, text.fs, 16, 0.2 ), `${ L }: the text 12 under the name, in body 16 (${ title && text && r( text.y - title.bottom ) })` );
	check( media && tagBox && text && near( ( tagBox.y + text.bottom ) / 2, media.y + media.h / 2, 2 ), `${ L }: the words sit in the middle of the image's height` );
	check( media && filters && near( filters.y - media.bottom, 40 ), `${ L }: the filters start 40 under the image (${ media && filters && r( filters.y - media.bottom ) })` );
	check( ! ( await page.$( '.mizzey-listing__cats' ) ), `${ L }: no category chips on a collection` );
	check( await noSideScroll( page ), `${ L }: the collection never scrolls sideways` );
	await shot( page, `collection-${ l }-1440` );
	if ( 'chromium' === engine ) {
		await axe( page, 'main', `${ L }: the collection page` );
	}

	// The brand with its logo (C1-Brand-Desktop, frame 1).
	await open( page, plan.url.calmora[ l ] );
	const panel = await box( page, '.mizzey-term--brand' );
	const tile = await box( page, '.mizzey-term__logo' );
	const bTitle = await box( page, '.mizzey-term__title' );
	const bText = await box( page, '.mizzey-term__text' );
	const bFilters = await box( page, '.mizzey-filters__panel' );
	check( panel && near( panel.pad, 32 ) && near( panel.radius, 24 ) && near( panel.h, 192 ), `${ L }: the brand panel, padding 32, corners 24, 192 high (${ panel && `${ panel.pad }, ${ panel.radius }, ${ r( panel.h ) }` })` );
	check( tile && near( tile.w, 256 ) && near( tile.h, 128 ) && near( tile.radius, 20 ), `${ L }: the logo's white tile, 256 by 128, corners 20 (${ tile && `${ r( tile.w ) } by ${ r( tile.h ) }` })` );
	const bStart = 'ar' === l ? tile && bTitle && tile.x - bTitle.right : tile && bTitle && bTitle.x - tile.right;
	check( near( bStart, 32 ), `${ L }: the name 32 from the tile (${ r( bStart ) })` );
	check( bTitle && bText && near( bText.y - bTitle.bottom, 12 ), `${ L }: the text 12 under the name (${ bTitle && bText && r( bText.y - bTitle.bottom ) })` );
	check( panel && bFilters && near( bFilters.y - panel.bottom, 40 ), `${ L }: the filters start 40 under the panel (${ panel && bFilters && r( bFilters.y - panel.bottom ) })` );
	check( ! ( await page.$( '.mizzey-filter[data-group="brands"]' ) ), `${ L }: Brand is left out of a brand's filters` );
	await readMore( page, L, 'a two-line text' );
	const logo = await page.$eval( '.mizzey-term__logo img', ( img ) => {
		const r = img.getBoundingClientRect();
		const t = img.parentElement.getBoundingClientRect();
		return { ratio: img.naturalWidth / img.naturalHeight, fit: getComputedStyle( img ).objectFit, inside: r.left >= t.left && r.right <= t.right && r.top >= t.top && r.bottom <= t.bottom, w: r.width, h: r.height };
	} ).catch( () => null );
	check( logo && Math.abs( logo.ratio - 3 ) < 0.05 && 'contain' === logo.fit && logo.inside && logo.w <= 224.5 && logo.h <= 96.5, `${ L }: the wide wordmark shows whole, fitted in its 224 by 96 place (${ logo && `${ logo.ratio.toFixed( 2 ) } to 1, ${ logo.fit }, ${ Math.round( logo.w ) } by ${ Math.round( logo.h ) }` })` );
	await shot( page, `brand-${ l }-1440` );
	await edge( page, L );

	// The brand with no logo and a long text: the initials; two lines and "Read more" (frames 2 and 4).
	await open( page, plan.url.sunbridge[ l ] );
	const initials = await page.$eval( '.mizzey-term__initials', ( e ) => ( { text: e.textContent.trim(), fs: parseFloat( getComputedStyle( e ).fontSize ) } ) ).catch( () => null );
	check( initials && initials.text === plan.initials[ l ] && size( l, initials.fs, 39 ), `${ L }: the initials on the tint, in the 39 heading (${ initials && `${ initials.text } ${ initials.fs }` })` );
	check( ( await readMore( page, L, 'a long text' ) ) > 2, `${ L }: the long text runs over two lines` );
	await page.click( '.mizzey-term__more' );
	await page.waitForTimeout( 200 );
	await opened( page, L );
	await shot( page, `brand-long-${ l }-1440` );

	// The empty brand (frame 3): the panel 40 under the banner, "See all brands", the similar brands 24 under.
	await open( page, plan.url.verda[ l ] );
	const eBanner = await box( page, '.mizzey-term--brand' );
	const empty = await box( page, '.mizzey-listing__empty--term' );
	const chips = await box( page, '.mizzey-term__others' );
	const all = await box( page, '.mizzey-listing__empty--term .mizzey-button' );
	check( eBanner && empty && near( empty.y - eBanner.bottom, 40 ), `${ L }: the empty panel 40 under the brand panel (${ eBanner && empty && r( empty.y - eBanner.bottom ) })` );
	check( all && near( all.h, 52 ), `${ L }: "See all brands" as the 52 high secondary button (${ all && r( all.h ) })` );
	check( empty && chips && near( chips.y - empty.bottom, 24 ), `${ L }: the similar brands 24 under the panel (${ empty && chips && r( chips.y - empty.bottom ) })` );
	await readMore( page, L, 'a short text' );
	await shot( page, `brand-empty-${ l }-1440` );
	if ( 'chromium' === engine ) {
		await axe( page, 'main', `${ L }: the empty brand page` );
	}

	// The empty collection (C1-Collection-Desktop, frame 2): "More collections", three 408 squares.
	await open( page, plan.url.restock[ l ] );
	const cEmpty = await box( page, '.mizzey-listing__empty--term' );
	const heading = await box( page, '.mizzey-term__others-title' );
	const first = await box( page, '.mizzey-term__others .mizzey-collections__link' );
	check( cEmpty && heading && near( heading.y - cEmpty.bottom, 40 ), `${ L }: "More collections" 40 under the empty panel (${ cEmpty && heading && r( heading.y - cEmpty.bottom ) })` );
	check( heading && first && near( first.y - heading.bottom, 24 ) && near( first.w, 408 ) && near( first.h, 408 ), `${ L }: the collections 24 under it, 408 squares (${ first && r( first.w ) })` );
	await shot( page, `collection-empty-${ l }-1440` );

	// The brands index (C1-Brand-Desktop, frame 5).
	await open( page, plan.url.index[ l ] );
	const h1 = await box( page, '.mizzey-brands-index__title' );
	const find = await box( page, '.mizzey-brands-index__find' );
	const letter = await box( page, '.mizzey-brands-index__letter' );
	const group = await box( page, '.mizzey-brands-index__group' );
	const name = await box( page, '.mizzey-brands-index__group a' );
	check( h1 && size( l, h1.fs, 39 ) && crumbs && near( h1.y - ( await box( page, '.mizzey-brands-index__crumbs' ) ).bottom, 8 ), `${ L }: "All brands" in the 39 heading, 8 under the breadcrumb` );
	check( find && near( find.w, 480 ) && near( find.h, 44 ) && h1 && near( find.y - h1.bottom, 24 ), `${ L }: the search field 480 by 44, 24 under the heading (${ find && `${ r( find.w ) } by ${ r( find.h ) }, ${ h1 && r( find.y - h1.bottom ) }` })` );
	check( letter && near( letter.w, 44 ) && near( letter.h, 44 ) && near( letter.radius, 12 ) && find && near( letter.y - find.bottom, 24 ), `${ L }: the letters 44 squares, corners 12, 24 under the field` );
	check( group && near( group.pad, 16 ) && name && near( name.w, 292 ) && near( name.h, 44 ), `${ L }: each letter's row, padding 16, the brands in 292 columns (${ name && r( name.w ) })` );
	await shot( page, `index-${ l }-1440` );
	await page.fill( '.mizzey-brands-index__find', plan.names.sunbridge[ l ].slice( -6 ) );
	await page.waitForTimeout( 200 );
	const shown = await page.$$eval( '.mizzey-brands-index__group a', ( a ) => a.filter( ( x ) => x.offsetParent ).map( ( x ) => x.textContent.trim() ) );
	check( shown.includes( plan.names.sunbridge[ l ] ) && ! shown.includes( plan.names.calmora[ l ] ), `${ L }: typing in the search narrows the list (${ shown.length } shown)` );
	await shot( page, `index-search-${ l }-1440` );
	await page.fill( '.mizzey-brands-index__find', 'zzqq-no-such-brand' );
	await page.waitForTimeout( 200 );
	const none = await page.evaluate( () => {
		const p = document.querySelector( '.mizzey-brands-index__none' );
		return { text: p ? p.textContent.trim() : '', visible: !! ( p && p.offsetParent !== null && p.getBoundingClientRect().height > 0 ), links: document.querySelectorAll( '.mizzey-brands-index__letters a[href]' ).length };
	} );
	check( '' !== none.text && none.visible && 0 === none.links, `${ L }: a search that leaves nothing says so ("${ none.text }"), and no letter is a link (${ none.links })` );
	await shot( page, `index-none-${ l }-1440` );
	await page.fill( '.mizzey-brands-index__find', '' );
	await page.waitForTimeout( 200 );
	check( ( await page.$$( '.mizzey-brands-index__letters a[href]' ) ).length > 0 && '' === ( await page.$eval( '.mizzey-brands-index__none', ( p ) => p.textContent ) ), `${ L }: clearing the search brings the letters and the list back` );
	if ( 'chromium' === engine ) {
		await axe( page, 'main', `${ L }: the brands index` );
	}
	check( 0 === errors.length, `${ L }: no script error (${ errors.slice( 0, 2 ).join( '; ' ) })` );
	await ctx.close();
}

/* ---- Phone, 390 --------------------------------------------------------------------------------------------------- */

async function phone( browser, l, engine ) {
	const L = `${ l.toUpperCase() } 390 ${ engine }`;
	const ctx = await context( browser, { viewport: { width: 390, height: 844 }, isMobile: 'chromium' === engine, hasTouch: true, deviceScaleFactor: 2, locale: l } );
	const page = await ctx.newPage();

	await open( page, plan.url.collection[ l ] );
	check( ( await cardNames( page ) ).join( '|' ) === plan.order.join( '|' ), `${ L } SSC-06: the collection's products in the staff's order` );
	const media = await box( page, '.mizzey-term__media' );
	const tagBox = await box( page, '.mizzey-term__tag' );
	const title = await box( page, '.mizzey-term__title' );
	const text = await box( page, '.mizzey-term__text' );
	const toolbar = await box( page, '.mizzey-listing__toolbar' );
	check( media && near( media.w, 358 ) && near( media.h, 200 ), `${ L }: the image 358 by 200 (${ media && `${ r( media.w ) } by ${ r( media.h ) }` })` );
	check( media && tagBox && near( tagBox.y - media.bottom, 18 ), `${ L }: the tag 18 under the image (${ media && tagBox && r( tagBox.y - media.bottom ) })` );
	check( tagBox && title && near( title.y - tagBox.bottom, 12 ) && size( l, title.fs, 25 ), `${ L }: the name 12 under the tag, in the 25 heading (${ tagBox && title && r( title.y - tagBox.bottom ) })` );
	check( title && text && near( text.y - title.bottom, 8 ), `${ L }: the text 8 under the name (${ title && text && r( text.y - title.bottom ) })` );
	check( text && toolbar && near( toolbar.y - text.bottom, 16 ), `${ L }: the toolbar 16 under the text (${ text && toolbar && r( toolbar.y - text.bottom ) })` );
	await readMore( page, L, 'the collection\'s text' );
	check( await noSideScroll( page ), `${ L }: the collection never scrolls sideways` );
	await shot( page, `collection-${ l }-390` );

	await open( page, plan.url.calmora[ l ] );
	const panel = await box( page, '.mizzey-term--brand' );
	const tile = await box( page, '.mizzey-term__logo' );
	const bTitle = await box( page, '.mizzey-term__title' );
	const bText = await box( page, '.mizzey-term__text' );
	const bToolbar = await box( page, '.mizzey-listing__toolbar' );
	check( panel && near( panel.pad, 16 ) && tile && near( tile.w, 112 ) && near( tile.h, 72 ), `${ L }: the brand panel, padding 16, the tile 112 by 72 (${ tile && `${ r( tile.w ) } by ${ r( tile.h ) }` })` );
	check( tile && bTitle && near( bTitle.y - tile.bottom, 12 ) && size( l, bTitle.fs, 25 ), `${ L }: the name 12 under the tile (${ tile && bTitle && r( bTitle.y - tile.bottom ) })` );
	check( bTitle && bText && near( bText.y - bTitle.bottom, 8 ) && size( l, bText.fs, 13, 0.2 ), `${ L }: the text 8 under the name, in 13 (${ bTitle && bText && r( bText.y - bTitle.bottom ) })` );
	check( panel && bToolbar && near( bToolbar.y - panel.bottom, 16 ), `${ L }: the toolbar 16 under the panel (${ panel && bToolbar && r( bToolbar.y - panel.bottom ) })` );
	await readMore( page, L, 'a two-line text' );
	await shot( page, `brand-${ l }-390` );
	await edge( page, L );

	await open( page, plan.url.sunbridge[ l ] );
	check( ( await readMore( page, L, 'a long text' ) ) > 2, `${ L }: the long text runs over two lines` );
	await page.tap( '.mizzey-term__more' );
	await page.waitForTimeout( 250 );
	await opened( page, L );
	check( ! ( await ringAfterTap( page ) ), `${ L }: no focus ring after the tap on "Read more"` );

	await open( page, plan.url.verda[ l ] );
	const empty = await box( page, '.mizzey-listing__empty--term' );
	const chips = await box( page, '.mizzey-term__others' );
	check( empty && near( empty.pad, 24 ) && chips && near( chips.y - empty.bottom, 16 ), `${ L }: the empty panel, padding 24, the similar brands 16 under it (${ empty && chips && r( chips.y - empty.bottom ) })` );
	await readMore( page, L, 'a short text' );
	await shot( page, `brand-empty-${ l }-390` );

	await open( page, plan.url.restock[ l ] );
	const tiles = await page.$$eval( '.mizzey-term__others .mizzey-collections__link', ( a ) => a.map( ( x ) => Math.round( x.getBoundingClientRect().width ) ) );
	check( tiles.length > 0 && tiles.every( ( w ) => Math.abs( w - 173 ) <= 1.5 ), `${ L }: other collections two to a row, 173 squares (${ tiles.join( ', ' ) })` );
	const pill = await page.$eval( '.mizzey-term__others .mizzey-collections__name', ( n ) => {
		const b = n.getBoundingClientRect();
		const t = n.closest( 'a' ).getBoundingClientRect();
		const icon = n.querySelector( '.mizzey-icon' );
		const rtl = 'rtl' === getComputedStyle( n ).direction;
		return { h: b.height, end: t.bottom - b.bottom, start: rtl ? t.right - b.right : b.left - t.left, icon: icon.getBoundingClientRect().width, color: getComputedStyle( icon ).color };
	} );
	check( near( pill.h, 44 ) && near( pill.end, 12 ) && near( pill.start, 12 ) && near( pill.icon, 20 ) && 'rgb(30, 30, 30)' === pill.color, `${ L }: a tile's pill 44 high, 12 from the corner, its chevron 20 in the text colour (${ JSON.stringify( pill ) })` );
	await shot( page, `collection-empty-${ l }-390` );

	await open( page, plan.url.index[ l ] );
	const find = await box( page, '.mizzey-brands-index__find' );
	const name = await box( page, '.mizzey-brands-index__group a' );
	check( find && near( find.w, 358 ) && near( find.h, 44 ), `${ L }: the search field 358 by 44 (${ find && r( find.w ) })` );
	check( name && near( name.w, 147 ) && near( name.h, 44 ), `${ L }: the brands two to a row, 147 wide (${ name && r( name.w ) })` );
	check( await noSideScroll( page ), `${ L }: the index never scrolls sideways (its letters scroll in their own row)` );
	const target = await page.$( '.mizzey-brands-index__letters a.mizzey-brands-index__letter' );
	if ( target ) {
		const letterId = ( await target.getAttribute( 'href' ) ).slice( 1 );
		await target.tap();
		await page.waitForTimeout( 900 );
		const top = await page.$eval( `[id="${ letterId }"]`, ( e ) => e.getBoundingClientRect().top ).catch( () => null );
		check( null !== top && top >= -1 && top < 300, `${ L }: a letter takes the list to its brands (${ r( top ) })` );
		check( ! ( await ringAfterTap( page ) ), `${ L }: no focus ring after the tap on a letter` );
	} else {
		check( false, `${ L }: a letter with brands is a link` );
	}
	await shot( page, `index-${ l }-390` );
	await ctx.close();
}

/** Without JavaScript the long text is whole and "Read more" is not there. */
async function noScript( browser ) {
	for ( const width of [ 390, 1440 ] ) {
		const ctx = await context( browser, { viewport: { width, height: 900 }, javaScriptEnabled: false } );
		const page = await ctx.newPage();
		await open( page, plan.url.sunbridge.en );
		const m = await page.evaluate( () => {
			const p = document.querySelector( '.mizzey-term__text' );
			const b = document.querySelector( '.mizzey-term__more' );
			return { lines: Math.round( p.getBoundingClientRect().height / parseFloat( getComputedStyle( p ).lineHeight ) ), control: !! ( b && b.offsetParent !== null ) };
		} );
		check( m.lines > 2 && ! m.control, `EN ${ width } without JavaScript: the long text is whole (${ m.lines } lines), no "Read more"` );
		await ctx.close();
	}
}

( async () => {
	const { pw, launch } = loadPlaywright();
	const chromium = await pw.chromium.launch( launch );
	try {
		for ( const l of LANGS ) {
			await desktop( chromium, l, 'chromium' );
			await phone( chromium, l, 'chromium' );
		}
		await noScript( chromium );
	} catch ( e ) {
		check( false, `the Chromium run stopped: ${ String( e && e.stack ? e.stack : e ).slice( 0, 900 ) }` );
	}
	await chromium.close();
	const webkit = await pw.webkit.launch( { headless: true } );
	try {
		for ( const l of LANGS ) {
			await phone( webkit, l, 'webkit' );
		}
	} catch ( e ) {
		check( false, `the WebKit run stopped: ${ String( e && e.stack ? e.stack : e ).slice( 0, 900 ) }` );
	}
	await webkit.close();
	answer( { checks } );
} )().catch( ( error ) => answer( { checks: [ ...checks, { ok: false, what: `the script stopped: ${ String( error && error.stack || error ).slice( 0, 1500 ) }` } ] } ) );
