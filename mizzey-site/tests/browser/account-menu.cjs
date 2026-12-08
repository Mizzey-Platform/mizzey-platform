#!/usr/bin/env node
/**
 * The header's account menu (FR-013) and the Wishlist inside My Account (FR-014) of specs/069 slice 8, in a real
 * browser. Driven by t156, which passes a JSON plan as the only argument (plan.engine is "chromium" or "webkit",
 * plan.languages the English and Arabic addresses, plan.signIn the customer's sign-in cookie); prints one JSON object:
 * { checks: [{ ok, what }] }, or { skipped } when the engine is not installed.
 *
 * Every context has touch. The menu is checked at 1440 (it is a desktop control); the Wishlist tab at 390. A full load
 * is counted as a new document (its DOMContentLoaded): a change in place makes none.
 *
 * Playwright is test tooling on the developer's machine, not a dependency of the site (see _theme-preview.cjs).
 */

const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { loadPlaywright } = require( './_theme-preview.cjs' );

process.on( 'unhandledRejection', () => {} );

const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const engine = plan.engine || 'chromium';
const checks = [];
const check = ( ok, what ) => checks.push( { ok: !! ok, what } );
const sleep = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );
const pathOf = ( url ) => decodeURIComponent( new URL( url ).pathname );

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

/** A signed-in page with touch at the width; returns the page and a counter of full loads. */
async function open( browser, width, url ) {
	const context = await browser.newContext( { viewport: { width, height: 900 }, hasTouch: true, isMobile: engine === 'chromium' && width < 1024 } );
	await context.addCookies( [ { name: plan.signIn.name, value: plan.signIn.value, domain: new URL( url ).hostname, path: '/' } ] );
	const page = await context.newPage();
	const loads = { count: 0 };
	page.on( 'domcontentloaded', () => loads.count++ );
	// Each full document asked for, so a failed check names what loaded.
	loads.urls = [];
	page.on( 'request', ( request ) => request.isNavigationRequest() && request.frame() === page.mainFrame() && loads.urls.push( new URL( request.url() ).pathname ) );
	page.on( 'pageerror', ( error ) => check( false, 'no script error at ' + page.url() + ': ' + String( error.message ).slice( 0, 400 ) ) );
	await page.goto( url, { waitUntil: 'load', timeout: 60000 } );
	await ready( page );
	if ( plan.shots && await page.locator( '#mizzey-consent .mizzey-consent__choice' ).last().isVisible().catch( () => false ) ) {
		await page.locator( '#mizzey-consent .mizzey-consent__choice' ).last().click();
		await sleep( 500 );
	}
	return { context, page, loads };
}

/** With plan.shots, a picture of the page into that folder (the cookie bar answered first, in open()). */
const shot = async ( page, name ) => plan.shots && page.screenshot( { path: path.join( plan.shots, name + '.png' ) } );

const ready = ( page ) => page.waitForFunction( () => ! document.documentElement.dataset.navigationState || document.documentElement.dataset.navigationState === 'ready', null, { timeout: 15000 } ).catch( () => {} );

/** The menu as the shopper meets it: open or not, the button's state, the items, the focused element and its ring. */
const state = ( page ) => page.evaluate( () => {
	const list = document.getElementById( 'mizzey-header-account-menu' );
	const button = document.querySelector( 'button.mizzey-header__account' );
	const focused = document.activeElement;
	const style = button && getComputedStyle( button );
	return {
		exists: !! list && !! button,
		open: !! list && list.matches( ':popover-open' ),
		expanded: button && button.getAttribute( 'aria-expanded' ),
		named: button ? ( button.getAttribute( 'aria-label' ) || button.textContent ).trim() : '',
		title: list ? ( list.querySelector( '.mizzey-header__account-title' ) || {} ).textContent : '',
		items: list ? [ ...list.querySelectorAll( 'a' ) ].map( ( a ) => a.textContent.trim() ) : [],
		current: list ? [ ...list.querySelectorAll( 'a' ) ].findIndex( ( a ) => a.getAttribute( 'aria-current' ) === 'page' ) : -1,
		focusOnButton: focused === button,
		ring: style ? style.outlineStyle !== 'none' && parseFloat( style.outlineWidth ) > 0 : false,
		fill: style ? style.backgroundColor : '',
		box: list && list.matches( ':popover-open' ) ? ( () => {
			const box = list.getBoundingClientRect();
			const row = list.querySelector( 'a' ).getBoundingClientRect();
			const cs = getComputedStyle( list.querySelector( 'a' ) );
			return { width: Math.round( box.width ), item: Math.round( row.height ), pad: cs.paddingInlineStart, font: cs.font, color: cs.color };
		} )() : null,
	};
} );

