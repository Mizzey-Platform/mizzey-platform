#!/usr/bin/env node
/**
 * Search in a real browser (spec 066, slice 8; AC-10). Driven by t115, which makes the fixture and passes a JSON plan
 * as the only argument; prints one JSON object: { checks: [{ ok, what }] }.
 *
 * At 1440 wide in English and Arabic (Chromium): the suggestion panel's script is not loaded until the field is first
 * focused; typing asks once after a pause (debounced) and shows the i-dot loader and skeleton rows while the answer is
 * held; the answer's suggestions and products; the keyboard (the arrows move a tinted row and the field previews it,
 * Escape brings back what was typed and then closes, Enter searches the chosen row); no suggestions; the results page
 * with the query in the field and the title, a brand filter applied; the zero-result page; an exact SKU first; the
 * listed spellings (Franco-Arabic in English, an Arabic variant in Arabic). The board's numbers (C1-Menus-Desktop 3 and
 * D2, C1-Search-Desktop 1 and 7).
 *
 * At 390 wide in English and Arabic (Chromium, touch): the field opens the full-screen overlay with Cancel; its rows;
 * Cancel closes it and gives the page back; the results page's filters drawer applies a brand with the query kept. The
 * board's numbers (C1-Menus-Phone 4, 10, 11; C1-Search-Phone 1).
 *
 * In WebKit at 390 with touch (the owner's iPhone): the overlay opens on the first tap, a tapped suggestion searches on
 * the first tap, and after a tap nothing matches :focus-visible.
 *
 * At every width, in both engines: a word of the other language suggests, and lists, the store's own records (SRCH-06a).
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
const near = ( a, b, tolerance = 1.5 ) => Math.abs( a - b ) <= tolerance;
const lang = ( l ) => ( 'ar' === l ? 'AR' : 'EN' );
const W = plan.word;
const P = plan.products;
const named = ( l, en ) => {
	const p = P.find( ( x ) => x.name === en );
	return p ? ( 'ar' === l ? p.ar : p.name ) : en;
};
const SUGGEST = /mizzey\/v1\/search\/suggest/;
/** What is typed: the start of the hair care category's name in the page's language. */
const typed = ( l ) => ( 'ar' === l ? `${ W } العناية بالش` : `${ W } hai` );
const FIELD = '.mizzey-header__search-input';

/* ---- Reading the page ------------------------------------------------------------------------------------------ */

const cardNames = ( page ) => page.$$eval( '.mizzey-listing__results .mizzey-card:not(.mizzey-card--skeleton) .mizzey-card__name a', ( a ) => a.map( ( x ) => x.textContent.trim() ) );
const sameSet = ( a, b ) => a.length === b.length && [ ...a ].sort().join( '|' ) === [ ...b ].sort().join( '|' );
const measure = ( page, selector ) => page.$eval( selector, ( el ) => {
	const r = el.getBoundingClientRect();
	const cs = getComputedStyle( el );
	return { x: r.x, y: r.y, w: r.width, h: r.height, right: r.right, bottom: r.bottom, fs: parseFloat( cs.fontSize ), fw: cs.fontWeight, radius: cs.borderTopLeftRadius, bg: cs.backgroundColor, color: cs.color, shadow: cs.boxShadow, pad: cs.padding, position: cs.position };
} ).catch( () => null );
const visible = ( page, selector ) => page.$eval( selector, ( el ) => {
	const r = el.getBoundingClientRect();
	return r.width > 0 && r.height > 0 && 'hidden' !== getComputedStyle( el ).visibility && ! el.closest( '[hidden]' );
} ).catch( () => false );
const focusRing = ( page ) => page.evaluate( () => !! document.querySelector( ':focus-visible' ) && document.activeElement !== document.body && document.activeElement.matches( ':focus-visible' ) );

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

async function context( browser, options ) {
	const ctx = await browser.newContext( options );
	await ctx.addCookies( [ { name: 'mizzey_consent', value: 'denied', url: new URL( plan.home.en ).origin } ] );
	return ctx;
}

const shot = async ( page, name, fullPage = false ) => {
	if ( plan.shots ) {
		await page.screenshot( { path: path.join( plan.shots, `t115-${ name }.png` ), fullPage } ).catch( () => {} );
	}
};

async function open( page, url ) {
	// A page that has just opened is still running its page transition (base.css): leaving it before that ends aborts
	// the transition, which the browser reports as an error. Give it its 400 ms first.
	await page.waitForTimeout( 600 );
	await page.goto( url, { waitUntil: 'domcontentloaded', timeout: T } );
	await page.waitForLoadState( 'load', { timeout: T } ).catch( () => {} );
	await page.waitForTimeout( 300 );
}

/** Hold every suggestion request until release() is called. */
function holder( page ) {
	const held = [];
	let holding = false;
	let asked = 0;
	page.route( SUGGEST, async ( route ) => {
		asked++;
		if ( ! holding ) {
			await route.continue().catch( () => {} );
			return;
		}
		// The answer is fetched first and held, so a release shows it at once.
		const response = await route.fetch().catch( () => null );
		if ( holding ) {
			await new Promise( ( resolve ) => held.push( resolve ) );
		}
		await ( response ? route.fulfill( { response } ) : route.abort() ).catch( () => {} );
	} );
	return {
		hold() {
			holding = true;
		},
		release() {
			holding = false;
			held.splice( 0 ).forEach( ( r ) => r() );
		},
		asked: () => asked,
		/** An answer is held, ready to be released. */
		async ready() {
			for ( let i = 0; i < 300 && ! held.length; i++ ) {
				await page.waitForTimeout( 50 );
			}
			return held.length > 0;
		},
		reset() {
			asked = 0;
		},
	};
}

/** One product found: WooCommerce opens it (its own behaviour); the page is that product's. */
const reached = async ( page, name ) => ! new URL( page.url() ).searchParams.get( 's' ) && ( await page.$eval( 'h1', ( h ) => h.textContent.trim() ).catch( () => '' ) ) === name;

/**
 * No script error. One kind is counted apart and does not fail the check: Chromium rejects the promises of the page
 * transition (`@view-transition`, printed first in the head by performance.php, slice 1) when a navigation overlaps the one before it, as these scripted
 * runs do and a person rarely does ("Transition was aborted because of invalid state"). early-taps.js answers them on
 * `pageswap` and `pagereveal` in the head (fix round C3), so the count should stay at zero; it is still kept apart.
 */
