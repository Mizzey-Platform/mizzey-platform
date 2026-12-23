/**
 * Database-free checks of the waiting state on every account form that waits on the server (the owner's comment on
 * Account details: "where is the loading while it submit?"). The drawn state is C1-Sign-Up-Flow "au-register, ready,
 * then waiting" and C1-Account-Motion-Additions 5.4: the words give way to the i-dot loader alone, named by the busy
 * word, the button keeps its width, aria-busy is true, a second press sends nothing, and the words come back when the
 * answer arrives. The sign-in screens' buttons wait by the C1-Components "Honest feedback" rule instead, checked in
 * sign-in-busy-unit.cjs (specs/068 FR-014); here only Sign in's Back check stays. Each form's real markup is printed by
 * the PHP command line through the theme's test shim (the tracking form, the address form and the delete confirmation
 * by their own functions; the profile and Sign in buttons by their own lines of their templates), served on a made-up
 * address with the theme's own CSS and
 * script, and the server's answer is held back. English and Arabic; WebKit with touch for no ring after a tap; reduced
 * motion keeps the dots still. Every request off the page is refused.
 * Run: node mizzey-site/tests/browser/form-busy-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const HOLD = 700; // ms the made-up server holds each answer.
const source = ( ...parts ) => fs.readFileSync( path.join( THEME, ...parts ), 'utf8' );
const CSS = [ 'tokens.css', 'components.css' ].map( ( name ) => source( 'assets', 'css', name ) ).join( '\n' );
const SCRIPTS = {
	'/account.js': source( 'assets', 'js', 'account.js' ),
	'/password-meter.js': source( 'assets', 'js', 'password-meter.js' ),
	'/policies.js': source( 'assets', 'js', 'policies.js' ),
	'/account-addresses.js': source( 'assets', 'js', 'account-addresses.js' ),
	'/account-tracking.js': source( 'assets', 'js', 'account-tracking.js' ),
};

// The busy word of each button, from the boards: "Updating" (C1-Account-Motion-Additions 5.4, C1-Sign-Up-Flow),
// "Checking" (C1-Sign-In, the code step), "Saving" (C1-Components), "Working" (C1-Sign-In, the Google button), and
// "Sending" (the store's own word for a message on its way; no board draws a sending button).
const WORDS = {
	en: { Updating: 'Updating', Checking: 'Checking', Saving: 'Saving', Working: 'Working', Sending: 'Sending' },
	ar: { Updating: 'جاري التحديث', Checking: 'جاري التحقق', Saving: 'جاري الحفظ', Working: 'جاري التنفيذ', Sending: 'جاري الإرسال' },
};

// Each in-place account button as its template prints it, cut from the template itself.
const cut = ( file, pattern ) => {
	const found = source( ...file.split( '/' ) ).match( pattern );
	assert.ok( found, `${ file } still prints the button (${ pattern })` );
	return found[ 1 ];
};
const BUTTONS = {
	profile: { word: 'Saving', code: '<?php echo ' + cut( 'inc/account-profile.php', /(button\(\['label' => __\('Save', 'mizzey-site'\), 'type' => 'submit'[\s\S]*?\]\]\))/ ) + '; ?>' },
	signIn: { word: 'Checking', code: cut( 'woocommerce/myaccount/form-login.php', /(<button type="submit"[^\n]*woocommerce-form-login__submit[^\n]*<\/button>)/ ) },
};

const RENDER = `namespace MizzeySite\\Accounts { class TrackOrder { const NONCE = 'track'; const NONCE_FIELD = 'track-nonce'; } class CustomerKey { public static function national($v) { return $v; } } }
namespace MizzeySite\\Account { class AddressBook { const LENGTHS = ['first_name' => 60, 'last_name' => 60, 'phone' => 32, 'state' => 10, 'city' => 80, 'district' => 80, 'place' => 10, 'address_1' => 200, 'building' => 40, 'floor' => 20, 'apartment' => 20, 'landmark' => 120]; public static function all($u) { return []; } }
	class AddressForm { public static function locations($v) { return ['city' => ['nasr' => 'Nasr City'], 'district' => ['d7' => 'District 7']]; } public static function district($a) { return 'District 7'; } public static function state() { return []; } } }
namespace MizzeySite\\Address { class AddressDirectory { const UNLISTED = '__unlisted'; public static function names($v) { return ['state' => [], 'city' => [], 'district' => []]; } public static function stateName($v) { return $v; } public static function stateNames() { return []; } } }
namespace MizzeySite\\Security { class Turnstile { public static function slot($form) { return ""; } } }
namespace MizzeySite\\Checkout { class EgyptianAddress { public static function line(...$a) { return implode(', ', array_filter($a)); } }
	class CheckoutAddress { public static function grouped($p) { return $p; } } }
namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; $theme = $argv[2]; require $theme . '/tests/wp-shim.php';
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function esc_html_e($t, $d = 'default') { echo esc_html(__($t, $d)); }
function esc_attr__($t, $d = 'default') { return esc_attr(__($t, $d)); } function esc_attr_e($t, $d = 'default') { echo esc_attr(__($t, $d)); }
function _x($t, $c, $d = 'default') { return __($t, $d); } function esc_html_x($t, $c, $d = 'default') { return esc_html(__($t, $d)); }
function add_action(...$a) {} function add_filter(...$a) {} function get_current_user_id() { return 7; } function wp_create_nonce($a) { return 'nonce'; }
function wp_nonce_field($a, $n, $r = true, $e = true) { $f = '<input type="hidden" name="' . $n . '" value="nonce">'; if ($e) { echo $f; } return $f; }
function get_permalink() { return 'http://store.test/track-order/'; } function wc_get_page_permalink($p) { return 'http://store.test/my-account/'; }
function wc_get_account_endpoint_url($e) { return 'http://store.test/my-account/' . $e . '/'; }
function add_query_arg($q, $u) { return $u . '?' . http_build_query($q); }
class MizzeyCountries { public function get_states($c) { return ['C' => 'Cairo', 'GZ' => 'Giza']; } }
function WC() { return (object) ['countries' => new MizzeyCountries(), 'session' => null, 'query' => null]; }
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php';
require $theme . '/inc/account-tracking.php'; require $theme . '/inc/account-addresses.php';
$address = ['id' => 'a1', 'default' => false, 'first_name' => 'Mona', 'last_name' => 'Adel', 'phone' => '+20 100 000 0000', 'state' => 'C', 'city' => 'nasr',
	'district' => 'd7', 'place' => 'apartment', 'address_1' => '12 Abbas El Akkad', 'building' => '4', 'floor' => '3', 'apartment' => '9', 'landmark' => ''];
$buttons = [];
foreach (json_decode($argv[3], true) as $name => $code) {
	ob_start(); eval('namespace MizzeyBusy; use function MizzeySite\\\\Theme\\\\Components\\\\button; use function MizzeySite\\\\Theme\\\\Components\\\\element; ?>' . $code); $buttons[$name] = ob_get_clean();
}
echo json_encode(['buttons' => $buttons,
	'track' => \\MizzeySite\\Theme\\AccountTracking\\lookup_form(['errors' => [], 'values' => ['orderid' => '', 'order_email' => ''], 'failed' => false]),
	'offline' => \\MizzeySite\\Theme\\AccountTracking\\failure_notice(true),
	'remove' => \\MizzeySite\\Theme\\AccountAddresses\\confirmation($address),
	'save' => \\MizzeySite\\Theme\\AccountAddresses\\address_form(['view' => 'edit', 'id' => 'a1', 'values' => $address, 'errors' => []])]); }`;
const codes = Object.fromEntries( Object.entries( BUTTONS ).map( ( [ name, button ] ) => [ name, button.code ] ) );
const rendered = ( lang ) => JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME, JSON.stringify( codes ) ], { encoding: 'utf8' } ) );

const page = ( lang, body, script ) => `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><title>Busy</title>
<style>${ CSS } body { padding: 24px; max-inline-size: 560px; }</style></head><body>${ body }${ script }</body></html>`;

/** The page for one form: `form` is the scenario; the made-up server holds every POST for HOLD ms. */
// The page layer's registry (assets/js/navigation), as a page loaded in full: a script is started at once.
const LAYER = '<script>window.inPlaceNavigation={push:(add)=>add({register:(name,script)=>document.querySelector(script.selector)&&script.mount(document.body,{first:true})})}</script>';
const SCENES = {
	// account.js answers in place for the sign-in, sign-up, reset and profile forms; the answer is the card again.
	auth: ( html, name ) => {
		// The profile card's Save is quiet until a field changes (the test types one); Sign in is in its own form.
		const form = 'profile' === name ? 'data-mizzey-auth-form="profile" data-mizzey-profile-form="name"><input type="text" name="first_name" value="" aria-label="First name"' : 'data-mizzey-auth-form="sign-in"';
		const card = `<div class="woocommerce"><div data-mizzey-auth><form ${ form } action="${ ORIGIN }/send/" method="post"><input type="hidden" name="field" value="1">${ html.buttons[ name ] }</form></div></div>`;
		return { body: card, script: '<script type="importmap">{"imports":{"mizzey-theme/password-meter":"/password-meter.js","mizzey-theme/policies":"/policies.js"}}</script><script type="module" src="/account.js"></script>', answer: { status: 200, body: { kind: 'card', html: card } } };
	},
	// account-tracking.js: the same POST in place; the answer here is a refusal, so the same button must recover.
	track: ( html ) => ( {
		body: `<div data-mizzey-tracking><div data-mizzey-tracking-result>${ html.track }</div><p data-mizzey-tracking-announcement aria-live="polite"></p>
			<template data-mizzey-tracking-empty>${ html.track }</template><template data-mizzey-tracking-offline>${ html.offline }</template></div>`,
		script: '<script type="module" src="/account-tracking.js"></script>', answer: { status: 503, body: {} },
	} ),
	// account-addresses.js: Save address and Delete address; an answer with no screen is a failure, shown on the form.
	save: ( html ) => ( { body: `<div class="mizzey-addresses" data-failure="Try again.">${ html.save }</div>`, script: LAYER + '<script src="/account-addresses.js" defer></script>', answer: { status: 200, body: { ok: false } } } ),
	remove: ( html ) => ( { body: `<div class="mizzey-addresses" data-failure="Try again.">${ html.remove }</div>`, script: LAYER + '<script src="/account-addresses.js" defer></script>', answer: { status: 200, body: { ok: false } } } ),
};

