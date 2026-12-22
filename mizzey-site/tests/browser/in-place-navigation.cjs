#!/usr/bin/env node
/**
 * Links between store pages change the page in place (spec 071 slice 1). Driven by t147, which makes a category with
 * one product and passes a JSON plan as the only argument (plan.engine is "chromium" or "webkit"); prints one JSON
 * object: { checks: [{ ok, what }] }, or { skipped } when the engine is not installed.
 *
 * A full load is counted as a new document (its DOMContentLoaded): an in-place change fetches the page and makes none.
 * A main-frame navigation request is not counted, since Playwright reports none for a page loaded while a route is
 * set. The phone is 390 by 844 with touch, and every link is tapped.
 *
 * It also proves the module's contract (FR-013): the README's example runs as written, a registered script is mounted
 * and unmounted once per page, a link under data-navigation="off" loads in full; and the speed practices (FR-014):
 * a hover prefetch serves the change with no request, the page from memory is refreshed, Save-Data turns prefetch
 * off, the memory cache follows the cart and the sign-in. Timings (tap to new content, cold and prefetched) are
 * printed as passing rows.
 *
 * Playwright is test tooling on the developer's machine, not a dependency of the site (see _theme-preview.cjs).
 */

const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const { answer } = require( './_answer.cjs' );

process.on( 'unhandledRejection', () => {} );

const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const engine = plan.engine || 'chromium';
const checks = [];
const check = ( ok, what ) => checks.push( { ok: !! ok, what } );
const sleep = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );
const pathOf = ( url ) => new URL( url ).pathname;