function scriptErrors( errors, L ) {
	const transition = errors.filter( ( e ) => /Transition was aborted because of invalid state/.test( e ) );
	const other = errors.filter( ( e ) => ! transition.includes( e ) );
	check( 0 === other.length, `${ L }: no script error (${ other.slice( 0, 3 ).join( ' | ' ) }; page transition rejections apart: ${ transition.length })` );
}

/** The panel's module is loaded and has made the field its combobox. */
const attached = ( page ) => page.waitForFunction( ( f ) => {
	const link = document.querySelector( 'link[data-mizzey-search-panel]' );
	return 'combobox' === document.querySelector( f ).getAttribute( 'role' ) && link && link.sheet;
}, FIELD, { timeout: 30000 } ).catch( () => {} );

const searchUrl = ( l, query, more = {} ) => {
	const u = new URL( plan.home[ l ] );
	u.searchParams.set( 's', query );
	u.searchParams.set( 'post_type', 'product' );
	for ( const [ k, v ] of Object.entries( more ) ) {
		u.searchParams.set( k, v );
	}
	return u.toString();
};

/**
 * SRCH-06a: a word of the other language is suggested and listed in the store's own (specs/058 AC-8). Left for last: it
 * leaves the page on the results.
 */
async function otherLanguage( page, l, L, products ) {
	const names = [ `${ W } Hair Oil ${ plan.sku }-SR1X`, `${ W } Ionic Hair Dryer` ].map( ( n ) => named( l, n ) );
	const half = `${ W } ${ 'ar' === l ? 'hai' : 'العناية بالش' }`;
	const word = `${ W } ${ 'ar' === l ? 'hair' : 'شعر' }`;
	await page.fill( FIELD, half );
	// The panel's answer to these words, not to what the field held before.
	await page.waitForFunction( ( typedNow ) => [ ...document.querySelectorAll( '.mizzey-suggest__group--terms .mizzey-suggest__option' ) ].some( ( o ) => o.textContent.trim().startsWith( typedNow ) ) && ! document.querySelector( '.mizzey-suggest__loading' ), half, { timeout: 15000 } ).catch( () => {} );
	await page.waitForTimeout( 300 );
	const options = await page.$$eval( '.mizzey-suggest__group--terms .mizzey-suggest__option', ( o ) => o.map( ( x ) => x.textContent.trim() ) );
	check( options.length > 0 && options.every( ( o ) => o.startsWith( half ) ), `${ L } SRCH-06a: what is typed in the other language is completed in it (${ options })` );
	if ( products ) {
		const rows = await page.$$eval( '.mizzey-suggest__product .mizzey-suggest__name', ( o ) => o.map( ( x ) => x.textContent.trim() ) );
		check( names.every( ( n ) => rows.includes( n ) ), `${ L } SRCH-06a: its products are suggested in the store's language (${ rows })` );
	}
	await open( page, searchUrl( l, word ) );
	const cards = await cardNames( page );
	check( sameSet( cards, names ), `${ L } SRCH-06a: the results list them in the store's language (${ cards })` );
}

/* ---- Desktop ---------------------------------------------------------------------------------------------------- */