/**
 * Where the open menu sits: under its own button, their inline end edges aligned (the right edges in English, the
 * left in Arabic), inside the header's row; and the button's tooltip hidden while it is open.
 */
const placement = ( page ) => page.evaluate( () => {
	const list = document.getElementById( 'mizzey-header-account-menu' );
	const button = document.querySelector( 'button.mizzey-header__account' );
	const row = document.querySelector( '.mizzey-header__top' );
	const tip = button && button.closest( '.mizzey-tooltip-host' )?.querySelector( '.mizzey-tooltip' );
	if ( ! list || ! button || ! row || ! list.matches( ':popover-open' ) ) {
		return { ok: false, text: 'not open' };
	}
	const m = list.getBoundingClientRect();
	const b = button.getBoundingClientRect();
	const r = row.getBoundingClientRect();
	const rtl = 'rtl' === getComputedStyle( button ).direction;
	const end = rtl ? Math.abs( m.left - b.left ) : Math.abs( m.right - b.right );
	const under = m.top >= b.bottom && m.top - b.bottom <= 12;
	const inside = m.left >= r.left - 1 && m.right <= r.right + 1;
	const hidden = ! tip || '0' === getComputedStyle( tip ).opacity;
	const round = ( box ) => [ box.left, box.top, box.right, box.bottom ].map( Math.round ).join( ',' );
	return { ok: end <= 1 && under && inside, hidden, text: `menu ${ round( m ) } button ${ round( b ) } row ${ round( r ) } end gap ${ Math.round( end ) } tooltip opacity ${ tip ? getComputedStyle( tip ).opacity : 'none' }` };
} );

/** The More list's look, opened by hand, for the measurement row. */
const moreLook = ( page ) => page.evaluate( () => {
	const list = document.getElementById( 'mizzey-header-more' );
	const item = document.querySelector( '.mizzey-header__links .mizzey-header__link' );
	if ( ! list || ! item ) {
		return null;
	}
	const cs = getComputedStyle( list );
	const it = getComputedStyle( item );
	return { padding: cs.padding, radius: cs.borderRadius, shadow: cs.boxShadow.slice( 0, 40 ), font: it.font, color: getComputedStyle( list ).color };
} );

