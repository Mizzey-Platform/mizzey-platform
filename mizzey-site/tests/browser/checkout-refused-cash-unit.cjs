/**
 * Database-free checks of cash on delivery refused to one shopper on the Payment step (specs/070, slice 5, FR-007):
 *
 * - Continue on Address answers with the closed Payment step the server draws for the phone and email just saved, and
 *   the page puts it in place of the one it had: the cash option is dimmed, off, and says why.
 * - Place order refused for the same reason brings the same Payment step, then opens it with the sentence.
 * - An unavailable method wears the board's colours (never a fade); the sentence is at full strength in its own colour, and the
 *   group of methods is described by it, since a screen reader skips a switched off option.
 *
 * payment() and parts() are the theme's own (inc/checkout-page.php), printed by the PHP command line through the theme's
 * test shim, with the methods given here; the page around them runs the theme's own CSS and script on a made-up address.
 * Run: node mizzey-site/tests/browser/checkout-refused-cash-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const STYLES = [ 'tokens', 'base', 'components', 'cart-page', 'checkout-page' ];
const found = fs.readFileSync( path.join( THEME, 'inc/checkout-page.php' ), 'utf8' ).match( /\nfunction parts\([\s\S]*?\n\}/ );
assert.ok( found, 'inc/checkout-page.php still has parts()' );

const RENDER = `namespace MizzeySite\\Checkout { class CheckoutPayment { const COD = 'cod'; const NONCE = 'n'; public static $answer = null; public static function methods() { return $GLOBALS['methods']; } } }
namespace MizzeySite\\Payments\\PayTabs { class PayTabsProvider { const ID = 'paytabs'; } }
namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; $theme = $argv[2]; require $theme . '/tests/wp-shim.php';
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function add_action(...$a) {} function add_filter(...$a) {}
function wp_create_nonce($a) { return 'nonce'; } function wc_get_checkout_url() { return 'http://store.test/checkout/'; }
class WC_Cart { public function calculate_totals() {} }
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php'; require $theme . '/inc/checkout-page.php';
eval('namespace Drawn; use function MizzeySite\\\\Theme\\\\Checkout\\\\payment; function summary() { return "summary"; } function bar() { return "bar"; } function disclosure() { return "disclosure"; } function shipping() { return ""; }' . $argv[3]);
$said = __('Cash on delivery is not available for this order. Please pay by card.', 'mizzey-site');
$method = fn($id, $name, $usable, $said = '') => ['id' => $id, 'name' => $name, 'usable' => $usable, 'chosen' => $usable, 'line' => 'line', 'said' => $said];
$GLOBALS['methods'] = [$method('paytabs', 'Card', false), $method('cod', 'Cash on delivery', true)];
$before = \\MizzeySite\\Theme\\Checkout\\payment(false);
$GLOBALS['methods'] = [$method('paytabs', 'Card', true), $method('cod', 'Cash on delivery', false, $said)];
echo json_encode(['said' => $said, 'before' => $before, 'closed' => \\MizzeySite\\Theme\\Checkout\\payment(false), 'refused' => \\Drawn\\parts([], new WC_Cart())]); }`;
const rendered = ( lang ) => JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME, found[ 0 ] ], { encoding: 'utf8' } ) );

const page = ( lang, html, step ) => `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
${ STYLES.map( ( name ) => `<link rel="stylesheet" href="/theme/assets/css/${ name }.css">` ).join( '' ) }
<script type="importmap">{"imports":{"mizzey-theme/phone":"/theme/assets/js/phone.js","mizzey-theme/stepper":"/theme/assets/js/stepper.js"}}</script></head>
<body><main class="mizzey-checkout" data-checkout data-step="${ step }" data-method="cod" data-cart="/store/cart" data-store-nonce="n" data-messages='{"failed":"Failed.","wait":"Wait.","terms":"Terms."}'>
<div class="mizzey-checkout__page"><div class="mizzey-checkout__main">
<section class="mizzey-checkout__section" data-checkout-address><div data-checkout-open>
<form class="mizzey-checkout__form" data-checkout-form action="/checkout/address" method="post" novalidate><template data-checkout-icons></template>
<div data-checkout-alert hidden tabindex="-1"><span data-checkout-alert-text></span></div><input type="hidden" name="full_name" value="Mona"><button type="submit" data-checkout-continue>Continue</button></form></div>
<div data-checkout-done hidden><span data-checkout-done-line></span></div></section>
<section class="mizzey-checkout__section" data-checkout-shipping hidden><h2 tabindex="-1">Shipping</h2></section>
${ html.before }
<section class="mizzey-checkout__section" data-checkout-review ${ 'review' === step ? '' : 'hidden' }><h2 tabindex="-1">Review</h2>
<label data-checkout-terms><input type="checkbox" checked></label><button type="button" data-checkout-place>Place order</button></section>
</div></div><p data-checkout-live></p></main>
<script type="module" src="/theme/assets/js/checkout-page.js"></script></body></html>`;

/** Opens the checkout; the made-up server answers an address, a cart read and a refused Place order. */
async function open( browser, lang, html, step ) {
	const context = await browser.newContext( { viewport: { width: 390, height: 1400 }, reducedMotion: 'reduce' } );
	const sent = [];
	const errors = [];
	const json = ( status, body ) => ( { status, contentType: 'application/json', body: JSON.stringify( body ) } );
	await context.route( '**/*', async ( route ) => {
		const request = route.request();
		const url = new URL( request.url() );
		if ( url.origin !== ORIGIN ) {
			return route.abort();
		}
		if ( url.pathname.startsWith( '/theme/' ) ) {
			const file = path.join( THEME, url.pathname.replace( /^\/theme\//, '' ) );
			const types = { '.css': 'text/css', '.js': 'text/javascript' };
			return fs.existsSync( file ) ? route.fulfill( { status: 200, contentType: types[ path.extname( file ) ] || 'application/octet-stream', body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
		}
		if ( '/store/cart' === url.pathname ) {
			sent.push( 'cart' );
			return route.fulfill( json( 200, { billing_address: {}, shipping_address: {}, mizzey_checkout: { payment: html.closed } } ) );
		}
		if ( 'POST' === request.method() ) {
			sent.push( url.pathname );
			return route.fulfill( '/store/checkout' === url.pathname
				? json( 400, { code: 'mizzey_checkout_payment', message: html.said, mizzey_checkout: { state: 'payment', text: html.said, ...html.refused } } )
				: json( 200, { ok: true, url: '?step=shipping', line: 'Mona', customer: {} } ) );
		}
		return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: page( lang, html, step ) } );
	} );
	const tab = await context.newPage();
	tab.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await tab.goto( `${ ORIGIN }/checkout/?step=${ step }` );
	await tab.waitForLoadState( 'load' );
	await tab.waitForTimeout( 100 );
	return { context, tab, sent, errors };
}

/** The Payment step as it stands: the cash option, its sentence, what describes the group, and the strength of each part. */
const cash = ( tab ) => tab.evaluate( () => {
	const panel = document.querySelector( '[data-checkout-payment]' );
	const radio = panel.querySelector( 'input[value="cod"]' );
	const card = radio.closest( '.mizzey-checkout__method' );
	const seen = ( el ) => {
		let part = 1;
		for ( let at = el; at; at = at.parentElement ) { part *= Number( getComputedStyle( at ).opacity ); }
		return part;
	};
	const group = panel.querySelector( '[role="radiogroup"]' );
	const line = card.querySelector( '.mizzey-checkout__method-estimate' );
	const other = panel.querySelector( 'input[value="paytabs"]' ).closest( '.mizzey-checkout__method' ).querySelector( '.mizzey-checkout__method-estimate' );
	return { hidden: panel.hidden, off: radio.disabled, dimmed: card.classList.contains( 'is-unavailable' ), says: line.textContent.trim(),
		described: ( group.getAttribute( 'aria-describedby' ) || '' ).split( ' ' ).map( ( id ) => document.getElementById( id )?.textContent.trim() ?? '' ).join( ' ' ),
		strength: Object.fromEntries( [ 'dot', 'icon', 'name', 'estimate', 'input' ].map( ( part ) => [ part, seen( card.querySelector( `.mizzey-checkout__method-${ part }` ) ) ] ) ),
		drawn: { card: getComputedStyle( card ).backgroundColor, dot: getComputedStyle( card.querySelector( '.mizzey-checkout__method-dot' ) ).backgroundColor, ring: getComputedStyle( card.querySelector( '.mizzey-checkout__method-dot' ) ).borderTopColor,
			icon: getComputedStyle( card.querySelector( '.mizzey-checkout__method-icon' ) ).color, name: getComputedStyle( card.querySelector( '.mizzey-checkout__method-name' ) ).color },
		colour: getComputedStyle( line ).color === getComputedStyle( other ).color, cursors: [ card, radio ].map( ( el ) => getComputedStyle( el ).cursor ),
		alert: panel.querySelector( '[data-checkout-said]' )?.textContent.trim() ?? null, panels: document.querySelectorAll( '[data-checkout-payment]' ).length };
} );

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const browser = await loaded.pw.chromium.launch( loaded.launch );
	let failed = 0;
	const check = async ( name, body ) => {
		try {
			await body();
			console.log( 'ok - ' + name );
		} catch ( error ) {
			failed++;
			console.log( 'not ok - ' + name + '\n' + error.message );
		}
	};
	for ( const lang of [ 'en', 'ar' ] ) {
		const html = rendered( lang );
		const refused = { off: true, dimmed: true, says: html.said, panels: 1 };
		const some = ( { off, dimmed, says, panels } ) => ( { off, dimmed, says, panels } );
		await check( `[${ lang }] Continue on Address: the closed Payment step is the new one, cash off with "${ html.said }"`, async () => {
			const { context, tab, sent, errors } = await open( browser, lang, html, 'address' );
			const before = await cash( tab );
			assert.deepEqual( [ before.hidden, before.off, before.says ], [ true, false, 'line' ], 'cash is on before the address is saved' );
			await tab.click( '[data-checkout-continue]' );
			await tab.waitForSelector( '[data-checkout-shipping]:not([hidden])' );
			assert.deepEqual( sent, [ '/checkout/address', 'cart' ] );
			const after = await cash( tab );
			assert.deepEqual( some( after ), refused );
			assert.equal( after.hidden, true, 'the step stays closed until its turn' );
			assert.deepEqual( errors, [] );
			await context.close();
		} );
		await check( `[${ lang }] Place order refused: the Payment step opens redrawn, cash off, with the sentence as its alert`, async () => {
			const { context, tab, sent, errors } = await open( browser, lang, html, 'review' );
			await tab.click( '[data-checkout-place]' );
			await tab.waitForSelector( '[data-checkout-payment]:not([hidden]) [data-checkout-said]' );
			assert.deepEqual( sent, [ 'cart', '/store/checkout' ] );
			const after = await cash( tab );
			assert.deepEqual( some( after ), refused );
			assert.equal( after.alert, html.said );
			assert.deepEqual( errors, [] );
			await context.close();
		} );
		await check( `[${ lang }] the sentence is at full strength and describes the group; the card, the radio, the icon and the name wear the drawn colours (point 7)`, async () => {
			const { context, tab } = await open( browser, lang, html, 'review' );
			await tab.click( '[data-checkout-place]' );
			await tab.waitForSelector( '[data-checkout-payment]:not([hidden]) [data-checkout-said]' );
			const after = await cash( tab );
			assert.deepEqual( after.strength, { dot: 1, icon: 1, name: 1, estimate: 1, input: 0 } );
			assert.deepEqual( after.drawn, { card: 'rgb(244, 246, 252)', dot: 'rgb(238, 241, 250)', ring: 'rgb(186, 192, 210)', icon: 'rgb(123, 132, 160)', name: 'rgb(91, 100, 128)' } );
			assert.equal( after.colour, true, 'the colour is the one an offered method has' );
			assert.deepEqual( after.cursors, [ 'not-allowed', 'not-allowed' ] );
			assert.equal( after.described, html.said );
			await context.close();
		} );
	}
	await browser.close();
	if ( failed ) {
		console.log( `\n${ failed } failed` );
		process.exitCode = 1;
	}
} )();