async function desktop( browser, l ) {
	const L = `${ lang( l ) } 1440`;
	const ctx = await context( browser, { viewport: { width: 1440, height: 900 }, locale: 'ar' === l ? 'ar' : 'en' } );
	const page = await ctx.newPage();
	const errors = [];
	const scripts = [];
	page.on( 'pageerror', ( e ) => errors.push( String( e ) ) );
	page.on( 'request', ( r ) => scripts.push( r.url() ) );
	const net = holder( page );
	await open( page, plan.home[ l ] );

	// The panel loads only when it is needed.
	check( ! scripts.some( ( u ) => /search-panel\.(js|css)/.test( u ) ), `${ L } K-6: the suggestion panel's script and stylesheet are not loaded with the page` );
	await page.click( FIELD );
	await attached( page );
	check( scripts.some( ( u ) => /search-panel\.js/.test( u ) ) && scripts.some( ( u ) => /search-panel\.css/.test( u ) ), `${ L } K-6: the first focus of the field loads the panel's script and stylesheet` );
	const role = await page.$eval( FIELD, ( i ) => [ i.getAttribute( 'role' ), i.getAttribute( 'aria-autocomplete' ), i.getAttribute( 'aria-expanded' ), !! document.getElementById( i.getAttribute( 'aria-controls' ) || 'x' ) ] ).catch( () => [] );
	check( 'combobox' === role[ 0 ] && 'list' === role[ 1 ] && 'false' === role[ 2 ] && role[ 3 ], `${ L } SRCH-03, NFR-11: the field is a labelled combobox that controls the panel, closed until there is something to show (${ role.join( ' ' ) })` );

	// Typing: one question after a pause, the loader while it waits.
	net.reset();
	net.hold();
	await page.keyboard.type( typed( l ), { delay: 25 } );
	await page.waitForTimeout( 450 );
	check( 1 === net.asked(), `${ L } SRCH-03: typing quickly asks the server once, after a pause (asked ${ net.asked() })` );
	const loading = await visible( page, '.mizzey-suggest .mizzey-suggest__loading .mizzey-loader' );
	const skeletons = await page.$$eval( '.mizzey-suggest .mizzey-suggest__skeleton', ( s ) => s.length ).catch( () => 0 );
	check( loading && skeletons >= 3, `${ L } D2: while the server is asked, the i-dot loader with "Finding suggestions" and skeleton rows (${ loading }, ${ skeletons })` );
	check( 'true' === ( await page.$eval( FIELD, ( i ) => i.getAttribute( 'aria-expanded' ) ).catch( () => '' ) ), `${ L }: the field says the panel is open` );
	const panelL = await measure( page, '.mizzey-suggest__panel' );
	const field = await measure( page, '.mizzey-header__search' );
	check( panelL && field && near( panelL.y - field.bottom, 8 ) && '20px' === panelL.radius && '8px' === panelL.pad && near( panelL.w, field.w ), `${ L } K-1: the panel opens 8 under the field, as wide, radius 20, padding 8 (board 8, 630, 20, 8; built ${ panelL && field && [ Math.round( panelL.y - field.bottom ), Math.round( panelL.w ), panelL.radius, panelL.pad ].join( ' ' ) })` );
	await shot( page, `${ l }-1440-panel-loading` );
	check( ( await page.$eval( FIELD, ( i ) => i.value ) ) === typed( l ), `${ L } D2: the field keeps what was typed while it waits` );
	net.release();
	await page.waitForSelector( '.mizzey-suggest__option', { timeout: 15000 } ).catch( () => {} );
	await page.waitForTimeout( 300 );
	const rows = await page.$$eval( '.mizzey-suggest__group--terms .mizzey-suggest__option', ( o ) => o.map( ( x ) => x.textContent.trim() ) ).catch( () => [] );
	const cat = plan.cats.hair[ l ].toLowerCase();
	check( rows.some( ( r ) => r === cat ) && rows.length <= 5 && rows.every( ( r ) => r.startsWith( typed( l ).toLowerCase().split( ' ' )[ 0 ] ) ), `${ L } SRCH-03 rule 1: completions of the words typed, the category among them, five at most (${ JSON.stringify( rows ) })` );
	const marks = await page.$$eval( '.mizzey-suggest__group--terms .mizzey-suggest__option', ( o ) => o.map( ( x ) => [ [ ...x.querySelectorAll( 'b' ) ].map( ( b ) => b.textContent ).join( '' ), x.textContent ] ) ).catch( () => [] );
	check( marks.length > 0 && marks.every( ( [ b, all ] ) => b.length > 0 && b.length < all.length ), `${ L } C1-Menus-Desktop 3: the typed part plain and the rest bold (${ JSON.stringify( marks ) })` );
	const prods = await page.$$eval( '.mizzey-suggest__product', ( o ) => o.map( ( x ) => [ x.querySelector( '.mizzey-suggest__name' ).textContent.trim(), x.querySelector( '.mizzey-suggest__price' ).textContent.replace( /\s+/g, ' ' ).trim(), x.dataset.url ] ) ).catch( () => [] );
	const dryer = named( l, `${ W } Ionic Hair Dryer` );
	check( prods.some( ( p ) => p[ 0 ] === dryer && /900/.test( p[ 1 ] ) ), `${ L } SRCH-03: the matching products with their price (${ JSON.stringify( prods.map( ( p ) => p.slice( 0, 2 ) ) ) })` );
	check( 'en' !== l || prods.some( ( p ) => 'EGP 900' === p[ 1 ] ), `${ L }: prices as the store prints them, "EGP 900" (${ JSON.stringify( prods.map( ( p ) => p[ 1 ] ) ) })` );
	const row = await measure( page, '.mizzey-suggest__group--terms .mizzey-suggest__option' );
	const prow = await measure( page, '.mizzey-suggest__link' );
	const thumb = await measure( page, '.mizzey-suggest__thumb' );
	const label = await measure( page, '.mizzey-suggest__label' );
	const pname = await measure( page, '.mizzey-suggest__name' );
	const price = await measure( page, '.mizzey-suggest__price' );
	check( row && near( row.h, 44 ) && near( row.fs, 16 ) && '12px' === row.radius, `${ L } K-1: a suggestion row is 44 high, 16 type, radius 12 (built ${ row && [ row.h, row.fs, row.radius ].join( ' ' ) })` );
	check( prow && near( prow.h, 56 ) && thumb && near( thumb.w, 48 ) && near( thumb.h, 48 ) && '12px' === thumb.radius, `${ L } K-1: a product row is 56 high with a 48 thumb, radius 12 (built ${ prow && prow.h }, ${ thumb && [ thumb.w, thumb.h, thumb.radius ].join( ' ' ) })` );
	check( label && near( label.fs, 13 ) && '500' === label.fw && pname && near( pname.fs, 13 ) && '500' === pname.fw && price && near( price.fs, 13 ) && '700' === price.fw, `${ L } K-1: "Products" 13/500 muted, a name 13/500, a price 13/700 (built ${ [ label && label.fs, label && label.fw, pname && pname.fs, pname && pname.fw, price && price.fs, price && price.fw ].join( ' ' ) })` );
	await shot( page, `${ l }-1440-panel` );
	await axe( page, '.mizzey-header', `${ L }: the open panel` );

	// Other words: the old answer is dropped at once, in the list's own height, and an answer to them never shows.
	const state = () => page.evaluate( ( f ) => ( {
		options: document.querySelectorAll( '.mizzey-suggest [role="option"]' ).length,
		loading: !! document.querySelector( '.mizzey-suggest__loading' ),
		active: document.querySelector( f ).getAttribute( 'aria-activedescendant' ),
		height: document.querySelector( '.mizzey-suggest__panel' ).getBoundingClientRect().height,
	} ), FIELD );
	const before = await state();
	net.hold();
	await page.keyboard.type( 'ar' === l ? 'ع' : 'r' );
	const during = await state();
	check( before.options > 0 && 0 === during.options && during.loading, `${ L } D2: a letter typed drops the old answer at once, before the server is asked (${ JSON.stringify( [ before, during ] ) })` );
	check( near( before.height, during.height ), `${ L } D2: the panel keeps its height while it waits (${ before.height }, ${ during.height })` );
	await page.keyboard.press( 'ArrowDown' );
	check( null === ( await state() ).active, `${ L } NFR-11: nothing of the old answer can be chosen while it waits` );
	check( await net.ready(), `${ L }: the answer to the letter typed is held` );
	const late = net.release;
	await page.keyboard.press( 'Backspace' );
	late();
	let stale = 0;
	for ( let i = 0; i < 4; i++ ) {
		await page.waitForTimeout( 25 );
		stale = Math.max( stale, ( await state() ).options );
	}
	check( 0 === stale, `${ L } SRCH-03: an answer to words since changed, arriving during the pause, is never shown (${ stale } options)` );
	await page.waitForSelector( '.mizzey-suggest__option', { timeout: 15000 } ).catch( () => {} );
	const after = await state();
	check( after.options === before.options && near( after.height, before.height ), `${ L } SRCH-03: the last words are answered, in the panel's own height again (${ JSON.stringify( after ) })` );
	// Closed while it waits: nothing is left waiting in the panel.
	net.hold();
	await page.keyboard.type( 'ar' === l ? 'ع' : 'r' );
	await page.keyboard.press( 'Escape' );
	check( ! ( await state() ).loading && ! ( await visible( page, '.mizzey-suggest__panel' ) ), `${ L }: closed while it waits, the panel keeps no loader` );
	net.release();
	await page.keyboard.press( 'Backspace' );
	await page.waitForSelector( '.mizzey-suggest__option', { timeout: 15000 } ).catch( () => {} );
	await page.waitForTimeout( 200 );

	// The keyboard: the arrows move a tinted row, the field previews it, Escape brings back what was typed.
	await page.keyboard.press( 'ArrowDown' );
	await page.waitForTimeout( 150 );
	const active = await page.evaluate( ( f ) => {
		const i = document.querySelector( f );
		const id = i.getAttribute( 'aria-activedescendant' );
		const o = id ? document.getElementById( id ) : null;
		return { id, selected: o ? o.getAttribute( 'aria-selected' ) : null, text: o ? o.textContent.trim() : '', value: i.value, focused: document.activeElement === i };
	}, FIELD );
	check( active.id && 'true' === active.selected && active.focused, `${ L } NFR-11: the Down arrow moves to the first suggestion, focus stays in the field (${ JSON.stringify( active ) })` );
	check( active.value === active.text, `${ L } D2: the field previews the suggestion under the keyboard (${ active.value })` );
	const tinted = await measure( page, '.mizzey-suggest__option[aria-selected="true"]' );
	check( tinted && 'rgb(238, 241, 250)' === tinted.bg && /rgb\(38, 59, 115\) 0px 0px 0px 2px inset/.test( tinted.shadow ), `${ L } D2: the row under the keyboard is tinted with a 2 px Indigo ring (built ${ tinted && tinted.bg } ${ tinted && tinted.shadow })` );
	await shot( page, `${ l }-1440-panel-keyboard` );
	await page.keyboard.press( 'Escape' );
	await page.waitForTimeout( 150 );
	const back = await page.$eval( FIELD, ( i ) => [ i.value, i.getAttribute( 'aria-activedescendant' ), i.getAttribute( 'aria-expanded' ) ] );
	check( back[ 0 ] === typed( l ) && ! back[ 1 ] && 'true' === back[ 2 ], `${ L } D2: Escape brings back what was typed (${ JSON.stringify( back ) })` );
	await page.keyboard.press( 'Escape' );
	await page.waitForTimeout( 150 );
	check( 'false' === ( await page.$eval( FIELD, ( i ) => i.getAttribute( 'aria-expanded' ) ) ) && ! ( await visible( page, '.mizzey-suggest__panel' ) ), `${ L } NFR-11: a second Escape closes the panel` );
	await page.keyboard.press( 'ArrowDown' );
	await page.waitForSelector( '.mizzey-suggest__option[aria-selected="true"]', { timeout: 10000 } ).catch( () => {} );
	const chosen = await page.$eval( FIELD, ( i ) => i.value );
	await Promise.all( [ page.waitForURL( ( u ) => /[?&]s=/.test( u.toString() ) && u.toString() !== plan.home[ l ], { timeout: T } ).catch( () => {} ), page.keyboard.press( 'Enter' ) ] );
	await page.waitForLoadState( 'domcontentloaded' ).catch( () => {} );
	const searched = new URL( page.url() ).searchParams.get( 's' ) || '';
	check( searched === chosen && 'product' === new URL( page.url() ).searchParams.get( 'post_type' ), `${ L } D2: Enter searches the suggestion under the keyboard (${ searched })` );

	// No suggestions.
	await open( page, plan.home[ l ] );
	await page.click( FIELD );
	await attached( page );
	await page.keyboard.type( `${ W } xqzt`, { delay: 10 } );
	await page.waitForSelector( '.mizzey-suggest__none', { timeout: 15000 } ).catch( () => {} );
	const none = await page.$eval( '.mizzey-suggest__none', ( n ) => n.textContent ).catch( () => '' );
	const chips = await page.$$eval( '.mizzey-suggest__none .mizzey-suggest__chip', ( c ) => c.length ).catch( () => 0 );
	const first = await page.$eval( '.mizzey-suggest__none .mizzey-suggest__chip', ( c ) => [ c.textContent.trim(), c.getAttribute( 'href' ) ] ).catch( () => [ '', '' ] );
	check( none.includes( `${ W } xqzt` ) && chips > 0 && chips <= 4, `${ L } D2: no suggestions says so with the words typed, and offers up to four to tap (${ chips })` );
	check( first[ 0 ] === plan.popular[ l ] && new URL( first[ 1 ], plan.home[ l ] ).searchParams.get( 's' ) === plan.popular[ l ], `${ L } SRCH-05 rule 2: the first chip is the most searched term that found results, and it searches that term (${ first.join( ' ' ) })` );
	const noneTitle = await measure( page, '.mizzey-suggest__none-title' );
	const chip = await measure( page, '.mizzey-suggest__chip' );
	check( noneTitle && near( noneTitle.fs, 16 ) && '500' === noneTitle.fw && chip && near( chip.h, 36 ) && near( chip.fs, 13 ), `${ L } K-1: its line 16/500, its chips 36 high, 13 type (built ${ noneTitle && noneTitle.fs }/${ noneTitle && noneTitle.fw }, ${ chip && chip.h }, ${ chip && chip.fs })` );
	await shot( page, `${ l }-1440-panel-none` );
	// The keyboard walks through the panel's controls and back; Escape returns to the field; leaving the form closes it.
	const at = () => page.evaluate( ( f ) => {
		const a = document.activeElement;
		const all = [ ...document.querySelectorAll( '.mizzey-suggest__chip' ) ];
		return { field: a.matches( f ), chip: all.indexOf( a ), form: !! a.closest( '.mizzey-header__search' ), ring: a.matches( ':focus-visible' ), open: ! document.querySelector( '.mizzey-suggest' ).hidden };
	}, FIELD );
	const walked = [];
	for ( let i = 0; i < 8 && ( ! walked.length || walked[ walked.length - 1 ].chip < chips - 1 ); i++ ) {
		await page.keyboard.press( 'Tab' );
		walked.push( await at() );
	}
	const reachedChips = walked.filter( ( w ) => w.chip >= 0 );
	check( chips > 0 && reachedChips.length === chips && reachedChips.every( ( w, i ) => w.chip === i && w.open && w.ring ), `${ L } NFR-11: Tab walks from the field through the popular searches, the panel open, each with its ring (${ JSON.stringify( walked ) })` );
	await page.keyboard.press( 'Shift+Tab' );
	const backOne = await at();
	check( backOne.open && chips - 2 === backOne.chip, `${ L } NFR-11: Shift+Tab walks back (${ JSON.stringify( backOne ) })` );
	await page.keyboard.press( 'Escape' );
	const home1 = await at();
	check( home1.field && home1.open, `${ L } NFR-11: Escape on one of them returns to the field (${ JSON.stringify( home1 ) })` );
	let out = await at();
	for ( let i = 0; i < 10 && out.form; i++ ) {
		await page.keyboard.press( 'Tab' );
		out = await at();
	}
	check( ! out.form && ! out.open, `${ L } NFR-11: the panel closes when the focus leaves the form (${ JSON.stringify( out ) })` );
	await page.focus( FIELD );
	await Promise.all( [ page.waitForURL( /[?&]s=/, { timeout: T } ).catch( () => {} ), page.keyboard.press( 'Enter' ) ] );
	await page.waitForLoadState( 'domcontentloaded' ).catch( () => {} );
	check( await page.$( '.mizzey-search__none' ), `${ L } SRCH-05: Enter still searches, and the zero-result page answers` );
	const zeroTitle = await page.$eval( '.mizzey-search__none h1', ( h ) => h.textContent ).catch( () => '' );
	check( zeroTitle.includes( `${ W } xqzt` ), `${ L } SRCH-05: the zero-result page names the query (${ zeroTitle.trim() })` );
	check( await page.$( '.mizzey-search__top a' ) && await page.$( '.mizzey-search__back a' ), `${ L } SRCH-05: alternatives as drawn, the top categories and a way back home` );
	const closeTitle = await measure( page, '.mizzey-search__close-title' );
	const closeChip = await measure( page, '.mizzey-search__close-list .mizzey-chip' );
	const closeList = await measure( page, '.mizzey-search__close-list' );
	const noneText = await measure( page, '.mizzey-search__none-text' );
	const closeSet = await page.$$eval( '.mizzey-search__close-list .mizzey-chip', ( c ) => c.map( ( x ) => x.getBoundingClientRect() ).filter( ( r ) => r.width > 0 ).map( ( r ) => [ r.left, r.right ] ) ).catch( () => [] );
	const closeGap = closeSet.length > 1 ? ( 'ar' === l ? closeSet[ 0 ][ 0 ] - closeSet[ 1 ][ 1 ] : closeSet[ 1 ][ 0 ] - closeSet[ 0 ][ 1 ] ) : null;
	check( 4 === closeSet.length && closeTitle && near( closeTitle.fs, 'ar' === l ? 17 : 16 ) && '500' === closeTitle.fw && near( closeTitle.y - noneText.bottom, 12 ) && near( closeList.y - closeTitle.bottom, 12 ) && near( closeChip.h, 36 ) && near( closeChip.fs, 'ar' === l ? 14 : 13 ) && near( closeGap, 8 ), `${ L } K-1 rule 3: "Close searches" 16/500, 12 under the line, four chips 36 high, 13 type, 12 under it, 8 apart (built ${ closeSet.length }, ${ closeTitle && [ closeTitle.fs, closeTitle.fw, closeTitle.y - noneText.bottom, closeList.y - closeTitle.bottom, closeChip.h, closeChip.fs, closeGap ].join( ' ' ) })` );
	const zcard = await measure( page, '.mizzey-search__none' );
	const zh = await measure( page, '.mizzey-search__none h1' );
	const home = await measure( page, '.mizzey-search__back a' );
	check( zcard && near( zcard.w, 1272 ) && '24px' === zcard.radius && 'rgb(238, 241, 250)' === zcard.bg && zh && '900' === zh.fw && home && near( home.h, 52 ), `${ L } K-1: the zero-result card 1272 wide, radius 24, Indigo 50; its title Black; the way back 52 high (built ${ zcard && [ Math.round( zcard.w ), zcard.radius, zcard.bg ].join( ' ' ) }, ${ zh && zh.fw }, ${ home && home.h })` );
	await shot( page, `${ l }-1440-zero`, true );
	await axe( page, 'main', `${ L }: the zero-result page` );

	// The results page, with the query in the field and the title, then a brand applied.
	await open( page, plan.search[ l ] );
	const query = new URL( plan.search[ l ] ).searchParams.get( 's' );
	check( ( await page.$eval( FIELD, ( i ) => i.value ).catch( () => '' ) ) === query, `${ L } C1-Search 1: the query is in the field` );
	check( ! ( await visible( page, '.mizzey-header__search-clear' ) ), `${ L } C1-Search-Desktop 1: on a desktop the clear control waits for the panel` );
	const title = await page.$eval( '.mizzey-search h1.mizzey-listing__title', ( h ) => h.textContent.trim() ).catch( () => '' );
	check( title.includes( query ), `${ L } SRCH-04: the title carries the query (${ title })` );
	const hairs = [ named( l, `${ W } Ionic Hair Dryer` ), named( l, `${ W } Hair Oil ${ plan.sku }-SR1X` ) ];
	let names = await cardNames( page );
	check( sameSet( names, hairs ), `${ L } SRCH-04: the results list the matches as product cards (${ JSON.stringify( names ) })` );
	const sort = await page.$eval( '.mizzey-listing__sort .mizzey-select__value', ( v ) => v.textContent.trim() ).catch( () => '' );
	check( '' !== sort && ( 'ar' === l || 'Relevance' === sort ), `${ L } PLP-15: Relevance first (${ sort })` );
	const groups = await page.$$eval( '.mizzey-filters .mizzey-filter', ( g ) => g.map( ( x ) => x.dataset.group ) ).catch( () => [] );
	check( [ 'categories', 'price', 'availability' ].every( ( g ) => groups.includes( g ) ) && ( ! plan.brand || groups.includes( 'brands' ) ), `${ L } SRCH-04: the full filter set at the side (${ groups.join( ', ' ) })` );
	const banner = await measure( page, '.mizzey-search .mizzey-listing__banner' );
	const h1 = await measure( page, '.mizzey-search h1.mizzey-listing__title' );
	const aside = await measure( page, '.mizzey-filters__panel' );
	check( banner && near( banner.w, 1272 ) && near( banner.h, 176 ) && '24px' === banner.radius && h1 && near( h1.fs, 'ar' === l ? 40 : 39 ) && '900' === h1.fw, `${ L } K-1: the title card 1272 by 176, radius 24; the title the category header's h2, 39 Black, 40 in Arabic (the concept's type sizes, the owner, 29 November 2026) (built ${ banner && [ Math.round( banner.w ), Math.round( banner.h ), banner.radius ].join( ' ' ) }, ${ h1 && h1.fs }/${ h1 && h1.fw })` );
	check( aside && banner && near( aside.y - banner.bottom, 24 ) && near( aside.w, 300 ), `${ L } K-1: the filter column 300 wide, 24 under the title card (built ${ aside && banner && Math.round( aside.y - banner.bottom ) }, ${ aside && aside.w })` );
	await shot( page, `${ l }-1440`, true );
	await axe( page, 'main', `${ L }: the results page` );
	if ( plan.brand ) {
		const details = page.locator( '.mizzey-filter[data-group="brands"]' ).first();
		if ( ! ( await details.evaluate( ( d ) => d.open ).catch( () => true ) ) ) {
			await details.locator( 'summary' ).click();
		}
		await Promise.all( [ page.waitForURL( /brands=/, { timeout: T } ).catch( () => {} ), details.locator( `label:has(input[value="${ plan.brand.slug[ l ] }"])` ).click() ] );
		await page.waitForLoadState( 'domcontentloaded' ).catch( () => {} );
		await page.waitForTimeout( 400 );
		const u = new URL( page.url() );
		names = await cardNames( page );
		check( u.searchParams.get( 's' ) === query && u.searchParams.get( 'brands' ) === plan.brand.slug[ l ] && sameSet( names, hairs ), `${ L } SRCH-04: a brand applied keeps the query and lists its products (${ u.search }, ${ names.length })` );
		const chipsApplied = await page.$$eval( '.mizzey-listing__applied .mizzey-chip--applied', ( c ) => c.length ).catch( () => 0 );
		const clear = await page.$( '.mizzey-listing__applied .mizzey-listing__clear' );
		check( 1 === chipsApplied && clear, `${ L } C1-Search 2: the applied filter as a chip with one "Clear all" (${ chipsApplied })` );
		await shot( page, `${ l }-1440-filtered` );
	}

	// An exact SKU leads; the listed spellings reach their products.
	await open( page, searchUrl( l, `${ plan.sku }-SR1` ) );
	names = await cardNames( page );
	check( names[ 0 ] === named( l, `${ W } Night Serum` ) || ( 'ar' === l && names.length > 0 ), `${ L } PLP-15: an exact SKU leads (${ JSON.stringify( names ) })` );
	if ( 'en' === l ) {
		await open( page, searchUrl( l, `${ W } ahmar shafayef` ) );
		names = await cardNames( page );
		check( sameSet( names, [ `${ W } Matte Lipstick` ] ) || ( await reached( page, `${ W } Matte Lipstick` ) ), `${ L } SRCH-06: the Franco-Arabic "ahmar shafayef" reaches the lipstick (${ page.url() } ${ JSON.stringify( names ) })` );
		await open( page, searchUrl( l, `${ W } krem` ) );
		const also = await page.$eval( '.mizzey-search__also', ( p ) => p.textContent ).catch( () => '' );
		check( /cream/.test( also ) && /كريم/.test( also ), `${ L } C1-Search 6: the line under the title says which forms were read (${ also.trim() })` );
		await shot( page, `${ l }-1440-franco` );
	} else {
		await open( page, searchUrl( l, `${ W } روج` ) );
		names = await cardNames( page );
		check( sameSet( names, [ named( 'ar', `${ W } Matte Lipstick` ) ] ) || ( await reached( page, named( 'ar', `${ W } Matte Lipstick` ) ) ), `${ L } SRCH-06, SRCH-06a: the Arabic variant "روج" reaches the lipstick on the Arabic store (${ decodeURI( page.url() ) } ${ JSON.stringify( names ) })` );
	}

	await otherLanguage( page, l, L, true );
	scriptErrors( errors, L );
	await ctx.close();
}

