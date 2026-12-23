/**
 * Database-free check of Place order when the order changed since the shopper reviewed it (specs/074, FR-004): the page
 * sends the mark drawn with the summary; refused, it shows the frame, the order as it is now with its new mark and the
 * dropped item's sentence, keeps the terms box and the note, and the next press sends the new mark and goes through.
 * Refused for another reason, the page keeps the mark of what was reviewed, so a total that moved meanwhile is said and
 * never ordered without a word. The frame is measured against the closed board (C1-Checkout: ck-stock-failure, ck-validation).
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
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php'; require $theme . '/inc/cart-page.php'; require $theme . '/inc/checkout-page.php';
function wc_get_order($id) { return false; } function is_rtl() { return 'ar' === $GLOBALS['mizzey_preview_locale']; }
$frame = static fn (string $code): array => \\MizzeySite\\Checkout\\CheckoutPayment::failure($code, 'Said.');
$name = str_repeat('Portable espresso machine ', 5);
$long = sprintf(__('%s changed since you added it and was removed from your cart.', 'mizzey-site'), \\MizzeySite\\Theme\\CartPage\\isolated($name));
echo json_encode(['frame' => $frame('mizzey_checkout_changed'), 'limited' => $frame('mizzey_checkout_limited'), 'failed' => $frame('unknown'), 'payment' => $frame('woocommerce_rest_payment_error'),
    'stock' => $frame('mizzey_stock_not_reserved'), 'long' => \\MizzeySite\\Theme\\Checkout\\said_quietly($long), 'sentence' => $long,
    'shown' => \\MizzeySite\\Theme\\Checkout\\problem($frame('mizzey_checkout_changed')), 'failedShown' => \\MizzeySite\\Theme\\Checkout\\problem($frame('unknown')), 'key' => \\MizzeySite\\Checkout\\ReviewMark::KEY, 'box' => \\MizzeySite\\Theme\\Checkout\\problem(),
    'left' => \\MizzeySite\\Theme\\Checkout\\said_quietly(__('An item is no longer sold and was removed from your cart.', 'mizzey-site'), false)]);`;
const WORDS = {
	en: [ 'Your order changed.', 'An item, a price, a discount or the delivery changed while you were here. Nothing has been charged. Check your items and the total, then place your order again.' ],
	ar: [ 'تغيّر طلبك.', 'تغيّر منتج أو سعر أو خصم أو تكلفة التوصيل أثناء وجودك هنا. لم يُخصم أي مبلغ. راجع منتجاتك والإجمالي، ثم أكمل طلبك مرة أخرى.' ],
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
<div data-checkout-part="disclosure">EGP 500</div><div class="mizzey-checkout__page"><div class="mizzey-checkout__main"><div class="mizzey-checkout__left-out" id="mizzey-checkout-left-out" data-checkout-part="left_out"></div>${ html.box }
<form data-checkout-form action="/checkout/" method="post" novalidate><div data-checkout-alert tabindex="-1" hidden><span data-checkout-alert-text></span></div>
<section data-checkout-address><h2 tabindex="-1">Address</h2><div data-checkout-done></div><div data-checkout-open hidden></div></section></form>
${ shipping( 'Standard, EGP 50' ) }<p data-checkout-done-line="shipping">Standard, EGP 50</p><section data-checkout-payment hidden><h2 tabindex="-1">Payment</h2></section>
<section data-checkout-review><h2 tabindex="-1">Review</h2><div data-checkout-note><textarea id="mizzey-checkout-note" name="note" rows="3"></textarea></div>
<div data-checkout-terms data-checkout-terms-recorded="1"><input type="checkbox" name="terms" value="yes"></div><form id="mizzey-checkout-place-form" data-checkout-place-form></form></section>
</div><div class="mizzey-checkout__summary-host" data-checkout-part="summary">${ summary( html.key, 'EGP 500', 'first' ) }</div></div>
<div data-checkout-part="bar">${ bar( 'EGP 500' ) }</div><p data-checkout-live></p></main></body></html>`;

const PRESS = '[data-checkout-place]:visible';
// The page in a tab, with the answers Place order gets, one for each press; what each press sent is kept.
const open = async ( browser, html, { lang, width, touch = false, answers } ) => {
	const context = await browser.newContext( { viewport: { width, height: 844 }, reducedMotion: 'reduce', hasTouch: touch, isMobile: touch } );
	const tab = await context.newPage();
	tab.setDefaultTimeout( 5000 );
	const sent = [];
	const errors = [];
	const read = [];
	tab.on( 'pageerror', ( error ) => /ViewTransition opt-in/.test( error.message ) || errors.push( error.message ) );
	await tab.route( ORIGIN + '/**', async ( route ) => {
		const url = new URL( route.request().url() );
		const json = ( [ status, body ] ) => route.fulfill( { status, contentType: 'application/json', body: JSON.stringify( body ) } );
		if ( url.pathname.startsWith( '/theme/' ) ) {
			return route.fulfill( { contentType: TYPES[ path.extname( url.pathname ) ] || 'application/octet-stream', body: fs.readFileSync( path.join( THEME, url.pathname.replace( '/theme/', '' ) ) ) } );
		}
		if ( '/store/cart' === url.pathname ) {
			// What this read brings is not drawn, so its mark is not the one the shopper reviewed.
			read.push( 'x-mizzey-checkout' in route.request().headers() );
			return json( [ 200, { billing_address: {}, shipping_address: {}, mizzey_checkout: { summary: summary( html.key, 'EGP 999', 'unseen' ) } } ] );
		}
		if ( '/store/checkout' === url.pathname ) {
			const body = JSON.parse( route.request().postData() );
			sent.push( { mark: body.payment_data.find( ( one ) => one.key === html.key )?.value, note: body.customer_note } );
			return json( answers[ sent.length - 1 ] );
		}
		return route.fulfill( { contentType: 'text/html; charset=utf-8', body: '/received/' === url.pathname ? '<title>Placed</title>' : page( lang, html ) } );
	} );
	await tab.goto( ORIGIN + '/checkout/?step=review' );
	await tab.waitForLoadState( 'load' );
	// On the phone the note stands in the summary, which the shopper opens.
	await tab.evaluate( () => document.querySelector( '[data-checkout]' ).classList.add( 'is-summary-open' ) );
	await tab.fill( '#mizzey-checkout-note', 'Ring twice' );
	await tab.evaluate( () => { document.querySelector( '[name="terms"]' ).checked = true; } );
	// One press, by what the shopper uses, until its frame is shown and the button is ready again.
	const press = async ( how = 'click' ) => {
		const before = sent.length;
		if ( 'keyboard' === how ) {
			await tab.focus( PRESS );
			await tab.keyboard.press( 'Enter' );
		} else {
			await tab[ how ]( PRESS );
		}
		while ( sent.length === before ) {
			await tab.waitForTimeout( 20 );
		}
		await tab.waitForSelector( '[data-checkout-problem]:not([hidden])' );
		await tab.waitForFunction( () => ! document.querySelector( '[data-checkout-place][aria-busy="true"]' ) );
	};
	return { tab, sent, errors, read, press, done: () => context.close() };
};
// A refusal that brings the summary as it is now, with its new mark.
const refused = ( html, frame, total, mark, more = {} ) => [ 409, { code: 'refused', message: '', mizzey_checkout: { ...frame, summary: summary( html.key, total, mark ), bar: bar( total ), disclosure: total, ...more } } ];
const placed = [ 200, { mizzey_checkout: { state: 'placed', url: '/received/' } } ];

const changed = async ( browser, html, lang, width ) => {
	const { tab, sent, errors, read, press, done } = await open( browser, html, { lang, width, answers: [ refused( html, html.frame, 'EGP 560', 'second', { shipping: shipping( 'Standard, EGP 80' ), left_out: html.left } ), placed ] } );
	await press();
	const now = await tab.evaluate( () => {
		const text = ( at ) => document.querySelector( at )?.textContent.trim();
		const box = document.querySelector( '[data-checkout-problem]' );
		const buttons = [ ...document.querySelectorAll( '[data-checkout-place]' ) ];
		return {
			said: [ text( '[data-checkout-problem-title]' ), text( '[data-checkout-problem-body]' ) ], focus: document.activeElement === box,
			links: [ ...box.querySelectorAll( 'a' ) ].filter( ( link ) => link.getClientRects().length ).length,
			left: [ ...document.querySelectorAll( '.mizzey-checkout__joined' ) ].map( ( one ) => one.parentElement.nextElementSibling === box ),
			// The dropped item is heard with the frame that takes the focus, and only there.
			heard: [ document.getElementById( box.getAttribute( 'aria-describedby' ) )?.textContent.trim() === text( '.mizzey-checkout__joined' ), document.querySelectorAll( '.mizzey-checkout__joined[role]' ).length ],
			figures: [ text( '.mizzey-cart__sum--total dd' ), text( '[data-bar-total]' ), text( '[data-checkout-part="disclosure"]' ), text( '[data-checkout-done-line="shipping"]' ) ],
			terms: document.querySelector( '[name="terms"]' ).checked, note: document.querySelector( '#mizzey-checkout-note' ).value,
			buttons: buttons.map( ( one ) => [ one.textContent, one.disabled, one.getAttribute( 'aria-disabled' ) ] ), step: document.querySelector( '[data-checkout]' ).dataset.step,
		};
	} );
	assert.deepEqual( now, { said: WORDS[ lang ], focus: true, links: 0, left: [ true ], heard: [ true, 0 ], figures: [ 'EGP 560', 'EGP 560', 'EGP 560', 'Standard, EGP 80' ],
		terms: true, note: 'Ring twice', buttons: [ [ 'Place order', false, null ], [ 'Place order', false, null ] ], step: 'review' } );
	await tab.click( PRESS );
	await tab.waitForURL( '**/received/' );
	assert.deepEqual( sent, [ { mark: 'first', note: 'Ring twice' }, { mark: 'second', note: 'Ring twice' } ] );
	// Without the checkout's header the server draws nothing for this read, so what it says once is not spent on it.
	assert.deepEqual( read, [ false, false ], 'the read before Place order asks for no drawing' );
	assert.deepEqual( errors, [] );
	await done();
};