async function open( browser, lang, scene, options = {} ) {
	const context = await browser.newContext( { viewport: { width: 390, height: 900 }, reducedMotion: options.motion || 'reduce', hasTouch: !! options.touch, isMobile: false } );
	const posts = [];
	await context.route( '**/*', async ( route ) => {
		const request = route.request();
		const url = new URL( request.url() );
		if ( url.origin !== ORIGIN ) {
			return route.abort();
		}
		if ( SCRIPTS[ url.pathname ] ) {
			return route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPTS[ url.pathname ] } );
		}
		if ( 'POST' === request.method() ) {
			posts.push( url.pathname );
			await new Promise( ( done ) => setTimeout( done, HOLD ) );
			return route.fulfill( { status: scene.answer.status, contentType: 'application/json', body: JSON.stringify( scene.answer.body ) } ).catch( () => {} );
		}
		return route.fulfill( { status: 200, contentType: 'text/html', body: page( lang, scene.body, scene.script ) } );
	} );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/form/' );
	await tab.waitForLoadState( 'load' );
	return { context, page: tab, posts };
}

/** What the submit button shows: its words, its loader and the loader's name, its width, aria-busy, ring, motion. */
const state = ( page ) => page.evaluate( () => {
	const button = document.querySelector( 'form [type="submit"]:not([formnovalidate]):not([name="mizzey_address_refresh"])' );
	const loader = button.querySelector( '.mizzey-loader' );
	const dot = loader && loader.querySelector( '.mizzey-loader__dot' );
	const style = getComputedStyle( button );
	return { busy: button.getAttribute( 'aria-busy' ), words: button.textContent.trim(), loader: loader ? loader.getAttribute( 'aria-label' ) : null,
		role: loader ? loader.getAttribute( 'role' ) : null, dots: loader ? loader.querySelectorAll( '.mizzey-loader__dot' ).length : 0,
		width: Math.round( button.getBoundingClientRect().width * 10 ) / 10, ring: 'none' === style.outlineStyle || '0px' === style.outlineWidth ? 'none' : style.outlineStyle,
		motion: dot ? getComputedStyle( dot ).animationName : null };
} );