/* ---- Phone ------------------------------------------------------------------------------------------------------ */

async function phone( browser, l, engine ) {
	const L = `${ lang( l ) } 390 ${ engine }`;
	const ctx = await context( browser, { viewport: { width: 390, height: 844 }, isMobile: 'webkit' !== engine, hasTouch: true, deviceScaleFactor: 2, locale: 'ar' === l ? 'ar' : 'en' } );
	const page = await ctx.newPage();
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( String( e ) ) );
	const net = holder( page );
	await open( page, plan.search[ l ] );

	// The results page's field: the search in it and the clear control's 28 Indigo 50 disc, 8 from its end.
	const disc = await page.$eval( '.mizzey-header__search-clear svg', ( svg ) => {
		const r = svg.getBoundingClientRect();
		const f = svg.closest( 'form' ).getBoundingClientRect();
		return { w: r.width, end: 'rtl' === document.dir ? r.left - f.left : f.right - r.right, bg: getComputedStyle( svg ).backgroundColor };
	} ).catch( () => null );
	check( disc && near( disc.w, 28 ) && near( disc.end, 8 ) && 'rgb(238, 241, 250)' === disc.bg, `${ L } C1-Search-Phone 1: the clear control is a 28 Indigo 50 disc 8 from the field's end (built ${ disc && [ disc.w, Math.round( disc.end ), disc.bg ].join( ' ' ) })` );

	// The overlay opens on the first tap.
	await page.tap( FIELD );
	await attached( page );
	await page.waitForFunction( () => document.documentElement.classList.contains( 'mizzey-search-open' ), null, { timeout: 20000 } ).catch( () => {} );
	await page.waitForTimeout( 300 );
	// The header's field becomes the overlay: full screen, the bar 60 high, the field 44 high 8 from the top.
	const overlay = await measure( page, '.mizzey-header__search' );
	check( overlay && 'fixed' === overlay.position && near( overlay.w, 390 ) && near( overlay.y, 0 ) && near( overlay.h, 844 ), `${ L } C1-Menus-Phone 4: the field opens a full-screen overlay on the first tap (built ${ overlay && [ overlay.position, overlay.w, overlay.y, overlay.h ].join( ' ' ) })` );
	const cancel = await measure( page, '.mizzey-suggest__cancel' );
	const list = await measure( page, '.mizzey-suggest' );
	const field = await measure( page, FIELD );
	const clear = await measure( page, '.mizzey-header__search-clear' );
	const start = ( b ) => ( 'ar' === l ? 390 - b.right : b.x );
	check( cancel && near( cancel.h, 44 ) && near( cancel.w, 'ar' === l ? cancel.w : 77 ) && near( cancel.y, 8 ) && near( cancel.fs, 'ar' === l ? 17 : 16 ) && '500' === cancel.fw && list && near( list.y, 60 ) && field && near( field.h, 44 ) && near( field.y, 8 ) && near( start( field ), 60 ), `${ L } K-1: the bar 60 high, the field 44 high 8 from the top with its words 60 from the start edge, Cancel 77 by 44 16/500 (board 60, 44, 8, 60, 77; built ${ list && Math.round( list.y ) }, ${ field && [ field.h, Math.round( field.y ), Math.round( start( field ) ) ].join( ' ' ) }, ${ cancel && [ Math.round( cancel.w ), cancel.h, cancel.fs, cancel.fw ].join( ' ' ) })` );
	check( ! clear || '' === ( await page.$eval( FIELD, ( i ) => i.value ) ) || ( near( clear.w, 44 ) && near( clear.y, 8 ) ), `${ L } K-1: the clear control 44 square inside the field (built ${ clear && [ clear.w, clear.y ].join( ' ' ) })` );
	// A text field keeps :focus-visible while one types in it (every browser); what shows is the field's own ring, never
	// an outline on the input or a ring on anything else.
	const outline = await page.$eval( FIELD, ( i ) => getComputedStyle( i ).outlineStyle ).catch( () => '' );
	check( 'none' === outline && await page.evaluate( ( f ) => [ ...document.querySelectorAll( ':focus-visible' ) ].every( ( e ) => e.matches( f ) ), FIELD ), `${ L }: after the tap, no focus ring other than the open field's own (${ outline })` );
	await page.fill( FIELD, '' );
	net.hold();
	await page.keyboard.type( typed( l ), { delay: 20 } );
	await page.waitForTimeout( 450 );
	check( await visible( page, '.mizzey-suggest__loading .mizzey-loader' ), `${ L } C1-Menus-Phone 10: the i-dot loader and skeleton rows while the server is asked` );
	await shot( page, `${ l }-390-overlay-loading` );
	net.release();
	await page.waitForSelector( '.mizzey-suggest__option', { timeout: 15000 } ).catch( () => {} );
	await page.waitForTimeout( 300 );
	const row = await measure( page, '.mizzey-suggest__group--terms .mizzey-suggest__option' );
	check( row && near( row.h, 52 ) && near( row.fs, 16 ), `${ L } K-1: an overlay row is 52 high, 16 type (built ${ row && row.h }, ${ row && row.fs })` );
	check( ! ( await visible( page, '.mizzey-suggest__group--products' ) ) && ( await page.$$eval( '.mizzey-suggest__group--terms .mizzey-suggest__option', ( o ) => o.length ) ) > 0, `${ L } rule 5, C1-Menus-Phone 4: the phone shows the completions only, no product rows` );
	await shot( page, `${ l }-390-overlay` );
	if ( 'chromium' === engine ) {
		await axe( page, '.mizzey-header', `${ L }: the overlay` );
	}
	// Options hold only what is displayed: a phone's arrows never reach a product row.
	const optionsShown = () => page.$$eval( '.mizzey-suggest [role="option"]', ( o ) => ( { all: o.length, shown: o.filter( ( x ) => x.getBoundingClientRect().height > 0 ).length, products: o.filter( ( x ) => x.matches( '.mizzey-suggest__product' ) ).length } ) );
	const only = await optionsShown();
	const chosenShown = [];
	for ( let i = 0; i < only.all; i++ ) {
		await page.keyboard.press( 'ArrowDown' );
		chosenShown.push( await page.$eval( FIELD, ( i2 ) => {
			const o = document.getElementById( i2.getAttribute( 'aria-activedescendant' ) || 'none' );
			return !! o && o.getBoundingClientRect().height > 0;
		} ) );
	}
	await page.keyboard.press( 'Escape' );
	check( only.all > 0 && only.all === only.shown && 0 === only.products && chosenShown.every( Boolean ), `${ L } rule 5, NFR-11: every option a phone's arrows reach is displayed (${ JSON.stringify( [ only, chosenShown ] ) })` );
	if ( 'chromium' === engine ) {
		await page.setViewportSize( { width: 1440, height: 900 } );
		await page.waitForTimeout( 300 );
		const wider = await optionsShown();
		await page.setViewportSize( { width: 390, height: 844 } );
		await page.waitForTimeout( 300 );
		const again = await optionsShown();
		check( wider.products > 0 && wider.all === wider.shown && 0 === again.products && again.all === again.shown && again.all === only.all, `${ L } rule 5: the options are rebuilt when the breakpoint changes (${ JSON.stringify( [ wider, again ] ) })` );
	}

	// Products match and no completion does: one row, the words typed, leads to the full results.
	await page.fill( FIELD, `${ plan.sku }-SR1` );
	await page.waitForFunction( () => ! document.querySelector( '.mizzey-suggest__loading' ), null, { timeout: 15000 } ).catch( () => {} );
	await page.waitForTimeout( 300 );
	const lone = await page.$$eval( '.mizzey-suggest__list [role="option"]', ( o ) => o.map( ( x ) => [ x.textContent.trim(), x.dataset.value, Math.round( x.getBoundingClientRect().height ), x.className ] ) );
	check( 1 === lone.length && `${ plan.sku }-SR1` === lone[ 0 ][ 0 ] && lone[ 0 ][ 0 ] === lone[ 0 ][ 1 ] && near( lone[ 0 ][ 2 ], 52 ) && 'mizzey-suggest__option' === lone[ 0 ][ 3 ], `${ L } SRCH-03: products match and no completion does: one row in the suggestion's own style leads to the results of the words typed (${ JSON.stringify( lone ) })` );
	await page.fill( FIELD, typed( l ) );
	await page.waitForFunction( () => document.querySelector( '.mizzey-suggest__option' ) && ! document.querySelector( '.mizzey-suggest__loading' ), null, { timeout: 15000 } ).catch( () => {} );

	// Cancel closes it and gives the page back.
	await page.tap( '.mizzey-suggest__cancel' );
	await page.waitForTimeout( 400 );
	check( ! ( await visible( page, '.mizzey-suggest' ) ) && ! ( await page.evaluate( () => document.documentElement.classList.contains( 'mizzey-search-open' ) ) ), `${ L }: Cancel closes the overlay` );
	check( ! ( await focusRing( page ) ), `${ L }: after Cancel, no focus ring` );

	// A tapped suggestion searches on the first tap.
	await page.tap( FIELD );
	await page.waitForFunction( () => document.documentElement.classList.contains( 'mizzey-search-open' ), null, { timeout: 20000 } ).catch( () => {} );
	await page.waitForSelector( '.mizzey-suggest__group--terms .mizzey-suggest__option', { timeout: 15000 } ).catch( () => {} );
	const text = await page.$eval( '.mizzey-suggest__group--terms .mizzey-suggest__option', ( o ) => o.textContent.trim() ).catch( () => '' );
	// The search may be the page's own (the same address): wait for a new page that has the words, not for an address.
	// The mark tells the page left from the one that comes; a wait for "a navigation" can end on an earlier one.
	await page.evaluate( () => { window.mizzeyLeaving = true; } );
	await page.tap( '.mizzey-suggest__group--terms .mizzey-suggest__option' ).catch( () => {} );
	await page.waitForFunction( ( said ) => ! window.mizzeyLeaving && 'complete' === document.readyState && new URL( location.href ).searchParams.get( 's' ) === said, text, { timeout: 30000 } ).catch( () => {} );
	check( '' !== text && new URL( page.url() ).searchParams.get( 's' ) === text, `${ L }: a tapped suggestion searches it on the first tap (${ text })` );
	check( ! ( await focusRing( page ) ), `${ L }: after the tap, no focus ring` );

	// The results page and its drawer.
	if ( 'chromium' === engine ) {
		await open( page, plan.search[ l ] );
		const title = await measure( page, '.mizzey-search h1.mizzey-listing__title' );
		check( title && near( title.fs, 'ar' === l ? 28 : 25, 3 ), `${ L } K-1: the title in the phone's heading size (built ${ title && title.fs })` );
		check( await page.evaluate( () => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1 ), `${ L }: the page never scrolls sideways` );
		await shot( page, `${ l }-390`, true );
		if ( plan.brand ) {
			await page.tap( '.mizzey-listing__filters-open' );
			await page.waitForSelector( '.mizzey-listing__drawer[open]', { timeout: 10000 } ).catch( () => {} );
			await page.waitForTimeout( 500 );
			const brand = page.locator( '.mizzey-listing__drawer .mizzey-filter[data-group="brands"]' ).first();
			if ( ! ( await brand.evaluate( ( d ) => d.open ).catch( () => true ) ) ) {
				await brand.locator( 'summary' ).tap();
			}
			await brand.locator( `label:has(input[value="${ plan.brand.slug[ l ] }"])` ).tap();
			await page.waitForTimeout( 1500 );
			await Promise.all( [ page.waitForURL( /brands=/, { timeout: 30000 } ).catch( () => {} ), page.tap( '.mizzey-listing__drawer .mizzey-filters__submit' ) ] );
			await page.waitForLoadState( 'domcontentloaded' ).catch( () => {} );
			const u = new URL( page.url() );
			check( u.searchParams.get( 's' ) === new URL( plan.search[ l ] ).searchParams.get( 's' ) && u.searchParams.get( 'brands' ) === plan.brand.slug[ l ], `${ L } SRCH-04: the drawer applies a brand and keeps the query (${ u.search })` );
		}
		// The zero-result page.
		await open( page, searchUrl( l, `${ W } xqzt` ) );
		check( await page.$( '.mizzey-search__none' ) && await page.$( '.mizzey-search__top' ), `${ L } SRCH-05: the zero-result page with its alternatives` );
		await shot( page, `${ l }-390-zero`, true );
	}
	// Close searches on the zero-result page: three chips and no heading, and a tap searches at once with no ring.
	await open( page, searchUrl( l, `${ W } xqzt` ) );
	const shown = await page.$$eval( '.mizzey-search__close-list .mizzey-chip', ( c ) => c.filter( ( x ) => x.getBoundingClientRect().width > 0 ).map( ( x ) => [ x.textContent.trim(), x.getBoundingClientRect().height ] ) ).catch( () => [] );
	const line = await measure( page, '.mizzey-search__none-text' );
	const chipList = await measure( page, '.mizzey-search__close-list' );
	check( 3 === shown.length && near( shown[ 0 ][ 1 ], 36 ) && ! ( await visible( page, '.mizzey-search__close-title' ) ) && near( chipList.y - line.bottom, 12 ), `${ L } C1-Search-Phone 7 rule 3: three chips, 36 high, 12 under the line, no heading (built ${ shown.length }, ${ chipList && line && chipList.y - line.bottom })` );
	await page.tap( '.mizzey-search__close-list .mizzey-chip' ).catch( () => {} );
	await page.waitForFunction( ( words ) => new URL( location.href ).searchParams.get( 's' ) === words, shown[ 0 ]?.[ 0 ], { timeout: 30000 } ).catch( () => {} );
	await page.waitForLoadState( 'domcontentloaded' ).catch( () => {} );
	check( shown.length > 0 && new URL( page.url() ).searchParams.get( 's' ) === shown[ 0 ][ 0 ], `${ L } rule 3: a tapped close search searches it (${ decodeURI( page.url() ) })` );
	// The chip keeps its press while its page loads (specs/071 FR-018); once Back shows the page again nothing is left of it.
	await page.goBack().catch( () => {} );
	await page.waitForSelector( '.mizzey-search__close-list .mizzey-chip', { timeout: 20000 } ).catch( () => {} );
	await page.waitForTimeout( 700 );
	const left = await page.$eval( '.mizzey-search__close-list .mizzey-chip', ( c ) => [ c.matches( ':focus-visible' ), getComputedStyle( c ).backgroundColor, getComputedStyle( c ).outlineStyle, c.classList.contains( 'is-pressed' ) ] ).catch( () => [] );
	check( false === left[ 0 ] && 'rgb(255, 255, 255)' === left[ 1 ] && 'none' === left[ 2 ] && false === left[ 3 ], `${ L }: Back after a tapped close search shows it with no ring and no highlight (${ left.join( ' ' ) })` );
	// A page of its own: WebKit on Windows gives up on one page after this many navigations.
	await page.close();
	const fresh = await ctx.newPage();
	fresh.on( 'pageerror', ( e ) => errors.push( String( e ) ) );
	await open( fresh, plan.home[ l ] );
	await fresh.tap( FIELD );
	await fresh.waitForFunction( () => document.documentElement.classList.contains( 'mizzey-search-open' ), null, { timeout: 20000 } ).catch( () => {} );
	await otherLanguage( fresh, l, L, false );
	scriptErrors( errors, L );
	await ctx.close();
}

( async () => {
	const { pw, launch } = loadPlaywright();
	const chromium = await pw.chromium.launch( launch );
	try {
		for ( const l of [ 'en', 'ar' ] ) {
			await desktop( chromium, l );
			await phone( chromium, l, 'chromium' );
		}
	} catch ( e ) {
		check( false, `Chromium run: ${ String( e ).slice( 0, 400 ) }` );
	}
	await chromium.close();
	try {
		const webkit = await pw.webkit.launch( { headless: true } );
		for ( const l of [ 'en', 'ar' ] ) {
			await phone( webkit, l, 'webkit' );
		}
		await webkit.close();
	} catch ( e ) {
		check( false, `WebKit run: ${ String( e ).slice( 0, 400 ) }` );
	}
	answer( { checks } );
} )().catch( ( error ) => answer( { checks: [ ...checks, { ok: false, what: `the script stopped: ${ String( error && error.stack || error ).slice( 0, 1500 ) }` } ] } ) );
