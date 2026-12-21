/**
 * Database-free checks of the busy buttons on the shopper's sign-in screens, by the C1-Components "Honest feedback"
 * rule (specs/068 FR-014, the owner's request of 21 December 2026), the rule the staff sign-in already follows
 * (specs/078 FR-009): a press makes the button busy at once (aria-disabled, a second press sends nothing); the loader
 * and the busy word come only after 400 ms, so a fast answer shows none; once shown they stay at least 500 ms.
 * Every form that answers in place on those screens: Sign in, Create account, Email me a link, the code's Confirm,
 * Send reset link, Save new password and the link's Sign in. Each button is printed by the PHP command line from its
 * own template line, in its real form, served on a made-up address with the theme's CSS and script; the made-up server
 * holds each answer for a set time. English and Arabic, Chromium and WebKit, 1440 and 390 (WebKit 390 with touch):
 * no focus ring after a tap, a ring when the keyboard reaches the button. Every request off the page is refused.
 * Run: node mizzey-site/tests/browser/sign-in-busy-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const FAST = 60; // ms the made-up server takes for a fast answer.
const SLOW = 520; // ms for a slow one: past the 400 ms delay, before the 500 ms hold ends.
const source = ( ...parts ) => fs.readFileSync( path.join( THEME, ...parts ), 'utf8' );
const CSS = [ 'tokens.css', 'components.css', 'account.css' ].map( ( name ) => source( 'assets', 'css', name ) ).join( '\n' );
const SCRIPTS = {
	'/account.js': source( 'assets', 'js', 'account.js' ),
	'/password-meter.js': source( 'assets', 'js', 'password-meter.js' ),
	'/policies.js': source( 'assets', 'js', 'policies.js' ),
};
const WORDS = {
	en: { Updating: 'Updating', Checking: 'Checking', Sending: 'Sending', Saving: 'Saving' },
	// The common interface spelling, without the tanween Tajawal draws wrongly in WebKit.
	ar: { Updating: 'جاري التحديث', Checking: 'جاري التحقق', Sending: 'جاري الإرسال', Saving: 'جاري الحفظ' },
};

const cut = ( file, pattern ) => {
	const found = source( ...file.split( '/' ) ).match( pattern );
	assert.ok( found, `${ file } still prints the button (${ pattern })` );
	return found[ 1 ];
};
// Each button as its template prints it; `form` is the form account.js answers in place for.
const FORMS = {
	'Sign in': { form: 'sign-in', word: 'Checking', code: cut( 'woocommerce/myaccount/form-login.php', /(<button type="submit"[^\n]*woocommerce-form-login__submit[^\n]*<\/button>)/ ) },
	// Create account as C1-Sign-Up-Flow draws it: the small dots alone (6 wide, 2 apart, 22 in all), named by the busy
	// word for screen readers.
	'Create account': { form: 'register', word: 'Updating', dots: true, loader: { dot: 6, gap: 2, wide: 22 }, code: cut( 'woocommerce/myaccount/form-login.php', /(<button type="submit"[^\n]*woocommerce-form-register__submit[^\n]*<\/button>)/ ) },
	'Email me a link': { form: 'link', word: 'Sending', code: cut( 'woocommerce/myaccount/form-login.php', /(<\?php echo button\(\['label' => __\('Email me a link'[^\n]*?\?>)/ ) },
	// The code's Confirm as C1-Sign-In "au-email-code, checking" draws it: three round 6 px dots, 4 apart, before the word.
	'Confirm (code)': { form: 'code', word: 'Checking', loader: { dot: 6, gap: 4, round: true }, code: '<?php $resting = false; echo ' + cut( 'inc/account.php', /\$confirm = (button\(\[[\s\S]*?\n\s*\]\));/ ) + '; ?>' },
	'Send reset link': { form: 'lost', word: 'Sending', code: cut( 'woocommerce/myaccount/form-lost-password.php', /(<\?php echo button\(\['label' => __\('Send reset link'[^\n]*?\?>)/ ) },
	'Save new password': { form: 'reset', word: 'Saving', code: cut( 'woocommerce/myaccount/form-reset-password.php', /(<\?php echo button\(\['label' => __\('Save new password'[^\n]*?\?>)/ ) },
	'Sign in (link)': { form: 'confirm-link', word: 'Checking', code: '<?php echo ' + cut( 'inc/account.php', /\$submit = (element\('button',[\s\S]*?'Sign in', 'mizzey-site'\)\)\));/ ) + '; ?>' },
};

const RENDER = `namespace MizzeyBusy { class CodeStep { const DO = 'mizzey_code_do'; } }
namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; $theme = $argv[2]; require $theme . '/tests/wp-shim.php';
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function esc_html_e($t, $d = 'default') { echo esc_html(__($t, $d)); }
function esc_attr__($t, $d = 'default') { return esc_attr(__($t, $d)); } function esc_attr_e($t, $d = 'default') { echo esc_attr(__($t, $d)); }
function _x($t, $c, $d = 'default') { return __($t, $d); } function esc_html_x($t, $c, $d = 'default') { return esc_html(__($t, $d)); }
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php';
$buttons = [];
foreach (json_decode($argv[3], true) as $name => $code) {
	ob_start(); eval('namespace MizzeyBusy; use function MizzeySite\\\\Theme\\\\Components\\\\button; use function MizzeySite\\\\Theme\\\\Components\\\\element; ?>' . $code); $buttons[$name] = ob_get_clean();
}
echo json_encode($buttons); }`;
const codes = Object.fromEntries( Object.entries( FORMS ).map( ( [ name, one ] ) => [ name, one.code ] ) );
const rendered = ( lang ) => JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME, JSON.stringify( codes ) ], { encoding: 'utf8' } ) );

// The form around the button, in the card's frame with its polite live region (account.php status_template()): a
// field before it, so Tab reaches the button from the field.
const LIVE = '<p class="mizzey-visually-hidden" data-mizzey-auth-attention aria-live="polite"></p>';
const card = ( name, button, answered ) => {
	const marker = answered ? '<p id="answered" hidden></p>' : '';
	if ( 'code' === FORMS[ name ].form ) {
		return `<div class="woocommerce">${ marker }<div data-mizzey-auth data-messages="{}">${ LIVE }<form class="mizzey-code" method="post" action="${ ORIGIN }/send/" data-mizzey-code>
<div class="mizzey-code__boxes"><input class="mizzey-code__input" id="mizzey_code" name="mizzey_code" inputmode="numeric" autocomplete="one-time-code" maxlength="64" value="123456">${ '<span class="mizzey-code__box" aria-hidden="true"></span>'.repeat( 6 ) }</div>
${ button }</form></div></div>`;
	}
	return `<div class="woocommerce">${ marker }<div data-mizzey-auth data-messages="{}">${ LIVE }<form class="mizzey-auth__form${ [ 'lost', 'reset' ].includes( FORMS[ name ].form ) ? ' lost_reset_password' : '' }" data-mizzey-auth-form="${ FORMS[ name ].form }" action="${ ORIGIN }/send/" method="post">
<input type="text" name="mizzey_note" id="note" aria-label="Note"><input type="hidden" name="field" value="1">${ button }</form></div></div>`;
};
const page = ( lang, body ) => `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><title>Busy</title>
<style>${ CSS } body { padding: 24px; max-inline-size: 560px; } form { display: grid; gap: 12px; }</style></head><body>${ body }
<script type="importmap">{"imports":{"mizzey-theme/password-meter":"/password-meter.js","mizzey-theme/policies":"/policies.js"}}</script><script type="module" src="/account.js"></script></body></html>`;

// What the page saw, in milliseconds from the press: when the loader came and went, when the answer was shown, what
// the busy button said and how wide it was.
const WATCH = () => {
	const seen = { press: null, disabled: null, busy: null, shown: null, gone: null, answered: null, words: '', name: null, dots: 0, width: 0, wide: 0, said: null, readOnly: null, checking: null, checkingShown: null, dot: null };
	window.__busy = seen;
	document.addEventListener( 'submit', ( event ) => {
		if ( null === seen.press && event.submitter ) {
			seen.press = performance.now();
			seen.button = event.submitter;
			seen.width = event.submitter.offsetWidth; // the layout width: a held press scales the drawn one.
		}
	}, true );
	window.addEventListener( 'submit', () => {
		if ( seen.button && null === seen.disabled ) {
			seen.disabled = seen.button.getAttribute( 'aria-disabled' );
			seen.busy = seen.button.getAttribute( 'aria-busy' );
			const code = seen.button.closest( '.mizzey-code' );
			if ( code ) {
				seen.readOnly = code.querySelector( '.mizzey-code__input' ).readOnly;
				seen.checking = code.classList.contains( 'is-checking' );
			}
		}
	} );
	new MutationObserver( () => {
		if ( null === seen.press ) {
			return;
		}
		const now = performance.now() - seen.press;
		const loader = document.querySelector( 'form [type="submit"] .mizzey-loader' );
		if ( loader && null === seen.shown ) {
			const button = loader.closest( '[type="submit"]' );
			seen.shown = now;
			seen.words = button.textContent.trim();
			seen.dots = loader.querySelectorAll( '.mizzey-loader__dot' ).length;
			seen.name = loader.getAttribute( 'aria-label' );
			seen.wide = button.offsetWidth;
			const dot = loader.querySelector( '.mizzey-loader__dot' );
			const style = getComputedStyle( dot );
			seen.dot = { width: parseFloat( style.width ), height: parseFloat( style.height ), round: '50%' === style.borderTopLeftRadius, gap: parseFloat( getComputedStyle( loader ).columnGap ), wide: parseFloat( getComputedStyle( loader ).width ), first: button.firstElementChild === loader };
			seen.checkingShown = !! document.querySelector( '.mizzey-code.is-checking' );
		}
		const live = document.querySelector( '[data-mizzey-auth-attention]' );
		if ( null === seen.said && live && live.textContent ) {
			seen.said = live.textContent;
		}
		if ( ! loader && null !== seen.shown && null === seen.gone ) {
			seen.gone = now;
		}
		if ( null === seen.answered && document.getElementById( 'answered' ) ) {
			seen.answered = now;
		}
	} ).observe( document, { subtree: true, childList: true, attributes: true } );
};

async function open( browser, config, lang, body, answer, hold ) {
	const context = await browser.newContext( { viewport: { width: config.width, height: 900 }, hasTouch: !! config.touch, isMobile: false, reducedMotion: 'no-preference' } );
	await context.addInitScript( WATCH );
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
			await new Promise( ( done ) => setTimeout( done, hold ) );
			return route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { kind: 'card', html: answer } ) } ).catch( () => {} );
		}
		return route.fulfill( { status: 200, contentType: 'text/html', body: page( lang, body ) } );
	} );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/form/' );
	await tab.waitForLoadState( 'load' );
	await tab.waitForTimeout( 100 );
	return { context, tab, posts };
}

const seen = ( tab ) => tab.evaluate( () => {
	const { button, ...rest } = window.__busy;
	return rest;
} );
const ring = ( tab ) => tab.evaluate( () => {
	const button = document.querySelector( 'form [type="submit"]' );
	const style = getComputedStyle( button );
	return 'none' === style.outlineStyle || '0px' === style.outlineWidth ? 'none' : style.outlineStyle;
} );
const BUTTON = 'form [type="submit"]';
const press = ( tab, config ) => ( config.touch ? tab.locator( BUTTON ).first().tap() : tab.locator( BUTTON ).first().click() );

const CONFIGS = [
	{ name: 'Chromium 1440', engine: 'chromium', width: 1440 },
	{ name: 'Chromium 390', engine: 'chromium', width: 390 },
	{ name: 'WebKit 1440', engine: 'webkit', width: 1440 },
	{ name: 'WebKit 390 touch', engine: 'webkit', width: 390, touch: true },
];

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const html = { en: rendered( 'en' ), ar: rendered( 'ar' ) };
	const results = [];
	const run = async ( config ) => {
		const browser = 'webkit' === config.engine ? await loaded.pw.webkit.launch( { headless: true } ) : await loaded.pw.chromium.launch( loaded.launch );
		const check = async ( name, body ) => {
			try {
				await body();
				results.push( [ true, `${ config.name } ${ name }` ] );
			} catch ( error ) {
				results.push( [ false, `${ config.name } ${ name }`, error.message ] );
			}
		};
		for ( const lang of [ 'en', 'ar' ] ) {
			for ( const name of Object.keys( FORMS ) ) {
				const button = html[ lang ][ name ];
				const word = WORDS[ lang ][ FORMS[ name ].word ];
				const body = card( name, button, false );
				const answer = card( name, button, true );
				await check( `[${ lang }] ${ name }: busy at once, a fast answer shows no loader`, async () => {
					// A loaded machine can make a fast answer slow; it is tried again once before it counts.
					for ( let attempt = 0; attempt < 2; attempt++ ) {
						const { context, tab } = await open( browser, config, lang, body, answer, FAST );
						await press( tab, config );
						await tab.waitForSelector( '#answered', { state: 'attached', timeout: 5000 } );
						await tab.waitForTimeout( 600 );
						const fast = await seen( tab );
						await context.close();
						if ( fast.answered >= 380 && 0 === attempt ) {
							continue;
						}
						assert.deepEqual( { disabled: fast.disabled, busy: fast.busy }, { disabled: 'true', busy: 'true' }, 'busy and aria-disabled at the press' );
						assert.ok( fast.answered < 380, `the answer came fast (${ Math.round( fast.answered ) } ms)` );
						assert.equal( fast.shown, null, `no loader for an answer in ${ Math.round( fast.answered ) } ms (loader at ${ fast.shown } ms)` );
						return;
					}
				} );
				await check( `[${ lang }] ${ name }: a slow answer shows "${ word }" with the loader after 400 ms, held 500 ms, one request for a double press, no ring after a ${ config.touch ? 'tap' : 'click' }`, async () => {
					const { context, tab, posts } = await open( browser, config, lang, body, answer, SLOW );
					await press( tab, config );
					await tab.locator( BUTTON ).first().click( { force: true, timeout: 500 } ).catch( () => {} );
					await tab.evaluate( () => document.querySelector( 'form [type="submit"]' ).closest( 'form' ).requestSubmit() ).catch( () => {} );
					await tab.waitForTimeout( 200 );
					const early = await seen( tab );
					assert.deepEqual( { disabled: early.disabled, busy: early.busy }, { disabled: 'true', busy: 'true' }, 'busy at once' );
					if ( 'code' === FORMS[ name ].form ) {
						assert.deepEqual( { readOnly: early.readOnly, checking: early.checking }, { readOnly: true, checking: false }, 'the code kept as sent at the press, the boxes not muted yet' );
					}
					assert.equal( await ring( tab ), 'none', 'no ring after the press' );
					await tab.waitForSelector( '#answered', { state: 'attached', timeout: 5000 } );
					await tab.waitForTimeout( 300 );
					const slow = await seen( tab );
					assert.equal( posts.length, 1, 'one request for a double press' );
					assert.ok( slow.shown >= 395, `the loader came after 400 ms (${ Math.round( slow.shown ) })` );
					assert.equal( slow.dots, 3, 'three dots' );
					assert.equal( slow.said, word, 'the busy word said through the card\'s polite live region' );
					const drawn = FORMS[ name ].loader;
					if ( drawn ) {
						assert.ok( Math.abs( slow.dot.width - drawn.dot ) <= 0.1, `dots ${ drawn.dot } wide (${ slow.dot.width })` );
						assert.ok( Math.abs( slow.dot.gap - drawn.gap ) <= 0.1, `dots ${ drawn.gap } apart (${ slow.dot.gap })` );
						assert.equal( slow.dot.first, true, 'the loader before the word' );
						if ( drawn.wide ) {
							assert.ok( Math.abs( slow.dot.wide - drawn.wide ) <= 0.1, `the loader ${ drawn.wide } wide (${ slow.dot.wide })` );
						}
						if ( drawn.round ) {
							assert.deepEqual( { round: slow.dot.round, height: slow.dot.height }, { round: true, height: drawn.dot }, 'round dots' );
						}
					}
					if ( 'code' === FORMS[ name ].form ) {
						assert.equal( slow.checkingShown, true, 'the boxes muted once the loader shows (is-checking)' );
					}
					if ( FORMS[ name ].dots ) {
						assert.deepEqual( { words: slow.words, name: slow.name }, { words: '', name: word }, 'the dots alone, named by the busy word' );
					} else {
						assert.equal( slow.words, word, 'the busy word beside the loader' );
					}
					assert.ok( Math.abs( slow.wide - slow.width ) <= 0.5, `the button keeps its width (${ slow.width } then ${ slow.wide })` );
					assert.ok( slow.gone - slow.shown >= 495, `held at least 500 ms (${ Math.round( slow.shown ) } to ${ Math.round( slow.gone ) })` );
					assert.ok( slow.answered >= slow.gone - 1, 'the answer comes after the hold' );
					assert.equal( await ring( tab ), 'none', 'no ring after the answer' );
					await context.close();
				} );
				if ( 'en' === lang ) {
					await check( `[${ lang }] ${ name }: back to a kept page before 400 ms, no loader and the button free`, async () => {
						const { context, tab } = await open( browser, config, lang, body, answer, 1500 );
						await press( tab, config );
						await tab.waitForTimeout( 100 );
						await tab.evaluate( () => window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) );
						await tab.waitForTimeout( 400 );
						const after = await tab.evaluate( () => {
							const button = document.querySelector( 'form [type="submit"]' );
							return { loader: !! button.querySelector( '.mizzey-loader' ), disabled: button.getAttribute( 'aria-disabled' ), checking: !! document.querySelector( '.mizzey-code.is-checking' ) };
						} );
						assert.deepEqual( after, { loader: false, disabled: null, checking: false }, 'no loader, no aria-disabled' );
						await context.close();
					} );
				}
				if ( 'en' === lang && ! config.touch ) {
					await check( `[${ lang }] ${ name }: busy, the button keeps its colour under the pointer, gives no press, default cursor`, async () => {
						const { context, tab } = await open( browser, config, lang, body, answer, 2000 );
						await press( tab, config );
						await tab.waitForTimeout( 900 );
						const look = () => tab.evaluate( () => {
							const button = document.querySelector( 'form [type="submit"]' );
							const style = getComputedStyle( button );
							return { busy: button.getAttribute( 'aria-busy' ), colour: style.backgroundColor, cursor: style.cursor, transform: style.transform, glow: getComputedStyle( button, '::after' ).opacity };
						} );
						assert.deepEqual( await look(), { busy: 'true', colour: 'rgb(38, 59, 115)', cursor: 'default', transform: 'none', glow: '1' }, 'hovered while busy' );
						await tab.mouse.down();
						await tab.waitForTimeout( 200 );
						const held = await look();
						await tab.mouse.up();
						assert.deepEqual( held, { busy: 'true', colour: 'rgb(38, 59, 115)', cursor: 'default', transform: 'none', glow: '1' }, 'pressed while busy' );
						await context.close();
					} );
				}
				if ( ! config.touch ) {
					await check( `[${ lang }] ${ name }: the keyboard brings the ring, Enter sends once`, async () => {
						const { context, tab, posts } = await open( browser, config, lang, body, answer, SLOW );
						await tab.focus( 'form input:not([type="hidden"])' );
						await tab.keyboard.press( 'Tab' );
						assert.equal( await tab.evaluate( () => document.activeElement.matches( '[type="submit"]' ) ), true, 'Tab reaches the button' );
						assert.notEqual( await ring( tab ), 'none', 'a ring for the keyboard' );
						await tab.keyboard.press( 'Enter' );
						await tab.keyboard.press( 'Enter' );
						// The focus stays on the button through the busy state (a disabled button would drop it).
						for ( const at of [ 100, 450 ] ) {
							await tab.waitForTimeout( 100 === at ? 100 : 350 );
							assert.equal( await tab.evaluate( () => document.activeElement.matches( 'form [type="submit"]' ) ), true, `the focus stays on the button at ${ at } ms` );
						}
						await tab.waitForSelector( '#answered', { state: 'attached', timeout: 5000 } );
						assert.equal( posts.length, 1, 'one request' );
						await context.close();
					} );
				}
			}
		}
		await browser.close();
	};
	await Promise.all( CONFIGS.map( run ) );
	results.sort( ( a, b ) => a[ 1 ].localeCompare( b[ 1 ] ) );
	for ( const [ ok, name, message ] of results ) {
		console.log( ( ok ? 'ok - ' : 'not ok - ' ) + name + ( ok ? '' : '\n  ' + message.split( '\n' )[ 0 ] ) );
	}
	const failed = results.filter( ( one ) => ! one[ 0 ] ).length;
	console.log( failed ? `\n${ failed } of ${ results.length } failed` : `\nAll ${ results.length } checks passed.` );
	process.exitCode = failed ? 1 : 0;
} )();
