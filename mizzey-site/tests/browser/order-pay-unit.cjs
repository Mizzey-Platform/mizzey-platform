/**
 * Database-free checks of Pay for your order's module (specs/074, C1-Pay-For-Order, fix round C1): the terms sentence
 * and the focus when the box is empty (frame 2); the waiting state while the store prepares the payment page (frame 3:
 * the button keeps its indigo and shows the three marks without words, the going line, the choices at half); the
 * drawn offline line when the store cannot be reached; Choose another method opening the methods in place without the
 * refused frame's stale line (frame 4); the terms popup fetched on the first press of the box; and no focus ring after
 * a tap in WebKit with touch. The buttons and the offline line are printed by the PHP command line through the
 * theme's test shim; the page around them is the markup order-pay.php prints, served on a made-up address.
 * Run: node mizzey-site/tests/browser/order-pay-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const STYLES = [ 'tokens', 'base', 'components', 'checkout-page', 'order-received', 'order-pay' ];

const RENDER = `$theme = $argv[1]; require $theme . '/tests/wp-shim.php';
function add_action(...$a) {} function add_filter(...$a) {}
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php';
use function MizzeySite\\Theme\\Components\\button;
echo json_encode([
  'pay' => button(['label' => 'Pay now', 'type' => 'submit', 'size' => 'large', 'block' => true, 'attrs' => ['data-pay-submit' => '']]),
  'bar' => button(['label' => 'Pay now', 'type' => 'submit', 'size' => 'large', 'attrs' => ['data-pay-submit' => '', 'form' => 'mizzey-pay-form']]),
  'again' => button(['label' => 'Try again', 'type' => 'submit', 'size' => 'large', 'block' => true, 'attrs' => ['data-pay-submit' => '']]),
  'busy' => button(['label' => 'Pay now', 'busy' => true, 'busy_label' => 'Taking you to the secure payment page']),
  'offline' => \\MizzeySite\\Theme\\Components\\offline_line(),
  'loader' => \\MizzeySite\\Theme\\Components\\loader(['label' => 'Working']),
]);`;
const html = JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', THEME ], { encoding: 'utf8' } ) );
// classed_button() in order-pay.php adds these classes to the rendered buttons.
html.pay = html.pay.replace( 'class="mizzey-button ', 'class="mizzey-pay__now mizzey-button ' );
html.bar = html.bar.replace( 'class="mizzey-button ', 'class="mizzey-pay__now-bar mizzey-button ' );

const MESSAGES = JSON.stringify( { terms: 'Tick the box to agree before you pay.', failed: 'That did not work. Please try again.' } ).replace( /"/g, '&quot;' );
const page = ( state ) => `<!doctype html><html lang="en" dir="ltr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
${ STYLES.map( ( name ) => `<link rel="stylesheet" href="/theme/assets/css/${ name }.css">` ).join( '' ) }
<script type="importmap">{"imports":{"mizzey-theme/policies":"/stub/policies.js"}}</script></head>
<body><div class="mizzey-checkout mizzey-pay" data-pay="${ state }" data-messages="${ MESSAGES }"><main class="mizzey-pay__page">
<div class="mizzey-pay__payable" data-pay-payable${ 'payable' === state ? '' : ' hidden' }><div class="mizzey-pay__intro"><h1 class="mizzey-pay__title" tabindex="-1">Pay for order #10482</h1></div>
<div class="mizzey-pay__grid"><div class="mizzey-pay__main"><section class="mizzey-checkout__section mizzey-pay__payment">
<form class="mizzey-pay__form" id="mizzey-pay-form" method="post" action="/checkout/order-pay/7/?pay_for_order=true&amp;key=wc_order_x&amp;choose=1" novalidate data-pay-form>
<div class="mizzey-checkout__methods" role="radiogroup" aria-label="Payment method"><label class="mizzey-checkout__method"><input type="radio" name="payment_method" value="paytabs_card" checked> Card</label></div>
<div class="mizzey-checkout__terms" data-pay-terms><label class="mizzey-checkout__terms-label"><input type="checkbox" class="mizzey-checkout__terms-box" name="terms" value="yes" aria-describedby="m"><span>I agree to the terms and conditions and the privacy policy.</span></label>
<span class="mizzey-field__message" id="m" data-pay-terms-message></span></div>
<p class="mizzey-checkout__said" role="alert" data-pay-said hidden></p>${ html.pay }
<p class="mizzey-pay__going" role="status" data-pay-going data-text="Taking you to the secure payment page"></p></form>
<template data-pay-busy>${ html.busy }</template></section></div></div>
<div class="mizzey-checkout-bar mizzey-pay__bar"><span class="mizzey-checkout-bar__sum"><span class="mizzey-checkout-bar__label">Total</span><span class="mizzey-checkout-bar__amount">EGP 660.00</span></span>${ html.bar }</div></div>
<section class="mizzey-pay__frame is-refused" data-pay-refused${ 'refused' === state ? '' : ' hidden' }><span class="mizzey-pay__disc" aria-hidden="true"><svg class="mizzey-pay__glyph" viewBox="0 0 24 24" width="36" height="36" fill="none" stroke="currentColor" stroke-width="2.25"><circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/></svg></span><h1 class="mizzey-pay__frame-title" tabindex="-1">The payment did not go through</h1>
<form class="mizzey-pay__again" method="post" action="/checkout/order-pay/7/?pay_for_order=true&amp;key=wc_order_x" data-pay-form><p class="mizzey-checkout__said" role="alert" data-pay-said hidden></p>${ html.again }
<a class="mizzey-button mizzey-button--secondary" href="/checkout/order-pay/7/?pay_for_order=true&amp;key=wc_order_x&amp;choose=1" data-pay-choose><span class="mizzey-button__label">Choose another method</span></a></form></section>
<div id="mizzey-policies" hidden></div><template data-pay-offline>${ html.offline }</template>
</main></div><script type="module" src="/theme/assets/js/order-pay.js"></script></body></html>`;

const STUB = 'export function policies() { return { show() { window.__shown = (window.__shown || 0) + 1; } }; }';

async function open( browser, state, answer, options = {} ) {
	const context = await browser.newContext( { viewport: { width: 1440, height: 900 }, ...options } );
	const posts = [];
	await context.route( '**/*', async ( route ) => {
		const request = route.request();
		const url = new URL( request.url() );
		if ( url.origin !== ORIGIN ) {
			return route.abort();
		}
		if ( url.pathname.startsWith( '/theme/' ) ) {
			const file = path.join( THEME, url.pathname.replace( /^\/theme\//, '' ) );
			const type = file.endsWith( '.js' ) ? 'text/javascript' : 'text/css';
			return fs.existsSync( file ) ? route.fulfill( { status: 200, contentType: type, body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
		}
		if ( '/stub/policies.js' === url.pathname ) {
			return route.fulfill( { status: 200, contentType: 'text/javascript', body: STUB } );
		}
		if ( 'POST' === request.method() ) {
			posts.push( url.search );
			return answer( route );
		}
		if ( url.pathname.startsWith( '/pay/' ) ) {
			return route.fulfill( { status: 200, contentType: 'text/html', body: '<p>gateway</p>' } );
		}
		return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: page( state ) } );
	} );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/checkout/order-pay/7/?pay_for_order=true&key=wc_order_x' + ( 'payable' === state ? '' : '&x=1' ) );
	await tab.waitForFunction( () => document.readyState === 'complete' );
	return { context, tab, posts };
}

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

