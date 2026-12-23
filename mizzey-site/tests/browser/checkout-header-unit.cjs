/**
 * Database-free check of the secure header on narrow phones (specs/074): the checkout's (the lock and Secure checkout,
 * the other language, Help) and Order confirmed's (the language and Help). At 320 everything stands inside the 16
 * gutters, the page does not scroll sideways, and the links are at least 44 by 44. On the checkout the lock stands
 * alone there, with "Secure checkout" kept for screen readers; at 360 its words show. Order confirmed keeps its Help
 * word at both widths.
 *
 * The header is printed by checkout-page.php's own head() through the theme's test shim and served with the theme's
 * fonts and CSS on a made-up address. The logo is a stand-in of the store logo's size as measured in the header (94 by 32).
 * Run: node mizzey-site/tests/browser/checkout-header-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const STYLES = { checkout: [ 'fonts', 'tokens', 'base', 'components', 'header', 'cart-page', 'checkout-page' ], received: [ 'fonts', 'tokens', 'base', 'components', 'header', 'cart-page', 'checkout-page', 'order-received' ] };
const LOGO = 'data:image/svg+xml,' + encodeURIComponent( '<svg xmlns="http://www.w3.org/2000/svg" width="94" height="32"><rect width="94" height="32" fill="#263b73"/></svg>' );

const RENDER = `namespace MizzeySite\\Theme\\Header { function logo($d) { return ['id' => 1, 'alt' => 'Mizzey']; } function help($u) { return 'http://store.test/help/'; }
function language() { return $GLOBALS['mizzey_preview_locale'] === 'ar' ? ['code' => 'en', 'name' => 'English', 'url' => '/en/'] : ['code' => 'ar', 'name' => 'العربية', 'url' => '/ar/']; } }
namespace MizzeySite\\Theme\\Footer { function language() { return $GLOBALS['mizzey_preview_locale']; } }
namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; $theme = $argv[2]; require $theme . '/tests/wp-shim.php';
if (! function_exists('esc_html__')) { function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } }
if (! function_exists('esc_html_x')) { function esc_html_x($t, $c, $d = 'default') { return esc_html(__($t, $d)); } }
if (! function_exists('home_url')) { function home_url($p = '') { return 'http://store.test' . $p; } }
function add_action(...$a) {} function add_filter(...$a) {} function get_stylesheet() { return 'mizzey-theme'; } function get_block_template(...$a) { return null; }
function wp_get_attachment_image($i, $s, $c, $a) { return '<img class="' . $a['class'] . '" alt="' . $a['alt'] . '" width="94" height="32" src="' . $GLOBALS['argv'][3] . '">'; }
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php'; require $theme . '/inc/checkout-page.php';
echo json_encode(['checkout' => \\MizzeySite\\Theme\\Checkout\\head(), 'received' => \\MizzeySite\\Theme\\Checkout\\head(false)]); }`;
const HEADS = Object.fromEntries( [ 'en', 'ar' ].map( ( lang ) => [ lang, JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME, LOGO ], { encoding: 'utf8' } ) ) ] ) );
const pageOf = ( lang, kind ) => `<!doctype html><html lang="${ lang }" dir="${ lang === 'ar' ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
${ STYLES[ kind ].map( ( name ) => `<link rel="stylesheet" href="/theme/assets/css/${ name }.css">` ).join( '' ) }<style>body{margin:0}</style></head>
<body class="woocommerce-page"><div class="mizzey-checkout${ kind === 'received' ? ' mizzey-received' : '' }">${ HEADS[ lang ][ kind ] }</div></body></html>`;
const TYPES = { '.css': 'text/css', '.woff2': 'font/woff2' };

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const failures = [];
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : {} ).catch( () => null );
		if ( ! browser ) {
			console.log( `SKIP: ${ engine } was not found.` );
			continue;
		}
		for ( const kind of [ 'checkout', 'received' ] ) {
			for ( const lang of [ 'en', 'ar' ] ) {
				for ( const width of [ 320, 360, 390, 1440 ] ) {
					const name = `${ engine }: ${ kind } ${ lang } ${ width }`;
					const context = await browser.newContext( { hasTouch: true, isMobile: true, viewport: { width, height: 700 } } );
					await context.route( ORIGIN + '/**', ( route ) => {
						const { pathname } = new URL( route.request().url() );
						const file = path.join( THEME, pathname.replace( /^\/theme\//, '' ) );
						if ( ! pathname.startsWith( '/theme/' ) ) {
							return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: pageOf( lang, kind ) } );
						}
						return fs.existsSync( file ) ? route.fulfill( { status: 200, contentType: TYPES[ path.extname( file ) ], body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
					} );
					const page = await context.newPage();
					await page.goto( ORIGIN + '/checkout/' );
					await page.evaluate( () => document.fonts.ready );
					const seen = await page.evaluate( () => {
						const box = ( el ) => {
							const b = el.getBoundingClientRect();
							return { left: Math.round( b.left * 10 ) / 10, right: Math.round( b.right * 10 ) / 10, width: Math.round( b.width * 10 ) / 10, height: Math.round( b.height * 10 ) / 10 };
						};
						const words = document.querySelector( '.mizzey-checkout__secure span' );
						return { glyph: document.querySelector( '.mizzey-checkout__help svg' ).getBoundingClientRect().width, pad: getComputedStyle( document.querySelector( '.mizzey-checkout__help' ) ).paddingInlineStart, inner: window.innerWidth, scroll: document.documentElement.scrollWidth, logo: box( document.querySelector( '.mizzey-checkout__logo' ) ), end: box( document.querySelector( '.mizzey-checkout__head-end' ) ),
							links: [ ...document.querySelectorAll( '.mizzey-checkout__link' ) ].map( box ), help: box( document.querySelector( '.mizzey-checkout__help-text' ) ), lock: words && box( words.previousElementSibling ),
							words: words && { ...box( words ), text: words.textContent, display: getComputedStyle( words ).display, visibility: getComputedStyle( words ).visibility } };
					} );
					try {
						assert.equal( seen.scroll, width, `sideways: the page is ${ seen.scroll } wide` );
						seen.links.forEach( ( link ) => assert.ok( link.width >= 44 && link.height >= 44, 'a 44 by 44 target: ' + JSON.stringify( link ) ) );
						if ( width === 320 ) {
							[ seen.logo, seen.end, ...seen.links ].forEach( ( b ) => assert.ok( b.left >= 16 && b.right <= 304, 'inside the 16 gutters: ' + JSON.stringify( b ) ) );
							const [ first, second ] = lang === 'ar' ? [ seen.end, seen.logo ] : [ seen.logo, seen.end ];
							assert.ok( first.right <= second.left, 'the logo and the links stand clear of each other' );
						}
						// The board's secure header (point 11): Help 75.2 wide with 4 each side; on a phone 44 with a 20 icon, the language 64 from the edge.
						if ( kind === 'checkout' && width >= 390 ) {
							const [ other, help ] = seen.links;
							assert.equal( seen.glyph, width === 390 ? 20 : 24, 'the Help icon' );
							if ( width === 390 ) {
								assert.equal( help.width, 44 );
								assert.equal( lang === 'ar' ? other.left : width - other.right, 64, 'the language link from the edge' );
							} else {
								assert.equal( seen.pad, '4px' );
								assert.ok( lang === 'ar' || Math.abs( help.width - 75.2 ) <= 0.5, 'Help is ' + help.width );
							}
						}
						if ( kind === 'checkout' ) {
							assert.ok( seen.words.text.length > 0 && seen.words.display !== 'none' && seen.words.visibility === 'visible', 'Secure checkout is there for screen readers' );
							assert.equal( seen.words.width > 1, width >= 360, 'its words show at 360 and not at 320: ' + seen.words.width );
							assert.equal( seen.lock.width, 20 );
						} else {
							assert.ok( seen.help.width > 20, 'Order confirmed keeps the word Help' );
						}
						console.log( `ok - ${ name }` );
					} catch ( error ) {
						failures.push( name );
						console.log( `not ok - ${ name }\n${ error.message }` );
					}
					console.log( `   page ${ seen.scroll }, logo ${ seen.logo.left } to ${ seen.logo.right }, end ${ seen.end.left } to ${ seen.end.right }, links ${ seen.links.map( ( l ) => `${ l.width }x${ l.height }` ).join( ' and ' ) }` );
					await context.close();
				}
			}
		}
		await browser.close();
	}
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	} else {
		console.log( '\nall passed' );
	}
} )();
