/**
 * Database-free checks of the waiting state on the checkout's step buttons and of the discount code's own check (the
 * owner's comments: "moving from one checkout step to the next I see no loading" and "Have a code? shows the
 * browser's own bubble"). Continue to shipping, Continue to payment and Continue to review wait as every form that
 * waits on the server does (C1-Sign-Up-Flow "au-register, ready, then waiting"; C1-Account-Motion-Additions 5.4): the
 * words give way to the i-dot loader named "Checking", with that word shown beside the dots as ckd-72 draws it, the
 * button keeps its width, aria-busy is true, a second press sends nothing, the words come back with the answer, and
 * Back from the browser memory (pageshow persisted) gives them back. Apply waits the same way, named "Applying" (the
 * cart's word, 072), and Place order waits, both with the dots alone and no word beside them (fix round C4). An empty or spaces-only code is refused by the page before anything is sent, under the field in
 * the house error style ("Enter a code."), and the sentence goes when the shopper types: on the checkout and on the
 * cart. Each button, the code form and the field are printed by the PHP command line through the theme's test shim,
 * served on a made-up address with the theme's own CSS and script; the made-up server holds each answer back.
 * Run: node mizzey-site/tests/browser/checkout-busy-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const HOLD = 700; // ms the made-up server holds each answer.
const STYLES = [ 'tokens', 'base', 'components', 'cart-page', 'checkout-page' ];
// The real press of header.js, as press-unit.cjs runs it.
const WP = 'export const store = () => ( { state: {}, actions: {} } ); export const getContext = () => ( {} ); export const getElement = () => ( {} ); export const withSyncEvent = ( f ) => f;';
const source = ( ...parts ) => fs.readFileSync( path.join( THEME, ...parts ), 'utf8' );
const cut = ( file, pattern ) => {
	const found = source( ...file.split( '/' ) ).match( pattern );
	assert.ok( found, `${ file } still prints it (${ pattern })` );
	return found[ 1 ];
};

// Each step button and the field's alerts as checkout-page.php prints them, cut from the template itself.
const PIECES = {
	address: cut( 'inc/checkout-page.php', /\$button = (button\(\['label' => __\('Continue to shipping'[\s\S]*?\]\]\));/ ),
	payment: cut( 'inc/checkout-page.php', /classed_button\((button\(\['label' => __\('Continue to payment'[\s\S]*?\]\]\)), 'mizzey-checkout__continue'\)/ ),
	review: cut( 'inc/checkout-page.php', /classed_button\((button\(\['label' => __\('Continue to review'[\s\S]*?\]\]\)), 'mizzey-checkout__continue'\)/ ),
	icons: cut( 'inc/checkout-page.php', /\$hidden \.= (element\('template', \['data-checkout-icons' => ''\][^\n]*);/ ),
	place: cut( 'inc/checkout-page.php', /classed_button\((button\(\['label' => __\('Place order', 'mizzey-site'\), 'size' => 'large'[\s\S]*?\]\]\)), 'mizzey-checkout__place-button'\)/ ).replace( /\$ready/g, 'true' ),
	bar: cut( 'inc/checkout-page.php', /classed_button\((button\(\['label' => __\('Place order', 'mizzey-site'\), 'disabled'[\s\S]*?\]\]\)), 'mizzey-checkout-bar__place'\)/ ).replace( /\$ready/g, 'true' ),
};
const LOADER = cut( 'inc/checkout-page.php', /(element\('template', \['data-checkout-loader' => ''\], [^\n]*\))\n/ );
// Place order as it waits (the template checkout-page.js swaps in), cut from the template too.
const PLACING = cut( 'inc/checkout-page.php', /element\('template', \['data-checkout-busy' => ''\], (button\(\['label' => __\('Place order'[^\n]*?\]\))\)/ );

const RENDER = `namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; $theme = $argv[2]; require $theme . '/tests/wp-shim.php';
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function _x($t, $c, $d = 'default') { return __($t, $d); }
function esc_html_x($t, $c, $d = 'default') { return esc_html(__($t, $d)); } function add_action(...$a) {} function add_filter(...$a) {}
function wp_nonce_field($a, $n, $r = true, $e = true) { return '<input type="hidden" name="' . $n . '" value="nonce">'; }
function wc_get_cart_url() { return 'http://store.test/cart/'; } function wc_strtoupper($s) { return strtoupper($s); }
function add_query_arg($k, $v, $u) { return $u . '?' . $k . '=' . $v; }
class WC_Cart {}
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php'; require $theme . '/inc/cart-page.php';
$pieces = [];
foreach (json_decode($argv[3], true) as $name => $code) {
	$pieces[$name] = eval('namespace MizzeySite\\\\Theme\\\\CheckoutPage; use function MizzeySite\\\\Theme\\\\Components\\\\button; use function MizzeySite\\\\Theme\\\\Components\\\\element; use function MizzeySite\\\\Theme\\\\Components\\\\loader; use function MizzeySite\\\\Theme\\\\Icons\\\\icon; return ' . $code . ';');
}
echo json_encode($pieces + ['codes' => \\MizzeySite\\Theme\\CartPage\\codes(new WC_Cart(), ['codes' => []]), 'applied' => \\MizzeySite\\Theme\\CartPage\\codes(new WC_Cart(), ['codes' => ['save10' => 0]]),
	'refused' => \\MizzeySite\\Theme\\CartPage\\code_field('', ' '),
	'applying' => \\MizzeySite\\Theme\\Components\\loader(['label' => __('Applying', 'mizzey-site')]),
	'updating' => \\MizzeySite\\Theme\\Components\\loader(['label' => __('Updating', 'mizzey-site')]),
	'words' => ['updating' => __('Updating', 'mizzey-site'), 'code' => __('Enter a code.', 'mizzey-site'), 'checking' => __('Checking', 'mizzey-site'), 'applying' => __('Applying', 'mizzey-site'),
		'failed' => __('That did not work. Please try again.', 'mizzey-site')]]); }`;
const rendered = ( lang ) => JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME, JSON.stringify( { ...PIECES, loader: LOADER, placing: PLACING } ) ], { encoding: 'utf8' } ) );

const head = ( lang, styles = STYLES ) => `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
${ styles.map( ( name ) => `<link rel="stylesheet" href="/theme/assets/css/${ name }.css">` ).join( '' ) }
<script type="importmap">{"imports":{"mizzey-theme/phone":"/theme/assets/js/phone.js","mizzey-theme/stepper":"/theme/assets/js/stepper.js","mizzey-theme/cart-code":"/theme/assets/js/cart-code.js","@wordpress/interactivity":"/theme/wp.js"}}</script></head>`;

// The checkout with its three steps open at once (each answers on its own form) and the summary's code box.
const checkout = ( lang, html ) => `${ head( lang ) }<body><main class="mizzey-checkout" data-checkout data-step="address" data-cart="/store/cart" data-store-nonce="n"
	data-messages='${ JSON.stringify( { code: html.words.code, applying: html.words.applying, failed: html.words.failed, wait: 'Wait.' } ).replace( /'/g, '&#39;' ) }'>
<div class="mizzey-checkout__page"><div class="mizzey-checkout__main">
<section class="mizzey-checkout__section" data-checkout-address><div data-checkout-open>
<form class="mizzey-checkout__form" data-checkout-form action="/checkout/address" method="post" novalidate>${ html.icons }
<div data-checkout-alert hidden tabindex="-1"><span data-checkout-alert-text></span></div><input type="hidden" name="full_name" value="Mona">${ html.address }</form></div>
<div data-checkout-done hidden><span data-checkout-done-line></span></div></section>
<section class="mizzey-checkout__section" data-checkout-shipping><form data-checkout-shipping-form action="/checkout/shipping" method="post">
<label class="mizzey-checkout__method"><input type="radio" name="rate" value="flat" checked></label>${ html.payment }</form></section>
<section class="mizzey-checkout__section" data-checkout-payment><form data-checkout-payment-form action="/checkout/payment" method="post">
<label class="mizzey-checkout__method"><input type="radio" name="method" value="cod" checked></label>${ html.review }</form></section>
</div><div data-checkout-part="summary"><aside class="mizzey-checkout__summary">${ html.codes }</aside></div></div>
<p data-checkout-live></p>${ html.loader }</main>
<script type="module" src="/theme/assets/js/checkout-page.js"></script></body></html>`;

// The cart's summary with the code box, its total and Checkout, and the templates cart-page.php prints for them.
const summary = ( codes ) => `<h1 tabindex="-1">Cart</h1>
<div class="mizzey-cart__summary">${ codes }<p class="mizzey-cart__sum--total">Total EGP 900</p><a class="mizzey-button mizzey-button--primary mizzey-button--large mizzey-button--block mizzey-cart__checkout" href="/checkout/">Checkout</a></div><div class="mizzey-cart-bar"><a class="mizzey-button mizzey-button--primary mizzey-cart-bar__checkout" href="/checkout/">Checkout</a></div>`;
const cart = ( lang, html, codes = html.codes ) => `${ head( lang, [ ...STYLES.slice( 0, 4 ), 'cart-only' ] ) }<body><main class="mizzey-cart">${ summary( codes ) }</main>
<p data-cart-status='${ JSON.stringify( { enterCode: html.words.code, codeRemoved: 'Code removed.', failed: html.words.failed, store: '/store/cart/' } ) }'></p>
<template id="mizzey-cart-code-refused">${ html.refused }</template><template id="mizzey-cart-applying">${ html.applying }</template>
<template id="mizzey-cart-updating">${ html.updating }</template>
<template id="mizzey-cart-error"><p class="mizzey-cart__error"><span></span></p></template>
<script type="module" src="/theme/assets/js/cart-page.js"></script></body></html>`;

async function open( browser, body, options = {} ) {
	const context = await browser.newContext( { viewport: { width: options.width || 1280, height: 1400 }, reducedMotion: 'reduce' } );
	const posts = [];
	const errors = [];
	const written = []; // What the browser writes in its console as an error.
	const log = []; // Every request but the theme's own files, and cart-code.js.
	await context.route( '**/*', async ( route ) => {
		const request = route.request();
		const url = new URL( request.url() );
		if ( url.origin !== ORIGIN ) {
			return route.abort();
		}
		if ( ! url.pathname.startsWith( '/theme/' ) || url.pathname.endsWith( '/cart-code.js' ) ) log.push( `${ request.method() } ${ url.pathname.replace( /^\/theme.*\//, '' ) }${ url.search }` );
		// A page that asks to go elsewhere and is not taken there (204) stays as it is.
		if ( options.stays && request.isNavigationRequest() && log.length > 1 && log.push( 'stays' ) && options.stays-- ) return route.fulfill( { status: 204 } );
		if ( 'POST' === request.method() ) {
			posts.push( url.pathname );
			await new Promise( ( done ) => setTimeout( done, options.hold || HOLD ) );
			// The site's own answer to a refused code: a 200 that carries it (code_refused(), inc/cart-page.php).
			if ( options.refusal ) return route.fulfill( { status: options.refusal.data?.status || 200, contentType: 'application/json', body: JSON.stringify( options.refusal ) } ).catch( () => {} );
			if ( options.answer ) return route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { mizzey_page: options.answer } ) } ).catch( () => {} );
			return route.fulfill( { status: 400, contentType: 'application/json', body: JSON.stringify( { ok: false, errors: {}, message: 'No.', code: 'refused' } ) } ).catch( () => {} );
		}
		if ( options.lost && url.pathname.endsWith( options.lost ) ) return route.abort();
		if ( options.held && url.pathname.endsWith( '/cart-code.js' ) ) await options.held;
		if ( '/theme/wp.js' === url.pathname ) return route.fulfill( { contentType: 'text/javascript', body: WP } );
		if ( '/theme/header.js' === url.pathname ) return route.fulfill( { contentType: 'text/javascript', body: source( 'assets', 'js', 'header.js' ) + '\npressFeedback();' } );
		// The page itself takes its time, once it has been here.
		if ( options.slowly && request.isNavigationRequest() && log.length > 1 ) await new Promise( ( done ) => setTimeout( done, options.slowly ) );
		if ( '/store/cart/' === url.pathname ) return route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { mizzey_page: options.fresh } ) } );
		if ( url.pathname.startsWith( '/theme/' ) ) {
			const file = path.join( THEME, url.pathname.replace( /^\/theme\//, '' ) );
			const types = { '.css': 'text/css', '.js': 'text/javascript' };
			return fs.existsSync( file ) ? route.fulfill( { status: 200, contentType: types[ path.extname( file ) ] || 'application/octet-stream', body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
		}
		return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body } );
	} );
	const tab = await context.newPage();
	if ( options.script ) await tab.addInitScript( options.script );
	// (A page left in mid-transition: early-taps.js, not on these pages, takes that word.)
	tab.on( 'pageerror', ( error ) => /ViewTransition opt-in/.test( error.message ) || errors.push( error.message ) );
	tab.on( 'console', ( line ) => 'error' === line.type() && written.push( line.text() ) );
	if ( options.clean ) { tab.on( 'console', ( line ) => 'error' === line.type() && errors.push( line.text() ) ); }
	await tab.goto( ORIGIN + ( options.path || '/checkout/' ) );
	await tab.waitForLoadState( 'load' );
	await tab.waitForTimeout( 100 );
	return { context, tab, posts, errors, log, written };
}

