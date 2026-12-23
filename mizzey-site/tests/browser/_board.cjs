/**
 * The closed boards' numbers for the header, the footer and the home page (spec 066, the staging review of
 * 25 November 2026), checked in a real browser at 390 (touch) and 1440, in English and Arabic, in Chromium and in
 * WebKit (the owner tests on an iPhone). Shared by site-header.cjs (t108), site-footer.cjs (t109) and
 * home-sections.cjs (t110), each of which calls board() with its own pages: { en, ar } addresses.
 *
 * Every number is read from the page board (C1-Home-Phone, C1-Home-Phone-Arabic, C1-Home-Desktop; C1-Menus-Desktop
 * for the mega menu; C1-Motion-Playground for motion). A number is within 1 px of the board, a colour exact.
 */

const { loadPlaywright, withoutWpmlStrip } = require( './_theme-preview.cjs' );

const TIMEOUT = 120000;
const INDIGO = 'rgb(38, 59, 115)';
const RING = 'rgb(123, 132, 160)';

/** The boards' numbers, by part, width and language. */
const BOARD = {
	header: {
		390: {
			'search height': 44, 'search words from the field edge': 44, 'search icon': 20,
			'tab item width': 93.5, 'tab item height': 72, 'tab bar height': 72, 'tab bar corner': 20,
			'tab mark width': 6.4, 'tab mark height': 5.5,
		},
		1440: {
			'search height': 48, 'search words from the field edge': 48, 'search icon': 24,
			'search under the bar top': 12, 'search over the bar foot': 12,
		},
		type: {
			en: { 'tab label size': 13, 'tab label line': 20, 'tab label tracking': 0, 'tab icon from the item top': 10, 'tab label from the item foot': 10, 'chip line': 20 },
			ar: { 'tab label size': 14, 'tab label line': 24, 'tab label tracking': 0, 'tab icon from the item top': 8, 'tab label from the item foot': 8, 'chip line': 24 },
		},
	},
	footer: {
		390: { 'gap above the footer': 40, 'tag height': 18 },
		1440: { 'gap above the footer': 72, 'tag height': 18 },
		type: {
			en: { 'language link size': 17, 'language link font': 'Tajawal', 'strip line': 20, 'tagged row height': 48 },
			ar: { 'language link size': 16, 'language link font': 'Inter', 'strip line': 24, 'tagged row height': 50 },
		},
	},
	home: {
		390: {
			'hero to trust': 32, 'rail heading row': 48, 'rail head to card': 16, 'view all height': 44,
			'all brands height': 44, 'collection chevron': 16,
		},
		1440: {
			'hero controls to trust': 36, 'rail heading row': 48, 'rail head to card': 24, 'view all height': 44,
			'all brands height': 44, 'collection chevron': 20, 'hero arrow icon': 24, 'rail arrow icon': 24,
		},
		type: {
			en: { 'h2 tracking em': -0.02 },
			ar: { 'h2 tracking em': 0 },
		},
		// The Arabic section heading on a desktop is 40/52, so its row is 52 (the concept, C1-Menus-Desktop).
		wide: { en: {}, ar: { 'rail heading row': 52 } },
		// The deals heading row (48) and its line under it on a phone: 24 in English, Tajawal's 28 in Arabic.
		deals: {
			en: { 'deals heading row and line': 72 },
			ar: { 'deals heading row and line': 76 },
		},
	},
};

/* ---- Measures, run in the page --------------------------------------------------------------------------------- */

function measureHeader( width ) {
	const r = ( el ) => el.getBoundingClientRect();
	const rtl = getComputedStyle( document.documentElement ).direction === 'rtl';
	const out = {};
	const field = document.querySelector( '.mizzey-header__search' );
	const input = document.querySelector( '.mizzey-header__search-input' );
	const icon = document.querySelector( '.mizzey-header__search-icon' );
	const bar = document.querySelector( '.mizzey-header__bar' );
	out[ 'search height' ] = r( field ).height;
	out[ 'search words from the field edge' ] = rtl ? r( field ).right - r( input ).right : r( input ).left - r( field ).left;
	out[ 'search icon' ] = r( icon ).width;
	out[ 'search ring' ] = getComputedStyle( field ).boxShadow;
	if ( width > 1000 ) {
		out[ 'search under the bar top' ] = r( field ).top - r( bar ).top;
		out[ 'search over the bar foot' ] = r( bar ).bottom - r( field ).bottom;
		const tip = document.querySelector( '.mizzey-header__actions .mizzey-tooltip-host .mizzey-tooltip' );
		const control = tip && tip.parentElement.firstElementChild;
		out[ 'tooltip under its control' ] = !! tip && r( tip ).top >= r( control ).bottom;
		const all = document.querySelector( '.mizzey-header__all .mizzey-icon' );
		out[ 'all categories icon' ] = all ? `${ all.classList.contains( 'mizzey-icon--gridf' ) ? 'filled' : all.getAttribute( 'class' ) } ${ getComputedStyle( all ).color }` : null;
		const more = document.querySelector( '.mizzey-header__more' );
		out[ 'row shows every link' ] = !! more && more.hidden && document.querySelectorAll( '.mizzey-header__links > .mizzey-header__item' ).length > 0;
	} else {
		const item = document.querySelector( '.mizzey-tabbar__item' );
		// Both pictures of a place are printed; the one shown is measured.
		const svg = [ ...item.querySelectorAll( '.mizzey-tabbar__icon svg' ) ].find( ( el ) => r( el ).width > 0 );
		const label = item.querySelector( '.mizzey-tabbar__label' );
		const dot = document.querySelector( '.mizzey-tabbar__item[aria-current="page"] .mizzey-tabbar__dot' );
		const cs = getComputedStyle( label );
		out[ 'tab item width' ] = r( item ).width;
		out[ 'tab item height' ] = r( item ).height;
		out[ 'tab icon from the item top' ] = r( svg ).top - r( item ).top;
		out[ 'tab label from the item foot' ] = r( item ).bottom - r( label ).bottom;
		const tabs = document.querySelector( '.mizzey-tabbar' );
		out[ 'tab bar height' ] = r( tabs ).height;
		out[ 'tab bar corner' ] = parseFloat( getComputedStyle( tabs ).borderTopLeftRadius );
		out[ 'tab label size' ] = parseFloat( cs.fontSize );
		out[ 'tab label line' ] = Math.round( parseFloat( cs.lineHeight ) );
		out[ 'tab label tracking' ] = cs.letterSpacing === 'normal' ? 0 : Math.round( parseFloat( cs.letterSpacing ) * 100 ) / 100;
		out[ 'tab shadow' ] = getComputedStyle( document.querySelector( '.mizzey-tabbar' ) ).boxShadow;
		out[ 'tab mark width' ] = dot ? Math.round( r( dot ).width * 10 ) / 10 : null;
		out[ 'tab mark height' ] = dot ? Math.round( r( dot ).height * 10 ) / 10 : null;
		out[ 'tab mark shown' ] = !! dot && getComputedStyle( dot ).visibility === 'visible';
		// The chips' words: 13/20 in English, Tajawal on a 24 line in Arabic (C1-Home-Phone-Arabic).
		const chip = document.querySelector( '.mizzey-header__chips .mizzey-chip' );
		out[ 'chip line' ] = chip ? Math.round( parseFloat( getComputedStyle( chip ).lineHeight ) ) : null;
	}
	return out;
}

