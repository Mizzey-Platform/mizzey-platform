/**
 * Database-free checks of the brand dots on Order confirmed (C1-Order-Confirmed-Desktop and -Phone, the frame
 * "Option: brand dots", .bdots and @keyframes bdot; C1-Motion-Moments 4.10). On the first view only, five of the
 * logo's orange i-dots appear once around the disc and settle: each 10 by 9, turned -36, 36, 108, 180 and 252 degrees,
 * moving out from 44 to 68 from the disc's centre and growing from .4 to 1 over 360 ms on the pop easing, at 500, 550,
 * 600, 650 and 700 ms, so after the disc (200) and its tick and with the heading (700). They are not there on a
 * revisit (no is-first), on payment pending (no art) or under reduced motion (specs/074 FR-012). The dots are printed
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

// The confirmed hero's art as order-received.php prints it: the ZZ, the disc with its tick, then the dots.
const page = ( first ) => `<!doctype html><html lang="en" dir="ltr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
${ STYLES.map( ( name ) => `<link rel="stylesheet" href="/theme/assets/css/${ name }.css">` ).join( '' ) }</head>
<body><main class="mizzey-received${ first ? ' is-first' : '' }"><div class="mizzey-received__hero"><span class="mizzey-received__art" role="img" aria-label="Order confirmed">
<span class="mizzey-received__zz">${ html.zz }</span><span class="mizzey-received__disc is-done"><svg class="mizzey-received__tick" viewBox="0 0 24 24" width="40" height="40"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>${ html.dots }</span>
<h1 class="mizzey-received__title mizzey-received__rise">Thank you, your order is confirmed</h1></div></main></body></html>`;

async function open( browser, body, reducedMotion = 'no-preference' ) {
	const context = await browser.newContext( { viewport: { width: 1440, height: 900 }, reducedMotion } );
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

/** Each dot as drawn: shown or not, its box, its centre's distance and angle from the disc's centre, its colour and timing. */
const dots = ( tab ) => tab.evaluate( () => {
	const disc = document.querySelector( '.mizzey-received__disc' ).getBoundingClientRect();
	const cx = disc.left + disc.width / 2;
	const cy = disc.top + disc.height / 2;
	const wrap = document.querySelector( '.mizzey-received__dots' );
	return { wrap: wrap ? getComputedStyle( wrap ).display : null, hidden: wrap ? wrap.getAttribute( 'aria-hidden' ) : null,
		dots: [ ...document.querySelectorAll( '.mizzey-received__dot' ) ].map( ( dot ) => {
			const style = getComputedStyle( dot );
			const box = dot.getBoundingClientRect();
			const x = box.left + box.width / 2 - cx;
			const y = box.top + box.height / 2 - cy;
			return { width: Math.round( dot.getBBox ? dot.width.baseVal.value : box.width ), height: Math.round( dot.height.baseVal.value ),
				distance: Math.round( Math.hypot( x, y ) ), angle: Math.round( ( Math.atan2( x, -y ) * 180 ) / Math.PI ), colour: style.color,
				opacity: style.opacity, delay: style.animationDelay, duration: style.animationDuration, easing: style.animationTimingFunction };
		} ) };
} );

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
	await check( 'the dots sit in the confirmed art after the disc, and never in the pending hero', async () => {
		assert.match( TEMPLATE, /element\('span', \['class' => 'mizzey-received__zz'\], zz\(\)\) \. \$mark \. dots\(\)/ );
		assert.match( TEMPLATE, /\(\$pending \? \$mark : element\('span', \['class' => 'mizzey-received__art'/ );
	} );

	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const browser = await loaded.pw.chromium.launch( loaded.launch );

	await check( 'first view: five i-dots settle 68 from the disc at -36, 36, 108, 180 and 252 degrees, 10 by 9, Persimmon, after the disc', async () => {
		const { context, tab } = await open( browser, page( true ) );
		const start = await dots( tab );
		assert.equal( start.wrap, 'block' );
		assert.equal( start.hidden, 'true', 'the art is named once, the dots are decoration' );
		assert.equal( start.dots.length, 5 );
		await tab.waitForTimeout( 1300 );
		const settled = await dots( tab );
		assert.deepEqual( settled.dots.map( ( dot ) => [ dot.width, dot.height, dot.distance, dot.angle, dot.colour, dot.opacity ] ), [
			[ 10, 9, 68, -36, 'rgb(255, 106, 74)', '1' ],
			[ 10, 9, 68, 36, 'rgb(255, 106, 74)', '1' ],
			[ 10, 9, 68, 108, 'rgb(255, 106, 74)', '1' ],
			[ 10, 9, 68, 180, 'rgb(255, 106, 74)', '1' ],
			[ 10, 9, 68, -108, 'rgb(255, 106, 74)', '1' ],
		] );
		assert.deepEqual( settled.dots.map( ( dot ) => [ dot.delay, dot.duration, dot.easing ] ), [ '0.5s', '0.55s', '0.6s', '0.65s', '0.7s' ].map( ( delay ) => [ delay, '0.36s', 'cubic-bezier(0.34, 1.4, 0.64, 1)' ] ) );
		await context.close();
	} );

	await check( 'first view: before its delay each dot waits unseen at 44 from the centre, at .4', async () => {
		const { context, tab } = await open( browser, page( true ) );
		await tab.evaluate( () => document.getAnimations().forEach( ( animation ) => { animation.pause(); animation.currentTime = 0; } ) );
		const start = await dots( tab );
		assert.deepEqual( start.dots.map( ( dot ) => [ dot.opacity, dot.distance ] ), Array( 5 ).fill( [ '0', 44 ] ) );
		await context.close();
	} );

	await check( 'a revisit (no is-first) shows no dots', async () => {
		const { context, tab } = await open( browser, page( false ) );
		assert.equal( ( await dots( tab ) ).wrap, 'none' );
		await context.close();
	} );

	await check( 'reduced motion: the dots are off, even on the first view', async () => {
		const { context, tab } = await open( browser, page( true ), 'reduce' );
		assert.equal( ( await dots( tab ) ).wrap, 'none' );
		await context.close();
	} );

	await browser.close();
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	}
} )();
