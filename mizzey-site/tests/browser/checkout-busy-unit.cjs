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
class WC_Cart {}
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php'; require $theme . '/inc/cart-page.php';
$pieces = [];
foreach (json_decode($argv[3], true) as $name => $code) {
	$pieces[$name] = eval('namespace MizzeySite\\\\Theme\\\\CheckoutPage; use function MizzeySite\\\\Theme\\\\Components\\\\button; use function MizzeySite\\\\Theme\\\\Components\\\\element; use function MizzeySite\\\\Theme\\\\Components\\\\loader; use function MizzeySite\\\\Theme\\\\Icons\\\\icon; return ' . $code . ';');
}
echo json_encode($pieces + ['codes' => \\MizzeySite\\Theme\\CartPage\\codes(new WC_Cart(), ['codes' => []]),
	'refused' => \\MizzeySite\\Theme\\CartPage\\code_field('', ' '),
	'applying' => \\MizzeySite\\Theme\\Components\\loader(['label' => __('Applying', 'mizzey-site')]),
	'words' => ['code' => __('Enter a code.', 'mizzey-site'), 'checking' => __('Checking', 'mizzey-site'), 'applying' => __('Applying', 'mizzey-site'),
		'failed' => __('That did not work. Please try again.', 'mizzey-site')]]); }`;
const rendered = ( lang ) => JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME, JSON.stringify( { ...PIECES, loader: LOADER, placing: PLACING } ) ], { encoding: 'utf8' } ) );

const head = ( lang ) => `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
${ STYLES.map( ( name ) => `<link rel="stylesheet" href="/theme/assets/css/${ name }.css">` ).join( '' ) }
<script type="importmap">{"imports":{"mizzey-theme/phone":"/theme/assets/js/phone.js","mizzey-theme/stepper":"/theme/assets/js/stepper.js"}}</script></head>`;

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

// The cart's code box with the templates cart-page.php prints for it.
const cart = ( lang, html ) => `${ head( lang ) }<body><main class="mizzey-cart"><h1 tabindex="-1">Cart</h1>
<div class="mizzey-cart__summary">${ html.codes }</div>
<p data-cart-status='${ JSON.stringify( { enterCode: html.words.code } ) }'></p>
<template id="mizzey-cart-code-refused">${ html.refused }</template><template id="mizzey-cart-applying">${ html.applying }</template>
<template id="mizzey-cart-error"><p class="mizzey-cart__error"><span></span></p></template></main>
<script type="module" src="/theme/assets/js/cart-page.js"></script></body></html>`;

async function open( browser, body, options = {} ) {
	const context = await browser.newContext( { viewport: { width: options.width || 1280, height: 1400 }, reducedMotion: 'reduce' } );
	const posts = [];
	const errors = [];
	await context.route( '**/*', async ( route ) => {
		const request = route.request();
		const url = new URL( request.url() );
		if ( url.origin !== ORIGIN ) {
			return route.abort();
		}
		if ( 'POST' === request.method() ) {
			posts.push( url.pathname );
			await new Promise( ( done ) => setTimeout( done, HOLD ) );
			if ( options.answer ) { return route.fulfill( { contentType: 'application/json', body: JSON.stringify( options.answer ) } ); }
			return route.fulfill( { status: 400, contentType: 'application/json', body: JSON.stringify( { ok: false, errors: {}, message: 'No.', code: 'refused' } ) } ).catch( () => {} );
		}
		if ( url.pathname.startsWith( '/theme/' ) ) {
			const file = path.join( THEME, url.pathname.replace( /^\/theme\//, '' ) );
			const types = { '.css': 'text/css', '.js': 'text/javascript' };
			return fs.existsSync( file ) ? route.fulfill( { status: 200, contentType: types[ path.extname( file ) ] || 'application/octet-stream', body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
		}
		return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body } );
	} );
	const tab = await context.newPage();
	tab.on( 'pageerror', ( error ) => errors.push( error.message ) );
	if ( options.answer ) { tab.on( 'console', ( line ) => 'error' === line.type() && errors.push( line.text() ) ); }
	await tab.goto( ORIGIN + ( options.path || '/checkout/' ) );
	await tab.waitForLoadState( 'load' );
	await tab.waitForTimeout( 100 );
	return { context, tab, posts, errors };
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
				const { context, tab, posts, errors } = await open( browser, checkout( lang, html ), { answer: { code: 'refused', message: 'We could not find this code.', mizzey_refused: status } } );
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
				const { context, tab, posts, errors } = await open( browser, checkout( lang, html ), { answer: { code: 'refused', message: 'This method is not offered here.', mizzey_refused: status } } );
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
	}
	await browser.close();

	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	}
} )();
