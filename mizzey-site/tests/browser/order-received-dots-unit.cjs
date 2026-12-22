/**
 * Database-free checks of the celebration on Order confirmed (specs/074, the owner's ruling of 22 December 2026, in
 * place of the five dots that stayed around the disc). On the first view only, twenty of the logo's i-dots burst from
 * behind the disc as paper confetti in Persimmon, Indigo and light Indigo, turn, fall and fade, and the page rests with
 * none of them. They are not there on a revisit (no is-first), on payment pending (no art) or under reduced motion
 * (FR-012). The pieces are printed
 * by the PHP command line through the theme's test shim and served with the theme's own CSS on a made-up address.
 * Run: node mizzey-site/tests/browser/order-received-dots-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const STYLES = [ 'tokens', 'base', 'components', 'order-received' ];
const TEMPLATE = fs.readFileSync( path.join( THEME, 'inc', 'order-received.php' ), 'utf8' );

const RENDER = `$theme = $argv[1]; require $theme . '/tests/wp-shim.php';
function add_action(...$a) {} function add_filter(...$a) {}
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php'; require $theme . '/inc/order-received.php';
echo json_encode(['dots' => \\MizzeySite\\Theme\\OrderReceived\\dots(), 'zz' => \\MizzeySite\\Theme\\Components\\zz()]);`;
const html = JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', THEME ], { encoding: 'utf8' } ) );

// The confirmed hero's art as order-received.php prints it: the ZZ, the confetti, the disc with its tick.
const page = ( first, dir = 'ltr' ) => `<!doctype html><html lang="${ dir === 'rtl' ? 'ar' : 'en' }" dir="${ dir }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
${ STYLES.map( ( name ) => `<link rel="stylesheet" href="/theme/assets/css/${ name }.css">` ).join( '' ) }</head>
<body><main class="mizzey-received${ first ? ' is-first' : '' }"><div class="mizzey-received__hero"><span class="mizzey-received__art" role="img" aria-label="Order confirmed">
<span class="mizzey-received__zz">${ html.zz }</span>${ html.dots }<span class="mizzey-received__disc is-done"><svg class="mizzey-received__tick" viewBox="0 0 24 24" width="40" height="40"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span></span>
<h1 class="mizzey-received__title mizzey-received__rise">Thank you, your order is confirmed</h1></div></main></body></html>`;

async function open( browser, body, reducedMotion = 'no-preference', width = 1440 ) {
	const context = await browser.newContext( { viewport: { width, height: 900 }, reducedMotion } );
	await context.route( '**/*', async ( route ) => {
		const url = new URL( route.request().url() );
		if ( url.origin !== ORIGIN ) {
			return route.abort();
		}
		if ( url.pathname.startsWith( '/theme/' ) ) {
			const file = path.join( THEME, url.pathname.replace( /^\/theme\//, '' ) );
			return fs.existsSync( file ) ? route.fulfill( { status: 200, contentType: 'text/css', body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
		}
		return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body } );
	} );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/checkout/order-received/1/' );
	return { context, tab };
}

/** The pieces at a moment of the celebration (ms from the page's start; null as it plays): seen or not, place from the disc, colour. */
const pieces = ( tab, at = null ) => tab.evaluate( ( time ) => {
	if ( time !== null ) document.getAnimations().forEach( ( animation ) => { animation.pause(); animation.currentTime = time; } );
	const disc = document.querySelector( '.mizzey-received__disc' ).getBoundingClientRect();
	const wrap = document.querySelector( '.mizzey-received__dots' );
	return { wrap: getComputedStyle( wrap ).display, hidden: wrap.getAttribute( 'aria-hidden' ),
		all: [ ...document.querySelectorAll( '.mizzey-received__dot' ) ].map( ( piece ) => {
			const box = piece.querySelector( 'svg' ).getBoundingClientRect();
			return { seen: Number( getComputedStyle( piece ).opacity ), colour: getComputedStyle( piece ).color,
				x: Math.round( box.left + box.width / 2 - disc.left - disc.width / 2 ), y: Math.round( box.top + box.height / 2 - disc.top - disc.height / 2 ) };
		} ) };
}, at );

const failures = [];
async function check( name, run ) {
	try {
		await run();
		console.log( `ok - ${ name }` );
	} catch ( error ) {
		failures.push( name );
		console.log( `not ok - ${ name }\n  ${ String( error.message ).split( '\n' ).join( '\n  ' ) }` );
	}
}

