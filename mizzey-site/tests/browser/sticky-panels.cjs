/**
 * The panels that stick beside the page stay one gap under the header, whatever the header shows (the owner's
 * finding of 14 December 2026: they slid under the sticky header). Each panel is scrolled into its stuck place, going
 * down (the header tucks its strip away, header.css) and going up (the strip comes back), with and without the
 * announcement strip, at 1440 and 1024, in English and Arabic; its top must be the header's bottom plus the gap, and
 * the whole panel must be in the window.
 *
 * The pages are the test site's (MIZZEY_BASE, http://mizzey.local by default), but the theme's and the site plugin's
 * files are served from this checkout, so the check proves the code here whatever branch the site runs. The sign-in
 * panel and the product gallery are checked on their own pages; the cart's Order summary, the order's summary and the
 * Complete your profile panel are drawn in the account page's place (their stores need a cart, an order or a new
 * account), with the stylesheets their pages load.
 * Run: node mizzey-site/tests/browser/sticky-panels.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, REPO } = require( './_theme-preview.cjs' );

const BASE = ( process.env.MIZZEY_BASE || 'http://mizzey.local' ).replace( /\/$/, '' );
const PRODUCT = process.env.MIZZEY_PRODUCT || '/product/t145-serum/';
const LOCAL = [
	[ '/wp-content/themes/mizzey-theme/', path.join( REPO, 'mizzey-theme' ) ],
	[ '/wp-content/plugins/mizzey-site/', path.join( REPO, 'mizzey-site' ) ],
];
const TYPES = { '.css': 'text/css', '.js': 'text/javascript', '.json': 'application/json', '.svg': 'image/svg+xml', '.woff2': 'font/woff2' };
const STRIP = '<div class="mizzey-announcement" style="block-size:40px;background:#263b73"></div>';
const TALL = 'min-block-size:3200px';

// Drawn in the page's place: the panel, beside a column long enough to scroll it into its stuck place.
const FIXTURES = {
	cart: {
		css: [ 'cart-page.css' ],
		html: `<div class="mizzey-cart"><div class="mizzey-cart__grid" style="${ TALL }"><section></section><aside class="mizzey-cart__summary" data-panel style="block-size:360px">Order summary</aside></div></div>`,
	},
	order: {
		css: [ 'account-order.css' ],
		html: `<div class="mizzey-order" style="${ TALL }"><div class="mizzey-order__main"></div><aside class="mizzey-order__summary" data-panel style="block-size:360px">Summary</aside></div>`,
	},
	profile: {
		css: [],
		html: `<div class="mizzey-confirmed mizzey-confirmed--profile" style="${ TALL }"><div class="mizzey-confirmed__panel" data-panel style="block-size:420px">Complete your profile</div></div>`,
	},
};

function local( url ) {
	const found = LOCAL.find( ( [ prefix ] ) => url.pathname.startsWith( prefix ) );
	if ( ! found ) {
		return null;
	}
	const file = path.join( found[ 1 ], decodeURIComponent( url.pathname.slice( found[ 0 ].length ) ) );
	return fs.existsSync( file ) ? file : null;
}

async function open( browser, width, strip ) {
	const context = await browser.newContext( { viewport: { width, height: 900 } } );
	await context.route( BASE + '/**', async ( route ) => {
		const request = route.request();
		const url = new URL( request.url() );
		const file = local( url );
		if ( file ) {
			return route.fulfill( { status: 200, contentType: TYPES[ path.extname( file ) ] || 'application/octet-stream', body: fs.readFileSync( file ) } );
		}
		// The rest is fetched here and handed over: once a page is fulfilled by the route, the browser's own requests
		// for its other files fail (net::ERR_FAILED), so none is left to it. Nothing is posted by this check.
		const response = await fetch( request.url() );
		let body = Buffer.from( await response.arrayBuffer() );
		if ( strip && 'document' === request.resourceType() ) {
			body = body.toString( 'utf8' ).replace( '<header class="wp-block-template-part">', '<header class="wp-block-template-part">' + STRIP );
		}
		return route.fulfill( { status: response.status, contentType: response.headers.get( 'content-type' ) || '', body } );
	} );
	return context;
}

// The page's own content gives way to the fixture; its stylesheets are loaded before it is measured.
async function draw( page, name ) {
	const fixture = FIXTURES[ name ];
	await page.evaluate( async ( { html, css, base } ) => {
		const blocks = document.querySelector( '.wp-site-blocks' );
		[ ...blocks.children ].filter( ( el ) => ! el.matches( '.wp-block-template-part' ) ).forEach( ( el ) => el.remove() );
		const footer = blocks.querySelector( ':scope > footer' );
		const holder = document.createElement( 'div' );
		holder.innerHTML = html;
		blocks.insertBefore( holder, footer );
		await Promise.all( css.map( ( file ) => new Promise( ( done ) => {
			const link = document.createElement( 'link' );
			link.rel = 'stylesheet';
			link.href = base + '/wp-content/themes/mizzey-theme/assets/css/' + file;
			link.onload = done;
			link.onerror = done;
			document.head.append( link );
		} ) ) );
	}, { html: fixture.html, css: fixture.css, base: BASE } );
}

// Where the panel is against the header, after the header's own motion has ended.
async function measure( page, selector ) {
	await page.waitForTimeout( 650 );
	return page.evaluate( ( selector ) => {
		const panel = document.querySelector( selector );
		const part = document.querySelector( '.wp-block-template-part:has(> .mizzey-header)' );
		const style = getComputedStyle( panel );
		const box = panel.getBoundingClientRect();
		const space = getComputedStyle( document.documentElement ).getPropertyValue( '--mizzey-space-5' ).trim();
		const gap = parseFloat( space ) * ( space.endsWith( 'rem' ) ? parseFloat( getComputedStyle( document.documentElement ).fontSize ) : 1 );
		const room = panel.parentElement.getBoundingClientRect().bottom;
		return {
			sticky: 'sticky' === style.position,
			top: box.top,
			bottom: box.bottom,
			height: box.height,
			header: part.getBoundingClientRect().bottom,
			tucked: part.classList.contains( 'is-tucked' ),
			gap,
			room,
			window: innerHeight,
		};
	}, selector );
}

// Scrolled down (the header tucks) and back up a little (it shows again): stuck one gap under it, all of it in view.
async function scrolled( page, selector, strip ) {
	const states = [];
	const start = await page.evaluate( ( selector ) => document.querySelector( selector ).getBoundingClientRect().top + scrollY, selector );
	for ( const [ y, tucked ] of [ [ start + 500, true ], [ start + 380, false ] ] ) {
		await page.evaluate( ( y ) => scrollTo( 0, y ), y );
		const at = await measure( page, selector );
		assert.equal( at.sticky, true, 'the panel sticks at this width' );
		assert.ok( at.room >= at.header + at.gap + at.height, 'the fixture leaves the panel room to stick' );
		assert.equal( at.tucked, tucked, tucked ? 'scrolling down tucks the header' : 'scrolling up shows the header again' );
		assert.ok( Math.abs( at.top - ( at.header + at.gap ) ) <= 1, `${ tucked ? 'tucked' : 'shown' }${ strip ? ', with the strip' : '' }: the panel's top ${ at.top } is the header's bottom ${ at.header } plus the gap ${ at.gap }` );
		assert.ok( at.bottom <= at.window, `the whole panel is in the window (${ at.bottom } of ${ at.window })` );
		states.push( at );
	}
	return states;
}

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const browser = await loaded.pw.chromium.launch( loaded.launch );
	const failures = [];
	const check = async ( name, body ) => {
		try {
			await body();
			console.log( 'ok - ' + name );
		} catch ( error ) {
			failures.push( name );
			console.log( 'not ok - ' + name + '\n' + error.message );
		}
	};
	try {
		for ( const language of [ 'en', 'ar' ] ) {
			for ( const width of [ 1440, 1024 ] ) {
				for ( const strip of [ false, true ] ) {
					const label = `${ language } ${ width }${ strip ? ' with the strip' : '' }`;
					const context = await open( browser, width, strip );
					const page = await context.newPage();
					// The Arabic page is the English page's own translation link.
					const go = async ( address ) => {
						await page.goto( BASE + address );
						if ( 'ar' === language ) {
							const ar = await page.evaluate( () => document.querySelector( 'link[hreflang="ar"]' )?.href );
							assert.ok( ar, 'the page has an Arabic translation' );
							await page.goto( ar );
							assert.equal( await page.evaluate( () => document.documentElement.dir ), 'rtl' );
						}
					};
					if ( 1440 === width ) {
						await check( `${ label }: the sign-in panel stays one gap under the header`, async () => {
							await go( '/my-account/' );
							await page.evaluate( () => ( document.querySelector( '.mizzey-auth' ).style.minBlockSize = '3200px' ) );
							await page.waitForFunction( () => document.querySelector( '.mizzey-auth' ).classList.contains( 'is-sticky' ) );
							await scrolled( page, '.mizzey-auth__aside', strip );
						} );
					}
					await check( `${ label }: the product gallery stays one gap under the header`, async () => {
						await go( PRODUCT );
						await page.evaluate( () => ( document.querySelector( '.mizzey-gallery' ).parentElement.style.minBlockSize = '3200px' ) );
						await scrolled( page, '.mizzey-gallery', strip );
					} );
					for ( const [ name, title ] of [ [ 'cart', "the cart's Order summary" ], [ 'order', "the order's summary" ], [ 'profile', 'the Complete your profile panel' ] ] ) {
						await check( `${ label }: ${ title } stays one gap under the header`, async () => {
							await go( '/my-account/' );
							await draw( page, name );
							await scrolled( page, '[data-panel]', strip );
						} );
					}
					await context.close();
				}
			}
		}
	} finally {
		await browser.close();
	}
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	}
} )();
