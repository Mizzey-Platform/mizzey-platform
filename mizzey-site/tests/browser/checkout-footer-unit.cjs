/**
 * Database-free check of the checkout's compact footer (specs/074 FR-016, the owner's word of 22 December 2026): one
 * footer with a neutral name and one Cookie settings; no id twice; Privacy policy and Terms and conditions marked for
 * the terms popup; at the foot of the window when the page is short; the full width; its last words clear of the phone's
 * fixed bar; right to left in Arabic; no ring after a tap and a ring by the keyboard.
 *
 * The footer is printed by inc/compact-footer.php through the theme's test shim and served with the theme's own styles
 * on a made-up address; the page above it is the frame checkout-page.php prints. That the served checkout prints it is
 * t167-order-received.php's check; here the source of render() is read, so this file fails too when the call goes.
 * Run: node mizzey-site/tests/browser/checkout-footer-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const STYLES = [ 'fonts', 'tokens', 'base', 'components', 'header', 'cart-page', 'checkout-page', 'order-received', 'order-pay', 'compact-footer' ];
const TYPES = { '.css': 'text/css', '.woff2': 'font/woff2' };

const RENDER = `namespace MizzeySite\\Theme\\Footer { function language() { return $GLOBALS['mizzey_preview_locale']; } function menu_for($m, $l) { return null; } function menu_links($m) { return []; }
function logo($s, $i) { return '<a class="mizzey-footer__logo" href="/"><span class="mizzey-footer__logo-text">Mizzey</span></a>'; }
function language_link($l) { return 'ar' === $l ? '<a class="mizzey-footer__language" lang="en" href="/checkout/">English</a>' : '<a class="mizzey-footer__language" lang="ar" href="/ar/checkout/">العربية</a>'; }
function preferences_button($t, $c) { return '<button type="button" class="' . $c . '" data-mizzey-consent-open="1">' . $t . '</button>'; } }
namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; $theme = $argv[2]; require $theme . '/tests/wp-shim.php';
if (! function_exists('esc_html__')) { function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } }
function get_page_by_path($s) { return (object) ['ID' => 1, 'slug' => $s]; } function apply_filters($n, $v, ...$a) { return $v; } function get_post_status($i) { return 'publish'; } function get_permalink($i) { return 'http://store.test/page/'; }
function get_stylesheet() { return 'mizzey-theme'; } function get_block_template(...$a) { return null; } function parse_blocks($c) { return []; } function do_action(...$a) {}
function wp_date($f) { return '2026'; } function wp_strip_all_tags($t) { return strip_tags($t); }
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php'; require $theme . '/inc/compact-footer.php';
echo \\MizzeySite\\Theme\\CompactFooter\\footer(true); }`;
const source = fs.readFileSync( path.join( THEME, 'inc/checkout-page.php' ), 'utf8' );
const renderBody = source.slice( source.indexOf( 'function render(): string' ), source.indexOf( '\n}\n', source.indexOf( 'function render(): string' ) ) );
const FOOTERS = fs.existsSync( path.join( THEME, 'inc/compact-footer.php' ) ) && /CompactFooter\\footer\(/.test( renderBody )
	? Object.fromEntries( [ 'en', 'ar' ].map( ( lang ) => [ lang, execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME ], { encoding: 'utf8' } ) ] ) )
	: { en: '', ar: '' };
/** Pay for your order: its own page and its own fixed bar, the same footer. */
const payOf = ( lang, height ) => pageOf( lang, height ).replace( '<main class="mizzey-checkout-page"><div class="mizzey-checkout" data-checkout data-step="address">', '<main class="mizzey-checkout-page"><div class="mizzey-checkout mizzey-pay" data-pay="payable">' )
	.replace( 'class="mizzey-checkout__page"', 'class="mizzey-pay__page"' ).replace( 'class="mizzey-checkout-bar"', 'class="mizzey-checkout-bar mizzey-pay__bar"' );