// A limit refuses, and the total moved: the figures are the new ones, the mark is still the one reviewed.
const limited = async ( browser, html, lang, width, first ) => {
	const { tab, sent, errors, press, done } = await open( browser, html, { lang, width, answers: [ refused( html, html.limited, 'EGP 560', 'second', { left_out: html.left } ), refused( html, html.frame, 'EGP 560', 'third' ), placed ] } );
	if ( ! first ) {
		await tab.evaluate( ( key ) => document.querySelector( `[name="${ key }"]` ).remove(), html.key );
	}
	await press();
	assert.equal( await tab.textContent( '.mizzey-cart__sum--total dd' ), 'EGP 560' );
	assert.equal( await tab.getAttribute( '[data-checkout-problem]', 'aria-describedby' ), 'mizzey-checkout-left-out' );
	await press();
	assert.equal( await tab.textContent( '[data-checkout-problem-title]' ), WORDS[ lang ][ 0 ] );
	assert.equal( await tab.getAttribute( '[data-checkout-problem]', 'aria-describedby' ), null, 'an earlier sentence is not heard again' );
	await tab.click( PRESS );
	await tab.waitForURL( '**/received/' );
	assert.deepEqual( sent.map( ( one ) => one.mark ), [ first, first, 'third' ] );
	assert.deepEqual( errors, [] );
	await done();
};