/** The width of the submit button's box: WooCommerce's own stylesheet gives the sign-in button a 1em margin
 *  (.woocommerce-form-login__submit), so the scene adds one; a kept pixel width plus that margin had widened the
 *  Arabic 390 sign-in form by 17 and the page by one pixel, and the phone zoomed out (C4 limits). The form sits in a
 *  grid, as on the sign-in card. */
const room = ( page ) => page.evaluate( () => {
	const button = document.querySelector( 'form [type="submit"]:not([formnovalidate]):not([name="mizzey_address_refresh"])' );
	return Math.round( button.closest( 'form' ).getBoundingClientRect().width * 10 ) / 10;
} );

/** The profile card's Save sends only once a field differs from the page's (quiet, account.js). */
const typeIn = async ( page ) => {
	if ( await page.locator( 'form input[name="first_name"]' ).count() ) {
		await page.fill( 'form input[name="first_name"]', 'Mona' );
	}
};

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
	const forms = [ [ 'profile', 'auth', BUTTONS.profile.word ], [ 'Track order', 'track', 'Checking' ], [ 'Save address', 'save', 'Saving' ], [ 'Delete address', 'remove', 'Working' ] ];
	for ( const lang of [ 'en', 'ar' ] ) {
		const html = rendered( lang );
		for ( const [ name, kind, word ] of forms ) {
			await check( `[${ lang }] ${ name }: the words give way to the loader named "${ WORDS[ lang ][ word ] }", same width, aria-busy, a second press sends nothing, the words come back`, async () => {
				const scene = SCENES[ kind ]( html, name );
				const { context, page: tab, posts } = await open( browser, lang, scene );
				await tab.addStyleTag( { content: 'form [type="submit"]{margin-inline-end:1em} :has(> form){display:grid} form{display:grid}' } );
				await typeIn( tab );
				const box = await room( tab );
				const before = await state( tab );
				assert.equal( before.busy, null, 'not busy before the press' );
				assert.equal( before.loader, null, 'no loader before the press' );
				await tab.locator( 'form [type="submit"]' ).first().click();
				const during = await state( tab );
				assert.deepEqual( { busy: during.busy, words: during.words, loader: during.loader, role: during.role, dots: during.dots },
					{ busy: 'true', words: '', loader: WORDS[ lang ][ word ], role: 'img', dots: 3 }, 'the waiting state' );
				assert.ok( Math.abs( during.width - before.width ) <= 0.5, `the button keeps its width (${ before.width } then ${ during.width })` );
				assert.equal( during.motion, 'none', 'reduced motion: the dots do not move' );
				assert.equal( await room( tab ), box, 'the kept width never widens the form (WooCommerce margin on the button)' );
				await tab.evaluate( () => document.querySelector( 'form [type="submit"]' ).closest( 'form' ).requestSubmit() );
				await tab.locator( 'form [type="submit"]' ).first().click( { force: true } ).catch( () => {} );
				await tab.waitForFunction( () => ! document.querySelector( 'form [aria-busy="true"]' ), null, { timeout: 5000 } );
				const after = await state( tab );
				assert.equal( posts.length, 1, 'one request only' );
				assert.deepEqual( { busy: after.busy, loader: after.loader }, { busy: null, loader: null }, 'not busy after the answer' );
				assert.equal( after.words, before.words, 'the words are back' );
				await context.close();
			} );
		}
	}
	await check( 'motion allowed: the dots of the waiting loader move', async () => {
		const { context, page: tab } = await open( browser, 'en', SCENES.track( rendered( 'en' ) ), { motion: 'no-preference' } );
		await tab.locator( 'form [type="submit"]' ).click();
		assert.equal( ( await state( tab ) ).motion, 'mizzey-dot' );
		await context.close();
	} );
	await check( 'Back from the browser memory: the address form gets its words back (pageshow persisted)', async () => {
		const { context, page: tab } = await open( browser, 'en', SCENES.save( rendered( 'en' ) ) );
		await tab.locator( 'form [type="submit"]' ).first().click();
		assert.equal( ( await state( tab ) ).busy, 'true' );
		await tab.evaluate( () => window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) );
		const back = await state( tab );
		assert.deepEqual( { busy: back.busy, loader: back.loader, words: back.words }, { busy: null, loader: null, words: 'Save address' } );
		await context.close();
	} );
	await check( 'Back from the browser memory: Sign in can be sent again (pageshow persisted resets the busy guard)', async () => {
		const { context, page: tab, posts } = await open( browser, 'en', SCENES.auth( rendered( 'en' ), 'signIn' ) );
		await tab.locator( 'form [type="submit"]' ).first().click();
		assert.equal( ( await state( tab ) ).busy, 'true' );
		await tab.evaluate( () => window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) );
		assert.equal( ( await state( tab ) ).busy, null, 'the words are back' );
		await tab.locator( 'form [type="submit"]' ).first().click();
		await tab.waitForFunction( () => ! document.querySelector( 'form [aria-busy="true"]' ), null, { timeout: 5000 } );
		assert.equal( posts.length, 2, 'the press after Back sends the form' );
		await context.close();
	} );
	await check( 'Back from the browser memory: the address form can be sent again', async () => {
		const { context, page: tab, posts } = await open( browser, 'en', SCENES.save( rendered( 'en' ) ) );
		await tab.locator( 'form [type="submit"]' ).first().click();
		await tab.waitForFunction( () => ! document.querySelector( 'form [aria-busy="true"]' ), null, { timeout: 5000 } );
		await tab.evaluate( () => window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) );
		await tab.locator( 'form [type="submit"]' ).first().click();
		await tab.waitForFunction( () => ! document.querySelector( 'form [aria-busy="true"]' ), null, { timeout: 5000 } );
		assert.equal( posts.length, 2, 'a second save is sent' );
		await context.close();
	} );
	const webkit = await loaded.pw.webkit.launch( { headless: true } ).catch( () => null );
	for ( const lang of [ 'en', 'ar' ] ) {
		await check( `[${ lang }] WebKit with touch: a tap shows the loader with no focus ring, during and after`, async () => {
			assert.ok( webkit, 'WebKit is installed' );
			const html = rendered( lang );
			for ( const [ kind, name ] of [ [ 'auth', 'profile' ], [ 'track' ], [ 'save' ], [ 'remove' ] ] ) {
				const { context, page: tab } = await open( webkit, lang, SCENES[ kind ]( html, name ), { touch: true } );
				await typeIn( tab );
				await tab.locator( 'form [type="submit"]' ).first().tap();
				const during = await state( tab );
				assert.deepEqual( { busy: during.busy, ring: during.ring }, { busy: 'true', ring: 'none' }, `${ name || kind } during` );
				await tab.waitForFunction( () => ! document.querySelector( 'form [aria-busy="true"]' ), null, { timeout: 5000 } );
				assert.equal( ( await state( tab ) ).ring, 'none', `${ name || kind } after` );
				await context.close();
			}
		} );
	}
	if ( webkit ) {
		await webkit.close();
	}
	await browser.close();
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	} else {
		console.log( '\nAll checks passed.' );
	}
} )();