( async () => {
	await check( 'the confetti sits in the confirmed art behind the disc, and never in the pending hero', async () => {
		assert.match( TEMPLATE, /element\('span', \['class' => 'mizzey-received__zz'\], zz\(\)\) \. dots\(\) \. \$mark/ );
		assert.match( TEMPLATE, /\(\$pending \? \$mark : element\('span', \['class' => 'mizzey-received__art'/ );
	} );

	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const browser = await loaded.pw.chromium.launch( loaded.launch );

	await check( 'first view: twenty pieces in three colours wait unseen behind the disc', async () => {
		const { context, tab } = await open( browser, page( true ) );
		const start = await pieces( tab, 0 );
		assert.equal( start.wrap, 'block' );
		assert.equal( start.hidden, 'true', 'the art is named once, the confetti is decoration' );
		assert.equal( start.all.length, 20 );
		assert.ok( start.all.every( ( piece ) => piece.seen === 0 && Math.hypot( piece.x, piece.y ) <= 2 ), JSON.stringify( start.all ) );
		assert.deepEqual( [ ...new Set( start.all.map( ( piece ) => piece.colour ) ) ].sort(), [ 'rgb(123, 132, 160)', 'rgb(255, 106, 74)', 'rgb(38, 59, 115)' ] );
		await context.close();
	} );

	await check( 'first view: at the burst every piece is seen, clear of the disc and its ring, on both sides', async () => {
		const { context, tab } = await open( browser, page( true ) );
		const burst = ( await pieces( tab, 1050 ) ).all;
		assert.ok( burst.every( ( piece ) => piece.seen === 1 && Math.hypot( piece.x, piece.y ) > 60 ), JSON.stringify( burst ) );
		assert.equal( burst.filter( ( piece ) => piece.x < 0 ).length, 10 );
		await context.close();
	} );

	await check( 'first view: then each falls, and the page rests with none of them', async () => {
		const { context, tab } = await open( browser, page( true ) );
		const [ burst, falling ] = [ ( await pieces( tab, 1050 ) ).all, ( await pieces( tab, 1700 ) ).all ];
		assert.ok( falling.every( ( piece, i ) => piece.y > burst[ i ].y + 10 ), JSON.stringify( falling ) );
		assert.deepEqual( ( await pieces( tab, 2000 ) ).all.map( ( piece ) => piece.seen ), Array( 20 ).fill( 0 ), 'all gone by 2000' );
		await context.close();
	} );

	await check( 'at every width and in both directions the flying pieces never widen the page and never take a tap', async () => {
		for ( const width of [ 320, 390, 768, 1023, 1440 ] ) {
			for ( const dir of [ 'ltr', 'rtl' ] ) {
				const { context, tab } = await open( browser, page( true, dir ), 'no-preference', width );
				for ( const at of [ 1050, 1700, 4000 ] ) {
					await pieces( tab, at );
					const found = await tab.evaluate( () => {
						const root = document.scrollingElement;
						const piece = document.querySelector( '.mizzey-received__dot svg' ).getBoundingClientRect();
						// Both ways: a page read right to left grows to the left, which scrollWidth counts too.
						return { over: root.scrollWidth - root.clientWidth, out: [ ...document.querySelectorAll( '.mizzey-received__dot' ) ].filter( ( dot ) => { const box = dot.getBoundingClientRect(); return box.left < 0 || box.right > root.clientWidth; } ).length,
							tap: document.elementFromPoint( piece.left + piece.width / 2, piece.top + piece.height / 2 )?.closest( '.mizzey-received__dot' ) };
					} );
					assert.equal( found.over, 0, `${ width } ${ dir } at ${ at }: ${ found.over } too wide` );
					assert.equal( found.out, 0, `${ width } ${ dir } at ${ at }: ${ found.out } pieces past the edge` );
					assert.equal( found.tap ?? null, null );
				}
				await context.close();
			}
		}
	} );

	await check( 'the burst opens wider on a desktop: a step of 4 below 1024, of 5 from there', async () => {
		const reach = [];
		for ( const width of [ 1023, 1024 ] ) {
			const { context, tab } = await open( browser, page( true ), 'no-preference', width );
			reach.push( Math.max( ...( await pieces( tab, 1050 ) ).all.map( ( piece ) => piece.x ) ) );
			await context.close();
		}
		assert.ok( Math.abs( reach[ 1 ] / reach[ 0 ] - 1.25 ) < .03, reach.join( ' ' ) );
	} );

	await check( 'a revisit (no is-first) shows no confetti', async () => {
		const { context, tab } = await open( browser, page( false ) );
		assert.equal( ( await pieces( tab ) ).wrap, 'none' );
		await context.close();
	} );

	await check( 'reduced motion: the confetti is off, even on the first view', async () => {
		const { context, tab } = await open( browser, page( true ), 'reduce' );
		assert.equal( ( await pieces( tab ) ).wrap, 'none' );
		await context.close();
	} );

	await browser.close();
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	}
} )();