/** A Playwright whose browser for this engine is installed. */
function playwright() {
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

/**
 * Count the page changes drawn: each animation of the new page in a view transition, or on the main region itself
 * (WebKit), seen once. Read every frame, so nothing of the page's own is wrapped.
 */
function instrument() {
	window.__transitions = 0;
	const seen = new WeakSet();
	const look = () => {
		( document.getAnimations ? document.getAnimations() : [] ).forEach( ( animation ) => {
			const effect = animation.effect || {};
			const pseudo = String( effect.pseudoElement || '' );
			const drawn = pseudo.startsWith( '::view-transition-new(root' ) || ( ! pseudo && effect.target && effect.target.tagName === 'MAIN' );
			if ( drawn && ! seen.has( animation ) ) {
				seen.add( animation );
				window.__transitions++;
			}
		} );
		requestAnimationFrame( look );
	};
	requestAnimationFrame( look );
}

/** The README's worked example, as written between its example marks. */
function readmeExample() {
	const file = plan.readme && fs.existsSync( plan.readme ) ? plan.readme : path.join( __dirname, '..', '..', '..', 'mizzey-theme', 'assets', 'js', 'navigation', 'README.md' );
	const text = fs.readFileSync( file, 'utf8' );
	const block = text.split( '<!-- example -->' )[ 1 ].split( '<!-- /example -->' )[ 0 ];
	return block.replace( /^\s*```js\s*\n/, '' ).replace( /```\s*$/, '' );
}

/**
 * Watch the loading look every frame (run in the page): when the line first shows (the html class), when the skeleton
 * first shows and its type, when the region is first busy, all in ms after the tap (pointerdown). Run again to reset.
 */
function watchLook() {
	window.__look = { line: 0, skeleton: 0, type: '', busy: 0 };
	window.__lookAt = 0;
	if ( window.__lookLoop ) {
		return;
	}
	window.__lookLoop = 1;
	document.addEventListener( 'pointerdown', () => ( window.__lookAt ||= performance.now() ), { capture: true } );
	const look = () => {
		const l = window.__look;
		const after = Math.max( 1, Math.round( performance.now() - window.__lookAt ) );
		const skeleton = document.querySelector( 'main .mizzey-nav-skeleton' );
		if ( window.__lookAt ) {
			l.line ||= document.documentElement.classList.contains( 'mizzey-nav' ) && after;
			l.busy ||= 'true' === document.querySelector( 'main' )?.getAttribute( 'aria-busy' ) && after;
			if ( skeleton && ! l.skeleton ) {
				l.skeleton = after;
				l.type = skeleton.dataset.type;
			}
		}
		requestAnimationFrame( look );
	};
	requestAnimationFrame( look );
}

/** Every fetch the page makes, with whether a change was loading, and the time of each page shown (in place). */
function logFetches() {
	window.__fetches = [];
	window.__ready = [];
	const original = window.fetch;
	window.fetch = ( ...args ) => {
		window.__fetches.push( { url: String( args[ 0 ] && args[ 0 ].url ? args[ 0 ].url : args[ 0 ] ), at: performance.now() } );
		return original( ...args );
	};
	window.__asked = [];
	window.__swapped = [];
	document.addEventListener( 'navigation:swapped', () => window.__swapped.push( performance.now() ) );
	document.addEventListener( 'navigation:ready', () => {
		window.__ready.push( performance.now() );
		window.__asked.push( window.__fetches.length );
	} );
	document.addEventListener( 'pointerdown', () => ( window.__down = performance.now() ), { capture: true } );
}

/** axe-core from the copy `npx` has cached, or AXE_PATH (test tooling, as category-listing.cjs finds it). */
const AXE = ( () => {
	const root = path.join( os.homedir(), 'AppData', 'Local', 'npm-cache', '_npx' );
	for ( const dir of fs.existsSync( root ) ? fs.readdirSync( root ) : [] ) {
		const file = path.join( root, dir, 'node_modules', 'axe-core', 'axe.min.js' );
		if ( fs.existsSync( file ) ) {
			return file;
		}
	}
	return process.env.AXE_PATH || null;
} )();

/** K-5: no serious or critical axe-core finding in a part of the page. */
async function axe( page, selector, what ) {
	if ( ! AXE ) {
		check( false, what + ': axe-core was not found (set AXE_PATH)' );
		return;
	}
	await page.addScriptTag( { path: AXE } );
	const found = await page.evaluate( async ( s ) => ( await window.axe.run( s, { resultTypes: [ 'violations' ] } ) ).violations
		.filter( ( v ) => 'serious' === v.impact || 'critical' === v.impact ).map( ( v ) => v.id + ': ' + v.nodes.length + ' ' + v.nodes.slice( 0, 2 ).map( ( n ) => n.target.join( ' ' ) ).join( ', ' ) ), selector );
	check( 0 === found.length, what + ' K-5: no serious or critical axe-core finding (' + JSON.stringify( found ) + ')' );
}

/** Wait until the router and the prefetch module (loaded on idle) are both in. */
async function settled( page ) {
	for ( let i = 0; i < 80; i++ ) {
		if ( await page.evaluate( () => import( 'in-place-navigation' ).then( ( m ) => !! ( m.router.go && m.router.take ) ) ).catch( () => false ) ) {
			return;
		}
		await sleep( 250 );
	}
}

/** Open a page in a fresh phone context; returns the page and a counter of full loads. */
async function open( browser, options = {}, init = null ) {
	const phone = { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: engine === 'chromium' };
	const { desktop, ...rest } = options;
	const context = await browser.newContext( { ...( desktop ? { viewport: { width: 1280, height: 900 } } : phone ), ...rest } );
	await context.addInitScript( instrument );
	await context.addInitScript( logFetches );
	init && ( await context.addInitScript( init ) );
	const page = await context.newPage();
	const failedScripts = [];
	page.on( 'requestfailed', ( request ) => {
		if ( request.resourceType() === 'script' ) { failedScripts.push( request.url() + ': ' + request.failure()?.errorText ); }
	} );
	const loads = { count: 0 };
	page.on( 'domcontentloaded', () => {
		loads.count++;
	} );
	// WebKit reports a ResizeObserver whose answer changed a size again as an error; the browser only carries that change
	// to the next frame, and no script stops. Every other error fails.
	page.on( 'pageerror', ( error ) => /^ResizeObserver loop/.test( String( error.message ) ) || check( false, 'no script error at ' + page.url() + ': ' + String( error.stack || error.message ).slice( 0, 1500 ) + ' scripts: ' + failedScripts.slice( -4 ).join( '; ' ) ) );
	await page.goto( plan.home, { waitUntil: 'load', timeout: 60000 } );
	await page.waitForFunction( () => document.documentElement.dataset.navigationState === 'ready', null, { timeout: 15000 } ).catch( () => {} );
	await page.evaluate( () => {
		window.__stay = 1;
		document.querySelector( '.mizzey-header' ).__stay = 1;
	} );
	return { context, page, loads };
}

/** Tap a link to the address, putting one at the end of the main region when the page has none. */
async function tapTo( page, url ) {
	const selector = await page.evaluate( ( href ) => {
		const main = document.querySelector( 'main' );
		const pending = document.documentElement.dataset.navigationState === 'loading';
		let link = ! pending && main && [ ...main.querySelectorAll( 'a[href]' ) ].find( ( a ) => a.href === href && a.getBoundingClientRect().width > 0 );
		if ( ! link ) {
			link = document.createElement( 'a' );
			link.href = href;
			link.textContent = 'Go';
			link.style.cssText = 'display:block;padding:12px';
			// While a change is loading the region's own content is hidden under the skeleton, as a shopper sees it;
			// a second tap then comes from outside the region (the header, the tab bar), so the link goes after it.
			if ( pending ) {
				link.style.cssText += ';position:fixed;inset-block-start:40%;inset-inline-start:0;z-index:2147483647';
				document.body.append( link );
			} else {
				main.append( link );
			}
		}
		link.setAttribute( 'data-t147', String( Date.now() ) );
		return 'a[data-t147="' + link.getAttribute( 'data-t147' ) + '"]';
	}, url );
	await page.locator( selector ).scrollIntoViewIfNeeded();
	await page.tap( selector );
}

/** Wait until the address is the one asked for and the main region has settled. */
async function arrive( page, url ) {
	await page.waitForFunction( ( p ) => location.pathname === p && document.documentElement.dataset.navigationState !== 'loading', pathOf( url ), { timeout: 20000 } ).catch( () => {} );
	await sleep( 900 );
}

/**
 * The marks of the persistent parts: every item of the header and the tab bar that carries aria-current, with the tab
 * icons and the account, as this page shows them (live) or as the server draws this address (drawn).
 */
const marks = ( page, drawn ) =>
	page.evaluate( async ( fetchIt ) => {
		const doc = fetchIt ? new DOMParser().parseFromString( await ( await fetch( location.href, { cache: 'no-cache' } ) ).text(), 'text/html' ) : document;
		const parts = [ ...doc.querySelectorAll( '.mizzey-header, .mizzey-tabbar' ) ];
		const key = ( el ) => [ ...el.classList ].filter( ( c ) => c.startsWith( 'mizzey-' ) ).sort().join( ' ' ) + ' ' + ( el.getAttribute( 'href' ) || '' );
		return {
			current: parts.flatMap( ( part ) => [ ...part.querySelectorAll( '[aria-current]' ) ].map( ( el ) => key( el ) + '=' + el.getAttribute( 'aria-current' ) ) ).sort().join( '\n' ),
			icons: [ ...doc.querySelectorAll( '.mizzey-tabbar__icon' ) ].map( ( el ) => el.innerHTML.replace( /\s+/g, ' ' ) ).join( '\n' ),
			account: [ ...doc.querySelectorAll( '.mizzey-header__account, .mizzey-tabbar__account' ) ].map( ( el ) => el.className.replace( /\s*is-pressed/, '' ) + el.textContent.trim() ).join( '\n' ),
			cart: [ ...doc.querySelectorAll( '.mizzey-header__cart .mizzey-count' ) ].map( ( el ) => el.hidden + el.textContent ).join( ',' ),
			tabs: doc.querySelectorAll( '.mizzey-tabbar [aria-current]' ).length,
			row: doc.querySelectorAll( '.mizzey-header__row [aria-current]' ).length,
			home: doc.querySelector( '.mizzey-tabbar__home' )?.getAttribute( 'aria-current' ) || '',
		};
	}, !! drawn );

/**
 * The language links (header, phone menu, footer) and the head's hreflang alternates, as this page shows them (live)
 * or as the server draws this address (drawn): after an in-place change they must point at the page shown.
 */
const languages = ( page, drawn ) =>
	page.evaluate( async ( fetchIt ) => {
		const doc = fetchIt ? new DOMParser().parseFromString( await ( await fetch( location.href, { cache: 'no-cache' } ) ).text(), 'text/html' ) : document;
		return [ ...doc.querySelectorAll( 'a[href*="mizzey_language="], link[rel="alternate"][hreflang]' ) ].map( ( el ) => el.className + ' ' + el.getAttribute( 'hreflang' ) + ' ' + el.getAttribute( 'href' ) ).sort().join( '\n' );
	}, !! drawn );

/** Whether the language links point at this page, as the server draws it. */
async function languagesMatch( page ) {
	// What the server draws for this address (the fixtures have no Arabic translation, so the server's own link is the
	// truth to match, not an /ar/ address).
	const live = await languages( page );
	const drawn = await languages( page, true );
	const arabic = live.split( '\n' ).filter( ( line ) => line.includes( 'mizzey_language=ar' ) );
	return { ok: live === drawn && arabic.length >= 3, live, why: live === drawn ? arabic.join( ' | ' ).slice( 0, 300 ) : JSON.stringify( { live, drawn } ).slice( 0, 400 ) };
}

/** Whether the persistent parts are marked as the server draws this address. */
async function marked( page ) {
	const live = await marks( page );
	const drawn = await marks( page, true );
	const same = live.current === drawn.current && live.icons === drawn.icons && live.account === drawn.account && live.cart === drawn.cart;
	return { same, live, drawn, why: same ? '' : JSON.stringify( { live: live.current, drawn: drawn.current } ).slice( 0, 400 ) };
}

/** What the page is now. */
const now = ( page ) =>
	page.evaluate( () => {
		const active = document.activeElement;
		const main = document.querySelector( 'main' );
		return {
			path: location.pathname,
			title: document.title,
			stay: window.__stay === 1,
			header: document.querySelector( '.mizzey-header' )?.__stay === 1,
			focus: active === main ? 'main' : active && main && main.contains( active ) && /^H1$/.test( active.tagName ) ? 'h1' : ( active?.tagName || 'none' ) + '.' + String( active?.className || '' ).slice( 0, 40 ),
			said: document.getElementById( 'navigation-status' )?.textContent || '',
			scroll: Math.round( window.scrollY ),
			skip: !! document.querySelector( 'a.skip-link[href="#wp--skip-link--target"]' ) && !! document.querySelector( 'main#wp--skip-link--target' ),
			transitions: window.__transitions,
			jquery: typeof window.jQuery,
			listing: !! document.querySelector( 'main .mizzey-listing-page, main.mizzey-listing-page' ),
			productPage: !! document.querySelector( 'main.mizzey-product-page, main .mizzey-product-page' ),
			bodyClass: document.body.className,
		};
	} );

( async () => {
	const found = playwright();
	if ( ! found ) {
		answer( { skipped: engine + ' is not installed' } );
		return;
	}
	const { pw, launch } = found;
	const browser = await pw[ engine ].launch( launch );
	try {
		// ---- Home, category, product, Back, Forward ----------------------------------------------------------------
		const { context, page, loads } = await open( browser, {}, () => { document.cookie = 'mizzey_consent=granted; path=/'; } );
		const home = await now( page );
		const homeLanguages = await languages( page );
		const views = () => page.evaluate( () => ( window.dataLayer || [] ).filter( ( entry ) => entry.event === 'mizzey_page_view' ).map( ( entry ) => entry.page_location ) );
		check( ( await views() ).length === 0, 'FR-009 the full home load adds no in-place page view' );
		check( await page.evaluate( () => document.documentElement.dataset.navigationState === 'ready' ), 'FR-001 the in-place navigation is ready on the home page' );
		check( home.skip, 'FR-004 the home page has a main region and a skip link to it' );

		// FR-013: the README's example, run as written, on a page that has a clock; gone with the page.
		await page.evaluate( () => {
			window.__intervals = new Set();
			const set = window.setInterval;
			const clear = window.clearInterval;
			window.setInterval = ( ...args ) => {
				const id = set( ...args );
				window.__intervals.add( id );
				return id;
			};
			window.clearInterval = ( id ) => {
				window.__intervals.delete( id );
				clear( id );
			};
			const clock = document.createElement( 'p' );
			clock.setAttribute( 'data-clock', '' );
			document.querySelector( 'main' ).append( clock );
		} );
		await page.addScriptTag( { content: readmeExample() } );
		await sleep( 300 );
		const clock = await page.evaluate( () => ( { text: document.querySelector( '[data-clock]' ).textContent, live: window.__intervals.size } ) );
		check( clock.text.length > 0 && clock.live === 1, 'FR-013 the README example mounts on a page that has a clock (' + JSON.stringify( clock ) + ')' );

		await page.evaluate( () => ( window.__down = 0 ) );
		await tapTo( page, plan.category );
		await arrive( page, plan.category );
		const category = await now( page );
		check( JSON.stringify( await views() ) === JSON.stringify( [ plan.category ] ), 'FR-009 category commits exactly one consented page view' );
		check( ( await page.evaluate( () => window.__intervals.size ) ) === 0, 'FR-013 the README example unmounts as its page leaves (its timer cleared)' );
		const cold = await page.evaluate( () => [ window.__swapped, window.__ready ].map( ( list ) => Math.round( list[ list.length - 1 ] - window.__down ) ) );
		check( cold[ 0 ] > 0, 'timing, ' + engine + ' phone: tap to new content, cold (no prefetch before the tap): ' + cold[ 0 ] + ' ms on screen, ' + cold[ 1 ] + ' ms with its scripts running' );
		check( loads.count === 1 && category.stay, 'FR-001 home to category: no full page load (' + loads.count + ' loads)' );
		check( category.header, 'FR-002 home to category: the header is the same element' );
		check( category.path === pathOf( plan.category ) && category.title !== home.title && category.title.includes( plan.tag ), 'FR-001 the address and the title change to the category (' + category.title + ')' );
		check( category.listing && category.bodyClass.includes( 'tax-product_cat' ), 'FR-001 the main region is the category listing and the body is marked as one' );
		check( category.jquery === 'function', 'FR-005 the scripts the category needs are running (jQuery ' + category.jquery + ')' );
		check( category.focus === 'h1' || category.focus === 'main', 'FR-004 the focus lands on the main heading or the main region (' + category.focus + ')' );
		check( category.said.includes( category.title.split( ' ' )[ 0 ] ), 'FR-004 the new title is announced (' + category.said + ')' );
		check( category.skip, 'FR-004 the skip link still leads to the main region' );
		check( category.transitions >= 1, 'FR-002 the drawn page change plays (' + category.transitions + ' animations of the new page)' );

		await page.evaluate( () => window.scrollTo( 0, 400 ) );
		await sleep( 300 );
		const before = Math.round( await page.evaluate( () => window.scrollY ) );
		await tapTo( page, plan.product );
		await arrive( page, plan.product );
		const product = await now( page );
		check( JSON.stringify( await views() ) === JSON.stringify( [ plan.category, plan.product ] ), 'FR-009 product adds one page view through the existing data layer' );
		check( loads.count === 1 && product.stay && product.header, 'FR-001 category to product: no full load and the header stays (' + loads.count + ' loads)' );
		check( product.path === pathOf( plan.product ) && product.title.includes( plan.tag + ' Kettle' ) && product.productPage, 'FR-001 the address, the title and the main region are the product\'s (' + product.title + ')' );
		check( product.scroll < 40, 'FR-003 a new page opens at the top (' + product.scroll + ')' );
		check( product.focus === 'h1' || product.focus === 'main', 'FR-004 on the product the focus lands on the main heading or the main region (' + product.focus + ')' );
		check( await page.evaluate( () => !! document.querySelector( 'main .mizzey-buy, main [data-wp-interactive="mizzey/buy"]' ) ), 'FR-005 the product\'s buy box is on the page' );
		const productLanguages = await languagesMatch( page );
		check( productLanguages.ok && productLanguages.live !== homeLanguages, 'fix 1: after home, category, product in place, every language link and hreflang alternate is the product\'s (' + productLanguages.why + ')' );

		await page.goBack();
		await arrive( page, plan.category );
		const back = await now( page );
		check( JSON.stringify( await views() ) === JSON.stringify( [ plan.category, plan.product, plan.category ] ), 'FR-009 Back adds one view, with no duplicate for the entry or its quiet refresh' );
		check( loads.count === 1 && back.stay && back.header, 'FR-003 Back changes in place (' + loads.count + ' loads)' );
		check( back.path === pathOf( plan.category ) && back.listing && back.title === category.title, 'FR-003 Back shows the category again' );
		check( Math.abs( back.scroll - before ) < 60, 'FR-003 Back restores the scroll (' + before + ' then ' + back.scroll + ')' );
		const backLanguages = await languagesMatch( page );
		check( backLanguages.ok, 'fix 1: after Back the language links are the category\'s (' + backLanguages.why + ')' );

		await page.goForward();
		await arrive( page, plan.product );
		const forward = await now( page );
		check( loads.count === 1 && forward.stay && forward.path === pathOf( plan.product ) && forward.productPage, 'FR-003 Forward changes in place to the product (' + loads.count + ' loads)' );
		check( forward.scroll < 40, 'FR-003 Forward restores the product\'s scroll (' + forward.scroll + ')' );
		const forwardLanguages = await languagesMatch( page );
		check( forwardLanguages.ok, 'fix 1: after Forward the language links are the product\'s (' + forwardLanguages.why + ')' );

		// ---- Two quick taps: the last one wins ---------------------------------------------------------------------
		await page.evaluate( ( urls ) => {
			const main = document.querySelector( 'main' );
			urls.forEach( ( href, i ) => {
				const link = document.createElement( 'a' );
				link.href = href;
				link.textContent = 'Go ' + i;
				link.className = 't147-quick-' + i;
				link.style.cssText = 'display:block;padding:12px';
				main.prepend( link );
			} );
		}, [ plan.category, plan.home ].map( ( url, i ) => url + ( url.includes( '?' ) ? '&' : '?' ) + 't147=quick' + i ) );
		// Addresses not in memory yet, so the first change is still loading when the second tap comes.
		await page.tap( '.t147-quick-0' );
		await page.tap( '.t147-quick-1' );
		await arrive( page, plan.home );
		await sleep( 1500 );
		const quick = await now( page );
		check( quick.path === pathOf( plan.home ) && quick.title === home.title && loads.count === 1, 'FR-010 of two quick taps the last one wins (' + quick.path + ', ' + loads.count + ' loads)' );

		// ---- The full-load list and the fallback -------------------------------------------------------------------
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'load', timeout: 20000 } ).catch( () => null ),
			page.tap( '.mizzey-header__language' ).catch( () => page.evaluate( () => document.querySelector( '.mizzey-header__language' ).click() ) ),
		] );
		await sleep( 1500 );
		check( loads.count >= 2 && ! ( await page.evaluate( () => window.__stay === 1 ).catch( () => true ) ), 'FR-006 the language switch loads the page in full (' + loads.count + ' loads)' );
		await context.close();

		// ---- The current page in the menus (the owner's report: Home on screen, Wishlist marked) -------------------
		const menus = await open( browser );
		const mp = menus.page;
		const homeMarks = await marks( mp );
		const wishlist = await mp.evaluate( () => document.querySelector( '.mizzey-tabbar__wishlist' )?.href || '' );
		check( wishlist && homeMarks.home === 'page', 'the tab bar has a Wishlist link and marks Home on the home page' );
		await tapTo( mp, wishlist );
		await arrive( mp, wishlist );
		const onWishlist = await marked( mp );
		check( menus.loads.count === 1 && onWishlist.same && onWishlist.live.home === '' && onWishlist.live.tabs === 1, 'FR-015 home to Wishlist: the tab bar marks Wishlist only, as the server draws it ' + onWishlist.why );
		await mp.goBack();
		await arrive( mp, plan.home );
		const homeAgain = await marks( mp );
		check( menus.loads.count === 1 && homeAgain.home === 'page' && homeAgain.tabs === 1 && homeAgain.icons === homeMarks.icons, 'FR-015 Back to home: Home is the only tab item marked, its icon filled (' + homeAgain.tabs + ' marked)' );
		const menuLink = await mp.evaluate( () => [ ...document.querySelectorAll( '.mizzey-header__links .mizzey-header__link[href]:not(.mizzey-header__link--offer)' ) ].map( ( a ) => new URL( a.pathname + a.search, location.origin ).href )[ 0 ] || '' );
		check( menuLink, 'the header menu has a category link (' + menuLink + ')' );
		if ( menuLink ) {
			await tapTo( mp, menuLink );
			await arrive( mp, menuLink );
			const onCategory = await marked( mp );
			const linkMark = await mp.evaluate( ( href ) => [ ...document.querySelectorAll( '.mizzey-header__link' ) ].filter( ( a ) => a.pathname + a.search === new URL( href ).pathname + new URL( href ).search && a.hasAttribute( 'aria-current' ) ).length, menuLink );
			check( onCategory.same && linkMark === 1 && onCategory.live.row === 1, 'FR-015 home to a menu category: that category is the one marked in the menu, as the server draws it ' + onCategory.why );
		}
		// Ten changes, then the marks are the server's for the page shown, one or none per menu; a registered script is
		// mounted on each page and unmounted as it leaves, never twice.
		await mp.evaluate( () => {
			window.__mounts = 0;
			window.__unmounts = 0;
			window.__live = 0;
			window.__most = 0;
			( window.inPlaceNavigation = window.inPlaceNavigation || [] ).push( ( navigation ) => navigation.register( 't147-count', {
				mount() {
					window.__mounts++;
					window.__most = Math.max( window.__most, ++window.__live );
					return () => {
						window.__unmounts++;
						window.__live--;
					};
				},
			} ) );
		} );
		// It starts away from the menu's category, the page shown now.
		const round = [ wishlist, plan.home, plan.category, plan.product, menuLink || plan.category ];
		for ( let i = 0; i < 10; i++ ) {
			await tapTo( mp, round[ i % round.length ] );
			await arrive( mp, round[ i % round.length ] );
		}
		const afterTen = await marked( mp );
		const counted = await mp.evaluate( () => ( { mounts: window.__mounts, unmounts: window.__unmounts, live: window.__live, most: window.__most, ready: window.__ready.length } ) );
		check( counted.mounts >= 11 && counted.mounts === counted.unmounts + 1 && counted.live === 1 && counted.most === 1, 'FR-013 a registered script is mounted on each page and unmounted as it leaves, none twice, over ten changes (' + JSON.stringify( counted ) + ')' );
		check( menus.loads.count === 1 && afterTen.same && afterTen.live.tabs <= 1 && afterTen.live.row <= 1, 'FR-015 ten changes leave no duplicate mark (' + afterTen.live.tabs + ' in the tab bar, ' + afterTen.live.row + ' in the menu) ' + afterTen.why );
		// The heading the change lands on may match :focus-visible in WebKit; base.css draws no ring on it (tabindex -1).
		const ring = await mp.evaluate( () => {
			const el = document.querySelector( ':focus-visible' );
			return el && getComputedStyle( el ).outlineStyle !== 'none' ? el.tagName : 'none';
		} );
		check( ring === 'none', 'no focus ring after a tap (' + ring + ')' );
		await menus.context.close();

		// ---- Item 0, the owner's phone test of the tab bar (7 December 2026) --------------------------------------
		const tb = await open( browser );
		const tp = tb.page;
		const tabLook = () => tp.evaluate( () => {
			const look = ( sel ) => {
				const el = document.querySelector( sel );
				return el ? getComputedStyle( el ).color + ( el.querySelector( '.mizzey-tabbar__dot' ) ? getComputedStyle( el.querySelector( '.mizzey-tabbar__dot' ) ).visibility : '' ) : '';
			};
			return {
				path: location.pathname,
				home: look( '.mizzey-tabbar__home' ),
				cats: look( '.mizzey-tabbar__categories' ),
				wish: look( '.mizzey-tabbar__wishlist' ),
				account: look( '.mizzey-tabbar__account' ),
				open: ! document.getElementById( 'mizzey-categories' )?.hidden,
				openClass: document.documentElement.classList.contains( 'mizzey-categories-open' ),
				pressed: document.querySelectorAll( '.mizzey-tabbar .is-pressed' ).length,
			};
		} );
		const atHome = await tabLook();
		await tp.tap( '.mizzey-tabbar__categories' );
		await sleep( 500 );
		const s1 = await tabLook();
		check( s1.open && s1.cats === atHome.home && s1.home === atHome.wish && s1.pressed === 0, 'item 0 step 1: Categories opens its panel and is the one marked; Home looks as an unmarked tab; nothing left pressed (' + JSON.stringify( s1 ) + ')' );
		await tp.tap( '.mizzey-tabbar__wishlist' );
		await sleep( 250 );
		const s2a = await tabLook();
		check( ! s2a.open && ! s2a.openClass, 'item 0 step 2: a tap on Wishlist with the panel open closes the panel at once (' + JSON.stringify( s2a ) + ')' );
		await arrive( tp, wishlist );
		const s2 = await tabLook();
		const s2m = await marked( tp );
		check( tb.loads.count === 1 && s2.path === pathOf( wishlist ) && s2.wish === atHome.home && s2.cats === atHome.wish && s2.pressed === 0 && s2m.same && s2m.live.tabs === 1, 'item 0 step 2: one tap shows the wishlist, marked as the only tab, nothing pressed ' + JSON.stringify( s2 ) + s2m.why );
		await tp.tap( '.mizzey-tabbar__categories' );
		await sleep( 1500 );
		const s3 = await tabLook();
		check( s3.open && s3.path === pathOf( wishlist ) && tb.loads.count === 1, 'item 0 step 3: Categories then opens its panel over the wishlist, the page unchanged (' + JSON.stringify( s3 ) + ')' );
		await tp.tap( '.mizzey-tabbar__categories' );
		await sleep( 500 );
		const s3b = await tabLook();
		check( ! s3b.open && s3b.wish === atHome.home && s3b.pressed === 0, 'item 0: closing the panel without choosing gives the page its own mark back (' + JSON.stringify( s3b ) + ')' );
		// A cancelled tap leaves nothing pressed.
		const box = await tp.locator( '.mizzey-tabbar__home' ).boundingBox();
		await tp.evaluate( ( b ) => {
			const el = document.querySelector( '.mizzey-tabbar__home' );
			const at = { bubbles: true, pointerType: 'touch', clientX: b.x + 5, clientY: b.y + 5, isPrimary: true, pointerId: 9 };
			el.dispatchEvent( new PointerEvent( 'pointerdown', at ) );
			el.dispatchEvent( new PointerEvent( 'pointercancel', at ) );
		}, box );
		await sleep( 300 );
		check( ( await tabLook() ).pressed === 0, 'item 0: a cancelled tap leaves no tab pressed' );
		await tb.context.close();
		// Step 4: from the account page, one tap on Home goes home.
		const acc = await open( browser );
		await acc.page.goto( plan.account, { waitUntil: 'load', timeout: 60000 } );
		await sleep( 2500 );
		const accLoads = acc.loads.count;
		await acc.page.tap( '.mizzey-tabbar__home' );
		await acc.page.waitForURL( ( url ) => url.pathname === pathOf( plan.home ), { timeout: 20000 } ).catch( () => {} );
		await sleep( 1000 );
		check( pathOf( acc.page.url() ) === pathOf( plan.home ) && acc.loads.count === accLoads + 1, 'item 0 step 4: from the account page one tap on Home shows home (' + pathOf( acc.page.url() ) + ')' );
		await acc.context.close();

		// ---- Item 1, Offers and Brands marked, in place --------------------------------------------------------
		const om = await open( browser );
		const rowMarks = () => om.page.evaluate( () => [ ...document.querySelectorAll( '.mizzey-header__links .mizzey-header__link[aria-current], .mizzey-header__more-list .mizzey-header__link[aria-current]' ) ].map( ( a ) => a.textContent.trim().split( ' ' ).pop() + '=' + a.getAttribute( 'aria-current' ) ).join( ',' ) );
		await tapTo( om.page, plan.offers );
		await arrive( om.page, plan.offers );
		const onOffers = await rowMarks();
		const offersSame = await marked( om.page );
		check( om.loads.count === 1 && onOffers === 'Offers=page' && offersSame.same, 'item 1 in place: home to Offers marks Offers only, as the server draws it (' + onOffers + ') ' + offersSame.why );
		await tapTo( om.page, plan.brand );
		await arrive( om.page, plan.brand );
		const onBrand = await rowMarks();
		check( om.loads.count === 1 && onBrand === 'Brands=true', 'item 1 in place: Offers to a brand page marks Brands only (' + onBrand + ')' );
		await om.page.goBack();
		await arrive( om.page, plan.offers );
		const offersAgain = await rowMarks();
		check( om.loads.count === 1 && offersAgain === 'Offers=page', 'item 1 in place: Back marks Offers again (' + offersAgain + ')' );
		await om.context.close();

		// ---- Item 2, every overlay that holds a link closes on the page change ---------------------------------
		const state = ( page ) => page.evaluate( () => {
			const html = document.documentElement;
			return {
				path: location.pathname,
				dialogs: document.querySelectorAll( 'dialog[open]' ).length,
				popovers: document.querySelectorAll( ':popover-open' ).length,
				inert: document.querySelectorAll( '[inert]:not(.mizzey-menu__level)' ).length,
				lock: getComputedStyle( html ).overflow + '/' + getComputedStyle( document.body ).overflow,
				categories: ! document.getElementById( 'mizzey-categories' )?.hidden,
				mega: ! document.getElementById( 'mizzey-mega' )?.hidden,
				suggest: !! document.getElementById( 'mizzey-suggest' ) && ! document.getElementById( 'mizzey-suggest' ).hidden,
				classes: [ ...html.classList, ...( document.querySelector( '.mizzey-header' )?.classList || [] ) ].filter( ( c ) => /open/.test( c ) ).join( ' ' ),
			};
		} );
		const overlays = [
			{ name: 'the phone menu', desktop: false, opener: '.mizzey-header__menu', within: '#mizzey-menu .mizzey-menu__body' },
			{ name: 'the Categories panel', desktop: false, opener: '.mizzey-tabbar__categories', within: '#mizzey-categories' },
			{ name: 'the mini cart', desktop: false, opener: '.mizzey-header__cart', within: '#mizzey-mini-cart .mizzey-overlay__panel' },
			{ name: 'the search panel (phone)', desktop: false, opener: '.mizzey-header__search-input', within: '#mizzey-suggest' },
			{ name: 'the All categories panel', desktop: true, opener: '.mizzey-header__all', within: '#mizzey-mega' },
			{ name: 'the More list', desktop: true, opener: null, within: '#mizzey-header-more' },
		];
		for ( const o of overlays ) {
			const ov = await open( browser, o.desktop ? { desktop: true, hasTouch: true } : {} );
			const op = ov.page;
			const before = await state( op );
			if ( o.opener ) {
				await op.tap( o.opener ).catch( () => op.click( o.opener ) );
			} else {
				await op.evaluate( () => {
					const li = document.createElement( 'li' );
					li.className = 'mizzey-header__item';
					document.getElementById( 'mizzey-header-more' )?.append( li );
					document.getElementById( 'mizzey-header-more' )?.showPopover();
				} );
			}
			// What opens late (the suggestions load their module on the first focus) is waited for.
			await op.waitForFunction( ( sel ) => [ ...document.querySelectorAll( sel ) ].some( ( el ) => ! el.closest( '[hidden]' ) ), o.within, { timeout: 8000 } ).catch( () => {} );
			await sleep( 700 );
			const opened = await state( op );
			const placed = await op.evaluate( ( { sel, href } ) => {
				const host = document.querySelector( sel );
				if ( ! host ) {
					return false;
				}
				const a = document.createElement( 'a' );
				a.href = href;
				a.className = 't147-inside';
				a.textContent = 'Inside';
				a.style.cssText = 'display:block;padding:12px;position:relative;z-index:1';
				( host.querySelector( 'li:last-child' ) || host ).prepend( a );
				return true;
			}, { sel: o.within, href: plan.category } );
			await op.tap( '.t147-inside' ).catch( () => op.evaluate( () => document.querySelector( '.t147-inside' )?.click() ) );
			await arrive( op, plan.category );
			await sleep( 600 );
			const after = await state( op );
			const ok = placed && after.path === pathOf( plan.category ) && ov.loads.count === 1 && after.dialogs === 0 && after.popovers === 0 && after.inert === 0 && after.lock === before.lock && ! after.categories && ! after.mega && ! after.suggest && after.classes === before.classes;
			check( ok, 'item 2: ' + o.name + ' holding a link: the tap shows the new page in place and the overlay is closed, the page not locked, nothing inert (' + JSON.stringify( { placed, opened, after, before: before.lock + ' ' + before.classes, loads: ov.loads.count } ) + ')' );
			if ( ! o.desktop && 'the phone menu' === o.name ) {
				await op.goBack();
				await arrive( op, plan.home );
				check( pathOf( op.url() ) === pathOf( plan.home ) && ( await state( op ) ).dialogs === 0, 'item 2: after the phone menu\'s link, one Back is the page it was opened on, closed (' + pathOf( op.url() ) + ')' );
			}
			await ov.context.close();
		}

		// ---- Item 3, the page is never left faded ----------------------------------------------------------------
		const clean = ( page ) => page.evaluate( () => ( {
			opacity: Number( getComputedStyle( document.querySelector( 'main' ) ).opacity ),
			nav: [ ...document.documentElement.classList ].filter( ( c ) => c.startsWith( 'mizzey-nav' ) ).join( ' ' ),
			held: document.getAnimations().filter( ( a ) => a.effect?.target?.matches?.( 'main' ) && a.playState !== 'finished' || ( a.effect?.getComputedTiming?.().fill === 'forwards' && a.effect?.target?.matches?.( 'main' ) ) ).length,
			skeleton: document.querySelectorAll( '.mizzey-nav-skeleton' ).length,
			busy: document.querySelectorAll( 'main[aria-busy]' ).length,
		} ) );
		const fine = ( c ) => c.opacity === 1 && '' === c.nav && 0 === c.held && 0 === c.skeleton && 0 === c.busy;
		const fade = await open( browser );
		const fp = fade.page;
		await fp.route( '**/*', async ( route ) => {
			// The category and the offers are slow; the offers page is not asked for before Back (the memory cache would
			// hold the category from the first case, and that change would end at once).
			if ( route.request().resourceType() === 'fetch' && [ pathOf( plan.category ), pathOf( plan.offers ) ].includes( pathOf( route.request().url() ) ) ) {
				await sleep( 1500 );
			}
			return route.fallback();
		} );
		await tapTo( fp, plan.category );
		await sleep( 700 );
		await tapTo( fp, plan.product );
		await arrive( fp, plan.product );
		await sleep( 1500 );
		const superseded = await clean( fp );
		check( pathOf( fp.url() ) === pathOf( plan.product ) && fine( superseded ), 'item 3: a slow change superseded by a second tap ends at full opacity, no navigation class left (' + JSON.stringify( superseded ) + ')' );
		await tapTo( fp, plan.offers );
		await sleep( 700 );
		await fp.goBack();
		await arrive( fp, plan.home );
		await sleep( 2000 );
		const backed = await clean( fp );
		check( pathOf( fp.url() ) === pathOf( plan.home ) && fade.loads.count === 1 && fine( backed ), 'item 3: Back during a slow change shows the page before, at full opacity, nothing left (' + pathOf( fp.url() ) + ' ' + JSON.stringify( backed ) + ')' );
		await fade.context.close();
		const refusedFade = await open( browser );
		await refusedFade.page.route( '**/*', ( route ) => ( route.request().resourceType() === 'fetch' && route.request().url().startsWith( plan.category ) ? route.abort() : route.fallback() ) );
		await tapTo( refusedFade.page, plan.category );
		await refusedFade.page.waitForURL( ( url ) => url.pathname === pathOf( plan.category ), { waitUntil: 'load', timeout: 25000 } ).catch( () => {} );
		await arrive( refusedFade.page, plan.category );
		const afterRefused = await clean( refusedFade.page );
		check( fine( afterRefused ), 'item 3: after a refused request and the full load, full opacity, nothing left (' + JSON.stringify( afterRefused ) + ')' );
		await refusedFade.context.close();

		// ---- The loading look (the owner's choice, 7 December): a slow change shows the line on the header's bottom
		// edge and a skeleton together after about 300 ms, the region busy and
		// one polite "Loading"; nothing is left once it lands. The pages are asked for with ?t147=look, which nothing
		// prefetched, and held 1200 ms. -------------------------------------------------------------------------
		const lookOf = ( url ) => url + ( url.includes( '?' ) ? '&' : '?' ) + 't147=look';
		for ( const width of [ 390, 1440 ] ) {
			const slow = await open( browser, 390 === width ? {} : { viewport: { width, height: 900 }, isMobile: false } );
			const sp = slow.page;
			const asked = {};
			await sp.route( '**/*', async ( route ) => {
				const url = route.request().url();
				if ( route.request().resourceType() === 'fetch' && url.includes( 't147=look' ) ) {
					asked[ pathOf( url ) ] = ( asked[ pathOf( url ) ] || 0 ) + 1;
					await sleep( 1200 );
				}
				return route.fallback();
			} );
			await settled( sp );
			const wishlistUrl = await sp.evaluate( () => document.querySelector( '.mizzey-tabbar__wishlist' )?.href || '' );
			const cases = [ [ 'listing', plan.category ], [ 'product', plan.product ], [ 'account', wishlistUrl ] ];
			for ( const [ type, base ] of cases ) {
				const target = lookOf( base );
				await sp.evaluate( watchLook );
				await tapTo( sp, target );
				const selector = await sp.evaluate( () => 'a[data-t147="' + document.querySelector( 'a[data-t147]' ).getAttribute( 'data-t147' ) + '"]' );
				'listing' === type && ( await sp.tap( selector ).catch( () => null ) );
				await sleep( 650 );
				const during = await sp.evaluate( ( sel ) => {
					const header = document.querySelector( '.mizzey-header' );
					const tucked = header.parentElement.classList.contains( 'is-tucked' );
					const edge = tucked ? header.querySelector( '.mizzey-header__bar' ) : header;
					const line = getComputedStyle( edge, '::after' );
					const main = document.querySelector( 'main' );
					const shown = [ ...main.children ].filter( ( el ) => ! el.matches( '.mizzey-nav-skeleton' ) && el.getClientRects().length );
					const bones = [ ...main.querySelectorAll( '.mizzey-nav-skeleton *' ) ];
					return {
						look: window.__look,
						said: document.getElementById( 'navigation-status' )?.textContent || '',
						live: document.getElementById( 'navigation-status' )?.getAttribute( 'aria-live' ) || '',
						color: line.backgroundColor,
						height: line.height,
						edge: 'absolute' === line.position && '0px' === line.bottom && 'none' !== line.content ? 'bottom' : line.position + ' ' + line.bottom,
						shown: shown.length,
						bones: bones.length,
						pressed: !! document.querySelector( sel )?.classList.contains( 'is-pressed' ),
						opacity: Number( getComputedStyle( main ).opacity ),
						fit: bones.filter( ( el ) => el.matches( '.mizzey-nav-skeleton__card' ) ).length,
						// What escapes the hidden region, and the shapes as the design system's skeleton component draws them.
						who: shown.map( ( el ) => el.tagName + '.' + [ ...el.classList ].join( '.' ) + ' ' + getComputedStyle( el ).display + ( el.getAttribute( 'style' ) ? ' [' + el.getAttribute( 'style' ) + ']' : '' ) ),
						drawn: bones.filter( ( el ) => ! el.children.length && ! el.matches( '.mizzey-nav-skeleton__well' ) ).map( ( el ) => {
							const cs = getComputedStyle( el );
							return el.classList.contains( 'mizzey-skeleton' ) && 'rgb(233, 238, 249)' === cs.backgroundColor && 'mizzey-pulse' === cs.animationName && '3' === cs.animationIterationCount ? '' : el.className + ' ' + cs.backgroundColor + ' ' + cs.animationName + ' ' + cs.animationIterationCount;
						} ).filter( Boolean ),
						shimmer: [ ...main.querySelectorAll( '.mizzey-nav-skeleton, .mizzey-nav-skeleton *' ) ].filter( ( el ) => [ '::before', '::after' ].some( ( at ) => 'none' !== getComputedStyle( el, at ).animationName ) ).length,
						bars: [ 'name', 'meta', 'price', 'add' ].map( ( part ) => {
							const el = main.querySelector( '.mizzey-nav-skeleton__card .mizzey-nav-skeleton__' + part );
							return el ? Math.round( el.getBoundingClientRect().height ) : 0;
						} ).join( ',' ),
					};
				}, selector );
				const tag = engine + ' ' + width + ' ' + type;
				check( during.look.line >= 250 && during.look.line <= 500 && Math.abs( during.look.line - during.look.skeleton ) <= 100, 'FR-014 loading look, ' + tag + ': the line shows with the skeleton about 300 ms after the tap of a change that is not in memory, never at once (line ' + during.look.line + ' ms, skeleton ' + during.look.skeleton + ' ms)' );
				check( 'rgb(255, 106, 74)' === during.color && '3px' === during.height && 'bottom' === during.edge, 'FR-014 loading look, ' + tag + ': the line is 3px, Persimmon, on the header\'s bottom edge (' + during.color + ', ' + during.height + ', ' + during.edge + ')' );
				check( type === during.look.type && during.look.skeleton >= 250 && during.look.skeleton <= 500, 'FR-014 loading look, ' + tag + ': the skeleton of the page type shows after about 300 ms (' + during.look.type + ' at ' + during.look.skeleton + ' ms)' );
				check( during.look.busy > 0 && 0 === during.shown && during.bones > 0 && 1 === during.opacity, 'FR-014 loading look, ' + tag + ': the region is busy and shows only the skeleton, never a dimmed page (' + JSON.stringify( { busy: during.look.busy, shown: during.shown, who: during.who, bones: during.bones, opacity: during.opacity } ) + ')' );
				check( 0 === during.drawn.length && 0 === during.shimmer, 'FR-014 loading look, ' + tag + ': every shape is the drawn skeleton component (Glow top, the soft pulse three times, no shimmer) (' + JSON.stringify( { off: during.drawn.slice( 0, 3 ), shimmer: during.shimmer } ) + ')' );
				'listing' === type && check( '12,12,16,36' === during.bars, 'FR-014 loading look, ' + tag + ': the card shapes have the drawn bars, the names and the line 12 high, the price 16, the add 36 (' + during.bars + ')' );
				check( 'Loading' === during.said && 'polite' === during.live, 'FR-014 loading look, ' + tag + ': one polite "Loading" for assistive technology (' + during.said + ')' );
				check( during.pressed, 'FR-014 loading look, ' + tag + ': the tapped link stays pressed while its page loads' );
				'listing' === type && check( during.fit >= ( 390 === width ? 2 : 4 ), 'FR-014 loading look, ' + tag + ': the listing skeleton has a row of card shapes or more (' + during.fit + ')' );
				if ( process.env.T147_SHOTS ) {
					await sp.screenshot( { path: path.join( process.env.T147_SHOTS, 'skeleton-' + engine + '-' + width + '-' + type + '.png' ) } );
				}
				if ( 'listing' === type && 390 === width ) {
					await axe( sp, 'main', 'FR-014 loading look, ' + engine + ': the page with the skeleton showing' );
				}
				await arrive( sp, target );
				await sleep( 600 );
				const after = await clean( sp );
				const left = await sp.evaluate( () => ( { pressed: document.querySelectorAll( '.is-pressed' ).length, said: document.getElementById( 'navigation-status' )?.textContent || '' } ) );
				check( pathOf( sp.url() ) === pathOf( target ) && fine( after ) && ! left.pressed && 'Loading' !== left.said, 'FR-014 loading look, ' + tag + ': after the change, full opacity, no skeleton, no busy region, no line, no press, the title said (' + JSON.stringify( { ...after, ...left } ) + ')' );
			}
			check( 1 === asked[ pathOf( plan.category ) ] && 1 === slow.loads.count, 'FR-014 a double tap on a loading link makes one fetch, ' + width + ' (' + JSON.stringify( asked ) + ')' );
			await slow.context.close();
		}

		// Under reduced motion the skeleton is still: no shimmer, no animation on any of its shapes.
		const quietLook = await open( browser, { reducedMotion: 'reduce' } );
		await quietLook.page.route( '**/*', async ( route ) => ( route.request().resourceType() === 'fetch' && route.request().url().includes( 't147=look' ) && ( await sleep( 3000 ) ), route.fallback() ) );
		await settled( quietLook.page );
		await tapTo( quietLook.page, lookOf( plan.category ) );
		await sleep( 900 );
		const moving = await quietLook.page.evaluate( () => {
			const shapes = [ ...document.querySelectorAll( '.mizzey-nav-skeleton, .mizzey-nav-skeleton *' ) ];
			return { shapes: shapes.length, moving: shapes.filter( ( el ) => [ '', '::before', '::after' ].some( ( at ) => 'none' !== getComputedStyle( el, at || null ).animationName ) ).length };
		} );
		check( moving.shapes > 0 && 0 === moving.moving, 'FR-014 loading look, reduced motion: the skeleton shows and nothing in it moves (' + JSON.stringify( moving ) + ')' );
		await arrive( quietLook.page, lookOf( plan.category ) );
		await quietLook.context.close();

		// ---- A drawn status page shows in place ----------------------------------------------------------------
		const missing = await open( browser );
		await tapTo( missing.page, plan.missing );
		// The server's answer to a missing page is slow (seconds): wait for the address, not a time.
		await arrive( missing.page, plan.missing );
		const gone = await now( missing.page );
		const drawn404 = await missing.page.evaluate( () => !! document.querySelector( 'main.mizzey-not-found-page' ) );
		check( missing.loads.count === 1 && gone.stay && gone.path === pathOf( plan.missing ) && drawn404, 'FR-016 a missing product address shows the drawn 404 in place, the address kept (' + missing.loads.count + ' loads, ' + gone.path + ')' );
		check( gone.focus === 'h1', 'FR-016 the status page\'s heading has the focus (' + gone.focus + ')' );
		await missing.context.close();

		const refused = await open( browser );
		await refused.page.route( '**/*', ( route ) => ( route.request().resourceType() === 'fetch' && route.request().url().startsWith( plan.category ) ? route.abort() : route.fallback() ) );
		await tapTo( refused.page, plan.category );
		await refused.page.waitForURL( ( url ) => url.pathname === pathOf( plan.category ), { waitUntil: 'load', timeout: 25000 } ).catch( () => {} );
		await arrive( refused.page, plan.category );
		check( refused.loads.count === 2 && pathOf( refused.page.url() ) === pathOf( plan.category ), 'FR-010 a refused request loads the same address in full (' + refused.loads.count + ' loads)' );
		await refused.context.close();

		const modifier = await open( browser );
		check( await modifier.page.evaluate( () => {
			const link = document.querySelector( 'a.mizzey-header__language' );
			return import( 'in-place-navigation' ).then( ( m ) => !! link && !! m.router.inPlace && ! m.router.inPlace( link ) );
		} ), 'FR-006 the full-load list holds the language switch' );
		check( await modifier.page.evaluate( async ( p ) => {
			const n = ( await import( 'in-place-navigation' ) ).router;
			const make = ( href, set ) => {
				const a = document.createElement( 'a' );
				a.href = href;
				set( a );
				return n.inPlace( a );
			};
			return n.inPlace( Object.assign( document.createElement( 'a' ), { href: p } ) ) &&
				! make( '/wp-admin/', () => {} ) && ! make( '/wp-login.php', () => {} ) && ! make( '/checkout/', () => {} ) &&
				! make( '/my-account/customer-logout/?_wpnonce=1', () => {} ) && ! make( 'https://example.com/', () => {} ) &&
				! make( '/file.pdf', () => {} ) && ! make( p, ( a ) => a.setAttribute( 'download', '' ) ) &&
				! make( p, ( a ) => a.setAttribute( 'target', '_blank' ) ) && ! make( p, ( a ) => a.setAttribute( 'data-navigation', 'off' ) );
		}, plan.product ), 'FR-006 the full-load list holds wp-admin, sign-in and sign-out, checkout, other origins, files, download, new-tab links and the opt-out' );
		await modifier.context.close();

		// ---- Prefetch on hover and the memory cache (FR-014), with a mouse ---------------------------------------
		const desk = await open( browser, { desktop: true } );
		const dp = desk.page;
		await settled( dp );
		const hoverUrl = plan.product + ( plan.product.includes( '?' ) ? '&' : '?' ) + 't147=hover';
		const fetchesOf = ( page, url ) => page.evaluate( ( u ) => window.__fetches.filter( ( f ) => f.url === u ), url );
		const hoverLink = 'a.t147-hover';
		await dp.evaluate( ( href ) => {
			const link = Object.assign( document.createElement( 'a' ), { href, textContent: 'Hover me', className: 't147-hover' } );
			link.style.cssText = 'display:block;padding:12px';
			document.querySelector( 'main' ).prepend( link );
		}, hoverUrl );
		await dp.hover( hoverLink );
		// The click waits for the prefetch's answer: the test server answers a page in about 1.5 s, one request at a
		// time, and a prefetch still on its way when the link is clicked is not a page from memory (it is not asked for
		// again, being as new as the click).
		await dp.waitForFunction( ( u ) => performance.getEntriesByType( 'resource' ).some( ( e ) => e.name === u && e.responseEnd > 0 ), hoverUrl, { timeout: 20000 } ).catch( () => {} );
		await sleep( 300 );
		const ahead = ( await fetchesOf( dp, hoverUrl ) ).length;
		check( ahead === 1, 'FR-014 resting the mouse on a link prefetches its page once (' + ahead + ' requests)' );
		await dp.evaluate( () => ( window.__down = 0 ) );
		await dp.evaluate( watchLook );
		await dp.click( hoverLink );
		await arrive( dp, hoverUrl );
		const fastLook = await dp.evaluate( () => window.__look );
		check( ! fastLook.line && ! fastLook.skeleton && ! fastLook.busy, 'loading look: a change from memory shows no line and no skeleton, only the press (' + JSON.stringify( fastLook ) + ')' );
		const shown = await dp.evaluate( ( u ) => {
			// The first page shown after the press, and the requests made before it (not the refresh it starts).
			const at = window.__ready.findIndex( ( time ) => time >= window.__down );
			const ready = window.__ready[ at ];
			const during = window.__fetches.slice( 0, window.__asked[ at ] ).filter( ( f ) => f.url === u && f.at >= window.__down ).length;
			const swapped = window.__swapped.find( ( time ) => time >= window.__down );
			return { during, took: Math.round( ready - window.__down ), onScreen: Math.round( swapped - window.__down ), product: !! document.querySelector( 'main.mizzey-product-page, main .mizzey-product-page' ) };
		}, hoverUrl );
		check( desk.loads.count === 1 && shown.product && shown.during === 0, 'FR-014 the change after a hover prefetch makes no new request (' + shown.during + ' during the change)' );
		// Timings are reported, not held to a figure: the test server answers one request at a time (php -S).
		check( shown.onScreen > 0, 'timing, ' + engine + ' desktop: tap to new content, prefetched: ' + shown.onScreen + ' ms on screen, ' + shown.took + ' ms with its scripts running' );
		await sleep( 1500 );
		const refreshed = ( await fetchesOf( dp, hoverUrl ) ).length;
		check( refreshed === 2, 'FR-014 the page shown from memory is asked for again once it is on screen (stale while revalidate, ' + refreshed + ' requests in all)' );
		await desk.context.close();

		// ---- Save-Data turns prefetch off; a link under data-navigation="off" loads in full -------------------------
		const saver = await open( browser, { desktop: true }, () => Object.defineProperty( Navigator.prototype, 'connection', { configurable: true, get: () => ( { saveData: true, effectiveType: '4g' } ) } ) );
		const svp = saver.page;
		await settled( svp );
		await svp.evaluate( ( href ) => {
			const main = document.querySelector( 'main' );
			const link = Object.assign( document.createElement( 'a' ), { href, textContent: 'Hover me', className: 't147-save' } );
			link.style.cssText = 'display:block;padding:12px';
			const off = document.createElement( 'div' );
			off.setAttribute( 'data-navigation', 'off' );
			off.append( Object.assign( document.createElement( 'a' ), { href: location.origin + new URL( href ).pathname, textContent: 'Full', className: 't147-off' } ) );
			off.firstChild.style.cssText = 'display:block;padding:12px';
			main.prepend( link, off );
		}, hoverUrl );
		await svp.hover( '.t147-save' );
		await sleep( 1500 );
		const saved = ( await fetchesOf( svp, hoverUrl ) ).length;
		check( saved === 0, 'FR-014 with Save-Data nothing is prefetched (' + saved + ' requests)' );
		await Promise.all( [ svp.waitForNavigation( { waitUntil: 'load', timeout: 20000 } ).catch( () => null ), svp.click( '.t147-off' ) ] );
		await sleep( 800 );
		check( saver.loads.count === 2 && pathOf( svp.url() ) === pathOf( plan.product ), 'FR-013 a link under data-navigation="off" loads in full (' + saver.loads.count + ' loads)' );
		await saver.context.close();

		// ---- Drawn 410 and 500 pages show in place ------------------------------------------------------------------
		const status = await open( browser );
		const stp = status.page;
		await stp.route( '**/*', async ( route ) => {
			const asked = route.request().url();
			const code = /[?&]t147=(410|500)/.exec( asked );
			if ( ! code || route.request().resourceType() !== 'fetch' ) {
				return route.fallback();
			}
			// The 410 is the category drawn with that status; the 500 the product page drawn with it.
			const response = await route.fetch( { url: '410' === code[ 1 ] ? plan.category : plan.product } );
			return route.fulfill( { response, status: Number( code[ 1 ] ) } );
		} );
		const gone410 = plan.category + ( plan.category.includes( '?' ) ? '&' : '?' ) + 't147=410';
		await tapTo( stp, gone410 );
		await arrive( stp, gone410 );
		const at410 = await now( stp );
		check( status.loads.count === 1 && at410.stay && at410.path === pathOf( plan.category ) && at410.listing && ( await stp.evaluate( () => location.search ) ).includes( 't147=410' ), 'FR-016 a drawn 410 page shows in place at its address (' + status.loads.count + ' loads)' );
		const before500 = await stp.evaluate( () => location.href );
		await stp.evaluate( () => {
			window.__statusAt = performance.now();
			window.__statusSwapMs = 0;
			window.__statusSwapped = false;
			window.__statusFailure = '';
			document.addEventListener( 'navigation:swapped', () => { window.__statusSwapped = true; window.__statusSwapMs = Math.round( performance.now() - window.__statusAt ); }, { once: true } );
			document.addEventListener( 'navigation:failed', ( event ) => { window.__statusFailure = event.detail.reason; }, { once: true } );
		} );
		await tapTo( stp, plan.product + ( plan.product.includes( '?' ) ? '&' : '?' ) + 't147=500' );
		await stp.waitForFunction( () => window.__statusSwapped && document.documentElement.dataset.navigationState === 'ready', null, { timeout: 20000 } ).catch( () => {} );
		const at500 = await now( stp );
		const statusDetail = await stp.evaluate( () => ( { failure: window.__statusFailure, swappedMs: window.__statusSwapMs } ) );
		check( status.loads.count === 1 && at500.stay && at500.productPage && ( await stp.evaluate( () => location.href ) ) === before500, 'FR-016 a drawn 500 page shows in place at the address shown (' + status.loads.count + ' loads, ' + at500.path + ', product: ' + at500.productPage + ', ' + JSON.stringify( statusDetail ) + ')' );
		await status.context.close();

		// ---- The memory cache follows the cart: add to cart, then Back -----------------------------------------------
		const cart = await open( browser );
		const cp = cart.page;
		await settled( cp );
		await tapTo( cp, plan.category );
		await arrive( cp, plan.category );
		await tapTo( cp, plan.product );
		await arrive( cp, plan.product );
		await cp.waitForSelector( 'main .mizzey-buy__add', { timeout: 20000 } ).catch( () => null );
		const countBefore = ( await marks( cp ) ).cart;
		await cp.locator( 'main .mizzey-buy__add' ).first().scrollIntoViewIfNeeded().catch( () => null );
		await cp.tap( 'main .mizzey-buy__add' ).catch( () => cp.evaluate( () => document.querySelector( 'main .mizzey-buy__add' )?.click() ) );
		await cp.waitForFunction( ( was ) => [ ...document.querySelectorAll( '.mizzey-header__cart .mizzey-count' ) ].map( ( el ) => el.hidden + el.textContent ).join( ',' ) !== was, countBefore, { timeout: 15000 } ).catch( () => {} );
		await sleep( 1500 );
		const countAfter = ( await marks( cp ) ).cart;
		await cp.goBack();
		await arrive( cp, plan.category );
		await sleep( 1500 );
		const backCart = await marked( cp );
		check( cart.loads.count === 1 && countAfter !== countBefore && backCart.live.cart === countAfter && backCart.same, 'FR-014 after an add to cart, Back shows the cart count right (' + countBefore + ' then ' + countAfter + ', Back ' + backCart.live.cart + ') ' + backCart.why );
		await cart.context.close();

		// ---- Signed in, then Back: never the signed-out page ---------------------------------------------------------
		const member = await open( browser );
		const mbp = member.page;
		await settled( mbp );
		await tapTo( mbp, plan.category );
		await arrive( mbp, plan.category );
		const signedOut = ( await marks( mbp ) ).account;
		const host = new URL( plan.home ).hostname;
		await member.context.addCookies( [ { name: plan.signIn.name, value: plan.signIn.value, domain: host, path: '/' } ] );
		await mbp.goto( plan.product, { waitUntil: 'load' } );
		await mbp.goBack( { waitUntil: 'load' } ).catch( () => null );
		await arrive( mbp, plan.category );
		await sleep( 2500 );
		const signedBack = await marked( mbp );
		check( signedBack.same && signedBack.live.account !== signedOut && pathOf( mbp.url() ) === pathOf( plan.category ), 'FR-014 after a sign-in, Back shows the page signed in, not the signed-out one ' + signedBack.why + ' (' + signedBack.live.account.replace( /\s+/g, ' ' ).slice( 0, 80 ) + ')' );
		await member.context.close();

		// A real touch starts an unabortable prefetch before click. Its unresolved promise must not defeat FR-010.
		const stalled = await open( browser );
		await settled( stalled.page );
		const stalledUrl = plan.category + '?t147=tapped-timeout';
		await stalled.page.evaluate( ( target ) => {
			window.inPlaceNavigation.config.timeout = 400;
			const fetch = window.fetch;
			window.fetch = ( url, options ) => String( url ) === target && options?.headers?.[ 'X-In-Place-Navigation' ] === 'prefetch' ? new Promise( () => {} ) : fetch( url, options );
		}, stalledUrl );
		await Promise.all( [ stalled.page.waitForEvent( 'domcontentloaded', { timeout: 10000 } ), tapTo( stalled.page, stalledUrl ) ] );
		await stalled.page.waitForLoadState( 'load' );
		check( stalled.loads.count === 2 && stalled.page.url() === stalledUrl, 'FR-010 a stalled touch prefetch falls back to one full load of exactly the tapped address (' + stalled.loads.count + ' loads, ' + stalled.page.url() + ')' );
		await stalled.context.close();

		// Back begins a held fetch, then Forward returns to the still-shown product before that fetch answers.
		const traversal = await open( browser );
		const traversalPage = traversal.page;
		await settled( traversalPage );
		await tapTo( traversalPage, plan.category ); await arrive( traversalPage, plan.category );
		await tapTo( traversalPage, plan.product ); await arrive( traversalPage, plan.product );
		await traversalPage.evaluate( async ( target ) => {
			( await import( 'in-place-navigation/cache' ) ).clear();
			const fetch = window.fetch;
			window.fetch = ( url, options ) => {
				if ( String( url ) !== target ) { return fetch( url, options ); }
				window.__backSignal = options.signal;
				return fetch( url, { ...options, signal: undefined } ).then( ( response ) => new Promise( ( resolve ) => { window.__releaseBack = () => resolve( response ); } ) );
			};
		}, plan.category );
		await traversalPage.goBack();
		await traversalPage.waitForFunction( () => !! window.__releaseBack );
		await traversalPage.goForward();
		await traversalPage.evaluate( () => window.__releaseBack() );
		await sleep( 700 );
		const returned = await now( traversalPage );
		check( traversal.loads.count === 1 && traversalPage.url() === plan.product && returned.productPage && await traversalPage.evaluate( () => window.__backSignal.aborted ), 'FR-003 Back then Forward cancels the held Back answer: product content matches the product address, one document' );
		check( ( await clean( traversalPage ) ).opacity === 1, 'WebKit cancellation leaves the shown region at full opacity' );
		check( await traversalPage.evaluate( () => !( window.dataLayer || [] ).some( ( entry ) => entry.event === 'mizzey_page_view' ) ), 'FR-009 without consent neither committed nor abandoned changes emit a page view' );
		await traversal.context.close();

		// Reload and a return from outside the layer both create new documents with this entry's saved position.
		const documents = await open( browser );
		const documentPage = documents.page;
		await tapTo( documentPage, plan.category ); await arrive( documentPage, plan.category );
		await documentPage.evaluate( () => scrollTo( 0, 400 ) ); await sleep( 150 );
		const savedY = await documentPage.evaluate( () => scrollY );
		await documentPage.reload( { waitUntil: 'load' } ); await settled( documentPage ); await sleep( 1000 );
		check( documents.loads.count === 2 && Math.abs( await documentPage.evaluate( () => scrollY ) - savedY ) < 60, 'FR-003 reload restores the history entry scroll in a new document' );
		await documentPage.goto( plan.account, { waitUntil: 'load' } );
		await documentPage.goBack( { waitUntil: 'load' } ); await settled( documentPage ); await sleep( 1000 );
		check( documentPage.url() === plan.category && Math.abs( await documentPage.evaluate( () => scrollY ) - savedY ) < 60, 'FR-003 Back from an outside-layer document restores the listing scroll' );
		await documents.context.close();

		// ---- Reduced motion ----------------------------------------------------------------------------------------
		const calm = await open( browser, { reducedMotion: 'reduce' } );
		await tapTo( calm.page, plan.category );
		await arrive( calm.page, plan.category );
		const still = await now( calm.page );
		check( calm.loads.count === 1 && still.path === pathOf( plan.category ), 'FR-002 under reduced motion the page still changes in place' );
		check( ! still.transitions && ( await calm.page.evaluate( () => document.getAnimations().filter( ( a ) => String( a.animationName || '' ).startsWith( 'mizzey-page' ) ).length ) ) === 0, 'FR-002 under reduced motion no transition plays (' + still.transitions + ')' );
		await calm.context.close();
	} catch ( error ) {
		check( false, 'the run finished: ' + String( error && error.stack || error ).slice( 0, 3000 ) );
	} finally {
		await browser.close();
	}
	answer( { checks } );
} )().catch( ( error ) => answer( { checks: [ ...checks, { ok: false, what: `the script stopped: ${ String( error && error.stack || error ).slice( 0, 1500 ) }` } ] } ) );