const pageOf = ( lang, height ) => `<!doctype html><html lang="${ lang }" dir="${ lang === 'ar' ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
${ STYLES.map( ( name ) => `<link rel="stylesheet" href="/theme/assets/css/${ name }.css">` ).join( '' ) }<style>body{margin:0}</style></head>
<body class="woocommerce-page"><main class="mizzey-checkout-page"><div class="mizzey-checkout" data-checkout data-step="address"><header class="mizzey-checkout__head"></header>
<div class="mizzey-checkout__page"><div class="mizzey-checkout__disclosure-host"></div><div class="mizzey-checkout__main" style="block-size:${ height }px"></div><div class="mizzey-checkout__summary-host"></div></div>
<div class="mizzey-checkout__bar-host"><div class="mizzey-checkout-bar"><span class="mizzey-checkout-bar__sum">EGP 660</span><button type="button" class="mizzey-button mizzey-checkout-bar__place">Place order</button><p class="mizzey-checkout-bar__wait">Finish the steps to place your order.</p></div></div>
${ FOOTERS[ lang ] }</div></main></body></html>`;

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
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
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : {} ).catch( () => null );
		if ( ! browser ) {
			console.log( `SKIP: ${ engine } was not found.` );
			continue;
		}
		for ( const lang of [ 'en', 'ar' ] ) {
			for ( const [ width, height ] of [ [ 1440, 900 ], [ 390, 844 ] ] ) {
				const phone = width < 1024;
				const context = await browser.newContext( { viewport: { width, height }, ...( phone ? { hasTouch: true, isMobile: true } : {} ) } );
				let tall = 60;
				await context.route( ORIGIN + '/**', ( route ) => {
					const { pathname } = new URL( route.request().url() );
					if ( ! pathname.startsWith( '/theme/' ) ) {
						return route.fulfill( { contentType: 'text/html', body: ( pathname.startsWith( '/pay/' ) ? payOf : pageOf )( lang, tall ) } );
					}
					const file = path.join( THEME, pathname.replace( /^\/theme\//, '' ) );
					return fs.existsSync( file ) ? route.fulfill( { contentType: TYPES[ path.extname( file ) ] || 'application/octet-stream', body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
				} );
				const tab = await context.newPage();
				const at = `${ engine } ${ lang } ${ width }`;
				const measure = async ( high ) => {
					tall = high;
					await tab.goto( ORIGIN + '/checkout/', { waitUntil: 'load' } );
					return tab.evaluate( () => {
						scrollTo( 0, document.documentElement.scrollHeight );
						const box = ( s ) => document.querySelector( s )?.getBoundingClientRect().toJSON() ?? null;
						return { footers: document.querySelectorAll( 'footer' ).length, foot: box( 'footer.mizzey-after' ), page: box( '.mizzey-checkout__page' ), legal: box( '.mizzey-after__legal' ), logo: box( '.mizzey-after__brand a' ), bar: box( '.mizzey-checkout-bar' ),
							label: document.querySelector( 'footer' )?.getAttribute( 'aria-label' ), cookies: document.querySelectorAll( '[data-mizzey-consent-open]' ).length, ids: [ ...document.querySelectorAll( '[id]' ) ].map( ( e ) => e.id ),
							popup: [ ...document.querySelectorAll( 'footer [data-mizzey-policies]' ) ].map( ( e ) => e.dataset.mizzeyPolicies ), inner: innerHeight, wide: document.documentElement.scrollWidth, screen: document.documentElement.clientWidth };
					} );
				};
				await check( `${ at }: one compact footer, neutrally named, one Cookie settings, the popup's two links, no id twice`, async () => {
					const m = await measure( 60 );
					assert.equal( m.footers, 1, 'one footer on the checkout' );
					assert.equal( m.label, lang === 'ar' ? 'تذييل الموقع' : 'Site footer' );
					assert.equal( m.cookies, 1, 'one Cookie settings' );
					assert.deepEqual( m.popup, [ 'privacy', 'terms' ] );
					assert.equal( new Set( m.ids ).size, m.ids.length, 'an id twice' );
				} );
				for ( const high of [ 60, 1600 ] ) {
					await check( `${ at }: a ${ high < 100 ? 'short' : 'long' } page ends with the footer at the full width, clear of the bar`, async () => {
						const m = await measure( high );
						assert.ok( m.foot, 'the footer is there' );
						assert.ok( Math.abs( m.foot.bottom - m.inner ) <= 1, `it ends at ${ m.foot.bottom } of ${ m.inner }` );
						assert.equal( Math.round( m.foot.width ), m.screen, 'full width' );
						assert.ok( m.wide <= m.screen, 'no sideways scroll' );
						assert.ok( m.foot.top >= m.page.bottom - 1, 'under the page, both columns' );
						assert.ok( ! phone || m.legal.bottom <= m.bar.top, `the legal line ends at ${ m.legal.bottom }, the bar starts at ${ m.bar.top }` );
						assert.equal( m.logo.x > m.screen / 2, lang === 'ar', 'the logo at the start edge' );
						assert.equal( Math.round( m.page.width ), m.screen, 'the page keeps its width' );
					} );
				}
				await check( `${ at }: Pay for your order ends with the footer too, its last words clear of the Pay now bar`, async () => {
					tall = 1600;
					await tab.goto( ORIGIN + '/pay/', { waitUntil: 'load' } );
					const m = await tab.evaluate( () => {
						scrollTo( 0, document.documentElement.scrollHeight );
						const box = ( s ) => document.querySelector( s ).getBoundingClientRect();
						return { inner: innerHeight, foot: box( 'footer' ).bottom, legal: box( '.mizzey-after__legal' ).bottom, bar: box( '.mizzey-pay__bar' ).top, shown: getComputedStyle( document.querySelector( '.mizzey-pay__bar' ) ).display !== 'none' };
					} );
					assert.equal( m.shown, phone, 'the bar on the phone only' );
					assert.ok( Math.abs( m.foot - m.inner ) <= 1, `the footer ends at ${ m.foot } of ${ m.inner }` );
					assert.ok( ! phone || m.legal <= m.bar, `the legal line ends at ${ m.legal }, the bar starts at ${ m.bar }` );
				} );
				await check( `${ at }: a short Pay for your order, payable or a frame, ends at the foot of the window (buying screens, point 1)`, async () => {
					tall = 60;
					for ( const state of [ 'payable', 'paid' ] ) {
						await tab.goto( ORIGIN + '/pay/?' + state, { waitUntil: 'load' } );
						const m = await tab.evaluate( ( as ) => {
							const pay = document.querySelector( '.mizzey-pay' );
							pay.dataset.pay = as;
							if ( as !== 'payable' ) { document.querySelector( '.mizzey-pay__bar' ).remove(); }
							return { inner: innerHeight, foot: document.querySelector( 'footer' ).getBoundingClientRect().bottom, high: document.documentElement.scrollHeight };
						}, state );
						assert.ok( Math.abs( m.foot - Math.max( m.inner, m.high ) ) <= 1 && m.foot >= m.inner - 1, `${ state }: the footer ends at ${ m.foot } of ${ m.inner }` );
					}
				} );
				if ( phone ) {
					await check( `${ at }: 48 between the copyright line and the bar on every step, Review too (point 13)`, async () => {
						for ( const step of [ 'address', 'shipping', 'payment', 'review' ] ) {
							tall = 1600;
							await tab.goto( ORIGIN + '/checkout/', { waitUntil: 'load' } );
							const gap = await tab.evaluate( ( name ) => {
								document.querySelector( '[data-checkout]' ).dataset.step = name;
								document.querySelector( '.mizzey-checkout-bar__wait' ).hidden = name === 'review';
								scrollTo( 0, document.documentElement.scrollHeight );
								return document.querySelector( '.mizzey-checkout-bar' ).getBoundingClientRect().top - document.querySelector( '.mizzey-after__legal' ).getBoundingClientRect().bottom;
							}, step );
							console.log( `   ${ step }: ${ gap }` );
							assert.ok( Math.abs( gap - 48 ) <= 0.5, `${ step }: ${ gap }` );
						}
					} );
				}
				await check( `${ at }: a landmark named for the site; a page that would leave the steps opens a new tab`, async () => {
					await measure( 60 );
					assert.equal( await tab.getByRole( 'contentinfo' ).count(), 1 );
					assert.deepEqual( await tab.locator( 'footer .mizzey-after__link[href^="http"]' ).evaluateAll( ( all ) => all.filter( ( a ) => a.target !== '_blank' ).map( ( a ) => a.textContent ) ), [] );
				} );
				await check( `${ at }: no ring after a tap, a ring by the keyboard`, async () => {
					await measure( 60 );
					const link = tab.locator( 'footer [data-mizzey-policies="terms"]' );
					await link.evaluate( ( e ) => e.addEventListener( 'click', ( event ) => event.preventDefault() ), null, { timeout: 3000 } );
					const ring = ( e ) => getComputedStyle( e ).outlineStyle;
					await ( phone ? link.tap() : link.click() );
					assert.equal( await link.evaluate( ring ), 'none', 'after the press' );
					// Focus while the keyboard is in use: WebKit's Tab skips links by default, so the key is pressed and the link focused.
					await tab.keyboard.press( 'Tab' );
					await tab.locator( 'footer [data-mizzey-consent-open]' ).focus();
					assert.equal( await tab.locator( 'footer [data-mizzey-consent-open]' ).evaluate( ring ), 'solid', 'by the keyboard' );
				} );
				await context.close();
			}
		}
		await browser.close();
	}
	console.log( failures.length ? `${ failures.length } FAILED` : 'ALL PASSED' );
	process.exitCode = failures.length ? 1 : 0;
} )();