/** What one button shows: its words, its loader and the loader's name, its width and aria-busy. */
const button = ( tab, selector ) => tab.evaluate( ( selector ) => {
	const el = document.querySelector( selector );
	const loader = el.querySelector( '.mizzey-loader' );
	return { busy: el.getAttribute( 'aria-busy' ), words: el.textContent.trim(), loader: loader ? loader.getAttribute( 'aria-label' ) : null,
		role: loader ? loader.getAttribute( 'role' ) : null, after: loader ? getComputedStyle( loader, '::after' ).content : null, dots: loader ? loader.querySelectorAll( '.mizzey-loader__dot' ).length : 0,
		width: Math.round( el.getBoundingClientRect().width * 10 ) / 10 };
}, selector );

/** The code field as the shopper sees it: the error class, aria, the sentence under it, the alert inside, the focus. */
const field = ( tab ) => tab.evaluate( () => {
	const input = document.querySelector( 'input[name="coupon_code"]' );
	const box = input.closest( '.mizzey-field' );
	const line = document.getElementById( input.getAttribute( 'aria-describedby' ) || '' );
	return { error: box.classList.contains( 'is-error' ), invalid: input.getAttribute( 'aria-invalid' ), said: line ? line.textContent.trim() : null,
		icon: Boolean( box.querySelector( '.mizzey-field__status' ) ), lineIcon: Boolean( line && line.querySelector( '.mizzey-field__message-icon' ) ),
		focused: document.activeElement === input, novalidate: input.form.noValidate, said2: document.querySelectorAll( '[data-checkout-said]:not([hidden])' ).length };
} );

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
	const STEPS = [ [ 'Continue to shipping', '[data-checkout-continue]', '/checkout/address' ], [ 'Continue to payment', '[data-checkout-to-payment]', '/checkout/shipping' ], [ 'Continue to review', '[data-checkout-to-review]', '/checkout/payment' ] ];

	for ( const lang of [ 'en', 'ar' ] ) {
		const html = rendered( lang );
		// classed_button() in checkout-page.php adds this class to the step buttons.
		for ( const step of [ 'payment', 'review' ] ) {
			html[ step ] = html[ step ].replace( 'class="mizzey-button ', 'class="mizzey-checkout__continue mizzey-button ' );
		}
		for ( const [ name, selector, action ] of STEPS ) {
			await check( `[${ lang }] ${ name }: the words give way to the loader named "${ html.words.checking }", same width, aria-busy, a second press sends nothing, the words come back`, async () => {
				const { context, tab, posts, errors } = await open( browser, checkout( lang, html ) );
				const before = await button( tab, selector );
				assert.deepEqual( { busy: before.busy, loader: before.loader }, { busy: null, loader: null } );
				await tab.click( selector );
				await tab.waitForTimeout( 150 );
				const during = await button( tab, selector );
				assert.deepEqual( { busy: during.busy, words: during.words, loader: during.loader, role: during.role, dots: during.dots, after: during.after },
					{ busy: 'true', words: '', loader: html.words.checking, role: 'img', dots: 3, after: `"${ html.words.checking }"` }, 'the step button shows its word beside the dots (ckd-72)' );
				assert.ok( Math.abs( during.width - before.width ) <= 0.5, `the button keeps its width (${ before.width } then ${ during.width })` );
				await tab.click( selector, { force: true } ); // aria-disabled: Playwright would wait, a shopper would not.
				await tab.waitForTimeout( HOLD + 300 );
				assert.deepEqual( posts, [ action ], 'one request only' );
				const after = await button( tab, selector );
				assert.deepEqual( { busy: after.busy, loader: after.loader, words: after.words }, { busy: null, loader: null, words: before.words } );
				assert.deepEqual( errors, [] );
				await context.close();
			} );
		}
		await check( `[${ lang }] Back from the browser memory while a step waits gives the words back and the press works again`, async () => {
			const { context, tab, posts } = await open( browser, checkout( lang, html ) );
			const selector = '[data-checkout-continue]'; // Back brings the page back on Address, the only step shown.
			const words = ( await button( tab, selector ) ).words;
			await tab.click( selector );
			await tab.waitForTimeout( 100 );
			await tab.evaluate( () => window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) );
			const back = await button( tab, selector );
			assert.deepEqual( { busy: back.busy, loader: back.loader, words: back.words }, { busy: null, loader: null, words } );
			await tab.click( selector );
			await tab.waitForTimeout( HOLD + 300 );
			assert.equal( posts.length, 2, 'the press after Back sends the form' );
			await context.close();
		} );
		await check( `[${ lang }] checkout: an empty or spaces-only code is refused under the field ("${ html.words.code }"), nothing is sent, typing clears it`, async () => {
			const { context, tab, posts, errors } = await open( browser, checkout( lang, html ) );
			await tab.click( '.mizzey-cart__code-toggle' );
			for ( const typed of [ '', '   ' ] ) {
				await tab.fill( 'input[name="coupon_code"]', typed );
				await tab.click( '.mizzey-cart__code-apply' );
				await tab.waitForTimeout( 100 );
				assert.deepEqual( await field( tab ), { error: true, invalid: 'true', said: html.words.code, icon: true, lineIcon: true, focused: true, novalidate: true, said2: 0 }, `typed "${ typed }"` );
			}
			await tab.type( 'input[name="coupon_code"]', 'A' );
			const cleared = await field( tab );
			assert.deepEqual( { error: cleared.error, invalid: cleared.invalid, said: cleared.said, icon: cleared.icon }, { error: false, invalid: null, said: '', icon: false } );
			assert.deepEqual( posts, [], 'nothing is sent' );
			assert.deepEqual( errors, [] );
			await context.close();
		} );
		await check( `[${ lang }] checkout: Apply waits with the loader named "${ html.words.applying }", same width, and a second press sends nothing`, async () => {
			const { context, tab, posts } = await open( browser, checkout( lang, html ) );
			await tab.click( '.mizzey-cart__code-toggle' );
			await tab.fill( 'input[name="coupon_code"]', 'SAVE10' );
			const before = await button( tab, '.mizzey-cart__code-apply' );
			await tab.click( '.mizzey-cart__code-apply' );
			await tab.waitForTimeout( 150 );
			const during = await button( tab, '.mizzey-cart__code-apply' );
			assert.deepEqual( { busy: during.busy, words: during.words, loader: during.loader, dots: during.dots, after: during.after }, { busy: 'true', words: '', loader: html.words.applying, dots: 3, after: 'none' }, 'Apply shows the dots alone, no word' );
			assert.ok( Math.abs( during.width - before.width ) <= 0.5, `Apply keeps its width (${ before.width } then ${ during.width })` );
			await tab.click( '.mizzey-cart__code-apply', { force: true } );
			await tab.waitForTimeout( HOLD + 300 );
			assert.deepEqual( posts, [ '/store/cart/apply-coupon' ], 'one request only' );
			const after = await button( tab, '.mizzey-cart__code-apply' );
			assert.deepEqual( { busy: after.busy, words: after.words }, { busy: null, words: before.words } );
			await context.close();
		} );
		await check( `[${ lang }] checkout: a refused code, or one try too many, comes as a 200 and is said in the code's form, the console clean`, async () => {
			for ( const [ status, said ] of [ [ 400, 'We could not find this code.' ], [ 429, 'Wait.' ] ] ) {
				const { context, tab, posts, errors } = await open( browser, checkout( lang, html ), { clean: true, refusal: { code: 'refused', message: 'We could not find this code.', mizzey_refused: status } } );
				await tab.click( '.mizzey-cart__code-toggle' );
				await tab.fill( 'input[name="coupon_code"]', 'NOPE' );
				await tab.click( '.mizzey-cart__code-apply' );
				await tab.waitForTimeout( HOLD + 300 );
				const now = await tab.evaluate( () => {
					const input = document.querySelector( 'input[name="coupon_code"]' );
					return { said: [ ...input.form.querySelectorAll( '[data-checkout-said]:not([hidden])' ) ].map( ( line ) => line.textContent ), focused: document.activeElement === input, typed: input.value };
				} );
				assert.deepEqual( now, { said: [ said ], focused: true, typed: 'NOPE' }, `status ${ status }` );
				assert.deepEqual( posts, [ '/store/cart/apply-coupon' ] );
				assert.deepEqual( errors, [] );
				await context.close();
			}
		} );
		await check( `[${ lang }] checkout: a refused delivery method, or one change too many, comes as a 200 and is said in the Shipping step, the console clean`, async () => {
			for ( const [ status, said ] of [ [ 400, 'This method is not offered here.' ], [ 429, 'Wait.' ] ] ) {
				const { context, tab, posts, errors } = await open( browser, checkout( lang, html ), { clean: true, refusal: { code: 'refused', message: 'This method is not offered here.', mizzey_refused: status } } );
				await tab.evaluate( () => document.querySelector( 'input[name="rate"]' ).dispatchEvent( new Event( 'change', { bubbles: true } ) ) );
				await tab.waitForTimeout( HOLD + 300 );
				const lines = await tab.evaluate( () => [ ...document.querySelectorAll( '[data-checkout-said]:not([hidden])' ) ].map( ( line ) => [ Boolean( line.closest( '[data-checkout-shipping]' ) ), line.textContent ] ) );
				assert.deepEqual( lines, [ [ true, said ] ], `status ${ status }` );
				assert.deepEqual( posts, [ '/store/cart/select-shipping-rate' ] );
				assert.deepEqual( errors, [] );
				await context.close();
			}
		} );
		await check( `[${ lang }] checkout: Place order waits with the dots alone (no word beside them)`, async () => {
			const { context, tab } = await open( browser, checkout( lang, html ) );
			await tab.evaluate( ( placing ) => document.querySelector( 'main' ).insertAdjacentHTML( 'beforeend', `<div data-placing>${ placing }</div>` ), html.placing );
			const placing = await button( tab, '[data-placing] .mizzey-button' );
			assert.deepEqual( { busy: placing.busy, dots: placing.dots, after: placing.after }, { busy: 'true', dots: 3, after: 'none' } );
			await context.close();
		} );
		await check( `[${ lang }] phone Review: the summary toggle opens the summary above the steps and closes it back into the Review card (ckp-2, fix round C4)`, async () => {
			// The Review step as the server draws it for ?step=review: Address done, the disclosure above the steps.
			const page = checkout( lang, html ).replace( 'data-step="address"', 'data-step="review"' ).replace( 'mizzey-checkout__section" data-checkout-address', 'mizzey-checkout__section is-done" data-checkout-address' )
				.replace( '<div class="mizzey-checkout__page">', '<div class="mizzey-checkout__page"><div class="mizzey-checkout__disclosure-host"><button type="button" class="mizzey-checkout__disclosure" data-checkout-disclosure aria-expanded="false">Order summary</button></div>' )
				.replace( '</div><div data-checkout-part="summary">', '<section class="mizzey-checkout__section mizzey-checkout__review" data-checkout-review><h2>Review</h2><p>Note</p></section></div><div class="mizzey-checkout__summary-host" data-checkout-part="summary">' );
			const { context, tab } = await open( browser, page, { path: '/checkout/?step=review', width: 390 } );
			const where = () => tab.evaluate( () => {
				const host = document.querySelector( '[data-checkout-part="summary"]' );
				const review = document.querySelector( '[data-checkout-review]' );
				const shown = host.querySelector( 'aside' ).firstElementChild.getBoundingClientRect().height > 0;
				return { inReview: review.contains( host ), shown, above: host.querySelector( 'aside' ).firstElementChild.getBoundingClientRect().top < review.getBoundingClientRect().top,
					expanded: document.querySelector( '[data-checkout-disclosure]' ).getAttribute( 'aria-expanded' ) };
			} );
			assert.deepEqual( await where(), { inReview: true, shown: true, above: false, expanded: 'false' }, 'closed: the summary sits in the Review card' );
			await tab.click( '[data-checkout-disclosure]' );
			assert.deepEqual( await where(), { inReview: false, shown: true, above: true, expanded: 'true' }, 'open: the summary shows above the steps' );
			await tab.click( '[data-checkout-disclosure]' );
			assert.deepEqual( await where(), { inReview: true, shown: true, above: false, expanded: 'false' }, 'closed again: back in the Review card' );
			// Change or Back from Review: the summary leaves the Review card and goes back beside the steps.
			await tab.evaluate( () => { history.pushState( null, '', '?step=payment' ); dispatchEvent( new Event( 'mizzey:checkout-step' ) ); } );
			assert.deepEqual( await tab.evaluate( () => [ document.querySelector( '[data-checkout-review]' ).contains( document.querySelector( '[data-checkout-part="summary"]' ) ),
				document.querySelector( '.mizzey-checkout__main' ).nextElementSibling === document.querySelector( '[data-checkout-part="summary"]' ) ] ), [ false, true ], 'back on Payment the summary is beside the steps again' );
			// Back to Review, then the window widens to a desktop: the summary goes back beside the steps.
			await tab.evaluate( () => { history.pushState( null, '', '?step=review' ); dispatchEvent( new Event( 'mizzey:checkout-step' ) ); } );
			assert.equal( ( await where() ).inReview, true, 'on Review again the summary is in the card' );
			await tab.setViewportSize( { width: 1280, height: 900 } );
			await tab.waitForTimeout( 50 );
			assert.equal( ( await where() ).inReview, false, 'a desktop keeps the summary beside the steps on Review' );
			await context.close();
		} );
		await check( `[${ lang }] the drawn glow (0 6px 16px, indigo at 22%) sits on Continue to payment, Continue to review and both Place order buttons, at rest and busy; the step words are 16/24 (fix round C4)`, async () => {
			const extra = `<div class="mizzey-checkout__place" id="place">${ html.place }</div><div class="mizzey-checkout-bar" id="bar">${ html.bar }</div>`;
			const { context, tab } = await open( browser, checkout( lang, html ).replace( '</aside>', extra + '</aside>' ), { width: 390 } );
			const glows = () => tab.evaluate( () => [ ...document.querySelectorAll( '[data-checkout-shipping-form] button, [data-checkout-payment-form] button, #place button, #bar button' ) ].map( ( button ) => {
				const shadows = [ getComputedStyle( button ).boxShadow, getComputedStyle( button, '::after' ).boxShadow ].join( ' ' );
				return shadows.includes( 'rgba(38, 59, 115, 0.22) 0px 6px 16px 0px' );
			} ) );
			// Place order stays disabled (no glow, as drawn) until Review; on Review it is enabled and glows.
			await tab.evaluate( () => document.querySelectorAll( '#place button, #bar button' ).forEach( ( button ) => { button.disabled = false; } ) );
			assert.deepEqual( await glows(), [ true, true, true, true ], 'at rest' );
			// The step buttons' words are 16/24 in both languages, as Address draws them.
			assert.deepEqual( await tab.evaluate( () => [ ...document.querySelectorAll( '[data-checkout-continue] .mizzey-button__label, [data-checkout-shipping-form] button .mizzey-button__label, [data-checkout-payment-form] button .mizzey-button__label' ) ]
				.map( ( label ) => `${ getComputedStyle( label ).fontSize }/${ getComputedStyle( label ).lineHeight }` ) ), [ '16px/24px', '16px/24px', '16px/24px' ], 'the step button words' );
			await tab.evaluate( () => document.querySelectorAll( '[data-checkout-shipping-form] button, [data-checkout-payment-form] button, #place button, #bar button' ).forEach( ( button ) => { button.setAttribute( 'aria-busy', 'true' ); button.setAttribute( 'data-mizzey-busy', '' ); } ) );
			assert.deepEqual( await glows(), [ true, true, true, true ], 'busy' );
			await context.close();
		} );
		await check( `[${ lang }] desktop: the Review number is 12/12/900 like the other steps, the pay page's stays 12/16/700; the summary tiles are 56 with 12 corners and a 44 picture (ckd-2, ckd-3, ckd-26, fix round C4)`, async () => {
			const extra = '<span class="mizzey-checkout__number is-current is-final" id="n1">4</span>'
				+ '<div class="mizzey-pay"><span class="mizzey-checkout__number is-current is-final" id="n2">1</span></div>'
				+ '<aside class="mizzey-checkout__summary"><span class="mizzey-checkout__line-tile" id="tile"><img class="mizzey-checkout__line-image" id="pic" alt="" width="400" height="400" src="data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22400%22 height=%22400%22/%3E"></span></aside>';
			const { context, tab } = await open( browser, checkout( lang, html ).replace( '<div class="mizzey-checkout__main">', '<div class="mizzey-checkout__main">' + extra ), { width: 1440 } );
			const got = await tab.evaluate( () => {
				const css = ( id ) => getComputedStyle( document.getElementById( id ) );
				const n = ( id ) => [ css( id ).fontSize, css( id ).lineHeight, css( id ).fontWeight ];
				const pic = document.getElementById( 'pic' ).getBoundingClientRect();
				return { review: n( 'n1' ), pay: n( 'n2' ), tile: [ css( 'tile' ).inlineSize, css( 'tile' ).borderTopLeftRadius ], picture: Math.round( pic.width ) };
			} );
			assert.deepEqual( got, { review: [ '12px', '12px', '900' ], pay: [ '12px', '16px', '700' ], tile: [ '56px', '12px' ], picture: 44 } );
			await context.close();
		} );
		await check( `[${ lang }] cart: an empty or spaces-only code is refused under the field ("${ html.words.code }"), nothing is sent, typing clears it`, async () => {
			const { context, tab, posts, errors } = await open( browser, cart( lang, html ), { path: '/cart/' } );
			await tab.click( '.mizzey-cart__code-toggle' );
			for ( const typed of [ '', '   ' ] ) {
				await tab.fill( 'input[name="coupon_code"]', typed );
				await tab.click( '.mizzey-cart__code-apply' );
				await tab.waitForTimeout( 100 );
				assert.deepEqual( await field( tab ), { error: true, invalid: 'true', said: html.words.code, icon: true, lineIcon: true, focused: true, novalidate: true, said2: 0 }, `typed "${ typed }"` );
			}
			await tab.type( 'input[name="coupon_code"]', 'A' );
			const cleared = await field( tab );
			assert.deepEqual( { error: cleared.error, invalid: cleared.invalid, said: cleared.said, icon: cleared.icon }, { error: false, invalid: null, said: '', icon: false } );
			assert.deepEqual( posts, [], 'nothing is sent' );
			assert.deepEqual( errors, [] );
			await context.close();
		} );
		await check( `[${ lang }] cart: Apply waits with the loader, a second press sends nothing, and it comes back with the answer (cart-code.js)`, async () => {
			const { context, tab, posts, errors } = await open( browser, cart( lang, html ), { path: '/cart/' } );
			await tab.click( '.mizzey-cart__code-toggle' );
			assert.equal( ( await field( tab ) ).focused, true, 'the opened field has the focus at the press' );
			await tab.fill( 'input[name="coupon_code"]', 'SAVE10' );
			const before = await button( tab, '.mizzey-cart__code-apply' );
			await tab.click( '.mizzey-cart__code-apply' );
			await tab.click( '.mizzey-cart__code-apply', { force: true } );
			await tab.waitForTimeout( 150 );
			const during = await button( tab, '.mizzey-cart__code-apply' );
			assert.deepEqual( { busy: during.busy, words: during.words, dots: during.dots }, { busy: 'true', words: '', dots: 3 } );
			await tab.waitForTimeout( HOLD + 300 );
			assert.equal( posts.length, 1, 'one request only' );
			const after = await button( tab, '.mizzey-cart__code-apply' );
			assert.deepEqual( { busy: after.busy, words: after.words }, { busy: null, words: before.words } );
			assert.deepEqual( errors, [] );
			await context.close();
		} );
		await check( `[${ lang }] cart: with cart-code.js lost, the row still opens and Apply sends WooCommerce's own form, as with no script`, async () => {
			const { context, tab, posts, errors } = await open( browser, cart( lang, html ), { path: '/cart/', lost: '/cart-code.js' } );
			await tab.click( '.mizzey-cart__code-toggle' );
			await tab.fill( 'input[name="coupon_code"]', 'SAVE10' );
			const sent = tab.waitForRequest( ( request ) => request.isNavigationRequest() && request.method() === 'POST', { timeout: 3000 } );
			await tab.click( '.mizzey-cart__code-apply' );
			const body = new URLSearchParams( ( await sent ).postData() );
			assert.deepEqual( [ body.get( 'coupon_code' ), body.get( 'apply_coupon' ) ], [ 'SAVE10', '1' ] );
			await tab.waitForTimeout( 100 );
			assert.equal( posts.length, 1, 'sent once' );
			assert.deepEqual( errors, [] );
			await context.close();
		} );

		/* ---- The code's file held back, late or lost: the press counts from the press (072 C1 to C4, A10) ---- */

		const held = () => {
			let let_go;
			return { held: new Promise( ( done ) => ( let_go = done ) ), let_go: () => let_go() };
		};
		const page = ( codes ) => ( { html: summary( codes ), count: 1, items: [] } );
		const where = ( tab ) => tab.evaluate( () => location.pathname + location.search );
		// Each press of the code box: what is on the page before it, the press, and WooCommerce's own way.
		const PRESSES = {
			apply: { codes: html.codes, at: '.mizzey-cart__code-apply', sends: 'POST /store/cart/apply-coupon', own: 'POST /cart/', ready: async ( tab ) => {
				await tab.click( '.mizzey-cart__code-toggle' );
				await tab.fill( 'input[name="coupon_code"]', 'SAVE10' );
			} },
			remove: { codes: html.applied, at: '.mizzey-cart__code-remove', sends: 'POST /store/cart/remove-coupon', own: 'GET /cart/?remove_coupon=save10', ready: () => {} },
		};
		const after = ( log, first ) => log.filter( ( one ) => one !== 'GET cart-code.js' ).slice( first );
		for ( const [ act, { codes, at, sends, own, ready } ] of Object.entries( PRESSES ) ) {
			await check( `[${ lang }] cart: ${ act } with cart-code.js still on its way holds the cart from the press, and Checkout waits for the code's request`, async () => {
				const gate = held();
				const { context, tab, errors, log } = await open( browser, cart( lang, html, codes ), { path: '/cart/', held: gate.held, answer: page( act === 'apply' ? html.applied : html.codes ) } );
				await ready( tab );
				await tab.click( at );
				await tab.waitForTimeout( 80 );
				assert.equal( await tab.locator( '.mizzey-cart' ).getAttribute( 'aria-busy' ), 'true', 'the cart is busy from the press' );
				const during = await button( tab, at );
				assert.equal( during.busy, 'true', 'the pressed button waits' );
				if ( act === 'apply' ) assert.deepEqual( [ during.words, during.loader, during.dots ], [ '', html.words.applying, 3 ], 'with its loader' );
				await tab.click( at, { force: true } );
				await tab.click( '.mizzey-cart__checkout' );
				await tab.waitForTimeout( 200 );
				assert.deepEqual( after( log, 1 ), [], 'Checkout waits, nothing has left' );
				gate.let_go();
				await tab.waitForURL( '**/checkout/', { timeout: 4000 } );
				assert.deepEqual( after( log, 1 ).filter( ( one ) => one !== 'GET /store/cart/' ), [ sends, 'GET /checkout/' ], 'the code first, once, then Checkout' );
				assert.deepEqual( errors, [] );
				await context.close();
			} );
			await check( `[${ lang }] cart: ${ act } with cart-code.js too late (1 s) goes WooCommerce's own way, once, and a waiting Checkout does not take its place`, async () => {
				const gate = held();
				const { context, tab, errors, log } = await open( browser, cart( lang, html, codes ), { path: '/cart/', held: gate.held } );
				await ready( tab );
				await tab.click( at );
				await tab.click( '.mizzey-cart__checkout' );
				await tab.waitForTimeout( 600 );
				assert.deepEqual( after( log, 1 ), [], 'it waits for the file first' );
				await tab.waitForTimeout( 550 );
				gate.let_go();
				await tab.waitForTimeout( HOLD + 500 );
				assert.deepEqual( after( log, 1 ), [ own ], 'one request, its own' );
				assert.deepEqual( errors, [] );
				await context.close();
			} );
			await check( `[${ lang }] cart: ${ act } with cart-code.js too late and a repaint meanwhile still goes its own way`, async () => {
				const gate = held();
				const { context, tab, log } = await open( browser, cart( lang, html, codes ), { path: '/cart/', held: gate.held } );
				await ready( tab );
				await tab.click( at );
				await tab.evaluate( ( page ) => document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { cart: { mizzey_page: page } } } ) ), page( codes ) );
				await tab.waitForTimeout( 1000 + HOLD + 300 );
				assert.deepEqual( after( log, 1 ), [ own ] );
				gate.let_go();
				await context.close();
			} );
			await check( `[${ lang }] cart: ${ act } gone its own way, then Back from the browser memory: the cart is fresh and at rest`, async () => {
				const { context, tab, log } = await open( browser, cart( lang, html, codes ), { path: '/cart/', lost: '/cart-code.js', stays: 1 } );
				await ready( tab );
				await tab.click( at );
				await tab.waitForTimeout( 300 );
				assert.deepEqual( after( log, 1 ), [ own, 'stays' ] );
				await Promise.all( [ tab.waitForEvent( 'load', { timeout: 3000 } ), tab.evaluate( () => dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) ) ] );
				assert.equal( await tab.locator( '.mizzey-cart' ).getAttribute( 'aria-busy' ), null );
				await context.close();
			} );
			await check( `[${ lang }] cart: cart-code.js is asked for as the pointer or the focus reaches the code box, not with the page (${ act })`, async () => {
				for ( const way of [ 'hover', 'focus' ] ) {
					const { context, tab, log } = await open( browser, cart( lang, html, codes ), { path: '/cart/' } );
					assert.deepEqual( log, [ 'GET /cart/' ], 'not with the page' );
					await tab.locator( act === 'apply' ? '.mizzey-cart__code-toggle' : at )[ way ]();
					await tab.waitForTimeout( 150 );
					assert.deepEqual( log, [ 'GET /cart/', 'GET cart-code.js' ], way );
					await context.close();
				}
			} );
		}
		await check( `[${ lang }] cart: Remove code takes the code off in place, once; the focus goes to "Have a code?"`, async () => {
			const { context, tab, posts, errors } = await open( browser, cart( lang, html, html.applied ), { path: '/cart/', answer: page( html.codes ) } );
			const sent = tab.waitForRequest( '**/remove-coupon' );
			await tab.click( '.mizzey-cart__code-remove' );
			await tab.click( '.mizzey-cart__code-remove', { force: true } );
			assert.deepEqual( ( await sent ).postDataJSON(), { code: 'save10' } );
			await tab.waitForTimeout( HOLD + 300 );
			assert.deepEqual( posts, [ '/store/cart/remove-coupon' ], 'one request only' );
			assert.deepEqual( await tab.evaluate( () => [ document.activeElement.className, document.querySelector( '[data-cart-status]' ).textContent, document.querySelector( '.mizzey-cart' ).ariaBusy ] ),
				[ 'mizzey-cart__code-toggle', 'Code removed. Total EGP 900', null ] );
			assert.deepEqual( errors, [] );
			await context.close();
		} );
		for ( const fresh of [ true, false ] ) await check( `[${ lang }] cart: Remove code refused says so on the code box ${ fresh ? 'the repaint brought' : 'when the cart cannot be read again' }, and can be pressed again`, async () => {
			const { context, tab, posts, errors } = await open( browser, cart( lang, html, html.applied ), { path: '/cart/', fresh: fresh ? page( html.applied ) : undefined } );
			await tab.click( '.mizzey-cart__code-remove' );
			await tab.waitForTimeout( HOLD + 300 );
			assert.deepEqual( await tab.evaluate( () => [ ...document.querySelectorAll( '.mizzey-cart__code .mizzey-cart__error' ) ].map( ( el ) => el.textContent ) ), [ html.words.failed ] );
			await tab.click( '.mizzey-cart__code-remove' );
			await tab.waitForTimeout( 100 );
			assert.equal( posts.length, 2 );
			assert.deepEqual( errors, [] );
			await context.close();
		} );
		const said = lang === 'ar' ? 'انتهت صلاحية هذا الكود.' : 'This code has expired.';
		for ( const status of [ 400, 429 ] ) await check( `[${ lang }] cart: a code refused (${ status }) is said under the field with nothing written in the console, and the cart is not read again`, async () => {
			const refusal = { code: 400 === status ? 'mizzey_code_refused' : 'mizzey_cart_limit', message: said, mizzey_refused: status };
			const { context, tab, errors, log, written } = await open( browser, cart( lang, html ), { path: '/cart/', refusal, fresh: page( html.codes ) } );
			await PRESSES.apply.ready( tab );
			await tab.click( '.mizzey-cart__code-apply' );
			await tab.waitForTimeout( HOLD + 300 );
			assert.deepEqual( after( log, 1 ), [ 'POST /store/cart/apply-coupon' ], 'nothing changed, so nothing is read' );
			assert.deepEqual( await tab.evaluate( () => [ document.querySelector( '.mizzey-cart__code-field .mizzey-field__message-text' ).textContent, document.querySelector( 'input[name="coupon_code"]' ).value, document.activeElement.name, document.querySelector( '.mizzey-cart' ).ariaBusy ] ), [ said, 'SAVE10', 'coupon_code', null ] );
			assert.deepEqual( ( await button( tab, '.mizzey-cart__code-apply' ) ).busy, null );
			assert.deepEqual( [ ...written, ...errors ], [] );
			await context.close();
		} );
		const CHECKOUT = '.mizzey-cart__checkout';
		const BAR = '.mizzey-cart-bar__checkout';
		await check( `[${ lang }] cart: Checkout pressed while Apply waits shows the loader named "${ html.words.updating }", and a refused code keeps the shopper on the cart, at the code field`, async () => {
			const refusal = { code: 'mizzey_code_refused', message: said, mizzey_refused: 400 };
			const { context, tab, errors, log, written } = await open( browser, cart( lang, html ), { path: '/cart/', hold: 1500, refusal } );
			const before = await button( tab, CHECKOUT );
			const bar = await button( tab, BAR );
			await PRESSES.apply.ready( tab );
			await tab.click( '.mizzey-cart__code-apply' );
			await tab.click( CHECKOUT );
			await tab.waitForTimeout( 300 );
			const during = await button( tab, CHECKOUT );
			assert.deepEqual( [ during.busy, during.words, during.loader, during.dots ], [ 'true', '', html.words.updating, 3 ], 'Checkout waits as the store\'s held buttons do' );
			assert.deepEqual( await tab.locator( BAR ).evaluate( ( el ) => [ el.getAttribute( 'aria-busy' ), el.textContent.trim() ] ), [ 'true', '' ], 'the phone bar\'s too' );
			assert.ok( Math.abs( during.width - before.width ) <= 0.5, `it keeps its width (${ before.width } then ${ during.width })` );
			await tab.click( CHECKOUT, { force: true } );
			await tab.waitForTimeout( 1500 + 400 );
			assert.deepEqual( after( log, 1 ), [ 'POST /store/cart/apply-coupon' ], 'it does not go on' );
			assert.equal( await where( tab ), '/cart/' );
			const code = await field( tab );
			assert.deepEqual( [ code.said, code.error, code.focused ], [ said, true, true ], 'the refusal is said in place, with the focus' );
			assert.deepEqual( await button( tab, CHECKOUT ), before, 'Checkout is at rest again, as it was' );
			assert.deepEqual( await button( tab, BAR ), bar, 'the phone bar\'s too' );
			assert.equal( await tab.locator( CHECKOUT ).getAttribute( 'aria-disabled' ), null );
			assert.deepEqual( [ ...written, ...errors ], [] );
			await tab.click( CHECKOUT );
			await tab.waitForURL( '**/checkout/', { timeout: 3000 } );
			await context.close();
		} );
		await check( `[${ lang }] cart: Checkout pressed while Apply waits, and the session ran out: the cart is loaded again, not Checkout`, async () => {
			const { context, tab, log } = await open( browser, cart( lang, html ), { path: '/cart/', slowly: 300, refusal: { code: 'rest_cookie_invalid_nonce', message: 'No.', data: { status: 403 } } } );
			await PRESSES.apply.ready( tab );
			await tab.click( '.mizzey-cart__code-apply' );
			await tab.click( CHECKOUT );
			// The fresh cart is 300 ms on its way: a Checkout still waiting would go in that time.
			await tab.waitForTimeout( HOLD + 900 );
			assert.deepEqual( after( log, 1 ), [ 'POST /store/cart/apply-coupon', 'GET /cart/' ] );
			await context.close();
		} );
		await check( `[${ lang }] cart: Checkout pressed while Apply waits goes on once the code is applied, waiting on every frame, the repaint's too; Back from the browser memory is fresh`, async () => {
			const { context, tab, errors, log } = await open( browser, cart( lang, html ), { path: '/cart/', answer: page( html.applied ), stays: 1 } );
			await PRESSES.apply.ready( tab );
			await tab.click( '.mizzey-cart__code-apply' );
			await tab.click( CHECKOUT );
			await tab.evaluate( ( sel ) => {
				window.rest_ = [];
				const loop = () => {
					const el = document.querySelector( sel );
					window.rest_.push( [ el.getAttribute( 'aria-busy' ), el.textContent.trim(), !! document.querySelector( '.mizzey-cart__code-chip' ) ] );
					requestAnimationFrame( loop );
				};
				requestAnimationFrame( loop );
			}, CHECKOUT );
			await tab.waitForTimeout( HOLD + 300 );
			assert.deepEqual( after( log, 1 ), [ 'POST /store/cart/apply-coupon', 'GET /checkout/', 'stays' ], 'the code, then Checkout' );
			const seen = await tab.evaluate( () => window.rest_ );
			assert.ok( seen.some( ( [ , , chip ] ) => chip ), 'the cart was drawn again meanwhile' );
			assert.deepEqual( seen.filter( ( [ busy, words ] ) => busy !== 'true' || words ), [], 'no frame at rest' );
			await Promise.all( [ tab.waitForEvent( 'load', { timeout: 3000 } ), tab.evaluate( () => dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) ) ] );
			assert.equal( ( await button( tab, CHECKOUT ) ).busy, null );
			assert.deepEqual( errors, [] );
			await context.close();
		} );
		await check( `[${ lang }] cart: Checkout pressed while Apply waits, another link followed, then Back from the browser memory: the cart is fresh, and Checkout does not go by itself`, async () => {
			const { context, tab, errors, log } = await open( browser, cart( lang, html ), { path: '/cart/', slowly: 300, answer: page( html.applied ) } );
			await PRESSES.apply.ready( tab );
			await tab.click( '.mizzey-cart__code-apply' );
			await tab.click( CHECKOUT );
			assert.equal( ( await button( tab, CHECKOUT ) ).busy, 'true', 'Checkout waits' );
			// The page comes back as it was left. The fresh cart is 300 ms on its way: a Checkout still waiting goes in that time.
			await tab.evaluate( () => dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) );
			await tab.waitForTimeout( HOLD + 900 );
			assert.deepEqual( after( log, 1 ), [ 'POST /store/cart/apply-coupon', 'GET /cart/' ] );
			assert.equal( ( await button( tab, CHECKOUT ) ).busy, null, 'at rest' );
			assert.deepEqual( errors, [] );
			await context.close();
		} );
		await check( `[${ lang }] cart: Checkout gone on, then stopped (Escape, or the browser's Stop): pressed again it goes on, at once or after another change it waits for`, async () => {
			const { context, tab, errors, log } = await open( browser, cart( lang, html ), { path: '/cart/', answer: page( html.codes ), stays: 2 } );
			const apply = async () => {
				await PRESSES.apply.ready( tab );
				await tab.click( '.mizzey-cart__code-apply' );
				await tab.click( CHECKOUT, { force: true } );
				await tab.waitForTimeout( HOLD + 300 );
			};
			await apply();
			assert.deepEqual( after( log, 1 ), [ 'POST /store/cart/apply-coupon', 'GET /checkout/', 'stays' ], 'the first one went and was stopped' );
			await tab.click( CHECKOUT, { force: true } );
			await tab.waitForTimeout( 200 );
			assert.deepEqual( after( log, 4 ), [ 'GET /checkout/', 'stays' ], 'pressed again at once it goes, and is stopped too' );
			await apply();
			assert.deepEqual( after( log, 6 ), [ 'POST /store/cart/apply-coupon', 'GET /checkout/' ], 'pressed while a change waits it goes on after it' );
			assert.deepEqual( errors, [] );
			await context.close();
		} );
		await check( `[${ lang }] cart: a waiting Checkout keeps its Indigo and a waiting Apply its white (cart-only.css's D8 look is for a Checkout that cannot go)`, async () => {
			const { context, tab } = await open( browser, cart( lang, html ), { path: '/cart/', hold: 3000, refusal: { code: 'mizzey_code_refused', message: said, mizzey_refused: 400 } } );
			const look = ( at ) => tab.locator( at ).evaluate( ( el ) => {
				const s = getComputedStyle( el );
				return [ s.backgroundColor, s.color ];
			} );
			await tab.mouse.move( 0, 0 );
			const rest = [ await look( CHECKOUT ), await look( BAR ) ];
			await PRESSES.apply.ready( tab );
			await tab.click( '.mizzey-cart__code-apply' );
			await tab.waitForTimeout( 300 );
			assert.equal( ( await look( '.mizzey-cart__code-apply' ) )[ 0 ], 'rgb(255, 255, 255)', 'Apply waits in white, under the pointer' );
			await tab.click( CHECKOUT );
			await tab.waitForTimeout( 250 );
			assert.equal( ( await button( tab, CHECKOUT ) ).busy, 'true' );
			assert.deepEqual( ( await look( CHECKOUT ) )[ 1 ], rest[ 0 ][ 1 ], 'its dots stay white' );
			await tab.mouse.move( 0, 0 );
			await tab.waitForTimeout( 250 );
			assert.deepEqual( [ await look( CHECKOUT ), await look( BAR ) ], rest, 'Checkout keeps its colours, the phone bar\'s too' );
			assert.equal( ( await button( tab, CHECKOUT ) ).busy, 'true', 'and it still waits' );
			// The look D8 draws is still there for a Checkout that cannot go.
			await tab.evaluate( ( at ) => document.querySelector( at ).removeAttribute( 'aria-busy' ), BAR );
			await tab.waitForTimeout( 250 );
			assert.deepEqual( await look( BAR ), [ 'rgb(238, 241, 250)', 'rgb(91, 100, 128)' ], 'held for the shopper: Quiet and Muted' );
			await context.close();
		} );
		for ( const [ name, act, typed ] of [ [ 'Apply with a refused code', 'apply', 'SAVE10' ], [ 'Apply with an empty code', 'apply', '' ], [ 'Remove code refused', 'remove' ] ] ) {
			await check( `[${ lang }] cart: ${ name } leaves no button pressed (header.js's own press)`, async () => {
				const { codes, at, ready } = PRESSES[ act ];
				const { context, tab, errors } = await open( browser, cart( lang, html, codes ).replace( '</body>', '<script type="module" src="/theme/header.js"></script></body>' ), { path: '/cart/', refusal: { code: 'mizzey_code_refused', message: said, mizzey_refused: 400 }, fresh: page( codes ) } );
				await ready( tab );
				if ( ! typed && act === 'apply' ) await tab.fill( 'input[name="coupon_code"]', '' );
				await tab.waitForTimeout( 250 );
				await tab.evaluate( () => addEventListener( 'click', () => ( window.pressed_ = document.querySelectorAll( '.is-pressed' ).length ), true ) );
				await tab.click( at );
				await tab.waitForTimeout( HOLD + 600 );
				assert.equal( await tab.evaluate( () => window.pressed_ ), 1, 'it was pressed' );
				assert.equal( await tab.locator( '.is-pressed' ).count(), 0, 'and is at rest after the refusal' );
				assert.deepEqual( errors, [] );
				await context.close();
			} );
		}
		await check( `[${ lang }] cart: Remove code refused by the server is said on the code box of the cart as it is now, with nothing written in the console`, async () => {
			const { context, tab, errors, written } = await open( browser, cart( lang, html, html.applied ), { path: '/cart/', refusal: { code: 'woocommerce_rest_cart_coupon_invalid_code', message: 'x', mizzey_refused: 400 }, fresh: page( html.codes ) } );
			await tab.click( '.mizzey-cart__code-remove' );
			await tab.waitForTimeout( HOLD + 300 );
			// The code was already gone (another tab took it off): the box shows none, and the sentence is on it.
			assert.equal( await tab.locator( '.mizzey-cart__code-remove' ).count(), 0 );
			assert.deepEqual( await tab.locator( '.mizzey-cart__code .mizzey-cart__error' ).allTextContents(), [ html.words.failed ] );
			assert.deepEqual( [ ...written, ...errors ], [] );
			await context.close();
		} );
		await check( `[${ lang }] cart: with cart-code.js lost, Remove code goes to /cart/?remove_coupon=save10`, async () => {
			const { context, tab, errors } = await open( browser, cart( lang, html, html.applied ), { path: '/cart/', lost: '/cart-code.js' } );
			await tab.click( '.mizzey-cart__code-remove' );
			await tab.waitForTimeout( 400 );
			assert.equal( await where( tab ), '/cart/?remove_coupon=save10' );
			assert.deepEqual( errors, [] );
			await context.close();
		} );
		await check( `[${ lang }] cart: with cart-code.js lost, in a browser that does not name the pressed button, Apply still sends WooCommerce's own form`, async () => {
			const script = () => Object.defineProperty( SubmitEvent.prototype, 'submitter', { get: () => null } );
			for ( const way of [ 'press', 'Enter' ] ) {
				const { context, tab, posts } = await open( browser, cart( lang, html ), { path: '/cart/', lost: '/cart-code.js', script } );
				await PRESSES.apply.ready( tab );
				const sent = tab.waitForRequest( ( request ) => request.isNavigationRequest() && request.method() === 'POST', { timeout: 3000 } );
				await ( way === 'press' ? tab.click( '.mizzey-cart__code-apply' ) : tab.press( 'input[name="coupon_code"]', 'Enter' ) );
				const body = new URLSearchParams( ( await sent ).postData() );
				assert.deepEqual( [ body.get( 'coupon_code' ), body.get( 'apply_coupon' ) ], [ 'SAVE10', '1' ], way );
				await tab.waitForTimeout( 100 );
				assert.equal( posts.length, 1, 'sent once' );
				await context.close();
			}
		} );
	}
	await browser.close();

	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	}
} )();