function measureFooter( scope ) {
	const r = ( el ) => el.getBoundingClientRect();
	const out = {};
	const part = document.querySelector( '.wp-block-template-part:has(> .mizzey-footer)' );
	out[ 'gap above the footer' ] = part ? parseFloat( getComputedStyle( part ).paddingTop ) : null;
	const root = ( scope && document.querySelector( scope ) ) || document;
	const lang = root.querySelector( '.mizzey-footer__language' );
	out[ 'language link size' ] = lang ? parseFloat( getComputedStyle( lang ).fontSize ) : null;
	out[ 'language link font' ] = lang ? getComputedStyle( lang ).fontFamily.split( ',' )[ 0 ].replace( /"/g, '' ).trim() : null;
	const tagged = root.querySelector( '.mizzey-footer__link--tagged' );
	out[ 'tagged row height' ] = tagged ? r( tagged ).height : null;
	out[ 'tag height' ] = tagged ? r( tagged.querySelector( '.mizzey-footer__tag' ) ).height : null;
	// The strip's words: on a 20 line in English, Tajawal on a 24 line in Arabic (C1-Home-Phone-Arabic).
	const strip = root.querySelector( '.mizzey-announcement__text' ) || document.querySelector( '.mizzey-announcement__text' );
	out[ 'strip line' ] = strip ? Math.round( parseFloat( getComputedStyle( strip ).lineHeight ) ) : null;
	return out;
}

function measureHome( width ) {
	const r = ( el ) => ( el ? el.getBoundingClientRect() : { top: NaN, bottom: NaN, height: NaN, width: NaN } );
	const of = ( type ) => document.querySelector( `[data-mizzey-section="${ type }"]` );
	const out = {};
	const hero = of( 'hero' );
	const trust = document.querySelector( '.mizzey-trust' );
	if ( hero && trust ) {
		const list = trust.querySelector( '.mizzey-trust__list' );
		out[ 'hero to trust' ] = Math.round( ( r( list ).top - r( hero.querySelector( '.mizzey-hero__viewport' ) ).bottom ) * 2 ) / 2;
		out[ 'hero controls to trust' ] = Math.round( ( r( list.querySelector( '.mizzey-trust__mark' ) ).top - r( hero.querySelector( '.mizzey-hero__controls' ) ).bottom ) * 2 ) / 2;
		const line = trust.querySelector( 'a.mizzey-trust__line' );
		out[ 'trust line link' ] = line && getComputedStyle( line ).display !== 'none' ? `${ getComputedStyle( line ).color } ${ getComputedStyle( line ).textDecorationLine }` : null;
	}
	const rail = of( 'products' );
	if ( rail ) {
		const head = rail.querySelector( '.mizzey-products__head' );
		out[ 'rail heading row' ] = r( head ).height;
		out[ 'rail head to card' ] = Math.round( r( rail.querySelector( '.mizzey-card' ) ).top - r( head ).bottom );
		out[ 'view all height' ] = r( rail.querySelector( '.mizzey-products__all' ) ).height;
		const arrow = rail.querySelector( '.mizzey-products__arrow svg' );
		out[ 'rail arrow icon' ] = arrow ? r( arrow ).width : null;
		const h2 = rail.querySelector( 'h2' );
		const cs = getComputedStyle( h2 );
		out[ 'h2 tracking em' ] = cs.letterSpacing === 'normal' ? 0 : Math.round( ( parseFloat( cs.letterSpacing ) / parseFloat( cs.fontSize ) ) * 1000 ) / 1000;
	}
	if ( hero ) {
		const arrow = hero.querySelector( '.mizzey-hero__arrow svg' );
		out[ 'hero arrow icon' ] = arrow ? r( arrow ).width : null;
		const well = hero.querySelector( '.mizzey-hero__slide.is-active .mizzey-hero__media .mizzey-zz' );
		out[ 'zz still once the photo is in' ] = !! well && well.getAnimations().length === 0;
	}
	const brands = of( 'brand-highlights' );
	if ( brands ) {
		out[ 'all brands height' ] = r( brands.querySelector( '.mizzey-home__all, .mizzey-products__all' ) ).height;
	}
	const deals = of( 'deals' );
	if ( deals ) {
		const strong = deals.querySelector( '.mizzey-deals__line strong' );
		out[ 'deals figure bold' ] = strong ? `${ strong.textContent } ${ getComputedStyle( strong ).fontWeight }` : null;
		out[ 'deals heading row and line' ] = r( deals.querySelector( '.mizzey-deals__head' ) ).height;
		out[ 'deals corner tags' ] = deals.querySelectorAll( '.mizzey-card__tag' ).length;
	}
	const colls = of( 'featured-collections' );
	if ( colls ) {
		const chevron = colls.querySelector( '.mizzey-collections__name svg' );
		out[ 'collection chevron' ] = chevron ? r( chevron ).width : null;
		out[ 'collection chevron colour' ] = chevron ? getComputedStyle( chevron ).color : null;
	}
	out[ 'page glows' ] = getComputedStyle( document.body ).backgroundImage.split( 'radial-gradient' ).length - 1;
	return out;
}

/* ---- The runner ----------------------------------------------------------------------------------------------- */

async function contexts( pw, engine, width ) {
	const browser = engine === 'webkit' ? await pw.pw.webkit.launch( { headless: true } ) : await pw.pw.chromium.launch( pw.launch );
	const phone = width < 600;
	const ctx = await browser.newContext( phone
		? { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: engine !== 'firefox', deviceScaleFactor: 2 }
		: { viewport: { width: 1440, height: 900 } } );
	// The consent bar is answered, so it covers nothing being measured.
	return { browser, ctx };
}

async function load( page, url, { reveal = true } = {} ) {
	await page.goto( url, { waitUntil: 'load', timeout: TIMEOUT } );
	await withoutWpmlStrip( page );
	await page.evaluate( () => document.fonts.ready );
	if ( reveal ) {
		// Every section revealed (the scroll reveal) and settled before anything is measured.
		await page.evaluate( async () => {
			for ( let y = 0; y < document.documentElement.scrollHeight; y += 400 ) {
				window.scrollTo( 0, y );
				await new Promise( ( resolve ) => setTimeout( resolve, 40 ) );
			}
			window.scrollTo( 0, 0 );
		} );
	}
	await page.waitForTimeout( 900 );
	// header-lazy.js (the sticky tuck, "More", the row's underline) arrives after the load; a test server can be slow.
	await page.waitForFunction( () => ! document.querySelector( '.mizzey-header__row' ) || document.querySelector( '.mizzey-header__row.has-indicator' ), null, { timeout: 30000 } ).catch( () => {} );
}

/**
 * Run one part's checks.
 *
 * @param {string} part   header | footer | home
 * @param {{en:string, ar:string, scope?:string, consent?:{name:string,value:string}}} urls
 * @return {Promise<Array<{ok:boolean, what:string}>>}
 */
async function board( part, urls ) {
	const pw = loadPlaywright();
	const checks = [];
	const check = ( ok, what ) => checks.push( { ok: !! ok, what } );
	const near = ( got, want ) => typeof got === 'number' && Math.abs( got - want ) <= 1;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		for ( const width of [ 390, 1440 ] ) {
			for ( const lang of [ 'en', 'ar' ] ) {
				const tag = `[${ engine } ${ lang } ${ width }]`;
				const { browser, ctx } = await contexts( pw, engine, width );
				try {
					if ( urls.consent ) {
						await ctx.addCookies( [ { name: urls.consent.name, value: urls.consent.value, url: new URL( urls[ lang ] ).origin } ] );
					}
					const page = await ctx.newPage();
					await load( page, urls[ lang ] );
					const want = { ...BOARD[ part ][ width ], ...( width > 1000 && part === 'header' ? {} : BOARD[ part ].type[ lang ] ), ...( part === 'home' ? ( width < 600 ? BOARD.home.deals : BOARD.home.wide )[ lang ] : {} ) };
					if ( part === 'header' && width > 1000 ) {
						delete want[ 'tab label size' ];
					}
					const got = await page.evaluate( part === 'header' ? measureHeader : part === 'footer' ? measureFooter : measureHome, part === 'footer' ? urls.scope || '' : width );
					for ( const [ key, value ] of Object.entries( want ) ) {
						if ( part === 'header' && width > 1000 && key.startsWith( 'tab ' ) ) {
							continue;
						}
						if ( part === 'home' && key === 'h2 tracking em' ) {
							check( Math.abs( ( got[ key ] ?? NaN ) - value ) <= 0.002, `K-1 ${ tag } section headings tracked ${ value }em: ${ got[ key ] }` );
							continue;
						}
						check( typeof value === 'string' ? got[ key ] === value : near( got[ key ], value ), `K-1 ${ tag } ${ key }: ${ got[ key ] } against the board's ${ value }` );
					}
					if ( part === 'header' ) {
						await headerMore( page, { width, tag, check, engine } );
					} else if ( part === 'home' ) {
						homeMore( got, { width, tag, check } );
						await heroMotion( page, { width, tag, check } );
					}
				} catch ( error ) {
					check( false, `K-1 ${ tag } ${ part }: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
				} finally {
					await browser.close();
				}
			}
		}
	}
	if ( part === 'header' ) {
		await moreList( pw, urls, check );
		if ( urls.pages ) {
			await sharedParts( pw, urls, check );
			await pageEdges( pw, urls, check );
			await pressed( pw, urls, check );
			await bottomBars( pw, urls, check );
		}
	}
	if ( part === 'home' ) {
		await revealChecks( pw, urls, check );
		await railEdges( pw, urls, check );
		await oneSlide( pw, urls, check );
		await rowNumbers( pw, urls, check );
	}
	if ( part === 'footer' ) {
		await consentChecks( pw, urls, check );
		await preferencesOnPhones( pw, urls, check );
		await noBandUnderFooter( pw, urls, check );
	}
	await tapChecks( pw, part, urls, check );
	return checks;
}

/*
 * What a finger taps, per part: [ selector, toggles ]. A toggle (it opens or closes something) changes its own look on
 * purpose, so only the ring is checked; a link must look as it did before the tap.
 */
const TAPPED = {
	header: [
		[ '.mizzey-announcement__link', false, true ], [ '.mizzey-header__logo', false ], [ '.mizzey-header__language', false ],
		[ '.mizzey-header__bar .mizzey-button--icon', true ], [ '.mizzey-chip--category', false ],
		[ 'a.mizzey-tabbar__item', false ], [ 'button.mizzey-tabbar__item', true ],
	],
	footer: [
		[ 'a.mizzey-footer__link', false ], [ '.mizzey-footer__language', false ], [ '.mizzey-footer__logo', false ],
		[ 'button.mizzey-footer__link, .mizzey-footer__button', true ], [ '.mizzey-consent__preferences', true ], [ '.mizzey-consent__choice', true ],
	],
	home: [
		[ '.mizzey-hero__button', false ], [ '.mizzey-shortcuts__link', false ], [ '.mizzey-products__all', false ],
		[ '.mizzey-collections__link', false ],
		[ '.mizzey-brands__link', false ], [ '.mizzey-offer__button', false, true ], [ '.mizzey-home__all', false ],
	],
};

/**
 * No ring and no stuck highlight after a tap (owner rule, 26 November 2026; he tests on an iPhone): in WebKit at 390
 * with touch, each control is tapped where a finger would; after it nothing matches :focus-visible, and a link keeps
 * the colours it had before the tap (its hover and pressed colours do not stay). Links do not navigate during the check.
 */
async function tapChecks( pw, part, urls, check ) {
	const looks = ( el ) => {
		const cs = getComputedStyle( el );
		return [ cs.color, cs.backgroundColor, cs.borderColor, cs.boxShadow, cs.outlineStyle, cs.transform ].join( ' | ' );
	};
	for ( const lang of [ 'en', 'ar' ] ) {
		const browser = await pw.pw.webkit.launch( { headless: true } );
		try {
			const ctx = await browser.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true, deviceScaleFactor: 2 } );
			const consent = part === 'footer' ? null : urls.consent;
			if ( consent ) {
				await ctx.addCookies( [ { name: consent.name, value: consent.value, url: new URL( urls[ lang ] ).origin } ] );
			}
			const page = await ctx.newPage();
			for ( const [ selector, toggles, optional = false ] of TAPPED[ part ] || [] ) {
				const tag = `[webkit ${ lang } 390 touch] ${ selector }`;
				try {
					await load( page, urls[ lang ], { reveal: false } );
					// On the window's capture, before the store's own listeners: a listener added later on the document comes
					// after the in-place router, which would change the page and hold the press until the next one answers.
					await page.evaluate( () => window.addEventListener( 'click', ( event ) => {
						if ( event.target.closest && event.target.closest( 'a[href]' ) ) {
							event.preventDefault();
						}
					}, true ) );
					const target = page.locator( selector ).filter( { visible: true } ).first();
					if ( ! await target.count() ) {
						// The strip's link shows only when the message has one.
						check( optional, `K-7 ${ tag }: nothing to tap${ optional ? ' (shown only when set)' : '' }` );
						continue;
					}
					await target.scrollIntoViewIfNeeded();
					await page.waitForTimeout( 400 );
					const before = await target.evaluate( looks );
					await target.tap();
					await page.waitForTimeout( 600 );
					const ring = await page.evaluate( () => {
						const el = document.querySelector( ':focus-visible' );
						return el ? `${ el.tagName.toLowerCase() }.${ String( el.className ).split( ' ' )[ 0 ] }` : null;
					} );
					const after = { ring, looks: await target.evaluate( looks ).catch( () => before ) };
					const stuck = ! toggles && after.looks !== before;
					check( ! after.ring && ! stuck, `K-7 ${ tag }: after the tap no ring (${ after.ring || 'none' })${ toggles ? '' : ' and no colour stays' }${ stuck ? `: ${ before } -> ${ after.looks }` : '' }` );
				} catch ( error ) {
					check( false, `K-7 ${ tag }: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
				}
			}
		} finally {
			await browser.close();
		}
	}
}

/**
 * Where the row still overflows (narrower desktops, and Arabic), "More" opens its list whole, outside the row's
 * clipping: every item is the element at its own centre. Escape and a press outside close it (the owner's report,
 * 25 November 2026: the list opened clipped to a sliver).
 */
async function moreList( pw, urls, check ) {
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		for ( const width of [ 1100, 1280 ] ) {
			for ( const lang of [ 'en', 'ar' ] ) {
				const tag = `[${ engine } ${ lang } ${ width }]`;
				const browser = engine === 'webkit' ? await pw.pw.webkit.launch( { headless: true } ) : await pw.pw.chromium.launch( pw.launch );
				try {
					const ctx = await browser.newContext( { viewport: { width, height: 900 } } );
					if ( urls.consent ) {
						await ctx.addCookies( [ { name: urls.consent.name, value: urls.consent.value, url: new URL( urls[ lang ] ).origin } ] );
					}
					const page = await ctx.newPage();
					await load( page, urls[ lang ] );
					const button = page.locator( '.mizzey-header__more:not([hidden]) .mizzey-header__more-button' );
					if ( ! await button.count() ) {
						// Everything fits at this width: then every link of the row is whole and visible.
						const row = await page.evaluate( () => {
							const links = [ ...document.querySelectorAll( '.mizzey-header__links > .mizzey-header__item > a' ) ];
							const cut = links.filter( ( a ) => {
								const box = a.getBoundingClientRect();
								const at = document.elementFromPoint( box.left + box.width / 2, box.top + box.height / 2 );
								return ! ( at && ( at === a || a.contains( at ) ) ) || box.right > document.documentElement.clientWidth;
							} ).map( ( a ) => a.textContent.trim() );
							return { count: links.length, cut };
						} );
						check( width > 1200 && row.count > 0 && row.cut.length === 0, `K-1 ${ tag } no "More" at this width: every link of the row is visible (${ row.count } links, cut: ${ JSON.stringify( row.cut ) })` );
						continue;
					}
					await button.click();
					await page.waitForTimeout( 300 );
					const seen = await page.evaluate( () => {
						const links = [ ...document.querySelectorAll( '#mizzey-header-more a' ) ];
						const hidden = links.filter( ( a ) => {
							const box = a.getBoundingClientRect();
							const at = document.elementFromPoint( box.left + box.width / 2, box.top + box.height / 2 );
							return ! ( at && ( at === a || a.contains( at ) ) );
						} ).map( ( a ) => a.textContent.trim() );
						const list = document.getElementById( 'mizzey-header-more' ).getBoundingClientRect();
						const more = document.querySelector( '.mizzey-header__more-button' ).getBoundingClientRect();
						return { count: links.length, hidden, expanded: document.querySelector( '.mizzey-header__more-button' ).getAttribute( 'aria-expanded' ), under: Math.round( list.top - more.bottom ), endGap: Math.round( getComputedStyle( document.documentElement ).direction === 'rtl' ? list.left - more.left : more.right - list.right ) };
					} );
					check( seen.count > 0 && seen.hidden.length === 0 && seen.expanded === 'true', `K-1 ${ tag } "More" opens its list whole, every item visible (${ seen.count } items, hidden: ${ JSON.stringify( seen.hidden ) }, expanded ${ seen.expanded })` );
					check( seen.under >= 0 && seen.under <= 8 && Math.abs( seen.endGap ) <= 1, `K-1 ${ tag } the list sits under "More", end edges aligned: ${ seen.under } under, ${ seen.endGap } off` );
					// By keyboard: Enter on "More" opens it, Escape closes it and the focus is back on "More". (A mouse press
					// does not focus a button in WebKit, so the keyboard is what the return is checked with.)
					await page.mouse.click( 20, 600 );
					await page.waitForTimeout( 100 );
					await button.focus();
					await page.keyboard.press( 'Enter' );
					await page.waitForTimeout( 250 );
					await page.keyboard.press( 'Escape' );
					await page.waitForTimeout( 100 );
					const afterEscape = await page.evaluate( () => ( { open: document.getElementById( 'mizzey-header-more' ).matches( ':popover-open' ), focus: document.activeElement && document.activeElement.classList.contains( 'mizzey-header__more-button' ) } ) );
					await button.click();
					await page.waitForTimeout( 250 );
					await page.mouse.click( 20, 600 );
					await page.waitForTimeout( 100 );
					const afterOutside = await page.evaluate( () => document.getElementById( 'mizzey-header-more' ).matches( ':popover-open' ) );
					check( ! afterEscape.open && afterEscape.focus && ! afterOutside, `K-1 ${ tag } Escape closes the list and returns the focus to "More"; a press outside closes it (${ JSON.stringify( afterEscape ) }, open after outside: ${ afterOutside })` );
				} catch ( error ) {
					check( false, `K-1 ${ tag } "More": stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
				} finally {
					await browser.close();
				}
			}
		}
	}
}

/**
 * The scroll reveal (the owner's ruling of 25 November 2026): a section below the first screen fades in and rises
 * 12 px once, in 320 ms, with frames between; nothing on the first screen moves; a rail's cards follow 30 ms apart;
 * under reduced motion everything shows at once.
 */
async function revealChecks( pw, urls, check ) {
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		for ( const width of [ 390, 1440 ] ) {
			for ( const calm of [ false, true ] ) {
				const tag = `[${ engine } en ${ width }${ calm ? ' reduced motion' : '' }]`;
				const browser = engine === 'webkit' ? await pw.pw.webkit.launch( { headless: true } ) : await pw.pw.chromium.launch( pw.launch );
				try {
					const phone = width < 600;
					const ctx = await browser.newContext( { viewport: { width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone, reducedMotion: calm ? 'reduce' : 'no-preference' } );
					if ( urls.consent ) {
						await ctx.addCookies( [ { name: urls.consent.name, value: urls.consent.value, url: new URL( urls.en ).origin } ] );
					}
					const page = await ctx.newPage();
					await load( page, urls.en, { reveal: false } );
					const first = await page.evaluate( () => {
						const sections = [ ...document.querySelectorAll( '.mizzey-section' ) ];
						const onScreen = sections.filter( ( el ) => el.getBoundingClientRect().top < window.innerHeight );
						const below = sections.filter( ( el ) => el.getBoundingClientRect().top >= window.innerHeight );
						return {
							marked: document.documentElement.classList.contains( 'mizzey-reveal' ),
							onScreenStill: onScreen.every( ( el ) => ! el.hasAttribute( 'data-reveal' ) && getComputedStyle( el ).opacity === '1' ),
							onScreen: onScreen.length,
							belowHidden: below.filter( ( el ) => getComputedStyle( el ).opacity === '0' ).length,
							below: below.length,
						};
					} );
					if ( calm ) {
						check( ! first.marked && first.belowHidden === 0, `K-5 ${ tag } nothing waits to be revealed: every section shows at once (${ first.belowHidden } of ${ first.below } hidden)` );
						continue;
					}
					check( first.marked && first.onScreen > 0 && first.onScreenStill && first.below > 0 && first.belowHidden === first.below, `K-1 ${ tag } the first screen does not move; the sections below it wait (${ first.onScreen } on screen, ${ first.belowHidden } of ${ first.below } waiting)` );
					// A rail below the fold, brought into view: sampled frame by frame.
					const seen = await page.evaluate( async () => {
						const target = [ ...document.querySelectorAll( '.mizzey-section' ) ].find( ( el ) => el.getAttribute( 'data-reveal' ) === 'waiting' && el.querySelector( '.mizzey-products__item' ) )
							|| [ ...document.querySelectorAll( '.mizzey-section' ) ].find( ( el ) => el.getAttribute( 'data-reveal' ) === 'waiting' );
						if ( ! target ) {
							return null;
						}
						const frames = [];
						let timing = null;
						let delays = [];
						const midway = [];
						target.scrollIntoView( { block: 'center' } );
						const t0 = performance.now();
						while ( performance.now() - t0 < 700 ) {
							await new Promise( ( resolve ) => requestAnimationFrame( resolve ) );
							frames.push( Number( getComputedStyle( target ).opacity ) );
							const anim = target.getAnimations()[ 0 ];
							if ( anim && ! timing ) {
								timing = anim.effect.getTiming().duration;
								// The fade read at a tenth, a quarter and half of its time (it eases out), the animation held
								// still: a machine under load draws few frames, the curve is the same.
								anim.pause();
								const at = anim.currentTime;
								for ( const part of [ 0.1, 0.25, 0.5 ] ) {
									anim.currentTime = timing * part;
									midway.push( Number( getComputedStyle( target ).opacity ) );
								}
								anim.currentTime = at;
								anim.play();
								delays = [ ...target.querySelectorAll( '.mizzey-products__item' ) ].slice( 0, 7 ).map( ( el ) => ( el.getAnimations()[ 0 ] ? el.getAnimations()[ 0 ].effect.getTiming().delay : null ) );
							}
						}
						// Away and back: it does not play again.
						window.scrollTo( 0, 0 );
						await new Promise( ( resolve ) => setTimeout( resolve, 200 ) );
						target.scrollIntoView( { block: 'center' } );
						await new Promise( ( resolve ) => setTimeout( resolve, 120 ) );
						return { frames, timing, delays, midway, again: target.getAnimations().filter( ( a ) => a.playState === 'running' ).length, end: Number( getComputedStyle( target ).opacity ) };
					} );
					if ( ! seen ) {
						check( false, `K-1 ${ tag } a section below the first screen to reveal` );
						continue;
					}
					const m = seen.midway;
					const gradual = m.length === 3 && m[ 0 ] > 0.05 && m[ 0 ] < 0.95 && m[ 0 ] < m[ 1 ] && m[ 1 ] <= m[ 2 ];
					check( seen.timing === 320 && gradual && seen.end === 1, `K-1 ${ tag } a section below the fold fades in and rises once, 320 ms, gradually (${ seen.timing } ms, at a tenth, a quarter and half ${ JSON.stringify( m.map( ( o ) => Math.round( o * 100 ) / 100 ) ) }, ends at ${ seen.end })` );
					const want = [ 0, 30, 60, 90, 120, 150, 150, 150 ].slice( 0, seen.delays.length );
					check( JSON.stringify( seen.delays ) === JSON.stringify( want ), `K-1 ${ tag } the rail's cards follow 30 ms apart, the first six only: ${ JSON.stringify( seen.delays ) }` );
					check( seen.again === 0, `K-1 ${ tag } scrolled away and back, the section does not reveal again` );
				} catch ( error ) {
					check( false, `K-1 ${ tag } reveal: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
				} finally {
					await browser.close();
				}
			}
		}
	}
}

/**
 * The consent bar on a first visit and the cookie preferences (C1-Global B3): the bar 16 inside, corners 20, its two
 * choices 44 high (equal halves on a phone), its link a 44 target in medium; 76 high and 24 from the foot from 1440;
 * the preferences a bottom sheet with its 40 by 4 handle on a phone and a 560 dialog with corners 24 from 600 wide, a
 * 52 head, the choices 44 high.
 */
/**
 * No empty band under the footer (the owner's report, 26 November 2026): at the end of the page, before and after the
 * cookie choice, the footer is the last thing painted (nothing under it), its last row is clear above whatever is fixed
 * at the screen's foot (the cookie bar, the phone's tab bar), and once the bar is answered the room it took is gone.
 */
async function noBandUnderFooter( pw, urls, check ) {
	const end = () => {
		const footer = document.querySelector( '.wp-block-template-part > .mizzey-footer' );
		const foot = [ ...footer.querySelectorAll( '.mizzey-footer__foot' ) ].pop().getBoundingClientRect();
		const consent = document.getElementById( 'mizzey-consent' );
		const tabs = [ ...document.querySelectorAll( '.mizzey-tabbar' ) ].find( ( t ) => t.getBoundingClientRect().height > 0 );
		const fixed = [ consent && ! consent.hidden ? consent : null, tabs ].filter( Boolean ).map( ( e ) => e.getBoundingClientRect().top );
		const top = fixed.length ? Math.min( ...fixed ) : window.innerHeight;
		return {
			under: Math.round( document.documentElement.scrollHeight - ( window.scrollY + footer.getBoundingClientRect().bottom ) ),
			bodyPad: Math.round( parseFloat( getComputedStyle( document.body ).paddingBottom ) ),
			clear: Math.round( top - foot.bottom ),
			bar: !! ( consent && ! consent.hidden ),
			tabs: tabs ? Math.round( tabs.getBoundingClientRect().height ) : 0,
		};
	};
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		for ( const width of [ 390, 1440 ] ) {
			for ( const lang of [ 'en', 'ar' ] ) {
				const tag = `[${ engine } ${ lang } ${ width }]`;
				const browser = engine === 'webkit' ? await pw.pw.webkit.launch( { headless: true } ) : await pw.pw.chromium.launch( pw.launch );
				try {
					const phone = width < 600;
					const ctx = await browser.newContext( { viewport: { width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone } );
					const page = await ctx.newPage();
					await load( page, urls[ lang ], { reveal: false } );
					const bottom = async () => {
						// At once, and again once what the first scroll loaded has settled (the page grows as images arrive).
						for ( let i = 0; i < 2; i++ ) {
							await page.evaluate( () => window.scrollTo( { top: document.documentElement.scrollHeight, behavior: 'instant' } ) );
							await page.waitForTimeout( 600 );
						}
						return page.evaluate( end );
					};
					const before = await bottom();
					check( before.bar && 0 === before.under && 0 === before.bodyPad && before.clear >= 0, `K-1 ${ tag } with the cookie bar showing, the footer ends the page (nothing under it, ${ before.under }; the body keeps no room, ${ before.bodyPad }) and its last row is clear above the bar (${ before.clear })` );
					await page.locator( '#mizzey-consent .mizzey-consent__choice' ).last().click();
					await page.waitForTimeout( 500 );
					const after = await bottom();
					// The concept's phone footer ends 24 under the legal line's words: 4 under its row (the owner, 29 November 2026).
					const drawn = phone ? 4 : 0;
					check( ! after.bar && 0 === after.under && 0 === after.bodyPad && after.clear >= 0 && Math.abs( after.clear - drawn ) <= 1, `K-1 ${ tag } after the choice, the bar's room is gone: the footer ends the page (${ after.under }), its last row ${ drawn } above ${ phone ? 'the tab bar' : "the window's foot" } as drawn (${ after.clear })` );
				} catch ( error ) {
					check( false, `K-1 ${ tag } no band under the footer: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
				} finally {
					await browser.close();
				}
			}
		}
	}
}

async function consentChecks( pw, urls, check ) {
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		for ( const width of [ 390, 1440 ] ) {
			for ( const lang of [ 'en', 'ar' ] ) {
				const tag = `[${ engine } ${ lang } ${ width }]`;
				const browser = engine === 'webkit' ? await pw.pw.webkit.launch( { headless: true } ) : await pw.pw.chromium.launch( pw.launch );
				try {
					const phone = width < 600;
					const ctx = await browser.newContext( { viewport: { width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone } );
					const page = await ctx.newPage();
					await load( page, urls[ lang ], { reveal: false } );
					const bar = await page.evaluate( () => {
						const c = document.getElementById( 'mizzey-consent' );
						if ( ! c || c.hidden ) {
							return null;
						}
						const cs = getComputedStyle( c );
						const b = c.getBoundingClientRect();
						const buttons = [ ...c.querySelectorAll( '.mizzey-consent__choices button' ) ].map( ( x ) => x.getBoundingClientRect() );
						const link = c.querySelector( '.mizzey-consent__preferences' );
						return {
							pad: cs.padding, radius: cs.borderRadius, height: Math.round( b.height * 10 ) / 10, fromFoot: Math.round( window.innerHeight - b.bottom ),
							buttons: buttons.map( ( x ) => [ Math.round( x.width * 10 ) / 10, Math.round( x.height ) ] ),
							link: [ Math.round( link.getBoundingClientRect().height ), getComputedStyle( link ).fontWeight ],
						};
					} );
					if ( ! bar ) {
						check( false, `K-1 ${ tag } the consent bar shows on a first visit` );
						continue;
					}
					const even = bar.buttons.length === 2 && bar.buttons.every( ( x ) => x[ 1 ] === 44 ) && ( ! phone || Math.abs( bar.buttons[ 0 ][ 0 ] - bar.buttons[ 1 ][ 0 ] ) <= 1 );
					check( bar.pad === '16px' && bar.radius === '20px' && even && bar.link[ 0 ] === 44 && bar.link[ 1 ] === '500', `K-1 ${ tag } the consent bar as drawn: 16 inside, corners 20, choices 44 high${ phone ? ' in equal halves' : '' }, its link a 44 target in medium (${ JSON.stringify( bar ) })` );
					if ( phone ) {
						// Two lines of words over the two choices: 129.5 in English (C1-Global B3), 136 in Arabic (14/24, the concept).
						const tall = lang === 'ar' ? 136 : 129.5;
						check( Math.abs( bar.height - tall ) <= 1, `K-1 ${ tag } the bar is ${ tall } high, as drawn (${ bar.height })` );
					}
					if ( ! phone && lang === 'en' ) {
						check( bar.height === 76 && bar.fromFoot === 24, `K-1 ${ tag } the bar is 76 high, 24 from the window's foot (${ bar.height }, ${ bar.fromFoot })` );
					}
					await page.locator( '#mizzey-consent .mizzey-consent__preferences' ).click();
					await page.waitForTimeout( 700 );
					const prefs = await page.evaluate( () => {
						const panel = document.querySelector( '.mizzey-consent-preferences .mizzey-overlay__panel' );
						const r = ( e ) => ( e ? e.getBoundingClientRect() : { width: 0, height: 0 } );
						const handle = panel.querySelector( '.mizzey-consent-preferences__handle' );
						return {
							width: Math.round( r( panel ).width ), radius: getComputedStyle( panel ).borderRadius,
							handle: [ Math.round( r( handle ).width ), Math.round( r( handle ).height ) ],
							head: Math.round( r( panel.querySelector( '.mizzey-overlay__header' ) ).height ),
							buttons: [ ...panel.querySelectorAll( '.mizzey-overlay__footer .mizzey-button' ) ].map( ( b ) => Math.round( r( b ).height ) ),
						};
					} );
					const sheet = phone ? prefs.handle[ 0 ] === 40 && prefs.handle[ 1 ] === 4 && prefs.radius.startsWith( '28px 28px 0px 0px' ) : prefs.width === 560 && prefs.radius === '24px' && prefs.handle[ 0 ] === 0;
					check( sheet && prefs.head === 52 && prefs.buttons.length === 3 && prefs.buttons.every( ( h ) => h === 44 ), `K-1 ${ tag } the cookie preferences as drawn: ${ phone ? 'a bottom sheet with its handle' : 'a 560 dialog' }, a 52 head, three choices 44 high (${ JSON.stringify( prefs ) })` );
				} catch ( error ) {
					check( false, `K-1 ${ tag } consent: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
				} finally {
					await browser.close();
				}
			}
		}
	}
}

/**
 * The cookie preferences on short phone screens (the owner's iPhone with Safari's bars shows about 428 by 740): the
 * first tap on "Cookie preferences", in the bar and in the footer, opens them; the panel stays inside the screen; the
 * three choices show without scrolling; the body scrolls to its last switch. 390 by 664 and 428 by 740, with touch.
 */
async function preferencesOnPhones( pw, urls, check ) {
	const inView = () => {
		const panel = document.querySelector( '.mizzey-consent-preferences .mizzey-overlay__panel' );
		const r = panel.getBoundingClientRect();
		const hit = ( el ) => {
			const b = el.getBoundingClientRect();
			const at = document.elementFromPoint( b.left + b.width / 2, b.top + b.height / 2 );
			return b.top >= 0 && b.bottom <= window.innerHeight + 0.5 && !! at && ( at === el || el.contains( at ) );
		};
		const buttons = [ ...panel.querySelectorAll( '.mizzey-overlay__footer .mizzey-button' ) ];
		return { top: Math.round( r.top ), bottom: Math.round( r.bottom ), height: window.innerHeight, buttons: buttons.length, buttonsShown: buttons.filter( hit ).length };
	};
	const lastSwitch = async () => {
		const body = document.querySelector( '.mizzey-consent-preferences .mizzey-overlay__body' );
		body.scrollTop = body.scrollHeight;
		await new Promise( ( resolve ) => setTimeout( resolve, 150 ) );
		const toggles = [ ...body.querySelectorAll( '[data-mizzey-consent-category]' ) ];
		const last = toggles[ toggles.length - 1 ];
		const b = last.getBoundingClientRect();
		const box = body.getBoundingClientRect();
		const at = document.elementFromPoint( b.left + b.width / 2, b.top + b.height / 2 );
		return { toggles: toggles.length, reachable: b.top >= box.top - 0.5 && b.bottom <= box.bottom + 0.5 && !! at && ( at === last || last.contains( at ) ) };
	};
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		for ( const [ width, height ] of [ [ 390, 664 ], [ 428, 740 ] ] ) {
			for ( const lang of [ 'en', 'ar' ] ) {
				const tag = `[${ engine } ${ lang } ${ width }x${ height } touch]`;
				const browser = engine === 'webkit' ? await pw.pw.webkit.launch( { headless: true } ) : await pw.pw.chromium.launch( pw.launch );
				try {
					const ctx = await browser.newContext( { viewport: { width, height }, hasTouch: true, isMobile: true } );
					const page = await ctx.newPage();
					await load( page, urls[ lang ], { reveal: false } );
					const open = () => page.evaluate( () => !! document.getElementById( 'mizzey-consent-preferences' ) && document.getElementById( 'mizzey-consent-preferences' ).open );
					// From the bar: one tap.
					const bar = page.locator( '#mizzey-consent .mizzey-consent__preferences' );
					const bb = await bar.boundingBox();
					await page.touchscreen.tap( bb.x + bb.width / 2, bb.y + bb.height / 2 );
					await page.waitForTimeout( 600 );
					const fromBar = await open();
					const shown = fromBar ? await page.evaluate( inView ) : null;
					const scrolled = fromBar ? await page.evaluate( lastSwitch ) : null;
					check( fromBar, `MKT-10 ${ tag } the first tap on the bar's "Cookie preferences" opens the preferences` );
					check( !! shown && shown.top >= 0 && shown.bottom <= shown.height + 0.5 && shown.buttons === 3 && shown.buttonsShown === 3, `MKT-10 ${ tag } the preferences stay inside the screen and their three choices show without scrolling (${ JSON.stringify( shown ) })` );
					check( !! scrolled && scrolled.toggles >= 3 && scrolled.reachable, `MKT-10 ${ tag } the body scrolls to the last switch (${ JSON.stringify( scrolled ) })` );
					await page.keyboard.press( 'Escape' );
					await page.waitForTimeout( 400 );
					// From the footer: one tap.
					const opener = page.locator( '.mizzey-footer [data-mizzey-consent-open]:visible' ).first();
					await opener.scrollIntoViewIfNeeded();
					await page.waitForTimeout( 300 );
					const fb = await opener.boundingBox();
					await page.touchscreen.tap( fb.x + fb.width / 2, fb.y + fb.height / 2 );
					await page.waitForTimeout( 600 );
					check( await open(), `MKT-10 ${ tag } the first tap on the footer's cookie link opens the preferences` );
				} catch ( error ) {
					check( false, `MKT-10 ${ tag } preferences on a phone: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
				} finally {
					await browser.close();
				}
			}
		}
	}
}

/**
 * One header and one footer on every page (the owner's report, 26 November 2026; SHARED PARTS): on each page type,
 * whatever WooCommerce or the blocks load there, the logos, the strip, the footer (its height, its logo, its
 * watermark, its columns) are the home page's; the header differs only in the form its page board draws: the home
 * page and not-found with chips, product and cart compact (C1-Product-Phone, C1-Cart-Phone, 52), every other page with
 * the search row and no chips (C1-Category-Phone, 128). The checkout's address with an empty cart answers with the cart;
 * with lines it draws its own secure header instead (C1-Checkout-Phone 52, C1-Checkout-Desktop 72; specs/074).
 */
async function sharedParts( pw, urls, check ) {
	const measure = () => {
		const r = ( e ) => ( e ? [ Math.round( e.getBoundingClientRect().width ), Math.round( e.getBoundingClientRect().height ) ] : null );
		const head = document.querySelector( '.mizzey-header' );
		const foot = document.querySelector( '.wp-block-template-part > .mizzey-footer' );
		const grid = foot && foot.querySelector( '.mizzey-footer__grid' );
		// On a page shorter than the screen the footer's ground fills what is left under it (site-footer.cjs checks it):
		// the footer is measured as it is drawn, without that fill.
		if ( foot ) {
			foot.style.flexGrow = '0';
		}
		return {
			form: head ? ( [ ...head.classList ].find( ( c ) => c.startsWith( 'mizzey-header--form-' ) ) || '' ).replace( 'mizzey-header--form-', '' ) : null,
			bar: r( head && head.querySelector( '.mizzey-header__bar' ) ),
			logo: ( () => {
				const logo = head && head.querySelector( '.mizzey-header__logo img, .mizzey-header__logo-text' );
				const box = r( logo );
				// A text logo (no logo file) of a long store name is cut to the room its form leaves: then its height counts.
				return box && logo.scrollWidth > logo.clientWidth + 1 ? [ 'cut', box[ 1 ] ] : box;
			} )(),
			strip: r( document.querySelector( '.mizzey-announcement' ) ),
			// The footer less the room it keeps for what is fixed at the screen's foot (the tab bar is on some pages only; the
			// product page's buy bar takes its place there, 80).
			buyBar: ! matchMedia( '(min-width: 1024px)' ).matches && !! document.querySelector( '.mizzey-buy-bar' ),
			footer: ( () => {
				const box = r( foot );
				const tabs = [ ...document.querySelectorAll( '.mizzey-tabbar' ) ].find( ( t ) => t.getBoundingClientRect().height > 0 );
				const bar = ! matchMedia( '(min-width: 1024px)' ).matches && document.querySelector( '.mizzey-buy-bar' ) ? 80 : 0;
				const room = Math.max( bar, tabs ? tabs.getBoundingClientRect().height : 0, parseFloat( getComputedStyle( document.body ).getPropertyValue( '--mizzey-consent-space' ) ) || 0 );
				return box && [ box[ 0 ], Math.round( box[ 1 ] - room ) ];
			} )(),
			footerLogo: r( foot && foot.querySelector( '.mizzey-footer__logo img, .mizzey-footer__logo-text' ) ),
			zz: r( foot && foot.querySelector( '.mizzey-footer__zz' ) ),
			columns: grid ? getComputedStyle( grid ).gridTemplateColumns : null,
			// The marks of where the page is (C1-Category-Phone, C1-Category-Desktop, C1-Product-Desktop).
			marked: [ ...document.querySelectorAll( '.mizzey-header__links .mizzey-header__link[aria-current]' ) ].map( ( a ) => {
				const cs = getComputedStyle( a );
				const box = a.getBoundingClientRect();
				const sliding = document.querySelector( '.mizzey-header__row.has-indicator .mizzey-header__indicator' );
				const bar = getComputedStyle( sliding || a, sliding ? null : '::after' );
				let place = bar.bottom;
				if ( sliding ) {
					const b = sliding.getBoundingClientRect();
					const under = Math.abs( b.left - box.left ) <= 1 && Math.abs( b.width - box.width ) <= 1 && '1' === bar.opacity;
					place = `${ Math.round( box.bottom - b.bottom ) }px${ under ? '' : ` (not under it: ${ Math.round( b.left ) } ${ Math.round( b.width ) } ${ bar.opacity })` }`;
				}
				return { path: new URL( a.href ).pathname.replace( /\/$/, '' ), shown: box.width > 0, look: `${ cs.fontWeight } ${ cs.color } bar ${ bar.blockSize } ${ bar.backgroundColor } ${ bar.borderRadius } ${ place }` };
			} ),
			tab: ( () => {
				const tab = document.querySelector( '.mizzey-tabbar__item[aria-current]' );
				if ( ! tab || ! tab.getBoundingClientRect().width ) {
					return null;
				}
				const dot = tab.querySelector( '.mizzey-tabbar__dot' );
				const on = tab.querySelector( '.mizzey-tabbar__on' );
				return `${ [ ...tab.classList ].find( ( c ) => c !== 'mizzey-tabbar__item' ) } ${ getComputedStyle( tab ).color } dot ${ dot ? getComputedStyle( dot ).visibility : '' } filled ${ on ? getComputedStyle( on ).display !== 'none' : true }`;
			} )(),
			path: location.pathname.replace( /\/$/, '' ),
		};
	};
	const formOf = ( type ) => ( [ 'home', '404' ].includes( type ) ? 'home' : [ 'product', 'cart' ].includes( type ) ? 'compact' : 'listing' );
	const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b ) || ( Array.isArray( a ) && Array.isArray( b ) && a.every( ( v, i ) => Math.abs( v - b[ i ] ) <= 1 ) );
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		for ( const width of [ 390, 1440 ] ) {
			for ( const lang of [ 'en', 'ar' ] ) {
				const browser = engine === 'webkit' ? await pw.pw.webkit.launch( { headless: true } ) : await pw.pw.chromium.launch( pw.launch );
				try {
					const phone = width < 600;
					const ctx = await browser.newContext( phone ? { viewport: { width, height: 844 }, hasTouch: true, isMobile: true } : { viewport: { width, height: 900 } } );
					if ( urls.consent ) {
						await ctx.addCookies( [ { name: urls.consent.name, value: urls.consent.value, url: new URL( urls[ lang ] ).origin } ] );
					}
					const page = await ctx.newPage();
					await load( page, urls[ lang ], { reveal: false } );
					const home = await page.evaluate( measure );
					for ( const [ type, url ] of Object.entries( urls.pages[ lang ] || {} ) ) {
						const tag = `[${ engine } ${ lang } ${ width }] ${ type }`;
						try {
							await page.goto( url, { waitUntil: 'load', timeout: TIMEOUT } );
							await page.waitForFunction( () => ! document.querySelector( '.mizzey-header__row' ) || document.querySelector( '.mizzey-header__row.has-indicator' ), null, { timeout: 30000 } ).catch( () => {} );
							await page.waitForTimeout( 500 );
							const got = await page.evaluate( measure );
							if ( 'checkout' === type ) {
								// This visitor's cart is empty; the cart's own row above checks the header it lands on.
								const cart = new URL( urls.pages[ lang ].cart ).pathname.replace( /\/$/, '' );
								check( got.path === cart, `SSC-07 ${ tag }: with an empty cart the checkout's address answers with the cart (${ got.path })` );
								continue;
							}
							const form = formOf( type );
							const bar = phone ? { home: home.bar[ 1 ], compact: 52, listing: 128 }[ form ] : 72;
							const diffs = [ 'logo', 'strip', 'footer', 'footerLogo', 'zz', 'columns' ].filter( ( k ) => ! same( home[ k ], got[ k ] ) ).map( ( k ) => `${ k } ${ JSON.stringify( home[ k ] ) } -> ${ JSON.stringify( got[ k ] ) }` );
							check( got.form === form && Math.abs( got.bar[ 1 ] - bar ) <= 1 && diffs.length === 0, `SSC-07 SSC-08 ${ tag }: the shared header (${ got.form }, ${ got.bar[ 1 ] } against the board's ${ form } ${ bar }) and footer, logos and watermark as on the home page${ diffs.length ? ': ' + diffs.join( '; ' ) : '' }` );
							// The buy bar's room (owner's ruling): exactly its 80, and on the phone's product page only.
							if ( phone ) {
								const bars = 'product' === type;
								check( got.buyBar === bars && ( ! bars || got.footer[ 1 ] === home.footer[ 1 ] ), `SSC-08 ${ tag }: the footer keeps ${ bars ? 'exactly 80 for the buy bar' : 'no room for a buy bar' } (${ got.buyBar }, ${ got.footer[ 1 ] } without it against ${ home.footer[ 1 ] })` );
							}
							// Desktop: the row marks the section the page sits under, bold Royal Indigo over a 3 bar 4 above the
							// link's foot, on a category (its own link) and a product (its category's); nowhere else.
							if ( ! phone ) {
								const want = [ 'category', 'product' ].includes( type ) ? 1 : 0;
								const look = `700 ${ INDIGO } bar 3px ${ INDIGO } 3px 4px`;
								const right = got.marked.length === want && got.marked.every( ( m ) => m.look === look ) && ( type !== 'category' || got.marked[ 0 ].path === got.path );
								check( right, `K-1 ${ tag }: the row marks ${ want ? 'the section the page sits under' : 'nothing' } (C1-Category-Desktop, C1-Product-Desktop): ${ JSON.stringify( got.marked ) }` );
							} else {
								// Phone: the Categories tab is the place shown on a category (C1-Category-Phone) and on the shop, every
								// product (spec 066, the pages slice), Royal Indigo, filled, its i-dot under it; on every other inner page
								// no tab is marked (C1-Search-Phone, C1-404-Phone).
								// The account's screens mark their own tab (the owner, 30 November 2026); the board drew none.
								const own = { category: 'categories', shop: 'categories', account: 'account' }[ type ];
								const want = own ? `mizzey-tabbar__${ own } ${ INDIGO } dot visible filled true` : null;
								check( got.tab === want, `K-1 ${ tag }: the tab bar marks ${ own || 'no tab' }: ${ got.tab }` );
							}
						} catch ( error ) {
							check( false, `SSC-07 ${ tag }: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
						}
					}
					// Then the same visitor adds a product: the cart is compact with no tab bar (C1-Cart-Phone), and the checkout
					// draws the secure header alone, no store header and no tab bar (C1-Checkout-Phone, C1-Checkout-Desktop).
					const tag = `[${ engine } ${ lang } ${ width }]`;
					try {
						const add = new URL( urls[ lang ] );
						add.searchParams.set( 'add-to-cart', urls.add[ lang ] );
						await page.goto( add.href, { waitUntil: 'load', timeout: TIMEOUT } );
						const filled = () => {
							const shown = ( el ) => !! el && el.getBoundingClientRect().height > 0;
							const height = ( sel ) => Math.round( document.querySelector( sel )?.getBoundingClientRect().height || 0 );
							return {
								path: location.pathname.replace( /\/$/, '' ),
								compact: !! document.querySelector( '.mizzey-header--form-compact' ),
								store: shown( document.querySelector( '.mizzey-header' ) ),
								bar: height( '.mizzey-header__bar' ),
								secure: height( '.mizzey-checkout__head' ),
								lock: shown( document.querySelector( '.mizzey-checkout__secure' ) ),
								tabs: shown( document.querySelector( '.mizzey-tabbar' ) ),
							};
						};
						const tall = phone ? 52 : 72;
						await page.goto( urls.pages[ lang ].cart, { waitUntil: 'load', timeout: TIMEOUT } );
						await page.waitForTimeout( 500 );
						const cart = await page.evaluate( filled );
						check( cart.compact && Math.abs( cart.bar - tall ) <= 1 && ! cart.tabs, `SSC-07 SSC-08 ${ tag } cart with a line: the compact header ${ tall } and no tab bar (${ JSON.stringify( cart ) })` );
						await page.goto( urls.pages[ lang ].checkout, { waitUntil: 'load', timeout: TIMEOUT } );
						await page.waitForTimeout( 500 );
						const out = await page.evaluate( filled );
						const own = new URL( urls.pages[ lang ].checkout ).pathname.replace( /\/$/, '' );
						check( out.path === own && ! out.store && ! out.tabs && out.lock && Math.abs( out.secure - tall ) <= 1, `SSC-07 SSC-08 ${ tag } checkout with a line: the secure header ${ tall } alone, no store header or tab bar (${ JSON.stringify( out ) })` );
					} catch ( error ) {
						check( false, `SSC-07 ${ tag } with a line: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
					}
				} finally {
					await browser.close();
				}
			}
		}
	}
}

/* ---- The header's states and motion -------------------------------------------------------------------------- */

/**
 * The row's underline (the owner's design addition, 26 November 2026): it follows the pointer from item to item on
 * the soft spring (450 ms), lies 4 above the item's foot as wide as the item, follows keyboard focus too, leaves with
 * the pointer (the home page has no item of its own), and does not slide under reduced motion.
 */
async function underlineSlides( page, { tag, check } ) {
	const links = page.locator( '.mizzey-header__links > .mizzey-header__item > .mizzey-header__link' );
	const bar = () => page.evaluate( () => {
		const el = document.querySelector( '.mizzey-header__indicator' );
		const b = el.getBoundingClientRect();
		const cs = getComputedStyle( el );
		return { x: Math.round( b.left ), w: Math.round( b.width ), bottom: Math.round( b.bottom ), opacity: cs.opacity, easing: cs.transitionTimingFunction, duration: cs.transitionDuration };
	} );
	const item = ( i ) => links.nth( i ).evaluate( ( a ) => {
		const r = a.getBoundingClientRect();
		return { x: Math.round( r.left ), w: Math.round( r.width ), bottom: Math.round( r.bottom ) };
	} );
	const on = ( u, b ) => '1' === u.opacity && Math.abs( u.x - b.x ) <= 1 && Math.abs( u.w - b.w ) <= 1 && Math.abs( b.bottom - u.bottom - 4 ) <= 1;
	await page.mouse.move( 5, 880 );
	await links.nth( 1 ).hover();
	await page.waitForTimeout( 700 );
	const first = await bar();
	const b1 = await item( 1 );
	await links.nth( 2 ).hover();
	await page.waitForTimeout( 90 );
	const moving = await bar();
	await page.waitForTimeout( 700 );
	const second = await bar();
	const b2 = await item( 2 );
	check( on( first, b1 ) && on( second, b2 ) && moving.x !== second.x && /linear\(/.test( second.easing ) && second.duration.startsWith( '0.45s' ), `K-1 ${ tag } the row's underline slides after the pointer on the soft spring, 4 above the item's foot and as wide as it (${ JSON.stringify( { first, b1, moving, second, b2 } ) })` );
	await page.mouse.move( 5, 880 );
	await page.waitForTimeout( 500 );
	const gone = await bar();
	check( '0' === gone.opacity, `K-1 ${ tag } with no item of its own (the home page), the underline leaves with the pointer (${ gone.opacity })` );
	await links.nth( 3 ).focus();
	await page.waitForTimeout( 700 );
	const focused = await bar();
	const b3 = await item( 3 );
	check( on( focused, b3 ), `K-1 ${ tag } keyboard focus moves the underline too (${ JSON.stringify( { focused, b3 } ) })` );
	await page.evaluate( () => document.activeElement && document.activeElement.blur() );
	await page.emulateMedia( { reducedMotion: 'reduce' } );
	const still = await bar();
	await page.emulateMedia( { reducedMotion: 'no-preference' } );
	check( /^0s/.test( still.duration ), `K-1 ${ tag } under reduced motion the underline moves without sliding (${ still.duration })` );
}

async function headerMore( page, { width, tag, check, engine } ) {
	const got = await page.evaluate( measureHeader, width );
	check( got[ 'search ring' ].includes( RING ), `K-1 ${ tag } the search field's ring is Indigo 300 (#7B84A0): ${ got[ 'search ring' ] }` );
	if ( width > 1000 ) {
		check( got[ 'tooltip under its control' ], `owner 29 Nov ${ tag } the header's tooltips sit under their controls, never on the strip` );
		check( got[ 'all categories icon' ] === `filled ${ INDIGO }`, `K-1 ${ tag } "All categories" carries the four filled Indigo squares: ${ got[ 'all categories icon' ] }` );
		check( got[ 'row shows every link' ], `K-1 ${ tag } the category row shows every link of the menu, no "More"` );
		// The mega menu: rows 48, 4 apart; it drops 8 px and fades in 320 ms; its columns follow 30 ms apart.
		await page.locator( '.mizzey-header__all' ).click();
		await page.waitForTimeout( 40 );
		const mega = await page.evaluate( () => {
			const root = document.getElementById( 'mizzey-mega' );
			const rows = [ ...root.querySelectorAll( '.mizzey-mega__row' ) ];
			const anim = root.getAnimations()[ 0 ];
			const frames = anim ? anim.effect.getKeyframes() : [];
			const delays = [ ...root.querySelectorAll( '.mizzey-mega__panel:not([hidden]) > *' ) ].map( ( el ) => ( el.getAnimations()[ 0 ] ? el.getAnimations()[ 0 ].effect.getTiming().delay : null ) );
			const inner = getComputedStyle( root.querySelector( '.mizzey-mega__inner' ) );
			return {
				height: rows[ 0 ] ? rows[ 0 ].getBoundingClientRect().height : null,
				pitch: rows[ 1 ] ? rows[ 1 ].getBoundingClientRect().top - rows[ 0 ].getBoundingClientRect().top : 52,
				top: parseFloat( inner.paddingTop ),
				duration: anim ? anim.effect.getTiming().duration : null,
				from: frames[ 0 ] ? `${ frames[ 0 ].opacity } ${ frames[ 0 ].transform }` : '',
				delays,
			};
		} );
		check( Math.abs( mega.height - 48 ) <= 1 && Math.abs( mega.pitch - 52 ) <= 1 && Math.abs( mega.top - 24 ) <= 1, `K-1 ${ tag } mega menu rows ${ mega.height } high, ${ mega.pitch } apart, ${ mega.top } under its top (board 48, 52, 24)` );
		check( mega.duration === 320 && /0 .*translateY\(-8px\)|0 .*matrix\(1, 0, 0, 1, 0, -8\)/.test( mega.from ), `K-1 ${ tag } the mega menu opens with an 8 px drop and a fade in 320 ms: ${ mega.duration } ${ mega.from }` );
		check( mega.delays.length > 0 && mega.delays[ 0 ] === 30 && ( mega.delays.length < 2 || mega.delays[ 1 ] === 60 ), `K-1 ${ tag } the mega menu's columns follow 30 ms apart: ${ JSON.stringify( mega.delays ) }` );
		// The page is dimmed under the mega menu; the announcement strip stays Indigo.
		const dimmed = await page.evaluate( () => {
			const strip = document.querySelector( '.mizzey-announcement' );
			const s = strip ? strip.getBoundingClientRect() : null;
			const hit = s && document.elementFromPoint( s.left + 8, s.top + s.height / 2 );
			const pill = [ ...document.querySelectorAll( '.mizzey-mega__photo-pill' ) ].find( ( e ) => e.getClientRects().length );
			return { strip: ! s || ( !! hit && !! hit.closest( '.mizzey-announcement' ) ), pill: pill ? getComputedStyle( pill ).fontWeight : '500' };
		} );
		check( dimmed.strip, `K-1 ${ tag } the mega menu's scrim leaves the announcement strip Indigo` );
		check( dimmed.pill === '500', `K-1 ${ tag } the mega menu's "New in" pill is medium (${ dimmed.pill })` );
		await page.keyboard.press( 'Escape' );
		await underlineSlides( page, { tag, check } );
	} else {
		check( got[ 'tab shadow' ].includes( '-2px 6px 2px' ) && got[ 'tab shadow' ].includes( '-1px 2px' ), `K-1 ${ tag } the tab bar casts level 2 upward: ${ got[ 'tab shadow' ] }` );
		check( got[ 'tab mark shown' ], `K-1 ${ tag } the active tab carries the orange i-dot` );
		// The chips: the menu's own order, 12 under the field and 12 over the row's foot, none cut at its top; the Arabic
		// strip 36 high (the owner, 28 and 29 November 2026).
		const chips = await page.evaluate( () => {
			const r = ( s ) => document.querySelector( s ).getBoundingClientRect();
			const row = document.querySelector( '.mizzey-header__chips' );
			if ( ! row ) {
				return null;
			}
			const chip = row.querySelector( '.mizzey-chip' ).getBoundingClientRect();
			const list = row.querySelector( 'ul' ).getBoundingClientRect();
			const strip = document.querySelector( '.mizzey-announcement' );
			return {
				over: Math.round( ( chip.top - r( '.mizzey-header__search' ).bottom ) * 2 ) / 2, under: Math.round( ( row.getBoundingClientRect().bottom - chip.bottom ) * 2 ) / 2,
				room: chip.top - list.top, hit: !! document.elementFromPoint( chip.left + chip.width / 2, chip.top + 1 ).closest( '.mizzey-chip' ), strip: strip ? strip.getBoundingClientRect().height : 36,
				words: [ ...row.querySelectorAll( '.mizzey-chip' ) ].map( ( c ) => c.textContent.trim() ),
				menu: [ ...document.querySelectorAll( '.mizzey-header__links > .mizzey-header__item, .mizzey-header__more-list > .mizzey-header__item' ) ].map( ( c ) => c.textContent.trim() ),
			};
		} );
		check( ! chips || ( chips.over === 12 && chips.under === 12 && chips.room >= 4 && chips.hit ), `owner 28 Nov ${ tag } the chips sit 12 under the field and 12 over the foot, none cut at its top: ${ JSON.stringify( chips && [ chips.over, chips.under, chips.room, chips.hit ] ) }` );
		check( ! chips || chips.words.join() === chips.menu.join(), `owner 28 Nov ${ tag } the chips are in the menu's own order, no link pulled first: ${ chips && chips.words.join( ', ' ) }` );
		check( ! chips || Math.abs( chips.strip - 36 ) <= 0.5, `K-1 ${ tag } the strip is 36 high: ${ chips && chips.strip }` );
		// A press shows on pointerdown, within 100 ms, before the finger lifts.
		const pressed = await page.evaluate( async () => {
			const scale = ( el ) => {
				const t = getComputedStyle( el ).transform;
				return t === 'none' ? 1 : Number( new DOMMatrix( t ).a.toFixed( 3 ) );
			};
			const out = {};
			for ( const [ name, sel ] of [ [ 'chip', '.mizzey-header__chips .mizzey-chip' ], [ 'tab', '.mizzey-tabbar__item' ] ] ) {
				const el = document.querySelector( sel );
				if ( ! el ) {
					out[ name ] = null;
					continue;
				}
				const box = el.getBoundingClientRect();
				el.dispatchEvent( new PointerEvent( 'pointerdown', { bubbles: true, cancelable: true, pointerType: 'touch', isPrimary: true, clientX: box.x + 4, clientY: box.y + 4 } ) );
				await new Promise( ( resolve ) => setTimeout( resolve, 100 ) );
				out[ name ] = scale( el );
				el.dispatchEvent( new PointerEvent( 'pointerup', { bubbles: true, pointerType: 'touch', isPrimary: true } ) );
			}
			return out;
		} );
		// The Categories tab (C1-Menus-Phone, 3): right under the header, whose chips step aside; tiles on the tint with
		// no shadow, three across, 116.7 wide; a row's tiles share its height and the rows are 4 apart.
		await page.locator( '.mizzey-tabbar__categories' ).click();
		await page.waitForTimeout( 300 );
		const cats = await page.evaluate( () => {
			const panel = document.getElementById( 'mizzey-categories' );
			const head = document.querySelector( '.mizzey-header' ).getBoundingClientRect();
			const items = [ ...panel.querySelectorAll( '.mizzey-categories__item' ) ].map( ( e ) => e.getBoundingClientRect() );
			const tile = panel.querySelector( '.mizzey-categories__tile' );
			const chips = document.querySelector( '.mizzey-header__chips' );
			return {
				under: Math.round( panel.getBoundingClientRect().top - head.bottom ), chips: chips ? getComputedStyle( chips ).display : 'none',
				tile: [ getComputedStyle( tile ).backgroundColor, getComputedStyle( tile ).boxShadow ], width: items[ 0 ] ? Math.round( items[ 0 ].width * 10 ) / 10 : 0,
				pitch: items[ 3 ] ? Math.round( items[ 3 ].top - items[ 0 ].bottom ) : 4, same: items.length < 3 || Math.abs( items[ 0 ].height - items[ 1 ].height ) < 1,
			};
		} );
		check( cats.under === 0 && cats.chips === 'none' && cats.tile[ 0 ] === 'rgb(238, 241, 250)' && cats.tile[ 1 ] === 'none' && Math.abs( cats.width - 116.7 ) <= 1 && cats.pitch === 4 && cats.same, `K-1 ${ tag } the Categories tab as drawn (${ JSON.stringify( cats ) })` );
		await page.locator( '.mizzey-tabbar__categories' ).click();
		await page.waitForTimeout( 200 );
		check( pressed.chip !== null && pressed.chip < 1 && pressed.tab < 1, `K-1 ${ tag } a press shows within 100 ms of the finger going down (chip ${ pressed.chip }, tab ${ pressed.tab })` );
	}
	// The sticky header: past 200 px going down the strip (and the chips) slide away, the header row stays; going up
	// they return.
	// A long page (a sticky header stays inside its parent, the page's blocks).
	await page.evaluate( () => {
		( document.querySelector( '.wp-site-blocks' ) || document.body ).style.minHeight = '4000px';
	} );
	await page.evaluate( () => window.scrollTo( 0, 300 ) );
	await page.waitForTimeout( 100 );
	await page.evaluate( () => window.scrollTo( 0, 900 ) );
	await page.waitForTimeout( 500 );
	const down = await page.evaluate( () => {
		const bar = document.querySelector( '.mizzey-header__bar' ).getBoundingClientRect();
		const strip = document.querySelector( '.mizzey-announcement' );
		const chips = document.querySelector( '.mizzey-header__chips' );
		return { bar: Math.round( bar.top ), strip: strip ? Math.round( strip.getBoundingClientRect().bottom ) : 0, chips: chips ? getComputedStyle( chips ).visibility : 'none' };
	} );
	check( down.bar === 0 && down.strip <= 0 && down.chips !== 'visible', `K-1 ${ tag } scrolled down, the header row stays at the top and the strip and chips are away: ${ JSON.stringify( down ) }` );
	await page.evaluate( () => window.scrollTo( 0, 700 ) );
	await page.waitForTimeout( 500 );
	const up = await page.evaluate( () => {
		const strip = document.querySelector( '.mizzey-announcement' );
		return { strip: strip ? Math.round( strip.getBoundingClientRect().top ) : 0, part: Math.round( document.querySelector( '.mizzey-header' ).closest( '.wp-block-template-part' ).getBoundingClientRect().top ) };
	} );
	check( up.strip === 0 && up.part === 0, `K-1 ${ tag } scrolling up, the strip comes back above the header row: ${ JSON.stringify( up ) }` );
	// The page change, in place in every engine (specs/071 FR-001, FR-002): from the home page a category link of the row;
	// the old page goes out in 120 ms and the new one comes in over 320 ms after 80, as the root's view transition. WebKit
	// draws it on the content region itself (swap.js): a quick page comes in when the old one is out; a page slow enough
	// for the loading look (300 ms) comes in after 80 under the placeholder, which goes out in 120.
	if ( width > 1000 ) {
		await page.evaluate( () => window.scrollTo( 0, 0 ) );
		const change = await page.context().newPage();
		await load( change, page.url() );
		await change.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState, null, { timeout: 30000 } );
		let documents = 0;
		change.on( 'request', ( request ) => request.isNavigationRequest() && request.frame() === change.mainFrame() && documents++ );
		await change.evaluate( () => {
			window.__mizzeyDrawn = [];
			const seen = new WeakSet();
			const note = ( animation ) => {
				const effect = animation.effect || {};
				const pseudo = String( effect.pseudoElement || '' );
				const on = effect.target;
				const target = pseudo || ( on && ( 'MAIN' === on.tagName ? 'main' : on.parentElement === document.body && /-skeleton( |$)/.test( on.className ) ? 'placeholder' : '' ) ) || '';
				if ( ( [ 'main', 'placeholder' ].includes( target ) || target.includes( '(root)' ) ) && ! seen.has( animation ) ) {
					seen.add( animation );
					const timing = effect.getTiming();
					window.__mizzeyDrawn.push( `${ target }:${ Math.round( timing.duration ) }+${ Math.round( timing.delay ) }` );
				}
			};
			const look = () => {
				document.getAnimations().forEach( note );
				requestAnimationFrame( look );
			};
			// One a script starts is noted at its start: a fade of 120 ms can pass between two frames of a busy page.
			const { animate } = Element.prototype;
			Element.prototype.animate = function ( ...how ) {
				const animation = animate.apply( this, how );
				note( animation );
				return animation;
			};
			requestAnimationFrame( look );
		} );
		const from = change.url();
		await change.locator( '.mizzey-header__links a[href*="product-category"]' ).first().click();
		await change.waitForURL( ( url ) => url.href !== from, { timeout: 30000 } );
		await change.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState, null, { timeout: 30000 } );
		await change.waitForTimeout( 800 );
		const drawn = await change.evaluate( () => window.__mizzeyDrawn || [] );
		const ways = 'webkit' === engine
			? [ [ 'main:120+0', 'main:320+0' ], [ 'placeholder:120+0', 'main:320+80' ] ]
			: [ [ '::view-transition-old(root):120+0', '::view-transition-new(root):320+80' ] ];
		check( 0 === documents && ways.some( ( way ) => way.every( ( one ) => drawn.includes( one ) ) ), `K-1 ${ tag } changing pages draws the transition in place, with no page load (${ documents } loads; ${ drawn.join( ', ' ) || 'no animation' })` );
		await change.close();
	}
}

/* ---- The home page's states and motion ----------------------------------------------------------------------- */

function homeMore( got, { width, tag, check } ) {
	check( /^25% 700$/.test( String( got[ 'deals figure bold' ] ) ), `K-1 ${ tag } the deals line carries "25%" in bold: ${ got[ 'deals figure bold' ] }` );
	check( got[ 'deals corner tags' ] === 0, `K-1 ${ tag } the deals band's cards carry no corner tag: ${ got[ 'deals corner tags' ] }` );
	check( got[ 'collection chevron colour' ] === INDIGO, `K-1 ${ tag } the collection tile's chevron is Royal Indigo: ${ got[ 'collection chevron colour' ] }` );
	check( got[ 'zz still once the photo is in' ], `K-1 ${ tag } the hero's ZZ stops breathing once its photo is in` );
	check( got[ 'page glows' ] === 2, `K-1 ${ tag } the page carries its two soft glows: ${ got[ 'page glows' ] }` );
	if ( width > 1000 ) {
		check( got[ 'trust line link' ] === `${ INDIGO } underline`, `K-1 ${ tag } the trust strip's second lines are underlined Royal Indigo links: ${ got[ 'trust line link' ] }` );
	}
}

async function heroMotion( page, { width, tag, check } ) {
	if ( ! await page.locator( '.mizzey-hero--slider' ).count() ) {
		check( false, `K-1 ${ tag } a hero slider to watch` );
		return;
	}
	await page.evaluate( () => window.scrollTo( 0, 0 ) );
	if ( width > 1000 ) {
		const prev = await page.evaluate( () => {
			const arrow = document.querySelector( '.mizzey-hero__arrow' );
			return {
				first: document.querySelector( '.mizzey-hero__slide.is-active' ).dataset.index === '0',
				look: [ arrow.getAttribute( 'aria-disabled' ), getComputedStyle( arrow ).backgroundColor, getComputedStyle( arrow ).boxShadow ].join( ' ' ),
			};
		} );
		check( ! prev.first || prev.look === 'true rgb(238, 241, 250) none', `owner 29 Nov ${ tag } "Previous" is dimmed on the first slide: ${ prev.look }` );
		await page.mouse.move( 2, 890 );
		await page.locator( '.mizzey-hero__arrow' ).last().click();
		await page.mouse.move( 2, 890 );
	} else {
		await page.waitForFunction( () => document.querySelector( '.mizzey-hero' ).classList.contains( 'is-arriving' ), null, { timeout: 9000 } );
	}
	await page.waitForTimeout( 30 );
	const seen = await page.evaluate( () => {
		const hero = document.querySelector( '.mizzey-hero' );
		const ghost = hero.querySelector( '.mizzey-hero__slide.is-leaving' );
		const active = hero.querySelector( '.mizzey-hero__slide.is-active' );
		const image = active.querySelector( '.mizzey-hero__image' );
		const words = [ ...active.querySelectorAll( '.mizzey-hero__panel > *' ) ];
		const track = hero.querySelector( '.mizzey-hero__track' );
		const timing = ( el ) => ( el && el.getAnimations()[ 0 ] ? el.getAnimations()[ 0 ].effect.getTiming() : null );
		const frames = ( el ) => ( el && el.getAnimations()[ 0 ] ? el.getAnimations()[ 0 ].effect.getKeyframes() : [] );
		return {
			ghost: ghost ? timing( ghost ).duration : null,
			ghostTo: ghost ? String( frames( ghost ).pop().opacity ) : null,
			image: timing( image ) ? timing( image ).duration : null,
			// The photo arrives by the translate property, so the Arabic mirror (its transform) holds meanwhile.
			imageFrom: frames( image )[ 0 ] ? String( frames( image )[ 0 ].translate ) : '',
			imageMirror: new DOMMatrixReadOnly( getComputedStyle( image ).transform ).a,
			rtl: 'rtl' === getComputedStyle( hero ).direction,
			delays: words.map( ( w ) => ( timing( w ) ? timing( w ).delay : null ) ),
			atSlide: Math.round( Math.abs( track.scrollLeft ) / track.clientWidth * 100 ) / 100,
			previous: hero.querySelector( '.mizzey-hero__arrow' ).getAttribute( 'aria-disabled' ),
		};
	} );
	check( seen.ghost === 320 && seen.ghostTo === '0', `K-1 ${ tag } the hero cross-fades: the outgoing slide fades out over 320 ms (${ seen.ghost }, to ${ seen.ghostTo })` );
	check( seen.image === 450 && ( seen.rtl ? /^-24px( 0px)?$/ : /^24px( 0px)?$/ ).test( seen.imageFrom ), `K-1 ${ tag } the incoming image moves 24 px to rest in 450 ms: ${ seen.image } ${ seen.imageFrom }` );
	check( seen.imageMirror === ( seen.rtl ? -1 : 1 ), `K-1 ${ tag } the hero's photo is ${ seen.rtl ? 'mirrored, as C1-Home-Phone-Arabic draws it' : 'as uploaded' }, while it arrives too: ${ seen.imageMirror }` );
	check( [ 100, 160, 220 ].every( ( delay ) => seen.delays.includes( delay ) ), `K-1 ${ tag } the slide's words arrive 100 ms after its image, 60 ms apart (C1-Motion-Playground): ${ JSON.stringify( seen.delays ) }` );
	check( seen.previous === 'false', `owner 29 Nov ${ tag } "Previous" is live past the first slide: ${ seen.previous }` );
	check( Number.isInteger( seen.atSlide ), `K-1 ${ tag } the row stands at the incoming slide at once, nothing travels: ${ seen.atSlide }` );
}

/**
 * One slide of the hero is seen at any moment, at any width (the owner, 29 November 2026, evening): at rest and while it
 * changes no painted slide stands anywhere but in the hero's own window, which keeps the content edge; the outgoing
 * words are gone before any incoming word shows; the incoming photo covers its window while it settles; a title of one
 * line is one line high and its line follows it; the button stands in one place on every slide. Reduced motion: instant.
 */
async function oneSlide( pw, urls, check ) {
	for ( const [ engine, width ] of [ [ 'chromium', 390 ], [ 'chromium', 1024 ], [ 'chromium', 1440 ], [ 'chromium', 1920 ], [ 'chromium', 2560 ], [ 'webkit', 390 ], [ 'webkit', 1920 ] ] ) {
		for ( const lang of [ 'en', 'ar' ] ) {
			const tag = `[${ engine } ${ lang } ${ width }]`;
			const { browser, ctx } = await contexts( pw, engine, width );
			try {
				if ( urls.consent ) {
					await ctx.addCookies( [ { name: urls.consent.name, value: urls.consent.value, url: new URL( urls[ lang ] ).origin } ] );
				}
				const page = await ctx.newPage();
				await page.setViewportSize( { width, height: width < 600 ? 844 : 900 } );
				await load( page, urls[ lang ] );
				await page.evaluate( () => {
					window.scrollTo( 0, 0 );
					if ( ! document.querySelector( '.mizzey-hero' ).classList.contains( 'is-paused' ) ) {
						document.querySelector( '.mizzey-hero__pause' ).click();
					}
				} );
				const rest = await page.evaluate( oneSlideSeen );
				const edge = width < 1024 ? 0 : Math.max( 32, Math.min( 84, ( width - 1272 ) / 2 ) );
				const side = width < 1024 ? 0 : Math.max( edge, ( width - 1272 ) / 2 );
				check( rest.beside.length === 0 && rest.clips === 'hidden' && Math.abs( rest.start - side ) <= 1 && Math.abs( rest.end - side ) <= 1, `owner 29 Nov ${ tag } at rest one slide is seen, on the content edge (${ side }): ${ JSON.stringify( rest ) }` );
				const copy = await page.evaluate( () => [ ...document.querySelectorAll( '.mizzey-hero__slide' ) ].map( ( slide ) => {
					const title = slide.querySelector( '.mizzey-hero__title' );
					const line = slide.querySelector( '.mizzey-hero__line' );
					const button = slide.querySelector( '.mizzey-hero__button' );
					const range = document.createRange();
					range.selectNodeContents( title );
					const lines = new Set( [ ...range.getClientRects() ].map( ( r ) => Math.round( r.top ) ) ).size;
					return {
						empty: Math.round( title.getBoundingClientRect().height / parseFloat( getComputedStyle( title ).lineHeight ) ) - Math.min( 2, lines ),
						gap: line ? Math.round( line.getBoundingClientRect().top - title.getBoundingClientRect().bottom ) : null,
						foot: button ? Math.round( slide.getBoundingClientRect().bottom - button.getBoundingClientRect().bottom ) : null,
					};
				} ) );
				const gap = width < 1024 ? 8 : 16;
				check( copy.every( ( s ) => s.empty <= 0 && ( s.gap === null || s.gap === gap ) ), `owner 29 Nov ${ tag } no empty line under a headline, its line ${ gap } under it: ${ JSON.stringify( copy ) }` );
				check( copy.every( ( s ) => s.foot === null || s.foot === ( width < 1024 ? 44 : 48 ) ), `owner 29 Nov ${ tag } the button stands at the board's place on every slide: ${ copy.map( ( s ) => s.foot ) }` );
				for ( const t of [ 0, 60, 99, 120, 200, 300 ] ) {
					const seen = await page.evaluate( ( at ) => {
						document.querySelector( '.mizzey-hero__arrow[data-step="1"]' ).click();
						document.querySelector( '.mizzey-hero' ).getAnimations( { subtree: true } ).forEach( ( a ) => {
							a.pause();
							a.currentTime = at;
						} );
					}, t ).then( () => page.evaluate( oneSlideSeen ) );
					check( seen.beside.length === 0 && seen.leaving, `owner 29 Nov ${ tag } ${ t } ms into the change one slide is seen, the outgoing one over it: ${ JSON.stringify( seen ) }` );
					check( seen.out < 0.02 || seen.in < 0.02, `owner 29 Nov ${ tag } ${ t } ms into the change two slides' words are never read together: outgoing ${ seen.out }, incoming ${ seen.in }` );
					check( seen.covered, `owner 29 Nov ${ tag } ${ t } ms into the change the incoming photo covers its window` );
					await page.evaluate( () => document.querySelector( '.mizzey-hero' ).getAnimations( { subtree: true } ).forEach( ( a ) => Number.isFinite( a.effect.getComputedTiming().endTime ) && a.finish() ) );
					await page.waitForTimeout( 350 );
				}
				check( ! await page.locator( '.mizzey-hero__slide.is-leaving' ).count(), `owner 29 Nov ${ tag } after the change the outgoing slide is back in its place` );
				const still = await ctx.newPage();
				await still.setViewportSize( { width, height: width < 600 ? 844 : 900 } );
				await still.emulateMedia( { reducedMotion: 'reduce' } );
				await load( still, urls[ lang ], { reveal: false } );
				await still.evaluate( () => document.querySelector( '.mizzey-hero__arrow[data-step="1"]' ).click() );
				const calm = await still.evaluate( oneSlideSeen );
				check( calm.beside.length === 0 && ! calm.leaving && calm.in === 1, `owner 29 Nov ${ tag } under reduced motion the next slide is there at once: ${ JSON.stringify( calm ) }` );
			} catch ( error ) {
				check( false, `owner 29 Nov ${ tag } the hero: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
			} finally {
				await browser.close();
			}
		}
	}
}

/** A page with the cookie question answered, or not. */
async function visit( pw, urls, engine, width, lang, { asked = false } = {} ) {
	const { browser, ctx } = await contexts( pw, engine, width );
	if ( urls.consent && ! asked ) {
		await ctx.addCookies( [ { name: urls.consent.name, value: urls.consent.value, url: new URL( urls[ lang ] ).origin } ] );
	}
	const page = await ctx.newPage();
	await page.setViewportSize( { width, height: width < 600 ? 844 : 900 } );
	return { browser, page };
}

/**
 * Every block of every page shares one content edge (the owner, 29 November 2026, at a screen 2000 wide): at 1280, 1440,
 * 1920, 2000 and 2560, in both languages, against the header's inner edge. A block is the first thing on the way into
 * the page that is narrower than the screen (a ground that runs to the screen's edges is looked into): it starts on the
 * edge, or stands centred between the two, and nothing in it reaches past either. A row's scroller keeps 8 of room for
 * its cards' shadow, and WooCommerce's own grid pads its cells 8. The footer keeps the same edge (its drawn ZZ aside).
 */
async function pageEdges( pw, urls, check ) {
	for ( const lang of [ 'en', 'ar' ] ) {
		const { browser, page } = await visit( pw, urls, 'chromium', 1440, lang );
		try {
			for ( const [ name, url ] of Object.entries( { home: urls[ lang ], ...( urls.edges || urls.pages )[ lang ] } ) ) {
				await load( page, url, { reveal: false } );
				for ( const width of [ 1280, 1440, 1920, 2000, 2560 ] ) {
					await page.setViewportSize( { width, height: 900 } );
					await page.waitForTimeout( 150 );
					const seen = await page.evaluate( () => {
						const screen = document.documentElement.clientWidth;
						const rtl = getComputedStyle( document.documentElement ).direction === 'rtl';
						const top = document.querySelector( '.mizzey-header__top' );
						const box = top.getBoundingClientRect();
						const pad = getComputedStyle( top );
						const left = box.left + parseFloat( pad.paddingLeft );
						const right = box.right - parseFloat( pad.paddingRight );
						const out = new Set();
						let blocks = 0;
						const say = ( el, r, what ) => out.add( `${ what } ${ el.tagName.toLowerCase() }.${ String( el.className ).split( ' ' ).slice( 0, 2 ).join( '.' ) } ${ Math.round( r.left ) }..${ Math.round( screen - r.right ) }` );
						const walk = ( list, inside ) => list.forEach( ( el ) => {
							const cs = getComputedStyle( el );
							const r = el.getBoundingClientRect();
							if ( cs.display === 'none' || cs.visibility === 'hidden' || cs.position === 'fixed' || el.matches( 'script, style, template, dialog, [popover], .screen-reader-text, .mizzey-visually-hidden' ) || ( cs.position === 'absolute' && el.getAttribute( 'aria-hidden' ) === 'true' ) || r.width < 2 || r.height < 4 ) {
								return;
							}
							if ( ! inside && r.left <= 1 && r.right >= screen - 1 ) {
								// A ground across the screen: what stands in it is what keeps the edge.
								walk( [ ...el.children ], false );
								return;
							}
							const room = el.matches( '.mizzey-products__list, .wc-block-grid__products, .wc-block-grid__product' ) ? 9 : 1;
							if ( r.left < left - room || r.right > right + room ) {
								say( el, r, 'outside' );
								return;
							}
							if ( ! inside && ! [ 'absolute' ].includes( cs.position ) ) {
								blocks++;
								const start = rtl ? right - r.right : r.left - left;
								if ( Math.abs( start ) > room && Math.abs( ( r.left - left ) - ( right - r.right ) ) > 2 ) {
									say( el, r, 'starts inside' );
								}
							}
							// What scrolls sideways, or clips, shows only what its own box holds.
							if ( cs.overflowX === 'visible' ) {
								walk( [ ...el.children ], true );
							}
						} );
						const root = document.querySelector( '.wp-site-blocks' ) || document.body;
						walk( [ ...root.children ].filter( ( el ) => ! el.matches( 'header.wp-block-template-part' ) ), false );
						return { left: Math.round( left ), right: Math.round( screen - right ), blocks, out: [ ...out ].slice( 0, 6 ) };
					} );
					const want = Math.max( ( width - 1272 ) / 2, Math.min( 84, Math.max( 32, ( width - 1272 ) / 2 ) ) );
					check( seen.left === want && seen.right === want && seen.blocks > 1 && seen.out.length === 0, `owner 29 Nov [${ lang } ${ width }] ${ name }: every block on the one content edge, ${ want } from the screen's (${ JSON.stringify( seen ) })` );
				}
			}
			// Between the phone and the desktop the header's field stands on the content's edge too, and at the narrowest
			// desktop the footer's number, which never breaks, stays inside it.
			await load( page, urls[ lang ], { reveal: false } );
			for ( const [ width, edge ] of [ [ 390, 16 ], [ 600, 24 ], [ 1023, 24 ], [ 1024, 32 ] ] ) {
				await page.setViewportSize( { width, height: 900 } );
				await page.waitForTimeout( 150 );
				const seen = await page.evaluate( () => {
					const screen = document.documentElement.clientWidth;
					const gaps = ( el ) => {
						const r = el.getBoundingClientRect();
						return [ Math.round( r.left ), Math.round( screen - r.right ) ];
					};
					return { field: screen < 1024 ? gaps( document.querySelector( '.mizzey-header__search' ) ) : null, numbers: [ ...document.querySelectorAll( '.mizzey-footer__ltr' ) ].map( gaps ) };
				} );
				check( ( ! seen.field || seen.field.every( ( gap ) => gap === edge ) ) && seen.numbers.every( ( gaps ) => Math.min( ...gaps ) >= edge ), `one content edge [${ lang } ${ width }]: the header's field on it and the footer's number inside it, ${ edge } from the screen's (${ JSON.stringify( seen ) })` );
			}
		} catch ( error ) {
			check( false, `owner 29 Nov [${ lang }] the content edge: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
		} finally {
			await browser.close();
		}
	}
}

/**
 * No browser highlight over a tapped control, and a pressed look of its own on every one (the owner, 29 November 2026):
 * at 390 every link, button, label of a choice and option of the home page and the pages given (their drawers, menus
 * and panels included) has a transparent tap highlight, and is drawn differently while it is pressed; nothing stays
 * after. What draws its press by :active alone is named here.
 */
async function pressed( pw, urls, check ) {
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		for ( const lang of [ 'en', 'ar' ] ) {
			const { browser, page } = await visit( pw, urls, engine, 390, lang );
			try {
				const pages = Object.entries( { home: urls[ lang ], ...urls.pages[ lang ] } ).filter( ( [ name ] ) => [ 'home', 'category', 'product', 'search' ].includes( name ) );
				for ( const [ name, url ] of pages ) {
					await load( page, url, { reveal: false } );
					const got = await page.evaluate( () => {
						const own = '.mizzey-card a, .mizzey-card button, .mizzey-hero__pause, .mizzey-listing__tool, .mizzey-minicart .mizzey-stepper__button';
						const look = ( el ) => [ null, '::before', '::after' ].map( ( part ) => {
							const cs = getComputedStyle( el, part );
							return [ cs.scale, cs.transform, cs.opacity, cs.backgroundColor, cs.boxShadow, cs.filter ].join( '|' );
						} ).join( '/' );
						const style = document.createElement( 'style' );
						style.textContent = '*, ::before, ::after { transition: none !important; animation: none !important; }';
						document.head.append( style );
						const [ lit, plain, left ] = [ new Set(), new Set(), new Set() ];
						let seen = 0;
						document.querySelectorAll( 'a[href], button, input, select, textarea, label, summary, [role="button"], [role="option"], [role="tab"]' ).forEach( ( el ) => {
							seen++;
							const what = `${ el.tagName.toLowerCase() }.${ String( el.className ).split( ' ' ).slice( 0, 2 ).join( '.' ) }`;
							const highlight = getComputedStyle( el ).getPropertyValue( '-webkit-tap-highlight-color' );
							if ( highlight && ! /transparent|rgba\(0, 0, 0, 0\)/.test( highlight ) ) {
								lit.add( `${ what } ${ highlight }` );
							}
							const choice = el.matches( 'label' ) && el.querySelector( 'input[type="checkbox"], input[type="radio"]' );
							if ( ! ( choice || el.matches( 'a[href], button, summary, [role="option"]' ) ) || el.matches( own ) || el.matches( ':disabled, [aria-disabled="true"], #wpadminbar *' ) ) {
								return;
							}
							const before = look( el );
							el.classList.add( 'is-pressed' );
							const during = look( el );
							el.classList.remove( 'is-pressed' );
							if ( before === during ) {
								plain.add( what );
							} else if ( look( el ) !== before ) {
								left.add( what );
							}
						} );
						// A region that takes the focus only to be read out shows no ring, even for the keyboard.
						const ringed = [ ...document.querySelectorAll( ':is(h1, h2, h3, p, div, section, dialog)[tabindex="-1"]' ) ].filter( ( el ) => {
							el.focus( { focusVisible: true, preventScroll: true } );
							return document.activeElement === el && getComputedStyle( el ).outlineStyle !== 'none';
						} ).map( ( el ) => String( el.className ).slice( 0, 40 ) );
						style.remove();
						return { ringed, seen, lit: [ ...lit ].slice( 0, 5 ), plain: [ ...plain ].slice( 0, 8 ), left: [ ...left ].slice( 0, 5 ) };
					} );
					check( got.seen > 40 && got.lit.length === 0, `owner 29 Nov [${ engine } ${ lang } 390] ${ name }: no browser tap highlight on any of ${ got.seen } controls (${ got.lit })` );
					check( got.plain.length === 0, `owner 29 Nov [${ engine } ${ lang } 390] ${ name }: every control answers a press with its own look (${ got.plain })` );
					check( got.left.length === 0, `owner 29 Nov [${ engine } ${ lang } 390] ${ name }: nothing stays after the press (${ got.left })` );
					check( got.ringed.length === 0, `owner 29 Nov [${ engine } ${ lang } 390] ${ name }: no ring around a region focused to be read out (${ got.ringed })` );
				}
			} catch ( error ) {
				check( false, `owner 29 Nov [${ engine } ${ lang } 390] presses: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
			} finally {
				await browser.close();
			}
		}
	}
}

/**
 * The bars at a phone's foot (the owner, 29 November 2026): the tab bar 72 and the product page's buy bar 80, their top
 * corners 20 and the bottom ones square, at 320, 360, 390 and 430; behind the corners the page or the footer, never a
 * white square; the cookie bar above them, and the page's last line clear of both.
 */
async function bottomBars( pw, urls, check ) {
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		for ( const lang of [ 'en', 'ar' ] ) {
			for ( const asked of [ false, true ] ) {
				const { browser, page } = await visit( pw, urls, engine, 390, lang, { asked } );
				try {
					if ( asked ) {
						// The footer's room is there with the bar, before any of the page's modules has come.
						await page.setViewportSize( { width: 360, height: 844 } );
						const slow = async ( route ) => {
							await new Promise( ( r ) => setTimeout( r, 3000 ) );
							await route.continue().catch( () => {} );
						};
						await page.route( /(site-parts|interactivity)[^/]*\.js/, slow );
						await page.goto( urls[ lang ], { waitUntil: 'commit', timeout: TIMEOUT } );
						await page.waitForFunction( () => document.querySelector( '.mizzey-consent:not([hidden])' ) && document.querySelector( '.mizzey-footer' ), null, { timeout: TIMEOUT } );
						const early = await page.evaluate( () => {
							const reach = innerHeight - document.querySelector( '.mizzey-consent' ).getBoundingClientRect().top;
							return [ Math.round( reach ), Math.round( parseFloat( getComputedStyle( document.body ).getPropertyValue( '--mizzey-consent-space' ) ) || 0 ) ];
						} );
						check( Math.abs( early[ 0 ] - early[ 1 ] ) <= 1, `owner 29 Nov [${ engine } ${ lang } 360] the footer's room under the cookie bar is there as the bar shows (${ early })` );
						await page.unroute( /(site-parts|interactivity)[^/]*\.js/ );
					}
					for ( const [ what, url, sel, height ] of [ [ 'tab bar', urls[ lang ], '.mizzey-tabbar', 72 ], [ 'buy bar', urls.pages[ lang ].product, '.mizzey-buy-bar', 80 ] ] ) {
						await load( page, url, { reveal: false } );
						for ( const width of asked ? [ 360, 390 ] : [ 320, 360, 390, 430 ] ) {
							await page.setViewportSize( { width, height: 844 } );
							// To the page's end, which moves away while photos come in.
							for ( let i = 0, end = false; i < 12 && ! ( end && i > 2 ); i++ ) {
								await page.evaluate( () => window.scrollTo( 0, document.documentElement.scrollHeight ) );
								await page.waitForTimeout( 400 );
								end = await page.evaluate( () => window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 1 );
							}
							const got = await page.evaluate( ( s ) => {
								const bar = document.querySelector( s );
								const r = bar.getBoundingClientRect();
								const cs = getComputedStyle( bar );
								const consent = document.querySelector( '.mizzey-consent:not([hidden])' );
								const c = consent ? consent.getBoundingClientRect() : null;
								const last = [ ...document.querySelectorAll( '.mizzey-footer__foot p' ) ].pop().getBoundingClientRect();
								// What the screen's corner points show behind the bar.
								const under = [ 1, window.innerWidth - 2 ].map( ( x ) => document.elementsFromPoint( x, r.top + 1 ).find( ( el ) => ! bar.contains( el ) && ! el.closest( '.mizzey-consent' ) ) );
								return { height: Math.round( r.height ), foot: Math.round( window.innerHeight - r.bottom ), corners: [ cs.borderTopLeftRadius, cs.borderTopRightRadius, cs.borderBottomLeftRadius, cs.borderBottomRightRadius ].join( ' ' ), shadow: cs.boxShadow.includes( '-2px 6px 2px' ), over: c ? Math.round( r.top - c.bottom ) : null, clear: Math.round( ( c ? c.top : r.top ) - last.bottom ), under: under.map( ( el ) => !! el && !! el.closest( '.mizzey-footer' ) ) };
							}, sel );
							const tag = `[${ engine } ${ lang } ${ width }${ asked ? ', the cookie bar open' : '' }]`;
							check( got.height === height && got.foot === 0 && got.corners === '20px 20px 0px 0px' && got.shadow, `owner 29 Nov ${ tag } the ${ what }: ${ height } high at the screen's foot, its top corners 20, the bottom square, its shadow upward (${ JSON.stringify( got ) })` );
							check( got.under.every( Boolean ), `owner 29 Nov ${ tag } the ${ what }: the footer shows behind its corners` );
							check( got.clear >= 0 && ( ! asked || got.over >= 8 ), `owner 29 Nov ${ tag } the ${ what }: the page's last line scrolls clear of it${ asked ? ', the cookie bar stands over it' : '' } (${ got.clear }, ${ got.over })` );
						}
					}
				} catch ( error ) {
					check( false, `owner 29 Nov [${ engine } ${ lang }] the bottom bars: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
				} finally {
					await browser.close();
				}
			}
		}
	}
}

/**
 * The home page's rows (the owner, 29 November 2026): a price and the "+" beside it keep 5 or more from each other on
 * every width from 1024, 4 on a phone, no four-digit price stepped down (one with piasters may be); a collection's name
 * is whole on its tile in the phone's row, and the next tile peeks.
 */
async function rowNumbers( pw, urls, check ) {
	for ( const lang of [ 'en', 'ar' ] ) {
		const { browser, page } = await visit( pw, urls, 'chromium', 1440, lang );
		try {
			await load( page, urls[ lang ] );
			for ( const width of [ 1920, 1440, 1280, 1024, 390 ] ) {
				await page.setViewportSize( { width, height: 900 } );
				await page.waitForTimeout( 500 );
				const bad = await page.evaluate( ( least ) => [ ...document.querySelectorAll( '.mizzey-products--rail .mizzey-card:not(.mizzey-card--skeleton)' ) ].map( ( card ) => {
					const price = card.querySelector( '.mizzey-card__price' );
					const action = card.querySelector( '.mizzey-card__action' );
					if ( ! price || ! action ) {
						return '';
					}
					const range = document.createRange();
					range.selectNodeContents( price );
					const p = range.getBoundingClientRect();
					const a = action.getBoundingClientRect();
					const gap = Math.max( a.left - p.right, p.left - a.right );
					const long = /\.\d/.test( price.textContent ) || price.textContent.replace( /\D/g, '' ).length > 4;
					const step = card.classList.contains( 'is-price-step' );
					return gap < ( long ? 3.5 : least ) || ( step && ! long ) ? `${ price.textContent.trim() } ${ Math.round( gap * 10 ) / 10 }${ step ? ' stepped' : '' } in ${ card.offsetWidth }` : '';
				} ).filter( Boolean ), width < 1024 ? 4 : 5 );
				check( bad.length === 0, `owner 29 Nov [${ lang } ${ width }] every price ${ width < 1024 ? 4 : 5 } or more from the "+", none of four digits stepped down (${ bad.slice( 0, 3 ) })` );
			}
			const tiles = await page.evaluate( () => [ ...document.querySelectorAll( '.mizzey-collections--slides .mizzey-collections__link' ) ].map( ( link ) => {
				const text = link.querySelector( '.mizzey-collections__text' );
				const r = link.getBoundingClientRect();
				const pill = link.querySelector( '.mizzey-collections__name' ).getBoundingClientRect();
				const lines = Math.round( text.clientHeight / parseFloat( getComputedStyle( text ).lineHeight ) );
				return { name: text.textContent.trim(), cut: text.scrollWidth > text.clientWidth || text.scrollHeight > text.clientHeight + 1, lines, pill: pill.height, inside: pill.left >= r.left + 7.5 && pill.right <= r.right - 7.5, width: Math.round( r.width ), peeks: ( r.left < window.innerWidth && r.right > window.innerWidth ) || ( r.left < 0 && r.right > 0 ) };
			} ) );
			// A name longer than the pill of a 168 tile holds (120) goes on to a second line: none is shortened.
			check( ! tiles.length || ( tiles.every( ( t ) => ! t.cut && t.inside && ( t.lines === 1 ? t.pill === 36 : t.lines === 2 ) ) && tiles.some( ( t ) => t.peeks ) && tiles[ 0 ].width === 168 ), `owner 29 Nov [${ lang } 390] a collection's name is whole on its tile, and the next tile peeks (${ JSON.stringify( tiles.slice( 0, 4 ) ) })` );
		} catch ( error ) {
			check( false, `owner 29 Nov [${ lang }] the rows: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
		} finally {
			await browser.close();
		}
	}
}

/** What of the hero is painted, and where (run in the page). */
function oneSlideSeen() {
	const box = ( el ) => el.getBoundingClientRect();
	const view = box( document.querySelector( '.mizzey-hero__viewport' ) );
	const slides = [ ...document.querySelectorAll( '.mizzey-hero__slide' ) ];
	const words = ( slide ) => ( slide ? Math.max( ...[ ...slide.querySelectorAll( '.mizzey-hero__panel > *' ) ].filter( ( el ) => el.offsetWidth ).map( ( el ) => Number( getComputedStyle( el ).opacity ) ) ) : 0 );
	const active = slides.find( ( slide ) => slide.classList.contains( 'is-active' ) );
	const leaving = slides.find( ( slide ) => slide.classList.contains( 'is-leaving' ) );
	const image = active.querySelector( '.mizzey-hero__image' );
	// A painted slide inside the window, or anywhere on the screen past it, that is not the window's own.
	const beside = slides.filter( ( slide ) => {
		const r = box( slide );
		const shown = getComputedStyle( slide ).visibility !== 'hidden';
		return shown && slide !== active && slide !== leaving && Math.min( r.right, view.right ) - Math.max( r.left, view.left ) > 0.01;
	} ).concat( [ active, leaving ].filter( ( slide ) => slide && ( Math.abs( box( slide ).left - view.left ) > 1 || Math.abs( box( slide ).right - view.right ) > 1 ) ) );
	return {
		beside: beside.map( ( slide ) => slide.dataset.index ),
		start: Math.round( view.left ), end: Math.round( document.documentElement.clientWidth - view.right ),
		clips: getComputedStyle( document.querySelector( '.mizzey-hero__viewport' ) ).overflowX,
		leaving: !! leaving, out: words( leaving ), in: words( active ),
		covered: ! image || ( box( image ).left <= view.left + 0.6 && box( image ).right >= view.right - 0.6 ),
	};
}

/**
 * No card of a row is cut (the owner, 28 November 2026): at the start, in the middle and at the end of the scroll, the
 * first and the last card wholly in view keep room for their line, their shadow and the focus ring inside the row's own
 * box on every side, the first card stays on the content edge, and the pixels of both edge columns are painted.
 */
async function railEdges( pw, urls, check ) {
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		for ( const width of [ 390, 1024, 1440 ] ) {
			for ( const lang of [ 'en', 'ar' ] ) {
				const tag = `[${ engine } ${ lang } ${ width }]`;
				const { browser, ctx } = await contexts( pw, engine, width );
				try {
					if ( urls.consent ) {
						await ctx.addCookies( [ { name: urls.consent.name, value: urls.consent.value, url: new URL( urls[ lang ] ).origin } ] );
					}
					const page = await ctx.newPage();
					await page.setViewportSize( { width, height: width < 600 ? 844 : 900 } );
					await page.emulateMedia( { reducedMotion: 'reduce' } );
					await load( page, urls[ lang ] );
					const rails = await page.locator( '.mizzey-products--rail .mizzey-products__list' ).count();
					for ( let i = 0; i < rails; i++ ) {
						for ( const where of [ 'start', 'middle', 'end' ] ) {
							const m = await page.evaluate( async ( [ n, place ] ) => {
								const list = document.querySelectorAll( '.mizzey-products--rail .mizzey-products__list' )[ n ];
								const rtl = getComputedStyle( list ).direction === 'rtl';
								const max = list.scrollWidth - list.clientWidth;
								list.scrollTo( { left: ( rtl ? -1 : 1 ) * ( place === 'start' ? 0 : place === 'end' ? max : max / 2 ), behavior: 'instant' } );
								list.scrollIntoView( { block: 'center' } );
								await new Promise( ( resolve ) => setTimeout( resolve, 450 ) );
								const box = list.getBoundingClientRect();
								const cards = [ ...list.children ].map( ( li ) => li.firstElementChild.getBoundingClientRect() );
								const whole = cards.filter( ( c ) => c.left >= box.left - 0.5 && c.right <= box.right + 0.5 );
								if ( ! whole.length ) {
									return null;
								}
								const one = whole[ 0 ];
								const last = whole[ whole.length - 1 ];
								const pad = parseFloat( getComputedStyle( list.closest( '.mizzey-products' ) ).paddingInlineStart );
								const own = list.closest( '.mizzey-products' ).getBoundingClientRect();
								return {
									scrolls: max > 1, name: ( list.closest( '[data-mizzey-section]' ) || list.closest( '.mizzey-products' ) ).className.split( ' ' ).slice( 0, 3 ).join( ' ' ),
									room: [ one.top - box.top, box.bottom - one.bottom, Math.min( one.left, last.left ) - box.left, box.right - Math.max( one.right, last.right ) ].map( ( v ) => Math.round( v * 10 ) / 10 ),
									edge: Math.round( ( rtl ? own.right - pad - cards[ 0 ].right : cards[ 0 ].left - own.left - pad ) * 10 ) / 10,
									tops: [ one, last ].map( ( c ) => ( { left: c.left, right: c.right, y: c.top + c.height / 2 } ) ),
									line: getComputedStyle( list.querySelector( '.mizzey-card' ) || list ).boxShadow !== 'none' && !! list.querySelector( '.mizzey-card' ) && ! list.closest( '.mizzey-on-brand' ),
								};
							}, [ i, where ] );
							if ( ! m ) {
								check( false, `owner 28 Nov ${ tag } row ${ i + 1 }, ${ where }: no whole card in view` );
								continue;
							}
							// 8 over and under a card, and at least 8 at its sides, less what a fractional scroll rounds (a phone's row runs
							// to the screen's edge).
							check( Math.min( ...m.room ) >= 7, `owner 28 Nov ${ tag } ${ m.name }, ${ where }: every card has its line, shadow and ring inside the row (${ m.room.join( ', ' ) })` );
							if ( where === 'start' ) {
								check( Math.abs( m.edge ) <= 1, `owner 28 Nov ${ tag } ${ m.name }: the first card stays on the content edge (${ m.edge })` );
							}
							if ( m.line ) {
								// The card's 1 px line, outside its box: each edge column differs from the page 6 px further out.
								const painted = await edgePixels( page, m.tops );
								check( painted.every( Boolean ), `owner 28 Nov ${ tag } ${ m.name }, ${ where }: the first and the last card's edge lines are painted (${ painted.join( ', ' ) })` );
							}
							if ( ! m.scrolls ) {
								break;
							}
						}
					}
				} catch ( error ) {
					check( false, `owner 28 Nov ${ tag } rows: stopped, ${ String( error && error.message ).split( '\n' )[ 0 ] }` );
				} finally {
					await browser.close();
				}
			}
		}
	}
}