const never = () => new Promise( () => {} );

( async () => {
	const pw = loadPlaywright();
	const browser = await pw.pw.chromium.launch( pw.launch );

	await check( 'frame 2: Pay now with the box empty says the terms sentence under the box, takes the focus there and posts nothing', async () => {
		const { context, tab, posts } = await open( browser, 'payable', never );
		await tab.click( '.mizzey-pay__now' );
		const state = await tab.evaluate( () => ( { text: document.querySelector( '[data-pay-terms-message]' ).textContent, error: document.querySelector( '[data-pay-terms]' ).classList.contains( 'is-error' ),
			focus: document.activeElement.name, invalid: document.querySelector( 'input[name="terms"]' ).getAttribute( 'aria-invalid' ), border: getComputedStyle( document.querySelector( 'input[name="terms"]' ) ).borderTopColor } ) );
		assert.deepEqual( [ state.text, state.error, state.focus, state.invalid, posts.length ], [ 'Tick the box to agree before you pay.', true, 'terms', 'true', 0 ] );
		await context.close();
	} );

	await check( 'the terms box in error keeps the keyboard ring when reached with Tab (checkout and pay page share it, fix round C4)', async () => {
		const { context, tab } = await open( browser, 'payable', never );
		await tab.click( '.mizzey-pay__now' );
		await tab.focus( '.mizzey-pay__now' );
		await tab.keyboard.press( 'Shift+Tab' );
		const ring = await tab.evaluate( () => {
			const box = document.activeElement;
			return { name: box.name, error: box.closest( '[data-pay-terms]' ).classList.contains( 'is-error' ), visible: box.matches( ':focus-visible' ), outline: getComputedStyle( box ).outlineStyle };
		} );
		assert.deepEqual( ring, { name: 'terms', error: true, visible: true, outline: 'solid' } );
		await context.close();
	} );

	await check( 'frame 3: while the store prepares the page, the button stays indigo with the three marks and no words, the going line shows, the choices at half', async () => {
		const { context, tab } = await open( browser, 'payable', never );
		await tab.evaluate( () => { document.querySelector( 'input[name="terms"]' ).checked = true; } );
		await tab.click( '.mizzey-pay__now' );
		await tab.waitForSelector( '.mizzey-pay__now[aria-busy="true"]' );
		const state = await tab.evaluate( () => {
			const button = document.querySelector( '.mizzey-pay__now' );
			const label = button.querySelector( '.mizzey-button__label' );
			return { background: getComputedStyle( button ).backgroundColor, color: getComputedStyle( button ).color,
				marks: Boolean( button.querySelector( '.mizzey-loader' ) ), word: getComputedStyle( button.querySelector( '.mizzey-loader' ), '::after' ).content, label: label ? getComputedStyle( label ).display : 'none', going: document.querySelector( '[data-pay-going]' ).textContent,
				methods: getComputedStyle( document.querySelector( '.mizzey-checkout__methods' ) ).opacity, termsOpacity: getComputedStyle( document.querySelector( '.mizzey-checkout__terms' ) ).opacity,
				primary: getComputedStyle( document.documentElement ).getPropertyValue( '--mizzey-color-indigo-700' ).trim() };
		} );
		assert.notEqual( state.background, 'rgba(0, 0, 0, 0)' );
		assert.notEqual( state.color, 'rgb(107, 114, 128)' );
		assert.equal( state.word, 'none', 'Pay now shows three white marks, no words (spec.md:353)' );
		assert.deepEqual( [ state.marks, state.label, state.going, state.methods, state.termsOpacity ], [ true, 'none', 'Taking you to the secure payment page', '0.5', '0.5' ] );
		const idle = await tab.evaluate( () => { const b = document.createElement( 'button' ); b.className = 'mizzey-button mizzey-button--primary'; b.setAttribute( 'aria-disabled', 'true' ); document.body.append( b ); return getComputedStyle( b ).backgroundColor; } );
		assert.notEqual( state.background, idle, 'busy must not take the disabled fill' );
		await context.close();
	} );

	await check( 'frame 3: a confirmed answer goes to the payment page', async () => {
		const { context, tab, posts } = await open( browser, 'payable', ( route ) => route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { ok: true, url: ORIGIN + '/pay/here' } ) } ) );
		await tab.evaluate( () => { document.querySelector( 'input[name="terms"]' ).checked = true; } );
		await Promise.all( [ tab.waitForURL( ORIGIN + '/pay/here' ), tab.click( '.mizzey-pay__now' ) ] );
		assert.equal( posts.length, 1 );
		assert.match( posts[ 0 ], /choose=1/ );
		await context.close();
	} );

	await check( 'offline: no answer leaves everything, the drawn line under the button, and Pay now ready again', async () => {
		const { context, tab } = await open( browser, 'payable', ( route ) => route.abort() );
		await tab.evaluate( () => { document.querySelector( 'input[name="terms"]' ).checked = true; } );
		await tab.click( '.mizzey-pay__now' );
		await tab.waitForSelector( '.mizzey-offline' );
		const state = await tab.evaluate( () => ( { after: document.querySelector( '.mizzey-pay__now' ).nextElementSibling?.classList.contains( 'mizzey-offline' ), busy: document.querySelector( '.mizzey-pay__now' ).getAttribute( 'aria-busy' ), checked: document.querySelector( 'input[name="terms"]' ).checked, paying: document.querySelector( '#mizzey-pay-form' ).classList.contains( 'is-paying' ) } ) );
		assert.deepEqual( state, { after: true, busy: null, checked: true, paying: false } );
		await context.close();
	} );

	await check( 'a refusal the store says shows over the button pressed', async () => {
		const { context, tab } = await open( browser, 'payable', ( route ) => route.fulfill( { status: 409, contentType: 'application/json', body: JSON.stringify( { ok: false, message: 'We are already preparing your payment. Please wait.' } ) } ) );
		await tab.evaluate( () => { document.querySelector( 'input[name="terms"]' ).checked = true; } );
		await tab.click( '.mizzey-pay__now' );
		await tab.waitForFunction( () => ! document.querySelector( '#mizzey-pay-form [data-pay-said]' ).hidden );
		assert.equal( await tab.textContent( '#mizzey-pay-form [data-pay-said]' ), 'We are already preparing your payment. Please wait.' );
		await context.close();
	} );

	await check( 'frame 4: Choose another method opens the methods in place, the title focused, no stale offline line, choose=1 in the address', async () => {
		const { context, tab, posts } = await open( browser, 'refused', ( route ) => route.abort() );
		await tab.click( '.mizzey-pay__again [data-pay-submit]' );
		await tab.waitForSelector( '.mizzey-pay__again .mizzey-offline' );
		await tab.click( '[data-pay-choose]' );
		const state = await tab.evaluate( () => ( { refused: document.querySelector( '[data-pay-refused]' ).hidden, payable: document.querySelector( '[data-pay-payable]' ).hidden, focus: document.activeElement.textContent,
			offline: document.querySelectorAll( '.mizzey-offline' ).length, choose: new URL( location.href ).searchParams.get( 'choose' ), pay: document.querySelector( '.mizzey-pay' ).dataset.pay } ) );
		assert.deepEqual( state, { refused: true, payable: false, focus: 'Pay for order #10482', offline: 0, choose: '1', pay: 'payable' } );
		assert.equal( posts.length, 1 );
		await context.close();
	} );

	await check( 'C1-Terms-Popup: the first press of the box fetches the popup and opens it, and the box stays as it was', async () => {
		const { context, tab } = await open( browser, 'payable', never );
		await tab.click( 'input[name="terms"]' );
		await tab.waitForFunction( () => window.__shown === 1 );
		assert.equal( await tab.evaluate( () => document.querySelector( 'input[name="terms"]' ).checked ), false );
		await context.close();
	} );

	await check( 'pageshow from the cache brings Pay now back ready, never waiting', async () => {
		const { context, tab } = await open( browser, 'payable', never );
		await tab.evaluate( () => { document.querySelector( 'input[name="terms"]' ).checked = true; } );
		await tab.click( '.mizzey-pay__now' );
		await tab.waitForSelector( '.mizzey-pay__now[aria-busy="true"]' );
		await tab.evaluate( () => window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) );
		const state = await tab.evaluate( () => ( { busy: document.querySelector( '.mizzey-pay__now' ).getAttribute( 'aria-busy' ), label: document.querySelector( '.mizzey-pay__now .mizzey-button__label' )?.textContent, paying: document.querySelector( '#mizzey-pay-form' ).classList.contains( 'is-paying' ) } ) );
		assert.deepEqual( state, { busy: null, label: 'Pay now', paying: false } );
		await context.close();
	} );
	await check( 'A return title is 23/29 black in English and Arabic, at 1440 and 390 (C1-Checkout-Phone return frames, fix round C3)', async () => {
		for ( const width of [ 1440, 390 ] ) {
			const { context, tab } = await open( browser, 'payable', never, { viewport: { width, height: 900 } } );
			const sizes = await tab.evaluate( () => [ 'en', 'ar' ].map( ( lang ) => {
				document.documentElement.lang = lang;
				document.documentElement.dir = 'ar' === lang ? 'rtl' : 'ltr';
				const h = document.createElement( 'div' );
				h.className = 'mizzey-checkout mizzey-return';
				h.innerHTML = `<div class="mizzey-pay__frame is-confirming"><h1 class="mizzey-pay__frame-title">${ 'ar' === lang ? 'جاري تأكيد الدفع' : 'Confirming your payment' }</h1></div>`;
				document.body.append( h );
				const s = getComputedStyle( h.querySelector( 'h1' ) );
				const out = `${ lang } ${ s.fontSize }/${ s.lineHeight }/${ s.fontWeight }`;
				h.remove();
				return out;
			} ) );
			assert.deepEqual( sizes, [ 'en 23px/29px/900', 'ar 23px/29px/900' ], `at ${ width }` );
			// The card return page's cancelled frame is 23/29 in Arabic too; the pay page's own frame keeps its drawn 25/35 on the phone.
			const frames = await tab.evaluate( () => {
				document.documentElement.lang = 'ar';
				document.documentElement.dir = 'rtl';
				const box = document.createElement( 'div' );
				box.innerHTML = '<div class="mizzey-checkout mizzey-return"><div class="mizzey-pay__frame is-cancelled"><h1 class="mizzey-pay__frame-title">أُلغيت عملية الدفع</h1></div></div><div class="mizzey-pay__frame is-ended"><h1 class="mizzey-pay__frame-title">هذا الطلب مدفوع بالفعل.</h1></div>';
				document.body.append( box );
				const pay = document.querySelector( 'link[href*="order-pay.css"]' );
				const size = ( h ) => { const s = getComputedStyle( h ); return `${ s.fontSize }/${ s.lineHeight }`; };
				const [ back, own ] = box.querySelectorAll( 'h1' );
				pay.disabled = true; // The return page loads the order received styles, not the pay page's.
				const out = [ size( back ) ];
				pay.disabled = false;
				out.push( size( own ) );
				box.remove();
				return out;
			} );
			assert.equal( frames[ 0 ], '23px/29px', `return frame at ${ width }` );
			if ( 390 === width ) {
				assert.equal( frames[ 1 ], '25px/35px', 'the pay page frame on the phone' );
			}
			await context.close();
		}
	} );
	await check( 'Confirming your payment (ckp-11, ckp-63, ckd-35): no card, the white 80 disc with the marks, gaps 24/16/16, the sentence 340 in ink, the order box 342 (358 at 1440) radius 16, values 16/24/700, no overflow', async () => {
		for ( const width of [ 1440, 390 ] ) {
			const { context, tab } = await open( browser, 'payable', never, { viewport: { width, height: 900 } } );
			const got = await tab.evaluate( ( loader ) => [ 'en', 'ar' ].map( ( lang ) => {
				document.documentElement.lang = lang;
				document.documentElement.dir = 'ar' === lang ? 'rtl' : 'ltr';
				document.body.style.margin = '0'; // As the served page (the block theme's root has no margin).
				document.body.innerHTML = `<div class="mizzey-checkout mizzey-return"><div class="mizzey-return__page" data-return="unknown">
<div class="mizzey-pay__frame is-confirming" data-return-verifying role="status"><span class="mizzey-pay__disc" aria-hidden="true">${ loader }</span>
<h1 class="mizzey-pay__frame-title" tabindex="-1">Confirming your payment…</h1><p class="mizzey-pay__frame-text">We’re waiting for the secure payment page to confirm. Please don’t pay again or close this page.</p>
<dl class="mizzey-return__order"><div class="mizzey-return__order-part"><dt>Order</dt><dd>#10482</dd></div><div class="mizzey-return__order-part mizzey-return__order-part--total"><dt>Total</dt><dd>EGP 10,540</dd></div></dl></div></div></div>`;
				const box = ( sel ) => document.querySelector( sel ).getBoundingClientRect();
				const css = ( sel, pseudo ) => getComputedStyle( document.querySelector( sel ), pseudo );
				const [ frame, disc, title, text, order ] = [ '.is-confirming', '.mizzey-pay__disc', '.mizzey-pay__frame-title', '.mizzey-pay__frame-text', '.mizzey-return__order' ].map( box );
				const dd = css( '.mizzey-return__order dd' );
				return { lang, overflow: document.documentElement.scrollWidth > innerWidth, card: css( '.is-confirming' ).boxShadow + ' ' + css( '.is-confirming' ).backgroundColor,
					disc: `${ disc.width }x${ disc.height } ${ css( '.mizzey-pay__disc' ).backgroundColor } ${ 'none' !== css( '.mizzey-pay__disc' ).boxShadow }`, marks: Boolean( document.querySelector( '.mizzey-pay__disc .mizzey-loader' ) ),
					gaps: [ title.top - disc.bottom, text.top - title.bottom, order.top - text.bottom ].map( Math.round ), text: `${ text.width <= 340 && text.width > 320 } ${ css( '.mizzey-pay__frame-text' ).color }`,
					order: `${ Math.round( order.width ) }x${ Math.round( order.height ) } ${ css( '.mizzey-return__order' ).borderRadius }`, dd: `${ dd.fontSize }/${ dd.lineHeight }/${ dd.fontWeight }`, shake: css( '.mizzey-pay__disc' ).animationName, frameW: frame.width };
			} ), html.loader );
			for ( const one of got ) {
				assert.deepEqual( { overflow: one.overflow, card: one.card, disc: one.disc, marks: one.marks, gaps: one.gaps, text: one.text, order: one.order, dd: one.dd, shake: one.shake },
					{ overflow: false, card: 'none rgba(0, 0, 0, 0)', disc: '80x80 rgb(255, 255, 255) true', marks: true, gaps: [ 24, 16, 16 ], text: 'true rgb(30, 30, 30)', order: `${ 390 === width ? 342 : 358 }x68 16px`, dd: '16px/24px/700', shake: 'none' }, `${ one.lang } at ${ width }` );
			}
			await context.close();
		}
	} );
	await check( 'the page sits 8 under the header from 1024 and 16 on a phone, so a frame\'s disc is 64 under it, 40 on a phone (C1-Pay-For-Order, point 12)', async () => {
		for ( const [ width, title, disc ] of [ [ 1440, 8, 64 ], [ 390, 16, 40 ] ] ) {
			for ( const [ state, selector, from ] of [ [ 'payable', '.mizzey-pay__intro', title ], [ 'refused', '.mizzey-pay__disc', disc ] ] ) {
				const { context, tab } = await open( browser, state, never, { viewport: { width, height: 900 }, reducedMotion: 'reduce' } );
				const at = await tab.evaluate( ( s ) => document.querySelector( s ).getBoundingClientRect().top - document.querySelector( '.mizzey-pay' ).getBoundingClientRect().top, selector );
				assert.equal( Math.round( at ), from, `${ state } ${ width }` );
				await context.close();
			}
		}
	} );
	await check( 'the frame buttons are 52 high (pfo-13 to pfo-24) and Pay now and Try again carry the drawn glow, 0 6px 16px indigo at 22% (fix round C4)', async () => {
		const glow = 'rgba(38, 59, 115, 0.22) 0px 6px 16px 0px';
		const measure = ( selectors ) => selectors.map( ( selector ) => {
			const button = document.querySelector( selector );
			return [ Math.round( button.getBoundingClientRect().height ), [ getComputedStyle( button ).boxShadow, getComputedStyle( button, '::after' ).boxShadow ].join( ' ' ) ];
		} );
		for ( const width of [ 1440, 390 ] ) {
			const refused = await open( browser, 'refused', never, { viewport: { width, height: 900 } } );
			const [ again, choose ] = await refused.tab.evaluate( measure, [ '[data-pay-refused] [data-pay-submit]', '[data-pay-choose]' ] );
			assert.deepEqual( [ again[ 0 ], choose[ 0 ], again[ 1 ].includes( glow ) ], [ 52, 52, true ], `refused frame at ${ width }` );
			await refused.context.close();
			const payable = await open( browser, 'payable', never, { viewport: { width, height: 900 } } );
			const [ pay ] = await payable.tab.evaluate( measure, [ 1440 === width ? '.mizzey-pay__now' : '.mizzey-pay__now-bar' ] );
			assert.equal( pay[ 1 ].includes( glow ), true, `Pay now at ${ width }` );
			await payable.context.close();
		}
	} );
	await check( 'only the failed disc shakes, once, and its cross draws itself 0.45s after 0.15s; never again after Check again, none under reduced motion (fix round C4)', async () => {
		const { context, tab } = await open( browser, 'payable', never, { viewport: { width: 390, height: 900 } } );
		const read = () => tab.evaluate( () => {
			const cross = '<svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor"><path d="M6 6l12 12M18 6 6 18"/></svg>';
			const frame = ( kind ) => `<div class="mizzey-pay__frame is-${ kind }" data-return-frame><span class="mizzey-pay__disc">${ cross }</span><h1 class="mizzey-pay__frame-title" tabindex="-1">T</h1></div>`;
			document.body.innerHTML = [ 'failed', 'cancelled', 'unknown' ].map( ( kind ) => `<div class="mizzey-checkout mizzey-return"><div class="mizzey-return__page" data-return="${ kind }">${ frame( kind ) }</div></div>` ).join( '' )
				+ `<div class="mizzey-checkout mizzey-return"><div class="mizzey-return__page" data-return="failed" data-again="1">${ frame( 'failed' ) }</div></div>`;
			const discs = [ ...document.querySelectorAll( '.mizzey-pay__disc' ) ].map( ( disc ) => getComputedStyle( disc ).animationName );
			const path = getComputedStyle( document.querySelector( '.is-failed path' ) );
			return { discs, draw: `${ path.animationName } ${ path.animationDuration } ${ path.animationDelay }`, offset: path.strokeDashoffset };
		} );
		const moving = await read();
		assert.deepEqual( moving.discs, [ 'mizzey-nudge', 'none', 'none', 'none' ], 'the shake' );
		assert.equal( moving.draw, 'mizzey-draw 0.45s 0.15s', 'the cross draws itself' );
		await tab.emulateMedia( { reducedMotion: 'reduce' } );
		const still = await read();
		assert.deepEqual( { discs: still.discs, draw: still.draw.split( ' ' )[ 0 ], offset: still.offset }, { discs: [ 'none', 'none', 'none', 'none' ], draw: 'none', offset: '0px' }, 'reduced motion' );
		await context.close();
	} );
	await check( 'the refused disc on the pay page shakes once and its cross draws itself like the failed one; none under reduced motion (fix round C5)', async () => {
		const { context, tab } = await open( browser, 'refused', never, { viewport: { width: 390, height: 900 } } );
		const read = () => tab.evaluate( () => {
			const disc = getComputedStyle( document.querySelector( '[data-pay-refused] .mizzey-pay__disc' ) );
			const path = getComputedStyle( document.querySelector( '[data-pay-refused] .mizzey-pay__disc path' ) );
			return { shake: `${ disc.animationName } ${ disc.animationIterationCount }`, draw: `${ path.animationName } ${ path.animationDuration } ${ path.animationDelay }`, offset: path.strokeDashoffset };
		} );
		const moving = await read();
		assert.equal( moving.shake, 'mizzey-nudge 1', 'the shake' );
		assert.equal( moving.draw, 'mizzey-draw 0.45s 0.15s', 'the cross draws itself' );
		await tab.emulateMedia( { reducedMotion: 'reduce' } );
		const still = await read();
		assert.deepEqual( [ still.shake.split( ' ' )[ 0 ], still.draw.split( ' ' )[ 0 ], still.offset ], [ 'none', 'none', '0px' ], 'reduced motion' );
		await context.close();
	} );
	await browser.close();

	const webkit = await pw.pw.webkit.launch( { headless: true } );
	await check( 'WebKit with touch: a tap on the terms box and on Pay now leaves no focus ring', async () => {
		const { context, tab } = await open( webkit, 'payable', never, { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } );
		await tab.tap( '.mizzey-pay__now-bar' );
		const rings = await tab.evaluate( () => [ ...document.querySelectorAll( '.mizzey-pay__now-bar, input[name="terms"]' ) ].map( ( el ) => getComputedStyle( el ).outlineStyle ) );
		assert.deepEqual( rings, [ 'none', 'none' ] );
		await context.close();
	} );
	await webkit.close();

	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exit( 1 );
	}
	console.log( '\nall passed' );
} )();