( async () => {
	const found = playwright();
	if ( ! found ) {
		console.log( JSON.stringify( { skipped: engine + ' is not installed' } ) );
		return;
	}
	const { pw, launch } = found;
	const browser = await pw[ engine ].launch( launch );
	try {
		for ( const [ lang, l ] of Object.entries( plan.languages ) ) {
			// ---- 1440: the menu --------------------------------------------------------------------------------------
			const desk = await open( browser, 1440, l.account );
			const page = desk.page;
			const button = page.locator( 'button.mizzey-header__account' );
			let s = await state( page );
			check( s.exists && ! s.open && s.expanded === 'false', `${ lang } 1440 FR-013 signed in, the account control is a closed button (${ s.expanded })` );
			await button.tap();
			await sleep( 400 );
			s = await state( page );
			check( s.open && s.expanded === 'true', `${ lang } FR-013 a tap opens the menu and the button says so (${ s.expanded })` );
			check( s.title.trim() === l.title && JSON.stringify( s.items ) === JSON.stringify( l.words ) && s.current === 0, `${ lang } FR-013 the menu holds the first name, the sections in the pills' words and order, then Sign out, with Overview current (${ s.title } | ${ s.items.join( ', ' ) } | ${ s.current })` );
			check( ! s.ring, `${ lang } FR-013 no focus ring on the button after a tap` );
			let where = await placement( page );
			check( where.ok, `${ lang } FR-013 the menu opens under its own button, inline end edges aligned, inside the header's row (${ where.text })` );
			check( where.hidden, `${ lang } FR-013 the button's tooltip is hidden while the menu is open (${ where.text })` );
			await shot( page, `account-menu-${ lang }-overview-1440` );
			const look = { menu: s.box, more: await moreLook( page ) };
			check( true, `${ lang } measured: ${ JSON.stringify( look ) }` );
			await page.mouse.click( 700, 700 );
			await sleep( 400 );
			s = await state( page );
			check( ! s.open && s.expanded === 'false', `${ lang } FR-013 a click outside closes the menu` );
			const rest = s.fill;
			await sleep( 300 );
			check( ( await state( page ) ).fill === rest && ! ( await state( page ) ).ring, `${ lang } FR-013 no stuck highlight or ring after the tap (${ rest })` );

			// The keyboard: a ring, Escape closes and the focus comes back.
			await page.keyboard.press( 'Tab' );
			await button.focus();
			await page.keyboard.press( 'Shift+Tab' );
			await page.keyboard.press( 'Tab' );
			s = await state( page );
			check( s.focusOnButton && s.ring, `${ lang } FR-013 the keyboard focus shows a ring on the button` );
			await page.keyboard.press( 'Enter' );
			await sleep( 300 );
			check( ( await state( page ) ).open, `${ lang } FR-013 Enter opens the menu` );
			await page.keyboard.press( 'Escape' );
			await sleep( 300 );
			s = await state( page );
			check( ! s.open && s.focusOnButton && s.expanded === 'false', `${ lang } FR-013 Escape closes the menu and returns the focus to the button` );

			// Orders and Wishlist pages mark their own item.
			for ( const [ where, url, at ] of [ [ 'Orders', l.orders, 1 ], [ 'Wishlist', l.place, 3 ] ] ) {
				await page.goto( url, { waitUntil: 'load' } );
				await ready( page );
				s = await state( page );
				check( s.current === at, `${ lang } FR-013 on ${ where } the menu marks ${ where } (${ s.current })` );
			}

			// ---- 1440: the heart goes to the Wishlist in place; a page change closes the menu ---------------------
			await page.goto( l.home, { waitUntil: 'load' } );
			await ready( page );
			const before = desk.loads.count;
			await page.locator( '.mizzey-header__wishlist' ).first().tap();
			await page.waitForURL( ( u ) => pathOf( u.href ) === pathOf( l.place ), { timeout: 20000 } ).catch( () => {} );
			await ready( page );
			await sleep( 800 );
			const there = await page.evaluate( ( item ) => ( {
				pill: ( document.querySelector( '.mizzey-account-nav__links [aria-current="page"]' ) || {} ).href || '',
				item: document.body.textContent.includes( item ),
				css: [ ...document.styleSheets ].some( ( sheet ) => ( sheet.href || '' ).includes( 'account-hub' ) ),
				grid: 'grid' === getComputedStyle( document.querySelector( '.mizzey-wishlist__list' ) || document.body ).display,
			} ), plan.item );
			check( pathOf( page.url() ) === pathOf( l.place ) && desk.loads.count === before, `${ lang } FR-014 the heart opens the account's Wishlist in place, no new document (${ desk.loads.count - before })` );
			check( pathOf( there.pill || l.home ) === pathOf( l.place ) && there.item && there.css && there.grid, `${ lang } FR-014 there, Wishlist is the current pill, the customer's item shows, and the account's styles and the list's grid came along` );
			await button.tap();
			await sleep( 300 );
			const wasOpen = ( await state( page ) ).open;
			where = await placement( page );
			await shot( page, `account-menu-${ lang }-wishlist-1440` );
			check( where.ok && where.hidden, `${ lang } FR-013 after a page change in place the menu still opens under its button, its tooltip hidden (${ where.text })` );
			// Back changes the address at once, but the router swaps the page only when the earlier page has come
			// (about 2 s for the home page here): the menu closes with the page change (navigation:before-leave),
			// as it does after a link. So wait for the swap, not the address.
			await page.evaluate( () => document.addEventListener( 'navigation:swapped', () => ( window.mizzeySwapped = true ), { once: true } ) );
			await page.goBack( { waitUntil: 'load' } ).catch( () => {} );
			await page.waitForFunction( () => window.mizzeySwapped, null, { timeout: 20000 } ).catch( () => {} );
			await ready( page );
			await sleep( 300 );
			s = await state( page );
			check( wasOpen && ! s.open && s.expanded === 'false' && desk.loads.count === before, `${ lang } FR-013 a page change in place (Back) closes the menu (open before ${ wasOpen }, after ${ s.open }, expanded ${ s.expanded }, ${ desk.loads.count - before } new documents: ${ desk.loads.urls.slice( -3 ).join( ' ' ) })` );

			// The storefront address sends the signed-in customer to the account's list.
			await page.goto( l.store, { waitUntil: 'load' } );
			check( pathOf( page.url() ) === pathOf( l.place ), `${ lang } FR-014 the storefront wishlist address leads a signed-in customer to ${ pathOf( l.place ) }` );
			await desk.context.close();

			// ---- 390: the Wishlist tab -------------------------------------------------------------------------------
			const phone = await open( browser, 390, l.home );
			const pp = phone.page;
			check( ! ( await pp.locator( 'button.mizzey-header__account' ).isVisible() ), `${ lang } 390 the header shows no account menu control on the phone` );
			const loads = phone.loads.count;
			const tab = pp.locator( `.mizzey-tabbar a[href="${ l.place }"]` ).first();
			await tab.tap();
			await pp.waitForURL( ( u ) => pathOf( u.href ) === pathOf( l.place ), { timeout: 20000 } ).catch( () => {} );
			await sleep( 1000 );
			const tabbed = await pp.evaluate( () => {
				const link = document.querySelector( '.mizzey-tabbar a[aria-current="page"]' );
				const focused = document.activeElement;
				const cs = focused && getComputedStyle( focused );
				return { current: link ? link.href : '', ring: !! cs && focused !== document.body && cs.outlineStyle !== 'none' && parseFloat( cs.outlineWidth ) > 0 && focused.matches( '.mizzey-tabbar a' ), pill: ( document.querySelector( '.mizzey-account-nav__links [aria-current="page"]' ) || {} ).href || '' };
			} );
			check( pathOf( pp.url() ) === pathOf( l.place ) && phone.loads.count === loads, `${ lang } 390 FR-014 the Wishlist tab opens the account's Wishlist in place (${ phone.loads.count - loads } new documents)` );
			check( pathOf( tabbed.current || l.home ) === pathOf( l.place ) && pathOf( tabbed.pill || l.home ) === pathOf( l.place ), `${ lang } 390 FR-014 the Wishlist tab and the Wishlist pill are current there` );
			check( ! tabbed.ring, `${ lang } 390 no focus ring on the tab after a tap` );
			await phone.context.close();
		}

		// ---- Sign out through the menu, last -----------------------------------------------------------------------------
		const l = Object.values( plan.languages )[ 0 ];
		const out = await open( browser, 1440, l.account );
		await out.page.locator( 'button.mizzey-header__account' ).tap();
		await sleep( 300 );
		// Wait for the next document (the sign-out's redirect lands on a new page), not the current one's load.
		const landed = out.page.waitForEvent( 'load', { timeout: 30000 } ).catch( () => {} );
		await out.page.locator( '#mizzey-header-account-menu a' ).last().tap();
		await landed;
		await sleep( 1000 );
		const signedOut = await out.page.evaluate( () => ( { menu: !! document.getElementById( 'mizzey-header-account-menu' ), link: !! document.querySelector( 'a.mizzey-header__account' ) } ) );
		check( ! signedOut.menu && signedOut.link, 'FR-013 Sign out in the menu signs the customer out: the control is the link to sign in again' );
		await out.context.close();
	} catch ( error ) {
		check( false, 'the run finished: ' + String( error && error.stack || error ).slice( 0, 2000 ) );
	} finally {
		await browser.close();
	}
	console.log( JSON.stringify( { checks } ) );
} )();
