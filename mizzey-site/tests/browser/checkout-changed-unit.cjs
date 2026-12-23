/**
 * Database-free check of Place order when the order changed since the shopper reviewed it (specs/074, FR-004): the page
 * sends the mark drawn with the summary; refused, it shows the frame, the order as it is now with its new mark and the
 * dropped item's sentence, keeps the terms box and the note, and the next press sends the new mark and goes through.
 *
 * The frame's words, the frame, the dropped item's sentence and the mark's name are the site's own code, printed by the
 * PHP command line; the theme's own checkout-page.js and CSS run them on a small page, on a made-up address.
 * Run: node mizzey-site/tests/browser/checkout-changed-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const STYLES = [ 'tokens', 'base', 'components', 'cart-page', 'checkout-page' ];
const TYPES = { '.css': 'text/css', '.js': 'text/javascript' };
const RENDER = `define('ABSPATH', '/'); $GLOBALS['mizzey_preview_locale'] = $argv[1]; $theme = $argv[2]; require $theme . '/tests/wp-shim.php';
if (! function_exists('esc_html__')) { function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } } function add_action(...$a) {} function add_filter(...$a) {}
function wc_get_cart_url() { return '/cart/'; } function wc_get_checkout_url() { return '/checkout/'; }
class Woo { public $session = null; public $customer = null; public $cart = null; public function payment_gateways() { return new class { public function payment_gateways() { return []; } }; } }
function WC() { static $woo; return $woo ??= new Woo(); }
spl_autoload_register(function ($class) use ($theme) { $file = dirname($theme) . '/mizzey-site/src/' . str_replace('\\\\', '/', substr($class, 11)) . '.php'; if (is_file($file)) { require $file; } });
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php'; require $theme . '/inc/checkout-page.php';
$frame = \\MizzeySite\\Checkout\\CheckoutPayment::failure('mizzey_checkout_changed', '');
echo json_encode(['frame' => $frame, 'key' => \\MizzeySite\\Checkout\\ReviewMark::KEY, 'box' => \\MizzeySite\\Theme\\Checkout\\problem(),
    'left' => \\MizzeySite\\Theme\\Checkout\\said_quietly(__('An item is no longer sold and was removed from your cart.', 'mizzey-site'))]);`;
const WORDS = {
	en: [ 'Your order changed', 'An item, a price or the delivery changed while you were here. Check your items and the total, then place your order again.' ],
	ar: [ 'تغيّر طلبك', 'تغيّر منتج أو سعر أو تكلفة التوصيل أثناء وجودك هنا. راجع منتجاتك والإجمالي، ثم أكمل طلبك مرة أخرى.' ],
};
const place = '<div class="mizzey-checkout__place"><button type="button" data-checkout-place>Place order</button></div>';
// The phone's Place order stands in the bar.
const bar = ( total ) => `<div class="mizzey-checkout-bar"><span data-bar-total>${ total }</span><button type="button" class="mizzey-checkout-bar__place" data-checkout-place>Place order</button></div>`;
const summary = ( key, total, mark ) => `<aside class="mizzey-checkout__summary"><h2>Order summary</h2><dl class="mizzey-cart__sums"><div class="mizzey-cart__sum--total"><dt>Total</dt><dd>${ total }</dd></div></dl>
<input type="hidden" name="${ key }" value="${ mark }" form="mizzey-checkout-place-form">${ place }</aside>`;
const shipping = ( line ) => `<section data-checkout-shipping hidden><h2 tabindex="-1">Shipping</h2><div class="mizzey-checkout__method" data-checkout-line="${ line }"><input type="radio" name="rate" checked></div></section>`;
const page = ( lang, html ) => `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="data:,">
${ STYLES.map( ( name ) => `<link rel="stylesheet" href="/theme/assets/css/${ name }.css">` ).join( '' ) }
<script type="importmap">{"imports":{"mizzey-theme/phone":"/theme/assets/js/phone.js","mizzey-theme/stepper":"/theme/assets/js/stepper.js"}}</script>
<script type="module" src="/theme/assets/js/checkout-page.js"></script></head>
<body><main class="mizzey-checkout" data-checkout data-step="review" data-method="cod" data-messages='{"failed":"Failed.","wait":"Wait.","terms":"Terms."}' data-cart="/store/cart" data-store-nonce="n" data-placed="/placed">
<div data-checkout-part="disclosure">EGP 500</div><div class="mizzey-checkout__page"><div class="mizzey-checkout__main"><div class="mizzey-checkout__left-out" data-checkout-part="left_out"></div>${ html.box }
<form data-checkout-form action="/checkout/" method="post" novalidate><div data-checkout-alert tabindex="-1" hidden><span data-checkout-alert-text></span></div>
<section data-checkout-address><h2 tabindex="-1">Address</h2><div data-checkout-done></div><div data-checkout-open hidden></div></section></form>
${ shipping( 'Standard, EGP 50' ) }<p data-checkout-done-line="shipping">Standard, EGP 50</p><section data-checkout-payment hidden><h2 tabindex="-1">Payment</h2></section>
<section data-checkout-review><h2 tabindex="-1">Review</h2><div data-checkout-note><textarea id="mizzey-checkout-note" name="note" rows="3"></textarea></div>
<div data-checkout-terms data-checkout-terms-recorded="1"><input type="checkbox" name="terms" value="yes"></div><form id="mizzey-checkout-place-form" data-checkout-place-form></form></section>
</div><div class="mizzey-checkout__summary-host" data-checkout-part="summary">${ summary( html.key, 'EGP 500', 'first' ) }</div></div>
<div data-checkout-part="bar">${ bar( 'EGP 500' ) }</div><p data-checkout-live></p></main></body></html>`;

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	let failed = 0;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : { headless: true } ).catch( () => null );
		if ( ! browser ) {
			failed++;
			console.log( `not ok - ${ engine } was not found` );
			continue;
		}
		for ( const [ lang, width ] of [ [ 'en', 1440 ], [ 'ar', 390 ], [ 'en', 390 ], [ 'ar', 1440 ] ] ) {
			const html = JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME ], { encoding: 'utf8' } ) );
			const context = await browser.newContext( { viewport: { width, height: 844 }, reducedMotion: 'reduce' } );
			const tab = await context.newPage();
			tab.setDefaultTimeout( 5000 );
			const sent = [];
			const errors = [];
			tab.on( 'pageerror', ( error ) => /ViewTransition opt-in/.test( error.message ) || errors.push( error.message ) );
			await tab.route( ORIGIN + '/**', async ( route ) => {
				const url = new URL( route.request().url() );
				const json = ( status, body ) => route.fulfill( { status, contentType: 'application/json', body: JSON.stringify( body ) } );
				if ( url.pathname.startsWith( '/theme/' ) ) {
					return route.fulfill( { contentType: TYPES[ path.extname( url.pathname ) ] || 'application/octet-stream', body: fs.readFileSync( path.join( THEME, url.pathname.replace( '/theme/', '' ) ) ) } );
				}
				if ( '/store/cart' === url.pathname ) {
					// What this read brings is not drawn, so its mark is not the one the shopper reviewed.
					return json( 200, { billing_address: {}, shipping_address: {}, mizzey_checkout: { summary: summary( html.key, 'EGP 999', 'unseen' ) } } );
				}
				if ( '/store/checkout' === url.pathname ) {
					const body = JSON.parse( route.request().postData() );
					sent.push( { mark: body.payment_data.find( ( one ) => one.key === html.key )?.value, note: body.customer_note } );
					return 'second' === sent.at( -1 ).mark
						? json( 200, { mizzey_checkout: { state: 'placed', url: '/received/' } } )
						: json( 409, { code: 'mizzey_checkout_changed', message: '', mizzey_checkout: { ...html.frame, summary: summary( html.key, 'EGP 560', 'second' ), bar: bar( 'EGP 560' ), disclosure: 'EGP 560', shipping: shipping( 'Standard, EGP 80' ), left_out: html.left } } );
				}
				return route.fulfill( { contentType: 'text/html; charset=utf-8', body: '/received/' === url.pathname ? '<title>Placed</title>' : page( lang, html ) } );
			} );
			try {
				await tab.goto( ORIGIN + '/checkout/?step=review' );
				await tab.waitForLoadState( 'load' );
				// On the phone the note stands in the summary, which the shopper opens.
				await tab.evaluate( () => document.querySelector( '[data-checkout]' ).classList.add( 'is-summary-open' ) );
				await tab.fill( '#mizzey-checkout-note', 'Ring twice' );
				await tab.evaluate( () => { document.querySelector( '[name="terms"]' ).checked = true; } );
				await tab.click( '[data-checkout-place]:visible' );
				await tab.waitForSelector( '[data-checkout-problem]:not([hidden])' );
				await tab.waitForFunction( () => ! document.querySelector( '[data-checkout-place][aria-busy="true"]' ) );
				const now = await tab.evaluate( () => {
					const text = ( at ) => document.querySelector( at )?.textContent.trim();
					const box = document.querySelector( '[data-checkout-problem]' );
					const buttons = [ ...document.querySelectorAll( '[data-checkout-place]' ) ];
					return {
						said: [ text( '[data-checkout-problem-title]' ), text( '[data-checkout-problem-body]' ) ], focus: document.activeElement === box,
						links: [ ...box.querySelectorAll( 'a' ) ].filter( ( link ) => link.getClientRects().length ).length,
						left: [ ...document.querySelectorAll( '.mizzey-checkout__joined' ) ].map( ( one ) => one.parentElement.nextElementSibling === box ),
						figures: [ text( '.mizzey-cart__sum--total dd' ), text( '[data-bar-total]' ), text( '[data-checkout-part="disclosure"]' ), text( '[data-checkout-done-line="shipping"]' ) ],
						terms: document.querySelector( '[name="terms"]' ).checked, note: document.querySelector( '#mizzey-checkout-note' ).value,
						buttons: buttons.map( ( one ) => [ one.textContent, one.disabled, one.getAttribute( 'aria-disabled' ) ] ), step: document.querySelector( '[data-checkout]' ).dataset.step,
					};
				} );
				assert.deepEqual( now, { said: WORDS[ lang ], focus: true, links: 0, left: [ true ], figures: [ 'EGP 560', 'EGP 560', 'EGP 560', 'Standard, EGP 80' ],
					terms: true, note: 'Ring twice', buttons: [ [ 'Place order', false, null ], [ 'Place order', false, null ] ], step: 'review' } );
				await tab.click( '[data-checkout-place]:visible' );
				await tab.waitForURL( '**/received/' );
				assert.deepEqual( sent, [ { mark: 'first', note: 'Ring twice' }, { mark: 'second', note: 'Ring twice' } ] );
				assert.deepEqual( errors, [] );
				console.log( `ok - ${ engine } ${ lang } ${ width }: a changed order is shown again, and the next press places what is shown` );
			} catch ( error ) {
				failed++;
				console.log( `not ok - ${ engine } ${ lang } ${ width }: ${ String( error.message ).slice( 0, 1200 ) }` );
			}
			await context.close();
		}
		await browser.close();
	}
	console.log( failed ? `${ failed } FAILED` : 'ALL PASSED' );
	process.exitCode = failed ? 1 : 0;
} )();