// The frame as the board draws it, by state: the held card (a clock, status) and the failed one (the alert mark, alert).
const HELD = { role: 'status', icon: 'clock', tile: 'rgb(253, 239, 212)', mark: 'rgb(145, 99, 0)' };
const FAILED = { role: 'alert', icon: 'alert', tile: 'rgb(251, 233, 237)', mark: 'rgb(205, 41, 73)' };
const measure = () => {
	const box = document.querySelector( '[data-checkout-problem]' );
	const css = getComputedStyle( box );
	const at = ( name ) => box.querySelector( name );
	const rect = ( node ) => node.getBoundingClientRect();
	const type = ( node ) => { const own = getComputedStyle( node ); return [ parseFloat( own.fontSize ), Math.round( parseFloat( own.lineHeight ) ), own.fontWeight ]; };
	const tile = at( '.mizzey-notice__icon' );
	const icons = [ ...tile.querySelectorAll( 'svg' ) ].filter( ( icon ) => icon.getClientRects().length );
	const title = at( '[data-checkout-problem-title]' );
	const body = at( '[data-checkout-problem-body]' );
	const near = 'rtl' === css.direction ? rect( tile ).left - rect( title.offsetParent ? title : body ).right : rect( title.offsetParent ? title : body ).left - rect( tile ).right;
	return {
		ground: css.backgroundColor, ink: css.color, radius: css.borderTopLeftRadius, padding: [ css.paddingTop, css.paddingBottom, css.paddingLeft, css.paddingRight ], shadow: css.boxShadow,
		size: [ rect( tile ).width, rect( tile ).height, getComputedStyle( tile ).borderTopLeftRadius, icons.length, rect( icons[ 0 ] ).width ],
		first: [ Math.round( near ), Math.round( rect( title.offsetParent ? title : body ).top - rect( box ).top ) ],
		title: type( title ), body: type( body ), between: title.offsetParent ? Math.round( rect( body ).top - rect( title ).bottom ) : 0,
		tone: { role: box.getAttribute( 'role' ), icon: icons[ 0 ].classList[ 1 ].replace( 'mizzey-icon--', '' ), tile: getComputedStyle( tile ).backgroundColor, mark: getComputedStyle( icons[ 0 ] ).color },
		ring: [ document.activeElement === box, css.outlineStyle, css.outlineWidth, css.outlineColor ],
		wide: document.documentElement.scrollWidth - innerWidth,
	};
};
const frames = async ( browser, html, lang, width ) => {
	const states = [ [ 'frame', HELD ], [ 'limited', HELD ], [ 'stock', HELD ], [ 'failed', FAILED ], [ 'payment', FAILED ], [ 'frame', HELD ] ];
	const { tab, press, done } = await open( browser, html, { lang, width, answers: states.map( ( [ state ] ) => refused( html, html[ state ], 'EGP 560', 'second' ) ) } );
	// The store's notice type: 13/20 as the board, in Arabic the house's 14/24 (the board draws 13/20 in both languages).
	const type = 'ar' === lang ? [ 14, 24 ] : [ 13, 20 ];
	for ( const [ state, tone ] of states ) {
		await press( 'keyboard' );
		const { ring, shadow, title, ...now } = await tab.evaluate( measure );
		assert.deepEqual( now, { ground: 'rgb(255, 255, 255)', ink: 'rgb(30, 30, 30)', radius: '16px', padding: [ '12px', '12px', '16px', '16px' ], size: [ 32, 32, '12px', 1, 20 ],
			first: [ 12, 18 ], body: [ ...type, '400' ], between: 0, tone, wide: 0 }, state );
		assert.deepEqual( title, [ ...type, '700' ], state );
		assert.match( shadow, /rgba\(38, 59, 115, 0\.08\) 0px 0px 0px 1px/, state );
		assert.equal( shadow.match( /rgba?\(/g ).length > 1, true, 'the ring and level 2' );
		assert.deepEqual( ring.slice( 0, 2 ), [ true, 'none' ], `${ state }: focused to be read out, it shows no ring (the owner, 29 November 2026)` );
	}
	const link = await tab.evaluate( () => {
		const one = document.querySelector( '[data-checkout-problem-cart]' );
		one.hidden = false;
		const own = getComputedStyle( one );
		return [ one.getBoundingClientRect().height, own.color, own.fontWeight, own.textUnderlineOffset ];
	} );
	assert.deepEqual( link, [ 44, 'rgb(38, 59, 115)', '500', '3px' ], 'the way on' );
	await done();
	// By touch or by mouse no ring shows either, though the frame takes the focus so that it is read out.
	for ( const how of [ 'tap', 'click' ] ) {
		const other = await open( browser, html, { lang, width, touch: 'tap' === how, answers: [ refused( html, html.frame, 'EGP 560', 'second' ) ] } );
		await other.press( how );
		assert.deepEqual( ( await other.tab.evaluate( measure ) ).ring.slice( 0, 2 ), [ true, 'none' ], `no ring after a ${ how }` );
		await other.done();
	}
};

// A long name in the dropped item's sentence: the words before it start the line the name starts on, two lines of it, the rest after.
const longName = async ( browser, html, lang, width ) => {
	const { tab, press, done } = await open( browser, html, { lang, width, answers: [ refused( html, html.frame, 'EGP 560', 'second', { left_out: html.long } ) ] } );
	await press();
	const now = await tab.evaluate( () => {
		const said = document.querySelector( '.mizzey-checkout__joined' );
		const box = said.querySelector( '.mizzey-notice__name' );
		const walk = document.createTreeWalker( said, NodeFilter.SHOW_TEXT );
		const range = document.createRange();
		walk.nextNode();
		const at = walk.currentNode.data.indexOf( 'Portable' );
		// The first word of the sentence, and the first word of the name.
		range.setStart( walk.currentNode, 0 );
		range.setEnd( walk.currentNode, 3 );
		const verb = range.getBoundingClientRect();
		if ( at < 0 ) { walk.nextNode(); }
		range.setStart( walk.currentNode, walk.currentNode.data.indexOf( 'Portable' ) );
		range.setEnd( walk.currentNode, walk.currentNode.data.indexOf( 'Portable' ) + 8 );
		const name = range.getBoundingClientRect();
		while ( walk.nextNode() ) { range.selectNodeContents( walk.currentNode ); }
		const rest = range.getBoundingClientRect();
		const line = parseFloat( getComputedStyle( said ).lineHeight );
		return { text: said.textContent, together: Math.abs( verb.top - name.top ) < line / 2, lines: Math.round( box.getBoundingClientRect().height / line ), cut: box.scrollHeight > box.clientHeight + 2,
			after: rest.height > 0 && rest.bottom <= said.getBoundingClientRect().bottom + 2, wide: document.documentElement.scrollWidth - innerWidth };
	} );
	assert.deepEqual( now, { text: html.sentence, together: true, lines: 2, cut: true, after: true, wide: 0 } );
	await done();
};

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const words = Object.fromEntries( [ 'en', 'ar' ].map( ( lang ) => [ lang, JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME ], { encoding: 'utf8' } ) ) ] ) );
	let failed = 0;
	const check = async ( name, work ) => {
		try {
			await work();
			console.log( `ok - ${ name }` );
		} catch ( error ) {
			failed++;
			console.log( `not ok - ${ name }: ${ String( error.message ).slice( 0, 1200 ) }` );
		}
	};
	// Without a script the page comes back with the same frame.
	await check( 'the server draws the held frame, and the dropped item stands where the frame points', () => {
		assert.match( words.en.shown, /class="[^"]*mizzey-checkout__problem[^"]*" role="status"/ );
		assert.match( words.en.failedShown, /class="[^"]*mizzey-checkout__problem[^"]*" role="alert"/ );
		// The held tone is under the red one too: the script only takes the red off for the next answer.
		assert.match( words.en.failedShown, /class="mizzey-notice mizzey-notice--warning mizzey-notice--error / );
		assert.match( words.en.shown, /class="mizzey-notice mizzey-notice--warning mizzey-checkout__problem/ );
		assert.match( fs.readFileSync( path.join( THEME, 'inc/checkout-page.php' ), 'utf8' ), /'id' => 'mizzey-checkout-left-out', 'data-checkout-part' => 'left_out'/ );
	} );
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : { headless: true } ).catch( () => null );
		if ( ! browser ) {
			failed++;
			console.log( `not ok - ${ engine } was not found` );
			continue;
		}
		for ( const [ lang, width ] of [ [ 'en', 1440 ], [ 'ar', 390 ], [ 'en', 390 ], [ 'ar', 1440 ] ] ) {
			const at = `${ engine } ${ lang } ${ width }`;
			await check( `${ at }: a changed order is shown again, and the next press places what is shown`, () => changed( browser, words[ lang ], lang, width ) );
			await check( `${ at }: a limited answer with a new total keeps the first mark, so the next press says it changed`, () => limited( browser, words[ lang ], lang, width, 'first' ) );
			await check( `${ at }: the frame is the board's`, () => frames( browser, words[ lang ], lang, width ) );
		}
		await check( `${ engine }: a mark that was missing stays missing until a changed answer brings one`, () => limited( browser, words.en, 'en', 390, '' ) );
		await check( `${ engine } ar 390: a long name starts on the line of the words before it`, () => longName( browser, words.ar, 'ar', 390 ) );
		await browser.close();
	}
	console.log( failed ? `${ failed } FAILED` : 'ALL PASSED' );
	process.exitCode = failed ? 1 : 0;
} )();