/** Whether the line just outside each card's start and end edge is painted: darker than the ground 6 px further out. */
async function edgePixels( page, cards ) {
	const png = ( await page.screenshot() ).toString( 'base64' );
	return page.evaluate( async ( [ data, list ] ) => {
		const image = await createImageBitmap( await ( await fetch( `data:image/png;base64,${ data }` ) ).blob() );
		const canvas = Object.assign( document.createElement( 'canvas' ), { width: image.width, height: image.height } );
		const paint = canvas.getContext( '2d' );
		paint.drawImage( image, 0, 0 );
		const scale = image.width / window.innerWidth;
		const light = ( x, y ) => {
			const from = Math.max( 0, Math.floor( x * scale ) );
			const d = paint.getImageData( from, Math.round( y * scale ) - 4, 1, 8 ).data;
			let sum = 0;
			for ( let k = 0; k < d.length; k += 4 ) {
				sum += d[ k ] + d[ k + 1 ] + d[ k + 2 ];
			}
			return sum / ( d.length / 4 );
		};
		const out = [];
		for ( const c of list ) {
			for ( const [ at, away ] of [ [ c.left - 0.5, c.left - 6.5 ], [ c.right + 0.5, c.right + 6.5 ] ] ) {
				out.push( light( at, c.y ) < light( away, c.y ) - 4 );
			}
		}
		return out;
	}, [ png, cards ] );
}

module.exports = { board, BOARD, railEdges, oneSlide, pageEdges, pressed, bottomBars, rowNumbers };

// Run by a scenario: `node _board.cjs <plan.json>` with { part, urls }; prints one JSON line, { checks }.
if ( require.main === module ) {
	const { answer } = require( './_answer.cjs' );
	const plan = JSON.parse( require( 'node:fs' ).readFileSync( process.argv[ 2 ], 'utf8' ) );
	board( plan.part, plan.urls )
		.then( ( checks ) => answer( { checks } ) )
		.catch( ( error ) => answer( { error: String( error && error.stack ) } ) );
}
