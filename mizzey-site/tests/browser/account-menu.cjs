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
const { answer } = require( './_answer.cjs' );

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
async function open( browser, width, url, cookie = plan.signIn.value ) {
	const context = await browser.newContext( { viewport: { width, height: 900 }, hasTouch: true, isMobile: engine === 'chromium' && width < 1024 } );
	await context.addCookies( [ { name: plan.signIn.name, value: cookie, domain: new URL( url ).hostname, path: '/' } ] );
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
		title: list ? ( list.querySelector( '.mizzey-header__account-title' ) || {} ).textContent || '' : '',
		items: list ? [ ...list.querySelectorAll( ':not([hidden]) > .mizzey-header__account-item > .mizzey-header__account-label' ) ].map( ( a ) => a.textContent.trim() ) : [],
		current: list ? [ ...list.querySelectorAll( ':not([hidden]) > .mizzey-header__account-item' ) ].findIndex( ( a ) => a.getAttribute( 'aria-current' ) === 'page' ) : -1,
		headCurrent: !! list && 'page' === list.querySelector( '.mizzey-header__account-head' )?.getAttribute( 'aria-current' ),
		hints: list ? [ ...list.querySelectorAll( ':not([hidden]) > .mizzey-header__account-item' ) ].map( ( a ) => ( a.querySelector( '.mizzey-header__account-hint [aria-hidden="true"]' ) || {} ).textContent || '' ) : [],
		focusOnButton: focused === button,
		ring: style ? style.outlineStyle !== 'none' && parseFloat( style.outlineWidth ) > 0 : false,
		fill: style ? style.backgroundColor : '',
		box: list && list.matches( ':popover-open' ) ? ( () => {
			const box = list.getBoundingClientRect();
			const row = list.querySelector( '.mizzey-header__account-item' ).getBoundingClientRect();
			const cs = getComputedStyle( list.querySelector( '.mizzey-header__account-item' ) );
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

/**
 * The open menu's look, measured: the panel, the head (the small card and its dot, the name and the email, which side
 * they sit on), each item (height, icon size and side, hint side and colour), the dividers, Sign out's colour, the
 * current item's fill and weight. Every figure in CSS pixels.
 */
const look = ( page ) => page.evaluate( () => {
	const list = document.getElementById( 'mizzey-header-account-menu' );
	if ( ! list || ! list.matches( ':popover-open' ) ) {
		return null;
	}
	const rtl = 'rtl' === getComputedStyle( list ).direction;
	const box = ( el ) => el ? el.getBoundingClientRect() : { left: 0, right: 0, top: 0, bottom: 0, width: 0, height: 0 };
	const r = ( n ) => Math.round( n * 10 ) / 10;
	const panel = getComputedStyle( list );
	const head = list.querySelector( '.mizzey-header__account-head' );
	const card = list.querySelector( '.mizzey-header__account-card' );
	const dot = list.querySelector( '.mizzey-header__account-dot' );
	const who = list.querySelector( '.mizzey-header__account-who' );
	const name = list.querySelector( '.mizzey-header__account-title' );
	const email = list.querySelector( '.mizzey-header__account-email' );
	// The name's own text box (its bdi), so a short Latin name shows the side it really sits on.
	const nameText = box( name.querySelector( 'bdi' ) || name );
	const startGap = ( inner, outer ) => r( rtl ? outer.right - inner.right : inner.left - outer.left );
	const items = [ ...list.querySelectorAll( ':not([hidden]) > .mizzey-header__account-item' ) ].map( ( a ) => {
		const icon = a.querySelector( '.mizzey-icon' );
		const label = a.querySelector( '.mizzey-header__account-label' );
		const hint = a.querySelector( '.mizzey-header__account-hint [aria-hidden="true"]' );
		const ab = box( a );
		const ib = box( icon );
		const lb = box( label );
		const hb = hint ? box( hint ) : null;
		return {
			height: r( ab.height ),
			icon: [ r( ib.width ), r( ib.height ) ],
			iconStart: rtl ? ib.left > lb.right : ib.right < lb.left,
			gap: r( rtl ? ib.left - lb.right : lb.left - ib.right ),
			pad: getComputedStyle( a ).paddingInlineStart,
			hintEnd: hb ? r( rtl ? hb.left - ab.left : ab.right - hb.right ) : null,
			hintColor: hint ? getComputedStyle( hint ).color : '',
			color: getComputedStyle( a ).color,
			weight: getComputedStyle( label ).fontWeight,
			fill: getComputedStyle( a ).backgroundColor,
		};
	} );
	const lis = [ ...list.children ];
	const split = lis.filter( ( li ) => li.classList.contains( 'mizzey-header__account-split' ) ).map( ( li ) => [ getComputedStyle( li ).borderBlockStartWidth, getComputedStyle( li ).borderBlockStartColor ] );
	return {
		rtl,
		panel: { width: r( box( list ).width ), radius: panel.borderRadius, padding: panel.paddingInlineStart + ' ' + panel.paddingBlockStart },
		head: { height: r( box( head ).height ), fill: getComputedStyle( head ).backgroundColor, current: 'page' === head.getAttribute( 'aria-current' ), href: head.href },
		card: { width: r( box( card ).width ), height: r( box( card ).height ), radius: getComputedStyle( card ).borderRadius, gradient: getComputedStyle( card ).backgroundImage.startsWith( 'linear-gradient' ), dot: getComputedStyle( dot ).backgroundColor, dotSize: [ r( box( dot ).width ), r( box( dot ).height ) ], cardStart: rtl ? box( card ).right > box( who ).right : box( card ).left < box( who ).left, gap: r( rtl ? box( card ).left - box( who ).right : box( who ).left - box( card ).right ) },
		name: { text: name.textContent.trim(), weight: getComputedStyle( name ).fontWeight, size: getComputedStyle( name ).fontSize, start: startGap( nameText, box( who ) ) },
		email: { text: email.textContent.trim(), dir: email.getAttribute( 'dir' ), color: getComputedStyle( email ).color, size: getComputedStyle( email ).fontSize, ellipsis: 'ellipsis' === getComputedStyle( email ).textOverflow && 'nowrap' === getComputedStyle( email ).whiteSpace, start: startGap( box( email ), box( who ) ) },
		items,
		split,
		out: items.length ? items[ items.length - 1 ].color : '',
		hover: matchMedia( '(hover: hover)' ).matches,
	};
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
		answer( { skipped: engine + ' is not installed' } );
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
			check( s.title.trim() === l.title && JSON.stringify( s.items ) === JSON.stringify( l.words ) && s.current === -1 && s.headCurrent, `${ lang } FR-013 the menu opens with the head (the first name, current on the Overview), then the five sections in the pills' words and order, then Sign out; no Overview item (${ s.title } | ${ s.items.join( ', ' ) } | ${ s.current } ${ s.headCurrent })` );
			check( JSON.stringify( s.hints ) === JSON.stringify( [ l.moving, '', '2', '', '', '' ] ), `${ lang } FR-013 the hints: the order on its way and the two saved items, none elsewhere (${ s.hints.join( ' | ' ) })` );
			const seen = await look( page );
			const MUTED = 'rgb(91, 100, 128)';
			const MIST = 'rgb(238, 241, 250)';
			const near = ( a, b ) => Math.abs( a - b ) <= 1;
			check( seen && near( seen.card.width, 48 ) && near( seen.card.height, 30 ) && seen.card.gradient && 'rgb(255, 106, 74)' === seen.card.dot && seen.card.cardStart, `${ lang } FR-013 the head's small member card: 48x30, the indigo gradient, the orange dot, on the start side (${ JSON.stringify( seen && seen.card ) })` );
			check( seen && seen.name.text === l.title && '700' === seen.name.weight && seen.email.text === l.email && 'auto' === seen.email.dir && MUTED === seen.email.color && seen.email.ellipsis, `${ lang } FR-013 the first name in 700, the email under it in the secondary colour, one line with an ellipsis, dir auto (${ JSON.stringify( seen && [ seen.name, seen.email ] ) })` );
			check( seen && seen.name.start <= 1 && seen.email.start <= 1, `${ lang } FR-013 the name and the email sit on the page's start side, a Latin name in Arabic too (start gaps ${ seen && seen.name.start }, ${ seen && seen.email.start })` );
			check( seen && seen.head.current && MIST === seen.head.fill && pathOf( seen.head.href ) === pathOf( l.account ) && 0 === seen.head.height % 4, `${ lang } FR-013 the head links to the Overview, filled Mist as the current item, its height on the 4 px grid (${ JSON.stringify( seen && seen.head ) })` );
			check( seen && seen.items.every( ( i ) => near( i.height, 44 ) && near( i.icon[ 0 ], 24 ) && near( i.icon[ 1 ], 24 ) && i.iconStart ), `${ lang } FR-013 every item 44 high with its 24 icon on the start side (${ JSON.stringify( seen && seen.items.map( ( i ) => [ i.height, i.icon, i.iconStart ] ) ) })` );
			check( seen && null !== seen.items[ 0 ].hintEnd && seen.items[ 0 ].hintEnd <= 13 && MUTED === seen.items[ 0 ].hintColor && null !== seen.items[ 2 ].hintEnd && seen.items[ 2 ].hintEnd <= 13, `${ lang } FR-013 the hints sit on the end side in the secondary colour (${ JSON.stringify( seen && seen.items.map( ( i ) => i.hintEnd ) ) })` );
			check( seen && 2 === seen.split.length && seen.split.every( ( [ w ] ) => '1px' === w ) && MUTED === seen.out, `${ lang } FR-013 a thin divider after the head and one before Sign out, which is in the secondary colour (${ JSON.stringify( seen && [ seen.split, seen.out ] ) })` );
			if ( seen && seen.hover ) {
				await page.locator( '.mizzey-header__account-item' ).first().hover();
				await sleep( 300 );
				const hovered = await look( page );
				check( hovered && MIST === hovered.items[ 0 ].fill, `${ lang } FR-013 the Mist fill on hover (${ hovered && hovered.items[ 0 ].fill })` );
				await page.mouse.move( 5, 890 );
			} else {
				check( true, `${ lang } FR-013 hover fill not checked: this context has no hover` );
			}
			check( ! s.ring, `${ lang } FR-013 no focus ring on the button after a tap` );
			let where = await placement( page );
			check( where.ok, `${ lang } FR-013 the menu opens under its own button, inline end edges aligned, inside the header's row (${ where.text })` );
			check( where.hidden, `${ lang } FR-013 the button's tooltip is hidden while the menu is open (${ where.text })` );
			await shot( page, `account-menu-${ lang }-overview-1440` );
			check( true, `${ lang } measured: ${ JSON.stringify( { menu: s.box, more: await moreLook( page ), look: seen } ) }` );
			await page.mouse.click( 8, 700 ); // the page's empty side: a tile of the Overview is a link
			await sleep( 400 );
			s = await state( page );
			check( ! s.open && s.expanded === 'false', `${ lang } FR-013 a click outside closes the menu` );
			const rest = s.fill;
			await sleep( 300 );
			check( ( await state( page ) ).fill === rest && ! ( await state( page ) ).ring, `${ lang } FR-013 no stuck highlight or ring after the tap (${ rest })` );

			// The keyboard: a ring, Escape closes and the focus comes back.
			await page.keyboard.press( 'Tab' );
			await button.focus();
			// On and back again, not back and on: the search before it opens its suggestions, whose own button then comes first.
			await page.keyboard.press( 'Tab' );
			await page.keyboard.press( 'Shift+Tab' );
			s = await state( page );
			check( s.focusOnButton && s.ring, `${ lang } FR-013 the keyboard focus shows a ring on the button` );
			await sleep( 500 ); // the page still scrolls back from the footer's focus, and a scroll closes the menu
			await page.keyboard.press( 'Enter' );
			await sleep( 300 );
			check( ( await state( page ) ).open, `${ lang } FR-013 Enter opens the menu` );
			await page.keyboard.press( 'Tab' );
			const keyed = await page.evaluate( () => {
				const focused = document.activeElement;
				const cs = getComputedStyle( focused );
				return { head: focused.matches( '.mizzey-header__account-head' ), ring: cs.outlineStyle !== 'none' && parseFloat( cs.outlineWidth ) > 0 };
			} );
			// WebKit's Tab skips links unless the system says otherwise (Safari's own setting), so only the others walk in.
			check( 'webkit' === engine || ( keyed.head && keyed.ring ), `${ lang } FR-013 Tab moves into the menu, to the head, with a ring (${ 'webkit' === engine ? 'not checked in WebKit, whose Tab skips links' : JSON.stringify( keyed ) })` );
			await button.focus();
			await page.keyboard.press( 'Escape' );
			await sleep( 300 );
			s = await state( page );
			check( ! s.open && s.focusOnButton && s.expanded === 'false', `${ lang } FR-013 Escape closes the menu and returns the focus to the button` );

			// Orders and Wishlist pages mark their own item.
			for ( const [ where, url, at ] of [ [ 'Orders', l.orders, 0 ], [ 'Wishlist', l.place, 2 ] ] ) {
				await page.goto( url, { waitUntil: 'load' } );
				await ready( page );
				s = await state( page );
				check( s.current === at && ! s.headCurrent, `${ lang } FR-013 on ${ where } the menu marks ${ where } (${ s.current })` );
				await button.tap();
				await sleep( 300 );
				const marked = await look( page );
				check( marked && MIST === marked.items[ at ].fill && '700' === marked.items[ at ].weight && '700' !== marked.items[ ( at + 1 ) % 4 ].weight, `${ lang } FR-013 on ${ where } its item is filled Mist and in 700 (${ marked && marked.items[ at ].fill } ${ marked && marked.items[ at ].weight })` );
				await page.keyboard.press( 'Escape' );
			}

			// ---- 1440: the heart goes to the Wishlist in place; a page change closes the menu ---------------------
			await page.goto( l.home, { waitUntil: 'load' } );
			await ready( page );
			await button.tap();
			await sleep( 400 );
			s = await state( page );
			check( s.open && ! s.headCurrent && -1 === s.current, `${ lang } FR-013 on the home page the menu opens with nothing current` );
			await shot( page, `account-menu-${ lang }-home-1440` );
			await page.keyboard.press( 'Escape' );
			await sleep( 300 );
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

			// ---- 1440: no first name and nothing saved --------------------------------------------------------------
			const bare = await open( browser, 1440, l.account, plan.nameless );
			await bare.page.locator( 'button.mizzey-header__account' ).tap();
			await sleep( 400 );
			s = await state( bare.page );
			check( s.open && s.title.trim() === l.mine && s.hints.every( ( h ) => '' === h ), `${ lang } FR-013 with no first name the head says "${ l.mine }", and with nothing saved and no order there is no hint (${ s.title } | ${ s.hints.join( ' | ' ) })` );
			await shot( bare.page, `account-menu-${ lang }-overview-1440-no-name` );
			await bare.context.close();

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
			// Every other section of the account, from the pills, then Back: the same document (specs/071 FR-025).
			// "Saved for later" is one of them, with or without something saved (specs/076 FR-011).
			const rail = await pp.locator( '.mizzey-account-nav__links li a:not([aria-current])' ).evaluateAll( ( all ) => all.map( ( el ) => el.href ) );
			check( rail.length >= 5, `${ lang } 390 FR-025 the pills name the other sections (${ rail.length })` );
			for ( const href of rail ) {
				// The Overview draws its own strip and hides the inner pages' one (owner's ruling, 7 Dec 2026): the one shown.
				await pp.locator( `.mizzey-account-nav__links a[href="${ href }"]:visible` ).first().tap();
				await pp.waitForFunction( ( place ) => document.querySelector( '.mizzey-account-nav__links [aria-current="page"]' )?.href === place && ! document.querySelector( '.mizzey-nav-skeleton' ), href, { timeout: 20000 } ).catch( () => {} );
				await ready( pp ); // The focus moves last, once the page's scripts have run.
				const seen = await pp.evaluate( () => ( { pill: document.querySelector( '.mizzey-account-nav__links [aria-current="page"]' )?.href || '', heading: document.activeElement?.matches( 'main h1' ) } ) );
				check( seen.pill === href && phone.loads.count === loads, `${ lang } 390 FR-025 ${ pathOf( href ) } opens in place, its pill current (${ phone.loads.count - loads } new documents)` );
				check( seen.heading, `${ lang } 390 FR-025 ${ pathOf( href ) }: the focus is on the page's heading` );
			}
			if ( rail.length > 1 ) {
				await pp.goBack();
				await pp.waitForFunction( ( place ) => document.querySelector( '.mizzey-account-nav__links [aria-current="page"]' )?.href === place, rail[ rail.length - 2 ], { timeout: 20000 } ).catch( () => {} );
				check( phone.loads.count === loads && pathOf( pp.url() ) === pathOf( rail[ rail.length - 2 ] ), `${ lang } 390 FR-025 Back shows the section before in place` );
			}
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
	answer( { checks } );
} )().catch( ( error ) => answer( { checks: [ ...checks, { ok: false, what: `the script stopped: ${ String( error && error.stack || error ).slice( 0, 1500 ) }` } ] } ) );
