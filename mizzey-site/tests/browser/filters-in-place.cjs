#!/usr/bin/env node
/**
 * t150's real listing requests (spec 071 FR-007 / AC-6). No runtime dependencies added to the storefront.
 * One JSON plan, one JSON verdict. Network interception is used only for slow, late and failed responses.
 * Document loads are DOMContentLoaded events, not Playwright navigation requests (history is not a document).
 * Deliberately not run without the disposable WordPress site and the PHP-created fixtures.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const os = require( 'node:os' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const { answer } = require( './_answer.cjs' );
const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const checks = [];
const check = ( ok, what ) => checks.push( { ok: !! ok, what } );
const sleep = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );

function engineSetup() {
	if ( plan.engine === 'chromium' ) { return loadPlaywright(); }
	const candidates = [ process.env.PLAYWRIGHT_DIR, 'playwright' ].filter( Boolean );
	for ( const root of [ path.join( os.homedir(), 'AppData/Local/npm-cache/_npx' ), path.join( os.homedir(), '.npm/_npx' ) ] ) {
		if ( fs.existsSync( root ) ) { fs.readdirSync( root ).forEach( ( dir ) => candidates.push( path.join( root, dir, 'node_modules/playwright' ) ) ); }
	}
	for ( const candidate of candidates ) {
		try {
			const pw = require( candidate );
			if ( fs.existsSync( pw.webkit.executablePath() ) ) { return { pw, launch: { headless: true } }; }
		} catch ( error ) { /* Next installed test-tool copy. */ }
	}
	return null;
}

/** Observe public calls and the fetch boundary; allow one response to outlive an abort, to prove the token guard. */
function instrument() {
	Object.defineProperty( Navigator.prototype, 'connection', { configurable: true, get: () => ( { saveData: true } ) } );
	window.__calls = 0;
	window.__ready = 0;
	window.__html = [];
	window.__announcements = [];
	window.inPlaceNavigation = [ ( nav ) => {
		const original = nav.go;
		nav.go = ( ...args ) => { window.__calls++; return original( ...args ); };
	} ];
	document.addEventListener( 'navigation:ready', () => window.__ready++ );
	// FR-014: when the line (the mizzey-nav class) and the first card skeleton come, and when the last HTML request
	// started; a test sets them to null before an action.
	window.__lineAt = window.__skeletonAt = window.__fetchAt = null;
	// The init script runs before the html element exists: observe the document for it.
	new MutationObserver( () => null === window.__lineAt && document.documentElement?.classList.contains( 'mizzey-nav' ) && ( window.__lineAt = performance.now() ) ).observe( document, { subtree: true, attributes: true, attributeFilter: [ 'class' ] } );
	new MutationObserver( ( records ) => {
		if ( records.some( ( record ) => record.target.id === 'navigation-status' || record.target.parentElement?.id === 'navigation-status' ) ) {
			const text = document.getElementById( 'navigation-status' )?.textContent;
			if ( text ) { window.__announcements.push( text ); }
		}
		null === window.__skeletonAt && document.querySelector( '.mizzey-listing__results .mizzey-card--skeleton' ) && ( window.__skeletonAt = performance.now() );
	} ).observe( document, { subtree: true, childList: true, characterData: true } );
	const original = window.fetch.bind( window );
	window.fetch = ( url, options = {} ) => {
		const html = options.headers?.Accept === 'text/html';
		if ( html ) {
			window.__html.push( { url: String( url ), method: options.method || 'GET', credentials: options.credentials } );
			window.__fetchAt = performance.now();
		}
		// An answer at once (the page's HTML, given by the test): the change inside 300 ms.
		if ( html && window.__fastNext ) {
			const body = window.__fastNext;
			window.__fastNext = null;
			const response = new Response( body, { status: 200, headers: { 'Content-Type': 'text/html; charset=UTF-8' } } );
			Object.defineProperty( response, 'url', { value: new URL( String( url ), location.href ).href } );
			return Promise.resolve( response );
		}
		if ( html && window.__holdNext ) {
			window.__holdNext = false;
			window.__oldSignal = options.signal;
			return original( url, { ...options, signal: undefined } ).then( ( response ) => new Promise( ( resolve ) => { window.__release = () => resolve( response ); } ) );
		}
		return original( url, options );
	};
}

const box = ( index ) => `input[name="${ plan.param }[]"][value="${ plan.values[ index ] }"]`;
const selection = ( url ) => ( new URL( url ).searchParams.get( plan.param ) || '' ).split( ',' ).filter( Boolean ).sort();
async function settled( page ) {
	await page.waitForFunction( () => document.querySelector( '.mizzey-listing.is-enhanced' ) && document.documentElement.dataset.navigationState === 'ready' && window.__ready > 0, null, { timeout: 30000 } );
}
async function change( page, act ) {
	const before = await page.evaluate( () => window.__ready );
	await act();
	await page.waitForFunction( ( was ) => window.__ready > was && document.documentElement.dataset.navigationState === 'ready', before, { timeout: 30000 } );
}
async function rapid( page, indexes ) {
	// Three actual native checkbox activations in one 100 ms burst, independent of Playwright auto-wait timings.
	await page.evaluate( async ( selectors ) => {
		for ( const selector of selectors ) {
			const input = document.querySelector( selector );
			input.dispatchEvent( new PointerEvent( 'pointerdown', { bubbles: true, pointerType: 'touch' } ) );
			input.click();
			await new Promise( ( resolve ) => setTimeout( resolve, 50 ) );
		}
	}, indexes.map( box ) );
}
function snapshot( html ) {
	const doc = typeof html === 'string' ? new DOMParser().parseFromString( html, 'text/html' ) : document;
	const root = doc.querySelector( '.mizzey-listing' );
	return {
		products: [ ...new Set( [ ...root.querySelectorAll( '.mizzey-listing__results [data-product-id]' ) ].map( ( el ) => el.dataset.productId ) ) ],
		count: root.querySelector( '.mizzey-listing__count' )?.getAttribute( 'data-result-count' ),
		chips: root.querySelector( '.mizzey-listing__applied' )?.textContent.replace( /\s+/g, ' ' ).trim() || '',
		page: root.querySelector( '.mizzey-pagination [aria-current]' )?.textContent.trim() || '',
		filters: [ ...root.querySelectorAll( '.mizzey-filter__option' ) ].map( ( el ) => el.textContent.replace( /\s+/g, ' ' ).trim() ),
		controls: [ ...root.querySelectorAll( '.mizzey-filters__panel input[name]' ) ].map( ( el ) => [ el.name, el.value, el.checked, el.disabled ] ),
	};
}
let differs = '';
async function matchesServer( page ) {
	const response = await page.request.get( page.url() );
	differs = 'the server answered ' + response.status();
	if ( response.status() !== 200 ) { return false; }
	const html = await response.text();
	const actual = await page.evaluate( snapshot );
	const expected = await page.evaluate( snapshot, html );
	differs = Object.keys( expected ).filter( ( key ) => JSON.stringify( actual[ key ] ) !== JSON.stringify( expected[ key ] ) )
		.map( ( key ) => `${ key }: ${ JSON.stringify( actual[ key ] )?.slice( 0, 300 ) } and not ${ JSON.stringify( expected[ key ] )?.slice( 0, 300 ) }` ).join( '; ' );
	return JSON.stringify( actual ) === JSON.stringify( expected );
}
/** Where a step back or forward landed, and what is not as the server draws it: said when it fails. */
const landed = async ( page, want ) => {
	const right = await matchesServer( page );
	return { ok: page.url() === want && right, why: page.url() === want && right ? '' : ` (at ${ page.url() }, wanted ${ want }; ${ differs || 'the same as the server' })` };
};
async function open( browser, phone = false ) {
	const context = await browser.newContext( { viewport: phone ? { width: 390, height: 844 } : { width: 1440, height: 1000 }, hasTouch: true, isMobile: phone, reducedMotion: 'reduce' } );
	await context.addInitScript( instrument );
	const page = await context.newPage();
	const errors = [];
	const loads = { count: 0 };
	page.on( 'domcontentloaded', () => loads.count++ );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await page.goto( plan.url, { waitUntil: 'load' } );
	await settled( page );
	return { context, page, loads, errors };
}

( async () => {
	const setup = engineSetup();
	if ( ! setup ) { answer( { skipped: plan.engine + ' unavailable' } ); return; }
	const browser = await setup.pw[ plan.engine ].launch( setup.launch );
	try {
		const desktop = await open( browser );
		const p = desktop.page;
		const initial = p.url();
		const initialState = await p.evaluate( snapshot );
		const before = await p.evaluate( () => ( { calls: window.__calls, html: window.__html.length, says: window.__announcements.length } ) );
		await change( p, () => rapid( p, [ 0, 1, 2 ] ) );
		const applied = p.url();
		check( JSON.stringify( selection( applied ) ) === JSON.stringify( plan.values.slice( 0, 3 ).sort() ), 'three quick flavour taps all survive in the URL' );
		const ticked = await p.evaluate( ( name ) => [ ...document.querySelectorAll( `input[name="${ name }[]"]` ) ].map( ( input ) => `${ input.value }:${ input.checked ? 1 : 0 }` ), plan.param );
		check( await p.locator( box( 0 ) + ':checked,' + box( 1 ) + ':checked,' + box( 2 ) + ':checked' ).count() === 3, 'all three controls remain checked (' + ticked.join( ' ' ) + ')' );
		const after = await p.evaluate( () => ( { calls: window.__calls, html: window.__html.length, says: window.__announcements.length, count: document.querySelector( '.mizzey-listing__count' ).dataset.resultCount, said: document.getElementById( 'navigation-status' ).textContent } ) );
		check( after.html - before.html === 1 && after.calls - before.calls === 3, 'three activations batch into one HTML request (' + ( after.html - before.html ) + ' requests, ' + ( after.calls - before.calls ) + ' calls)' );
		check( after.says - before.says === 1 && after.said === after.count, 'one polite result-count announcement, with server-translated words (' + ( after.says - before.says ) + ': ' + after.said + ')' );
		check( Number( ( await p.evaluate( snapshot ) ).count.replace( /[^0-9]/g, '' ) ) === 15, 'three flavours find fifteen fixture products' );
		const flavoursShown = ( await p.evaluate( snapshot ) ).products.map( ( id ) => plan.products[ id ] );
		check( flavoursShown.length === 12 && [ 0, 1, 2 ].every( ( value ) => flavoursShown.includes( value ) ) && ! flavoursShown.includes( 3 ), 'result cards contain all three chosen flavours and exclude the fourth' );
		check( await matchesServer( p ), 'results, count, chips, pagination, filter counts and controls match a full server render' );
		check( desktop.loads.count === 1, 'filtering caused no document load' );
		const focused = await p.evaluate( () => {
			const active = document.activeElement;
			const box = active?.nextElementSibling;
			return { what: `${ active?.tagName } ${ active?.name || active?.className || '' }`, value: active?.value, ring: active instanceof Element ? getComputedStyle( active ).outlineStyle : 'n/a', boxRing: box ? getComputedStyle( box ).outlineStyle : 'none' };
		} );
		check( focused.value === plan.values[ 2 ] && focused.ring === 'none' && focused.boxRing === 'none', 'focus stays on the last tapped control, without a pointer ring (' + focused.what + ')' );
		await change( p, () => p.goBack() );
		const back = await landed( p, initial );
		check( back.ok, 'Back restores the earlier URL, results and controls' + back.why );
		await change( p, () => p.goForward() );
		const forward = await landed( p, applied );
		check( forward.ok, 'Forward restores all three filters in place' + forward.why );

		// Hold an actual HTML response beyond the newer answer, even though its AbortSignal is cancelled.
		await p.evaluate( () => { window.__holdNext = true; } );
		await p.locator( box( 0 ) ).tap();
		await p.waitForFunction( () => !! window.__release, null, { timeout: 10000 } );
		await p.waitForSelector( '.mizzey-listing__results .mizzey-card--skeleton', { timeout: 5000 } );
		check( await p.locator( box( 1 ) ).isEnabled(), 'a slow answer shows card skeletons while controls remain usable' );
		await p.evaluate( () => { window.__olderRelease = window.__release; window.__olderSignal = window.__oldSignal; window.__release = null; window.__holdNext = true; } );
		await change( p, async () => {
			await p.locator( box( 1 ) ).tap();
			await sleep( 100 );
			check( await p.locator( '.mizzey-listing__results .mizzey-card--skeleton' ).count() > 0, 'a second filter keeps existing card skeletons while its request is pending' );
			await p.waitForFunction( () => !! window.__release );
			await p.evaluate( () => window.__release() );
		} );
		const newest = p.url();
		await p.evaluate( () => window.__olderRelease() );
		await sleep( 500 );
		check( await p.evaluate( () => window.__olderSignal.aborted ), 'a newer choice aborts the earlier in-flight request immediately' );
		check( p.url() === newest && JSON.stringify( selection( newest ) ) === JSON.stringify( [ plan.values[ 2 ] ] ) && await matchesServer( p ), 'a late older HTML answer is dropped, newest URL and results win' );
		check( await p.locator( '.mizzey-listing__results[aria-busy="true"],.mizzey-listing__results .mizzey-card--skeleton' ).count() === 0, 'abort and success leave no skeleton or busy result region' );

		// FR-014 for a filter action: the line and the card skeletons together, 300 ms after the request starts (after
		// the filters' own delay), only while the answer is held back; an answer inside 300 ms shows neither.
		const prior = p.url();
		// Prime this exact target first. Actions must still request it and show feedback on a repeat.
		await change( p, () => p.locator( box( 3 ) ).tap() );
		const remembered = p.url();
		await change( p, () => p.locator( box( 3 ) ).tap() );
		check( await p.evaluate( async ( url ) => ( await import( 'in-place-navigation/cache' ) ).ready( url ), remembered ), 'FR-014 the repeated action target is complete in memory before the slow request' );
		const timing = () => p.evaluate( () => ( { line: null === window.__lineAt ? null : Math.round( window.__lineAt - window.__fetchAt ), skeleton: null === window.__skeletonAt ? null : Math.round( window.__skeletonAt - window.__fetchAt ) } ) );
		await p.evaluate( () => { window.__lineAt = window.__skeletonAt = window.__release = null; window.__holdNext = true; } );
		await p.locator( box( 3 ) ).tap();
		await p.waitForFunction( () => !! window.__release, null, { timeout: 10000 } );
		check( await p.evaluate( ( url ) => window.__html.filter( ( request ) => request.url === url ).length >= 2, remembered ), 'FR-014 the slow action refetches an address already in memory' );
		await p.waitForFunction( () => null !== window.__lineAt, null, { timeout: 5000 } ).catch( () => {} );
		await sleep( 200 );
		const held = await timing();
		check( null !== held.line && held.line >= 290 && null !== held.skeleton && held.skeleton >= 290, 'FR-014 a filter action shows no line and no skeleton before 300 ms from its request (' + JSON.stringify( held ) + ')' );
		check( null !== held.line && held.line <= 600 && null !== held.skeleton && Math.abs( held.skeleton - held.line ) <= 50, 'FR-014 a filter action held back shows the line and the card skeletons together after 300 ms (' + JSON.stringify( held ) + ')' );
		await change( p, () => p.evaluate( () => window.__release() ) );
		const fastBody = await ( await p.request.get( prior ) ).text();
		await p.evaluate( ( body ) => { window.__lineAt = window.__skeletonAt = null; window.__fastNext = body; }, fastBody );
		await change( p, () => p.locator( box( 3 ) ).tap() );
		await sleep( 500 );
		const quick = await timing();
		check( p.url() === prior && null === quick.line && null === quick.skeleton, 'FR-014 a filter action answered inside 300 ms shows no line and no skeleton (' + JSON.stringify( quick ) + ')' );

		// A filtered listing reached from another page is a page change, with page focus and title feedback.
		const filtered = p.url();
		const title = await p.title();
		const productHref = await p.locator( '.mizzey-card__name a' ).first().getAttribute( 'href' );
		await change( p, () => p.locator( '.mizzey-card__name a' ).first().tap() );
		check( p.url() === new URL( productHref, filtered ).href, 'a filtered result opens its product in place' );
		const requestsBeforeBack = await p.evaluate( () => window.__html.length );
		await change( p, () => p.goBack() );
		await sleep( 150 );
		check( p.url() === filtered && await p.evaluate( () => document.activeElement?.matches( 'h1, main' ) ) && await p.locator( '#navigation-status' ).textContent() === title, 'Back from a product restores a filtered page with heading focus and title announcement' );
		check( await p.evaluate( ( count ) => window.__html.length <= count + 1, requestsBeforeBack ), 'Back uses the remembered filtered page, with at most its quiet revalidation request' );

		// Ten changes observe the public navigation boundary, not merely coalesced network requests.
		const calls = await p.evaluate( () => window.__calls );
		for ( let i = 0; i < 10; ++i ) { await change( p, () => p.locator( box( 0 ) ).tap() ); }
		check( await p.evaluate( ( count ) => window.__calls - count === 10, calls ), 'ten changes retain exactly one listing listener per activation' );
		check( desktop.errors.length === 0 && desktop.loads.count === 1, 'ten swaps leave no console exception and no full load: ' + desktop.errors.join( '; ' ) );

		await change( p, () => p.locator( '.mizzey-listing__applied .mizzey-listing__clear' ).tap() );
		check( selection( p.url() ).length === 0 && await matchesServer( p ), 'Clear all updates the controls and complete listing in place' );
		await change( p, () => p.evaluate( () => {
			const input = document.querySelector( '.mizzey-listing__sort-value' );
			input.value = 'price-desc';
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} ) );
		check( new URL( p.url() ).searchParams.get( 'orderby' ) === 'price-desc' && await matchesServer( p ), 'sorting uses the native query and server order in place' );
		await change( p, () => p.locator( '.mizzey-pagination a[href]' ).last().tap() );
		check( await matchesServer( p ) && desktop.loads.count === 1, 'numbered pagination replaces results, count and controls without a full load' );
		await change( p, () => p.locator( box( 0 ) ).tap() );
		await change( p, () => p.locator( '.mizzey-listing__applied a[data-param="' + plan.param + '"]' ).tap() );
		check( selection( p.url() ).length === 0 && await matchesServer( p ), 'removing a chip changes its control and listing in place' );
		check( await p.evaluate( () => window.__html.every( ( request ) => request.method === 'GET' && request.credentials === 'same-origin' && new URL( request.url, location.href ).origin === location.origin ) ), 'listing requests are same-origin GETs with same-origin credentials' );
		// Native range, a typed price and a switch all use the same batched action path.
		await p.locator( '.mizzey-price__min' ).focus();
		check( await p.locator( '.mizzey-price__min' ).evaluate( ( input ) => input === document.activeElement ), 'a returning price group leaves its native handle focusable before enhancement' );
		await p.waitForFunction( () => performance.getEntriesByType( 'resource' ).some( ( entry ) => entry.name.includes( 'listing-price.js' ) ) );
		await change( p, () => p.locator( '.mizzey-price__min' ).press( 'ArrowUp' ) );
		check( new URL( p.url() ).searchParams.has( 'min_price' ) && await matchesServer( p ), 'keyboard price handle applies in place with server counts' );
		await p.locator( '.mizzey-price__range' ).tap();
		await p.locator( '.mizzey-price__type[data-end="min"]' ).fill( '150' );
		await change( p, () => p.locator( '.mizzey-price__type[data-end="min"]' ).press( 'Enter' ) );
		check( new URL( p.url() ).searchParams.get( 'min_price' ) === '150' && await p.locator( '.mizzey-price__fields' ).isVisible() && await p.locator( '.mizzey-price__type[data-end="min"]' ).evaluate( ( input ) => input === document.activeElement ) && await matchesServer( p ), 'typed price applies in place and keeps the price fields open' );
		await change( p, () => p.locator( '[name="filter_stock_status"]' ).tap() );
		check( new URL( p.url() ).searchParams.get( 'filter_stock_status' ) === 'instock' && await matchesServer( p ), 'availability switch applies in place' );
		await p.reload( { waitUntil: 'load' } );
		await settled( p );
		check( await matchesServer( p ), 'a reload restores the same complete listing from its URL' );
		await desktop.context.close();

		// A cold module response cannot consume the gesture or the typed values that asked for it.
		for ( const gesture of [ 'type', 'drag' ] ) {
			const cold = await open( browser );
			const page = cold.page;
			let release;
			const gate = new Promise( ( resolve ) => { release = resolve; } );
			await page.route( '**/listing-price.js*', async ( route ) => { await gate; await route.continue(); } );
			check( await page.evaluate( () => ! performance.getEntriesByType( 'resource' ).some( ( entry ) => entry.name.includes( 'listing-price.js' ) ) ), gesture + ': price module stays lazy before intent' );
			const requested = page.waitForRequest( /listing-price\.js/ );
			if ( gesture === 'type' ) {
				await page.locator( '.mizzey-price__min' ).focus();
				await requested;
				check( await page.locator( '.mizzey-price__min' ).evaluate( ( input ) => input === document.activeElement ), 'cold focus reaches the native price handle and requests its module' );
				await page.locator( '.mizzey-price__range' ).tap();
				check( await page.locator( '.mizzey-price__fields' ).isVisible() && await page.locator( '.mizzey-price__type[data-end="min"]' ).evaluate( ( input ) => input === document.activeElement ), 'the first range-line tap opens and focuses the fields before the module arrives' );
				await page.locator( '.mizzey-price__type[data-end="min"]' ).fill( '150' );
				await page.locator( '.mizzey-price__type[data-end="max"]' ).fill( '250' );
				await page.locator( '.mizzey-price__type[data-end="max"]' ).press( 'Enter' );
				await change( page, async () => { release(); } );
				check( new URL( page.url() ).searchParams.get( 'min_price' ) === '150' && new URL( page.url() ).searchParams.get( 'max_price' ) === '250' && await page.locator( '.mizzey-price__fields' ).isVisible() && await matchesServer( page ), 'typing both prices and Enter during module loading applies both values in place' );
			} else {
				const track = await page.locator( '.mizzey-price__track' ).boundingBox();
				const rtl = await page.evaluate( () => document.documentElement.dir === 'rtl' );
				await page.mouse.move( rtl ? track.x + 12 : track.x + track.width - 12, track.y + track.height / 2 );
				await page.mouse.down();
				await requested;
				await page.mouse.move( track.x + track.width / 2, track.y + track.height / 2, { steps: 4 } );
				release();
				await page.waitForSelector( '.mizzey-price__count.is-waiting' );
				check( await page.locator( '.mizzey-price__bubble' ).isVisible() && await page.locator( '.mizzey-price__count .mizzey-loader' ).isVisible(), 'an ongoing first drag resumes its price bubble and i-dot count loader when the module arrives' );
				await change( page, () => page.mouse.up() );
				check( new URL( page.url() ).searchParams.has( 'max_price' ) && await matchesServer( page ), 'the first cold drag applies the selected range in place on release' );
			}
			check( cold.loads.count === 1 && cold.errors.length === 0, gesture + ': cold price interaction causes no document load or exception' );
			await cold.context.close();
		}

		// Real phone taps keep the drawn staging drawer open until its Show products button applies.
		const phone = await open( browser, true );
		const m = phone.page;
		await m.locator( '.mizzey-listing__filters-open' ).tap();
		await m.waitForSelector( '#mizzey-filters-drawer[open]' );
		await rapid( m, [ 0, 1, 2 ] );
		await m.waitForFunction( () => document.querySelector( '.mizzey-listing__show' )?.getAttribute( 'aria-busy' ) === 'false' );
		check( await m.locator( '#mizzey-filters-drawer[open]' ).count() === 1 && selection( m.url() ).length === 0, 'the phone drawer stays open with optimistic checks while its combined preview count updates' );
		const phoneCards = await m.locator( '.mizzey-listing__results .mizzey-products__item' ).count();
		await m.evaluate( () => { window.__holdNext = true; } );
		await change( m, async () => {
			await m.locator( '.mizzey-listing__show' ).tap();
			await m.waitForSelector( '.mizzey-listing__results .mizzey-card--skeleton' );
			check( await m.locator( '.mizzey-listing__results[aria-busy="true"] .mizzey-card--skeleton .mizzey-skeleton' ).count() > 0 && await m.locator( '.mizzey-listing__results .mizzey-card--skeleton .mizzey-zz' ).count() === phoneCards, 'a slow phone apply shows the drawn skeleton component and ZZ for every card' );
			await m.waitForFunction( () => !! window.__release );
			await m.evaluate( () => window.__release() );
		} );
		check( selection( m.url() ).length === 3 && phone.loads.count === 1 && await matchesServer( m ), 'Show products applies all phone choices in place and closes the drawer' );
		await change( m, () => m.goBack() );
		check( selection( m.url() ).length === 0 && await matchesServer( m ) && await m.locator( 'dialog[open]' ).count() === 0, 'Back skips the removed overlay entry and restores the previous listing, drawer closed' );
		check( phone.errors.length === 0, 'phone apply and history leave no console exception: ' + phone.errors.join( '; ' ) );
		await phone.context.close();

		// A failed fetch, a non-HTML response and the real 15-second timeout must all navigate the newest URL.
		for ( const failure of [ 'network', 'non-html', 'timeout' ] ) {
			const run = await open( browser );
			const page = run.page;
			await page.route( '**/*', async ( route ) => {
				const request = route.request();
				if ( request.resourceType() !== 'fetch' || ! new URL( request.url() ).searchParams.has( plan.param ) ) { return route.fallback(); }
				if ( failure === 'network' ) { return route.abort(); }
				if ( failure === 'non-html' ) { return route.fulfill( { status: 200, contentType: 'application/json', body: '{}' } ); }
				await sleep( 17000 );
				return route.abort().catch( () => {} );
			} );
			await rapid( page, [ 0, 1, 2 ] );
			await page.waitForFunction( () => document.querySelector( '.mizzey-listing.is-enhanced' ) && document.documentElement.dataset.navigationState === 'ready' && location.search.includes( 'filter_' ), null, { timeout: 30000 } );
			// URL alone can change through pushState; wait for the actual second document too.
			await page.waitForLoadState( 'load' );
			check( run.loads.count === 2 && selection( page.url() ).length === 3 && await matchesServer( page ), failure + ': newest batched URL falls back to exactly one full document load' );
			await run.context.close();
		}
		check( initialState.products.length > 0, 'fixtures rendered real product cards' );
	} catch ( error ) {
		check( false, 'browser scenario completed: ' + String( error.stack || error ).slice( 0, 1800 ) );
	} finally {
		await browser.close();
	}
	answer( { checks } );
} )().catch( ( error ) => answer( { error: String( error.stack || error ) }, 1 ) );
