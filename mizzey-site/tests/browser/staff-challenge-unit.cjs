/**
 * Database-free checks of the staff door's second step (specs/078 slice 2, C1-Staff-Sign-In Concept C): WP 2FA's own
 * challenge screen as its Login::login_html prints it (its form, nonce, hidden fields, line breaks and white-label
 * intro, its backup link), with the parts MizzeySite\Security\StaffChallenge prints through WordPress's and WP 2FA's
 * hooks (CoreX's subtitle and body classes in the input, so they are proved set aside), WordPress's own login sheets,
 * the theme's tokens and fonts, the staff door's and the challenge's CSS and script, served on a made-up address.
 * Sizes against the board at 1440 and 390 in English and Arabic; the six boxes; a refusal answered in place with the
 * digits kept and the drawn line between the code and Confirm; the backup code; the Signed in welcome only from a
 * real signed-in page (the name read from it), and straight on without one; reduced motion; rings for the keyboard
 * only (WebKit with touch when installed); with script off, and with our styles absent, WP 2FA's form still posts.
 * Every request off the page is refused.
 * Run: node mizzey-site/tests/browser/staff-challenge-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const http = require( 'node:http' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, REPO, THEME } = require( './_theme-preview.cjs' );

const PORT = 48177;
const ORIGIN = 'http://127.0.0.1:' + PORT;
const WP = path.resolve( REPO, '..', '..', 'app', 'wp' );
const SITE = path.join( REPO, 'mizzey-site' );
const FILES = {
	'/wp/dashicons.css': path.join( WP, 'wp-includes', 'css', 'dashicons.min.css' ),
	'/theme/fonts.css': path.join( THEME, 'assets', 'css', 'fonts.css' ),
	'/theme/tokens.css': path.join( THEME, 'assets', 'css', 'tokens.css' ),
	'/theme/tokens-staff.css': path.join( THEME, 'assets', 'css', 'tokens-staff.css' ),
	'/site/staff-door.css': path.join( SITE, 'assets', 'staff-door.css' ),
	'/site/staff-challenge.css': path.join( SITE, 'assets', 'staff-challenge.css' ),
	'/site/staff-challenge.js': path.join( SITE, 'assets', 'staff-challenge.js' ),
	'/site/staff-welcome.js': path.join( SITE, 'assets', 'staff-welcome.js' ),
};
for ( const name of [ 'buttons', 'forms', 'l10n', 'login' ] ) {
	const dir = 'buttons' === name ? path.join( WP, 'wp-includes', 'css' ) : path.join( WP, 'wp-admin', 'css' );
	FILES[ `/wp/${ name }.css` ] = path.join( dir, `${ name }.min.css` );
	FILES[ `/wp/${ name }-rtl.css` ] = path.join( dir, `${ name }-rtl.min.css` );
}
const TYPES = { '.css': 'text/css', '.js': 'text/javascript', '.woff2': 'font/woff2' };

// StaffChallenge's own parts for one language and one state, through the hooks it registers.
const RENDER = `namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; require $argv[2] . '/tests/wp-shim.php'; require_once $argv[2] . '/inc/components.php';
function _x($t, $c, $d = 'default') { $k = $c . "\\4" . $t; $r = __($k, $d); return $r === $k ? __($t, $d) : $r; }
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function esc_attr__($t, $d = 'default') { return esc_attr(__($t, $d)); }
function wp_strip_all_tags($t) { return trim(strip_tags($t)); } function sanitize_text_field($t) { return trim(strip_tags($t)); } function wp_unslash($t) { return $t; } function sanitize_user($t) { return trim($t); }
function admin_url($p = '') { return '${ ORIGIN }/wp-admin/' . $p; } function wc_get_page_permalink($p) { return '${ ORIGIN }/my-account/'; } function wp_login_url() { return '${ ORIGIN }/wp-login.php'; }
function add_query_arg($k, $v, $u) { return $u . (str_contains($u, '?') ? '&' : '?') . $k . '=' . $v; }
function remove_query_arg($k, $u) { foreach ((array) $k as $one) { $u = preg_replace('/([?&])' . $one . '=[^&]*&?/', '$1', $u); } return rtrim($u, '?&'); }
function home_url($p = '') { return '${ ORIGIN }' . $p; } function get_bloginfo($k = '', $f = '') { return 'Mizzey'; }
if (!function_exists('apply_filters')) { function apply_filters($t, $v) { return $v; } } if (!function_exists('did_action')) { function did_action($a) { return 0; } }
if (!function_exists('wp_parse_auth_cookie')) { function wp_parse_auth_cookie() { return false; } }
function add_filter(...$a) {} function add_action(...$a) {} function set_url_scheme($u) { return $u; } function is_rtl() { return 'ar' === $GLOBALS['mizzey_preview_locale']; }
require $argv[3] . '/src/Security/SignInMessages.php'; require $argv[3] . '/src/Security/StaffDoor.php'; require $argv[3] . '/src/Security/StaffChallenge.php';
use MizzeySite\\Security\\StaffChallenge; use MizzeySite\\Security\\StaffDoor;
$set = static function (string $name, $value): void { $p = new \\ReflectionProperty(StaffChallenge::class, $name); $p->setValue(null, $value); };
$user = new \\stdClass(); $user->ID = 7; $out = []; $_SERVER['HTTP_HOST'] = '127.0.0.1:${ PORT }'; $_SERVER['REQUEST_URI'] = '/wp-login.php';
foreach (['totp' => false, 'totp-wrong' => true, 'backup' => false, 'backup-wrong' => true] as $state => $wrong) {
	$provider = str_starts_with($state, 'backup') ? 'backup_codes' : 'totp';
	$set('provider', $provider); $set('on', false); $set('wrong', $wrong); $set('buffering', false);
	$classes = StaffChallenge::bodyClass(['login', 'wp-2fa-login', 'corex-login', 'corex-appearance-dark', 'login-action-validate_2fa', 'wp-core-ui']);
	ob_start(); StaffChallenge::bar(); $bar = ob_get_clean();
	ob_start(); StaffChallenge::hold();
	if ('totp' === $provider) { echo '<div class="backup-methods-wrap"><p class="backup-methods"><a href="${ ORIGIN }/wp-login.php?action=backup_2fa&provider=backup_codes&wp-auth-id=7&wp-auth-nonce=N1&redirect_to=%2Fwp-admin%2F&rememberme=0">Or, use a backup code.</a></p></div>'; }
	StaffChallenge::links($user, $provider, 'N1', '/wp-admin/', false); $links = ob_get_clean();
	$out[$state] = ['classes' => implode(' ', $classes), 'bar' => $bar, 'links' => $links,
		'head' => StaffChallenge::head('<p class="corex-login__subtitle">CoreX secure sign in</p>'),
		'error' => $wrong ? StaffChallenge::shown('backup_codes' === $provider ? 'ERROR: Invalid backup code.' : 'ERROR: Invalid verification code.') : '',
		'label' => StaffChallenge::words('Verification Code:', 'Verification Code:', 'wp-2fa'), 'button' => StaffChallenge::button('Log In'),
		'aside' => StaffDoor::aside('nour.hassan@mizzey.com', null, '', '')];
}
$out['words'] = ['welcome' => __('Welcome in', 'mizzey-site'), 'member' => __('Staff member', 'mizzey-site'),
	'offline' => __('We could not reach the store. Check your connection and try again.', 'mizzey-site'),
	'wrong' => __('That code is not right. Check the app and try again.', 'mizzey-site'), 'backupWrong' => __('That backup code is not right. Check it and try again.', 'mizzey-site')];
echo json_encode($out, JSON_UNESCAPED_UNICODE); }`;
const parts = {};
const rendered = ( lang ) => ( parts[ lang ] ??= JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME, SITE ], { encoding: 'utf8' } ) ) );

/** WP 2FA 4's own words above the code: its default intro is two paragraphs; a site may set a bare line instead. */
const INTRO = {
	default: '<p>Please enter the two-factor authentication (2FA) verification code below to login. Depending on your 2FA setup, you can get the code from the 2FA app or it was sent to you by email.</p><p><strong>Note: if you are supposed to receive an email but did not receive any, please click the Resend Code button to request another code.</strong></p>',
	bare: 'Please enter the code from your authenticator app.',
};

let nonce = 0;
/** WP 2FA's Login::login_html (WP 2FA 4), with StaffChallenge's parts where its hooks put them. */
function screen( lang, state, options = {} ) {
	const part = rendered( lang )[ state ];
	const rtl = 'ar' === lang;
	const backup = state.startsWith( 'backup' );
	nonce++;
	const sheet = ( name ) => `/wp/${ name }${ rtl ? '-rtl' : '' }.css`;
	const styles = [ '/wp/dashicons.css' ].concat( [ 'buttons', 'forms', 'l10n', 'login' ].map( sheet ) )
		.concat( options.bare ? [] : [ '/theme/fonts.css', '/theme/tokens.css', '/theme/tokens-staff.css', '/site/staff-door.css', '/site/staff-challenge.css' ] );
	const field = backup
		? `<p>Enter one of your backup codes.</p><br/><p><label for="authcode">${ part.label }</label><input type="tel" name="wp-2fa-backup-code" id="authcode" class="input" value="" size="20" pattern="[0-9A-Fa-f \\t]*" autocomplete="off" /><script>const backup_code = document.getElementById('authcode'); backup_code.addEventListener('input', function() { this.value = this.value.trim(); });</script></p>`
		: `${ INTRO[ options.intro || 'default' ] }<p></br><label for="authcode">${ part.label }</label><input type="tel" name="authcode" id="authcode" class="input" value="" size="20" pattern="[0-9]*" autocomplete="off" /><script>const authcode = document.getElementById('authcode'); authcode.addEventListener('input', function() { this.value = this.value.trim(); });</script></p>`;
	return `<!DOCTYPE html><html lang="${ rtl ? 'ar' : 'en-US' }"${ rtl ? ' dir="rtl"' : '' }><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Staff door | Mizzey</title>${ styles.map( ( href ) => `<link rel="stylesheet" href="${ href }">` ).join( '' ) }</head>
<body class="${ part.classes }${ rtl ? ' rtl' : '' } locale-${ rtl ? 'ar' : 'en-us' }">
<script>document.body.className = document.body.className.replace('no-js','js');</script>
${ part.bar }<div id="login"><h1 class="wp-login-logo"><a href="${ ORIGIN }/">Mizzey</a></h1>${ part.head }
${ part.error ? `<div id="login_error"><strong class="wp-2fa-error-msg">${ part.error }</strong><br /></div>` : '' }
<form name="validate_2fa_form" id="loginform" action="${ ORIGIN }/wp-login.php?action=validate_2fa" method="post" autocomplete="off">
<input type="hidden" name="provider" value="${ backup ? 'backup_codes' : 'totp' }" /><input type="hidden" name="wp-auth-id" value="7" /><input type="hidden" name="wp-auth-nonce" value="N${ nonce }" /><input type="hidden" name="redirect_to" value="${ ORIGIN }/wp-admin/" /><input type="hidden" name="rememberme" value="0" />
${ field }
<p class="submit"><input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="${ part.button }" /></p>
</form>${ part.links }
<p id="backtoblog"><a href="${ ORIGIN }/">Go to Mizzey</a></p></div>
${ part.aside }
${ options.bare ? '' : '<script src="/site/staff-welcome.js" defer></script><script src="/site/staff-challenge.js" defer></script>' }
<style>.backup-methods-wrap { margin-top: 16px; padding: 0 24px; } #login form > p { margin-bottom: 15px; }</style>
</body></html>`;
}

const DASHBOARD = `<!doctype html><title>Dashboard</title><div id="wpadminbar"><ul><li id="wp-admin-bar-my-account"><a>Howdy, <span class="display-name">Nour Hassan</span></a></li></ul></div><p>/wp-admin/</p>`;

let current = null;
const server = http.createServer( ( request, reply ) => {
	const url = new URL( request.url, ORIGIN );
	const send = ( status, type, body, headers = {} ) => {
		reply.writeHead( status, Object.assign( { 'content-type': type }, headers ) );
		reply.end( body );
	};
	const file = FILES[ url.pathname ] || ( url.pathname.startsWith( '/theme/' ) ? path.join( THEME, 'assets', 'css', url.pathname.slice( 7 ) ) : null )
		|| ( url.pathname.startsWith( '/assets/' ) ? path.join( THEME, url.pathname ) : null );
	if ( file && fs.existsSync( file ) ) {
		return send( 200, TYPES[ path.extname( file ) ] || 'application/octet-stream', fs.readFileSync( file ) );
	}
	if ( 'POST' === request.method ) {
		let body = '';
		request.on( 'data', ( chunk ) => ( body += chunk ) );
		request.on( 'end', () => setTimeout( () => {
			current.posts.push( body );
			const answer = current.options.answer || 'wrong';
			if ( 'plain' === answer ) {
				return send( 200, 'text/html', '<!doctype html><title>WordPress</title><p class="wp-die-message">Your session has expired.</p>' );
			}
			if ( 'wrong' === answer ) {
				return send( 200, 'text/html', screen( current.lang, current.state.replace( '-wrong', '' ) + '-wrong', current.options ) );
			}
			const to = { nameless: '/plain/', exhausted: '/elsewhere/?action=login', stale: '/elsewhere/' }[ answer ] || '/wp-admin/';
			return send( 302, 'text/plain', '', { location: ORIGIN + to } );
		}, current.options.hold || 0 ) );
		return;
	}
	if ( '/wp-admin/' === url.pathname ) {
		current.arrived = Date.now();
		return send( 200, 'text/html', DASHBOARD );
	}
	if ( '/elsewhere/' === url.pathname ) {
		current.arrived = Date.now();
		return send( 200, 'text/html', DASHBOARD );
	}
	if ( '/handoff/' === url.pathname ) {
		return send( 200, 'text/html', '<!doctype html><title>door</title><script>fetch("/wp-login.php").then(function (r) { return r.text(); }).then(function (html) { document.open(); document.write(html); document.close(); });</script>' );
	}
	if ( 'backup_2fa' === url.searchParams.get( 'action' ) ) {
		current.gets.push( url.search );
		return send( 200, 'text/html', screen( current.lang, 'backup_codes' === url.searchParams.get( 'provider' ) ? 'backup' : 'totp', current.options ) );
	}
	if ( '/plain/' === url.pathname ) {
		current.arrived = Date.now();
		return send( 200, 'text/html', '<!doctype html><title>plain</title><p>/plain/</p>' );
	}
	return send( 200, 'text/html', screen( current.lang, current.state, current.options ) );
} );

/**
 * Items 1 and 3 of the measured review, on the challenge: the welcome moves only the card and the reader, by transform,
 * in proportion to the card. Every other rect and the page's scroll size stay as they are at rest, frame by frame.
 */
const frames = ( page ) => page.evaluate( () => {
	document.getAnimations().forEach( ( animation ) => animation.finish() );
	const others = [ '.mizzey-staff-bar', '#login', '.mizzey-staff-head', '#authcode', '#wp-submit' ];
	const rects = () => JSON.stringify( others.filter( ( selector ) => document.querySelector( selector ) ).map( ( selector ) => {
		const rect = document.querySelector( selector ).getBoundingClientRect();
		return [ selector ].concat( [ rect.left, rect.top, rect.width, rect.height ].map( ( n ) => Math.round( n * 10 ) / 10 ) );
	} ).concat( [ [ document.documentElement.scrollWidth, document.documentElement.scrollHeight ] ] ) );
	const rest = rects();
	const card = document.querySelector( '.mizzey-staff-card' );
	const reader = document.querySelector( '.mizzey-staff-reader' ); // drawn in the aside, which carries its motion
	document.documentElement.classList.remove( 'mizzey-staff-arriving' );
	document.documentElement.classList.add( 'mizzey-staff-welcome' );
	const playing = document.getAnimations().filter( ( animation ) => /welcome/.test( animation.animationName ) );
	playing.forEach( ( animation ) => animation.pause() );
	const shift = ( element ) => {
		const matrix = new DOMMatrix( getComputedStyle( element ).transform );
		return [ Math.round( matrix.m41 * 10 ) / 10, Math.round( matrix.m42 * 10 ) / 10 ];
	};
	const out = { width: card.offsetWidth, readerWidth: reader.offsetWidth, names: playing.map( ( animation ) => animation.animationName ).sort(), moved: [], card: {}, reader: {}, count: 0 };
	for ( let at = 0; at <= 900; at += 50 ) {
		playing.forEach( ( animation ) => ( animation.currentTime = at ) );
		out.count++;
		const now = rects();
		if ( now !== rest ) {
			out.moved.push( at + ': ' + now );
		}
		if ( 250 === at || 500 === at ) {
			out.card[ at ] = shift( card );
			out.reader[ at ] = shift( reader.closest( '.mizzey-staff-aside' ) );
		}
	}
	return out;
} );

function scaled( seen, rtl ) {
	const near = ( a, b, what ) => assert.ok( Math.abs( a - b ) <= 1, `${ what }: ${ a } against ${ b }` );
	const W = seen.width;
	const dir = rtl ? -1 : 1;
	assert.deepEqual( seen.names, [ 'mizzey-staff-reader-welcome', 'mizzey-staff-welcome' ], 'the card and the reader each play the welcome' );
	assert.deepEqual( seen.moved, [], 'no other element moves at any frame' );
	// The card's edge meets the reader's edge at each end (specs/078, the last fix of 21 December). The card's drop and the
	// reader's rise share the depth into the slot, a few pixels each; staff-door-unit.cjs holds their exact sizes.
	const run = ( seen.readerWidth - W ) / 2;
	near( seen.card[ 250 ][ 0 ], -run * dir, 'the swipe out ends on the reader\'s edge' );
	near( seen.card[ 500 ][ 0 ], run * dir, 'the swipe across ends on the reader\'s edge' );
	assert.ok( seen.reader[ 250 ][ 1 ] <= -2 && seen.reader[ 250 ][ 1 ] >= -5, `the reader rises a little to meet the card: ${ seen.reader[ 250 ][ 1 ] }` );
	assert.ok( Math.abs( seen.card[ 250 ][ 1 ] + 2 * seen.reader[ 250 ][ 1 ] ) <= 0.2, 'the card, drawn inside the rising group, drops as much as the reader rises' );
	return `card ${ W } on reader ${ seen.readerWidth }: swipe ${ seen.card[ 250 ][ 0 ] }/${ seen.card[ 500 ][ 0 ] }, drop ${ seen.card[ 250 ][ 1 ] }, reader ${ seen.reader[ 250 ][ 1 ] }; ${ seen.count } frames, none moved anything else`;
}

/** Item 2 on Confirm: what the button does and when, on the same clock as the press. */
async function confirmTimeline( page ) {
	const seen = {};
	await page.exposeFunction( 'mizzeyBusy', ( label, value ) => {
		seen[ label ] = seen[ label ] || { at: Date.now(), value };
	} );
	await page.evaluate( () => {
		const look = () => {
			const button = document.getElementById( 'wp-submit' );
			if ( button && 'true' === button.getAttribute( 'aria-disabled' ) ) {
				window.mizzeyBusy( 'disabled', [ getComputedStyle( button ).pointerEvents, getComputedStyle( button ).color, getComputedStyle( button ).backgroundColor ] );
			}
			const word = document.querySelector( '#loginform .mizzey-loader__word' );
			if ( word ) {
				window.mizzeyBusy( 'busy', [ word.textContent, document.querySelectorAll( '#loginform .mizzey-loader svg' ).length, getComputedStyle( word ).color ] );
			}
			if ( document.querySelector( '.mizzey-staff-alert' ) ) {
				window.mizzeyBusy( 'notice', '' );
			}
		};
		document.addEventListener( 'submit', () => window.mizzeyBusy( 'press', '' ), true );
		new MutationObserver( look ).observe( document.documentElement, { subtree: true, childList: true, attributes: true } );
	} );
	return seen;
}
const busyLines = [];

async function open( browser, lang, state, options = {} ) {
	const context = await browser.newContext( { viewport: { width: options.width || 1440, height: options.height || 900 }, reducedMotion: options.motion || 'reduce',
		hasTouch: !! options.touch, isMobile: !! options.touch, javaScriptEnabled: false !== options.script } );
	const posts = [];
	current = { lang, state, options, posts, gets: [] };
	await context.route( ( url ) => ! url.href.startsWith( ORIGIN ), ( route ) => route.abort() );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + ( options.start || '/wp-login.php' ) );
	if ( options.start ) {
		await tab.waitForSelector( '.mizzey-staff-code__boxes, #authcode' );
	}
	await tab.waitForLoadState( 'load' );
	await tab.evaluate( () => document.fonts && document.fonts.ready );
	return { context, page: tab, posts };
}

/** The numbers the board gives, read from the page. */
const measure = ( page ) => page.evaluate( () => {
	const box = ( selector ) => {
		const element = document.querySelector( selector );
		if ( ! element ) {
			return null;
		}
		const rect = element.getBoundingClientRect();
		return { x: Math.round( rect.left ), right: Math.round( rect.right ), y: Math.round( rect.top ), bottom: Math.round( rect.bottom ), w: Math.round( rect.width ), h: Math.round( rect.height ) };
	};
	const style = ( selector, prop ) => {
		const element = document.querySelector( selector );
		return element ? getComputedStyle( element )[ prop ] : null;
	};
	const all = ( selector ) => Array.from( document.querySelectorAll( selector ) ).map( ( element ) => {
		const rect = element.getBoundingClientRect();
		return { x: Math.round( rect.left ), y: Math.round( rect.top ), w: Math.round( rect.width ), h: Math.round( rect.height ), shadow: getComputedStyle( element ).boxShadow, radius: getComputedStyle( element ).borderRadius };
	} );
	const shown = Array.from( document.querySelectorAll( '#login *' ) ).filter( ( element ) => ( element.offsetParent !== null || 'fixed' === getComputedStyle( element ).position ) && '0px' !== getComputedStyle( element ).fontSize )
		.map( ( element ) => Array.from( element.childNodes ).filter( ( node ) => 3 === node.nodeType ).map( ( node ) => node.textContent.trim() ).join( '' ) ).join( ' ' );
	return { overflow: document.documentElement.scrollWidth - innerWidth, panel: box( '#login' ), head: box( '.mizzey-staff-head' ), title: style( '.mizzey-staff-head__title', 'fontSize' ),
		titleLine: style( '.mizzey-staff-head__title', 'lineHeight' ), intro: style( '.mizzey-staff-head__intro', 'display' ), boxes: all( '.mizzey-staff-code__box' ), row: box( '.mizzey-staff-code__boxes' ),
		field: box( '#authcode' ), fieldShadow: style( '#authcode', 'boxShadow' ), label: box( 'label[for="authcode"]' ), labelFont: style( 'label[for="authcode"]', 'fontSize' ),
		button: box( '#wp-submit' ), buttonText: document.querySelector( '#wp-submit' ).value, alert: box( '.mizzey-staff-alert' ), alertIcon: box( '.mizzey-staff-alert__icon' ),
		alertFont: style( '.mizzey-staff-alert', 'fontSize' ), alertLine: style( '.mizzey-staff-alert', 'lineHeight' ), links: all( '.backup-methods a, .mizzey-staff-links__link' ),
		linkWords: Array.from( document.querySelectorAll( '.backup-methods a, .mizzey-staff-links__link' ) ).map( ( a ) => a.textContent.trim() ),
		card: box( '.mizzey-staff-card' ), cardName: document.querySelector( '.mizzey-staff-card__name' ).textContent, wpLogo: style( '.wp-login-logo', 'display' ),
		backTo: style( '#backtoblog', 'display' ), bodyClass: document.body.className, shown, digit: style( '.mizzey-staff-code__box', 'fontSize' ) };
} );

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	await new Promise( ( done ) => server.listen( PORT, '127.0.0.1', done ) );
	const failures = [];
	const table = [];
	const check = async ( name, body ) => {
		try {
			await body();
			console.log( 'ok - ' + name );
		} catch ( error ) {
			failures.push( name );
			console.log( 'not ok - ' + name + '\n' + error.message );
		}
	};
	const gap = ( a, b ) => b.y - a.bottom;

	const chromium = await loaded.pw.chromium.launch( loaded.launch );
	const webkit = await loaded.pw.webkit.launch( { headless: true } ).catch( () => null );
	const engines = [ [ 'Chromium', chromium ] ].concat( webkit ? [ [ 'WebKit', webkit ] ] : [] );

	for ( const [ engine, browser ] of engines ) {
		for ( const lang of [ 'en', 'ar' ] ) {
			for ( const [ width, intro ] of [ [ 1440, 'default' ], [ 390, 'default' ], [ 1440, 'bare' ], [ 390, 'bare' ] ] ) {
				const desk = 1440 === width;
				const step = desk ? 24 : 14;
				await check( `[${ engine } ${ lang } ${ width } ${ intro } intro] two-step code: the drawn head, six boxes, Confirm and links; CoreX and WP 2FA's own words set aside`, async () => {
					const { context, page } = await open( browser, lang, 'totp', { width, height: desk ? 900 : 844, intro } );
					const m = await measure( page );
					table.push( [ engine, lang, width, 'code', m ] );
					assert.equal( m.overflow, 0, 'no sideways scroll' );
					assert.doesNotMatch( m.bodyClass, /corex-/, "CoreX's body classes are set aside" );
					assert.doesNotMatch( m.shown, /CoreX|authenticator app\.$|Please enter the|Resend Code|Or, use a backup code/, "CoreX's and WP 2FA's own words are not shown: " + m.shown );
					assert.equal( m.wpLogo, 'none', 'no WordPress logo' );
					assert.equal( m.backTo, 'none', 'no Go to Mizzey' );
					assert.equal( m.title, desk ? '49px' : '31px', 'title size' );
					assert.equal( m.intro, 'block', 'the line under the title, on the phone too' );
					assert.equal( m.boxes.length, 6, 'six boxes' );
					assert.deepEqual( m.boxes.map( ( b ) => [ b.w, b.h ] ), Array( 6 ).fill( [ 48, 56 ] ), 'boxes 48 x 56' );
					assert.equal( m.boxes[ 0 ].radius, '12px', 'radius 12' );
					assert.match( m.boxes[ 0 ].shadow, /rgb\(38, 59, 115\) 0px 0px 0px 2px inset/, 'the code has the focus on first print: the first box active, 2 #263b73' );
					assert.ok( m.boxes.slice( 1 ).every( ( b ) => /rgb\(123, 132, 160\) 0px 0px 0px 1\.5px inset/.test( b.shadow ) ), 'the others inset 1.5 #7b84a0' );
					assert.deepEqual( m.boxes.slice( 1 ).map( ( b, i ) => b.x - ( m.boxes[ i ].x + 48 ) ), Array( 5 ).fill( 8 ), 'gap 8, left to right' );
					assert.ok( m.boxes[ 0 ].x < m.boxes[ 5 ].x, 'left to right in Arabic too' );
					assert.equal( m.digit, '25px', 'digits 25' );
					assert.equal( gap( m.head, m.row ), step, `head to boxes ${ step }` );
					assert.equal( gap( m.row, m.button ), step, `boxes to Confirm ${ step }` );
					assert.equal( m.button.h, 56, 'Confirm 56' );
					assert.equal( m.buttonText, 'ar' === lang ? 'تأكيد' : 'Confirm', 'Confirm' );
					assert.equal( m.links.length, 2, 'two links' );
					assert.deepEqual( m.links.map( ( l ) => l.h ), [ 44, 44 ], 'links 44 high' );
					assert.equal( gap( m.button, { bottom: 0, y: m.links[ 0 ].y } ) + 0, step, `Confirm to links ${ step }` );
					assert.equal( m.links[ 1 ].y - ( m.links[ 0 ].y + 44 ), 0, 'links with no gap' );
					assert.deepEqual( m.linkWords, 'ar' === lang ? [ 'استخدام رمز احتياطي', 'الدخول بحساب آخر' ] : [ 'Use a backup code', 'Sign in as someone else' ] );
					assert.equal( m.cardName, rendered( lang ).words.member, 'the card names nobody before the code' );
					if ( desk ) {
						assert.equal( m.panel.w, 520, 'panel 520' );
					} else {
						assert.deepEqual( [ m.panel.x, m.panel.w ], [ 0, 390 ], 'the sheet is full width' );
					}
					await context.close();
				} );
			}
		}
	}

	for ( const [ engine, browser ] of engines ) {
		for ( const [ lang, width ] of [ [ 'en', 1440 ], [ 'ar', 390 ] ] ) {
			await check( `[${ engine } ${ lang } ${ width }] wrong code: answered in place, digits kept, red boxes, the line between the code and Confirm`, async () => {
				const { context, page, posts } = await open( browser, lang, 'totp', { width, height: 900 } );
				await page.click( '#authcode' );
				await page.keyboard.type( '123457' );
				const before = await page.inputValue( 'input[name="wp-auth-nonce"]' );
				await page.click( '#wp-submit' );
				await page.waitForSelector( '.mizzey-staff-alert' );
				const m = await measure( page );
				table.push( [ engine, lang, width, 'wrong', m ] );
				assert.equal( posts.length, 1, 'one request' );
				assert.match( posts[ 0 ], /authcode=123457/ );
				assert.match( posts[ 0 ], /wp-auth-nonce=N\d+/ );
				assert.equal( await page.evaluate( () => document.querySelector( '#authcode' ).value ), '123457', 'digits kept' );
				assert.equal( await page.evaluate( () => Array.from( document.querySelectorAll( '.mizzey-staff-code__box' ) ).map( ( b ) => b.textContent ).join( '' ) ), '123457' );
				assert.notEqual( await page.inputValue( 'input[name="wp-auth-nonce"]' ), before, "WP 2FA's fresh nonce, not the one pressed" );
				assert.ok( m.boxes.every( ( b ) => /rgb\(205, 41, 73\) 0px 0px 0px 1\.5px inset/.test( b.shadow ) ), 'red boxes' );
				assert.ok( m.row.bottom < m.alert.y && m.alert.bottom < m.button.y, 'the line between the code and Confirm' );
				assert.deepEqual( [ m.alertFont, Math.round( parseFloat( m.alertLine ) ) + 'px' ], [ '13px', '20px' ], '13/20' );
				assert.deepEqual( [ m.alertIcon.w, m.alertIcon.h ], [ 16, 16 ], 'icon 16' );
				assert.equal( await page.evaluate( () => document.querySelector( '.mizzey-staff-alert' ).getAttribute( 'role' ) ), 'alert' );
				assert.equal( m.overflow, 0 );
				await context.close();
			} );
		}
	}

	for ( const lang of [ 'en', 'ar' ] ) {
		await check( `[${ lang } 1440] backup code: one full-width field with its label, the way back and Sign in as someone else`, async () => {
			const { context, page } = await open( chromium, lang, 'backup', { width: 1440 } );
			const m = await measure( page );
			table.push( [ 'Chromium', lang, 1440, 'backup', m ] );
			assert.equal( m.boxes.length, 0, 'no boxes' );
			assert.deepEqual( [ m.field.w, m.field.h ], [ 440, 56 ], 'field full width (520 less 2 x 40) x 56' );
			assert.equal( m.labelFont, '13px', 'label 13, in Arabic too' );
			assert.equal( await page.evaluate( () => getComputedStyle( document.querySelector( '#authcode' ) ).textAlign + ' ' + getComputedStyle( document.querySelector( '#authcode' ) ).direction ), 'start ltr', 'the code typed from the left' );
			assert.deepEqual( await page.evaluate( () => { const s = getComputedStyle( document.querySelector( '#authcode' ) ); return [ s.fontSize, s.lineHeight ]; } ), [ '16px', '24px' ], 'value 16/24' );
			assert.equal( m.field.y - m.label.bottom, 4, 'label to field 4' );
			assert.deepEqual( m.linkWords, 'ar' === lang ? [ 'استخدام الرمز المكوّن من 6 أرقام', 'الدخول بحساب آخر' ] : [ 'Use the 6-digit code instead', 'Sign in as someone else' ] );
			const back = await page.getAttribute( '.mizzey-staff-links__link', 'href' );
			assert.match( back, /action=backup_2fa&provider=totp&wp-auth-id=7&wp-auth-nonce=N1/ );
			assert.equal( m.overflow, 0 );
			await context.close();
		} );
	}
	for ( const [ lang, width ] of [ [ 'en', 390 ], [ 'en', 1440 ], [ 'ar', 1440 ] ] ) await check( `[${ lang } ${ width }] wrong backup code: red field, icon at its end, the drawn line 4 under the field`, async () => {
		const { context, page } = await open( chromium, lang, 'backup', { width, height: 900 } );
		await page.fill( '#authcode', '1234 5678' );
		await page.click( '#wp-submit' );
		await page.waitForSelector( '.mizzey-staff-alert' );
		const m = await measure( page );
		table.push( [ 'Chromium', lang, width, 'backup-wrong', m ] );
		assert.equal( m.alert.y - m.field.bottom, 4, 'the line 4 under the field' );
		if ( 'en' === lang && 1440 === width ) {
			assert.equal( m.panel.h, 596, 'panel 596' );
		}
		const iconSide = await page.evaluate( () => { const p = document.querySelector( '#loginform > p:has(#authcode)' ); const s = getComputedStyle( p, '::after' ); return parseFloat( s.left ) > p.getBoundingClientRect().width / 2; } );
		assert.equal( iconSide, true, 'the icon at the right, the code reading left to right' );
		assert.match( m.fieldShadow, /rgb\(205, 41, 73\) 0px 0px 0px 1\.5px inset/, 'red field' );
		assert.equal( await page.textContent( '.mizzey-staff-alert__text' ), rendered( lang ).words.backupWrong );
		const icon = await page.evaluate( () => { const s = getComputedStyle( document.querySelector( '#loginform > p:has(#authcode)' ), '::after' ); return [ s.width, s.height, s.content ]; } );
		assert.deepEqual( icon, [ '24px', '24px', '""' ], 'icon 24 at the end' );
		assert.equal( await page.inputValue( '#authcode' ), '1234 5678', 'the code kept' );
		await context.close();
	} );

	// Signed in: the welcome only from a real signed-in page, and the name read from it.
	for ( const motion of [ 'no-preference', 'reduce' ] ) {
		await check( `Signed in (${ motion }): the name from the signed-in page, the reader lit with Welcome in, then on to the dashboard`, async () => {
			const { context, page, posts } = await open( chromium, 'en', 'totp', { motion, answer: 'staff' } );
			const named = [];
			await page.exposeFunction( 'mizzeySeen', ( value ) => named.push( value ) );
			await page.evaluate( () => new MutationObserver( () => window.mizzeySeen( [ document.querySelector( '.mizzey-staff-card__name' ).textContent,
				document.querySelector( '.mizzey-staff-reader__words' ).textContent, getComputedStyle( document.querySelector( '.mizzey-staff-card' ) ).animationName,
				getComputedStyle( document.querySelector( '.mizzey-staff-reader__dot' ) ).boxShadow,
				getComputedStyle( document.querySelector( '.mizzey-staff-card' ) ).transform + ' ' + getComputedStyle( document.querySelector( '.mizzey-staff-card' ) ).marginBottom ] ) ).observe( document.body, { subtree: true, childList: true, characterData: true, attributes: true } ) );
			await page.click( '#authcode' );
			await page.keyboard.type( '246810' );
			const rest = await page.evaluate( () => getComputedStyle( document.querySelector( '.mizzey-staff-card' ) ).transform + ' ' + getComputedStyle( document.querySelector( '.mizzey-staff-card' ) ).marginBottom );
			const pressed = Date.now();
			await Promise.all( [ page.waitForURL( ORIGIN + '/wp-admin/', { timeout: 5000 } ), page.click( '#wp-submit' ) ] );
			assert.equal( posts.length, 1, 'one request' );
			const last = named[ named.length - 1 ] || [];
			assert.equal( last[ 0 ], 'Nour Hassan', 'the name printed after both steps' );
			assert.equal( last[ 1 ], rendered( 'en' ).words.welcome, 'Welcome in' );
			assert.equal( last[ 2 ], 'no-preference' === motion ? 'mizzey-staff-welcome' : 'none', 'the motion, or none' );
			if ( 'no-preference' === motion ) {
				assert.ok( current.arrived - pressed >= 850, 'the welcome plays before the page moves on' );
			} else {
				assert.ok( named.every( ( seen ) => seen[ 4 ] === rest ), 'reduced motion: the card never moves from its own rest ' + rest );
			}
			await context.close();
		} );
	}
	for ( const [ lang, width ] of [ [ 'ar', 1440 ], [ 'ar', 390 ], [ 'en', 390 ] ] ) {
		await check( `[${ lang } ${ width }] the welcome ends on the card's own rest (its tilt mirrored in Arabic)`, async () => {
			const { context, page } = await open( chromium, lang, 'totp', { width, height: 900, motion: 'no-preference' } );
			const read = () => page.evaluate( () => getComputedStyle( document.querySelector( '.mizzey-staff-card' ) ).transform + ' ' + getComputedStyle( document.querySelector( '.mizzey-staff-card' ) ).marginBottom );
			const rest = await read();
			await page.evaluate( () => { document.documentElement.classList.add( 'mizzey-staff-welcome' ); document.getAnimations().forEach( ( a ) => a.finish() ); } );
			assert.equal( await read(), rest );
			await context.close();
		} );
	}
	// Item 2: C1-Components "Honest feedback" on Confirm (the code and the backup code).
	for ( const [ engine, browser ] of engines ) {
		for ( const [ lang, state, code ] of [ [ 'en', 'totp', '123457' ], [ 'ar', 'totp', '123457' ], [ 'en', 'backup', '12345678' ] ] ) {
			await check( `[${ engine } ${ lang } ${ state }] Confirm: disabled at once, Checking with the loader from 400 ms for 500 ms, then the notice`, async () => {
				const { context, page, posts } = await open( browser, lang, state, { hold: 450, width: 390, height: 844 } );
				const rest = await page.evaluate( () => ( { colour: getComputedStyle( document.getElementById( 'wp-submit' ) ).color, bg: getComputedStyle( document.getElementById( 'wp-submit' ) ).backgroundColor,
					word: JSON.parse( document.querySelector( '.mizzey-staff-aside' ).getAttribute( 'data-mizzey-staff' ) ).busy } ) );
				const seen = await confirmTimeline( page );
				await page.fill( '#authcode', code );
				await page.click( '#wp-submit' );
				await page.press( '#authcode', 'Enter' );
				await page.waitForSelector( '.mizzey-staff-alert', { timeout: 3000 } );
				await page.waitForFunction( () => ! document.getElementById( 'wp-submit' ).hasAttribute( 'aria-disabled' ) );
				await context.close();
				assert.equal( posts.length, 1, 'a second press sends nothing' );
				assert.ok( seen.disabled && seen.disabled.at - seen.press.at < 100, 'disabled within 100 ms' );
				assert.deepEqual( seen.disabled.value, [ 'none', rest.colour, rest.bg ], 'not pressable, its look kept' );
				if ( 'en' === lang ) {
					assert.equal( rest.word, 'Checking' );
				}
				assert.deepEqual( seen.busy.value, [ rest.word, 3, rest.colour ], 'the busy word and three dots in the button\'s text colour' );
				const shown = seen.busy.at - seen.press.at;
				assert.ok( shown >= 380 && shown <= 470, 'the loader from 400 ms: ' + shown );
				assert.ok( seen.notice.at - seen.busy.at >= 490, 'held at least 500 ms before the notice: ' + ( seen.notice.at - seen.busy.at ) );
				busyLines.push( `# busy ${ engine } ${ lang } ${ state }: disabled +${ seen.disabled.at - seen.press.at } ms, loader +${ shown } ms, notice +${ seen.notice.at - seen.press.at } ms (held ${ seen.notice.at - seen.busy.at } ms)` );
			} );
		}
		await check( `[${ engine }] a fast refusal on Confirm shows no loader`, async () => {
			const { context, page } = await open( browser, 'en', 'totp', { hold: 150 } );
			const seen = await confirmTimeline( page );
			await page.fill( '#authcode', '123457' );
			await page.click( '#wp-submit' );
			await page.waitForSelector( '.mizzey-staff-alert', { timeout: 3000 } );
			await page.waitForTimeout( 400 );
			await context.close();
			assert.ok( seen.disabled, 'disabled at the press' );
			assert.ok( ! seen.busy, 'no loader for an answer under 400 ms' );
		} );
		for ( const [ lang, width ] of [ [ 'en', 1440 ], [ 'ar', 1440 ], [ 'en', 390 ], [ 'ar', 390 ] ] ) {
			await check( `[${ engine } ${ lang } ${ width }] the welcome moves only the card and the reader, by transform, scaled to the card`, async () => {
				const { context, page } = await open( browser, lang, 'totp', { width, height: 390 === width ? 844 : 900, motion: 'no-preference' } );
				const line = scaled( await frames( page ), 'ar' === lang );
				await context.close();
				busyLines.push( `# frames ${ engine } ${ lang } ${ width }: ${ line }` );
			} );
		}
	}
	await check( 'Signed in with no name on the returned page: straight on, nobody named', async () => {
		const { context, page } = await open( chromium, 'en', 'totp', { motion: 'no-preference', answer: 'nameless' } );
		await page.fill( '#authcode', '246810' );
		await Promise.all( [ page.waitForURL( ORIGIN + '/plain/', { timeout: 5000 } ), page.click( '#wp-submit' ) ] );
		await context.close();
	} );

	// The answers that are not a refusal or a sign-in (S5, M1).
	await check( "an answer that is not WP 2FA's dressed challenge (a wp_die page) is shown as it came", async () => {
		const { context, page, posts } = await open( chromium, 'en', 'totp', { answer: 'plain' } );
		await page.fill( '#authcode', '246810' );
		await page.click( '#wp-submit' );
		await page.waitForSelector( '.wp-die-message' );
		assert.equal( posts.length, 1 );
		assert.equal( await page.textContent( '.wp-die-message' ), 'Your session has expired.' );
		await context.close();
	} );
	for ( const answer of [ 'exhausted', 'stale' ] ) {
		await check( `a redirect that is not the form's own destination (${ answer }): followed, nobody named, no welcome`, async () => {
			const { context, page } = await open( chromium, 'en', 'totp', { answer, motion: 'no-preference' } );
			const named = [];
			await page.exposeFunction( 'mizzeySeen', ( value ) => named.push( value ) );
			await page.evaluate( () => new MutationObserver( () => window.mizzeySeen( document.querySelector( '.mizzey-staff-card__name' ).textContent ) )
				.observe( document.body, { subtree: true, childList: true, characterData: true } ) );
			await page.fill( '#authcode', '246810' );
			await Promise.all( [ page.waitForURL( /\/elsewhere\//, { timeout: 5000 } ), page.click( '#wp-submit' ) ] );
			assert.ok( ! named.includes( 'Nour Hassan' ), 'nobody named: ' + named.join( ',' ) );
			await context.close();
		} );
	}
	await check( 'the network fails: the drawn line says so, nothing is sent again, the next press asks once more', async () => {
		const { context, page } = await open( chromium, 'en', 'totp' );
		const posts = [];
		await page.route( /action=validate_2fa/, ( route ) => {
			posts.push( route.request().postData() );
			return route.abort( 'internetdisconnected' );
		} );
		await page.fill( '#authcode', '246810' );
		await page.click( '#wp-submit' );
		await page.waitForSelector( '.mizzey-staff-alert' );
		assert.equal( await page.textContent( '.mizzey-staff-alert__text' ), rendered( 'en' ).words.offline );
		assert.equal( posts.length, 1, 'sent once' );
		await page.waitForTimeout( 300 );
		assert.equal( posts.length, 1, 'not sent again by itself' );
		await page.click( '#wp-submit' );
		await page.waitForTimeout( 300 );
		assert.equal( posts.length, 2, 'the next press asks once more' );
		await context.close();
	} );
	await check( "the door's hand-off: the challenge written over the door's page still gets its boxes and its in-place press", async () => {
		const { context, page, posts } = await open( chromium, 'en', 'totp', { start: '/handoff/' } );
		await page.waitForSelector( '.mizzey-staff-code__boxes' );
		await page.fill( '#authcode', '123457' );
		await page.click( '#wp-submit' );
		await page.waitForSelector( '.mizzey-staff-alert' );
		assert.equal( posts.length, 1 );
		await context.close();
	} );

	// The fix round's details: digits on any keyboard, focus, refusal, empty press, the backup step in place.
	await check( 'Arabic-Indic and Persian digits and separators read as the 6-digit code; no maxlength', async () => {
		const { context, page } = await open( chromium, 'ar', 'totp', { width: 390, height: 844 } );
		assert.equal( await page.getAttribute( '#authcode', 'maxlength' ), null, 'no maxlength' );
		assert.equal( await page.evaluate( () => document.activeElement && document.activeElement.id ), 'authcode', 'the code has the focus on first print' );
		await page.fill( '#authcode', '\u0661\u0662\u0663 \u06F4\u06F5-6' );
		assert.equal( await page.inputValue( '#authcode' ), '123456' );
		await context.close();
	} );
	await check( 'after a refusal sent with Enter: no ring, the new digit starts the code again, red clears', async () => {
		const { context, page } = await open( chromium, 'en', 'totp' );
		await page.keyboard.type( '123457' );
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( '.mizzey-staff-alert' );
		assert.equal( await page.evaluate( () => getComputedStyle( document.querySelector( '.mizzey-staff-code__boxes' ) ).outlineStyle ), 'none', 'no ring' );
		await page.keyboard.type( '9' );
		assert.equal( await page.inputValue( '#authcode' ), '9', 'the new digit replaces' );
		assert.equal( await page.evaluate( () => document.body.classList.contains( 'mizzey-staff--wrong' ) ), false, 'red clears' );
		const active = await page.evaluate( () => { const b = document.querySelector( '.mizzey-staff-code__box.is-active' ); return b ? getComputedStyle( b ).boxShadow : ''; } );
		assert.match( active, /rgb\(38, 59, 115\) 0px 0px 0px 2px inset/, 'the active box 2 px #263b73' );
		await context.close();
	} );
	await check( 'Confirm with empty boxes sends nothing and gives the code the focus', async () => {
		const { context, page, posts } = await open( chromium, 'en', 'totp' );
		await page.click( '#wp-submit' );
		await page.waitForTimeout( 200 );
		assert.equal( posts.length, 0 );
		assert.equal( await page.evaluate( () => document.activeElement.id ), 'authcode' );
		await context.close();
	} );
	await check( '"Use a backup code" and "Use the 6-digit code instead" answer in place', async () => {
		const { context, page } = await open( chromium, 'en', 'totp' );
		await page.evaluate( () => ( window.mizzeyStay = true ) );
		await page.click( '.backup-methods a' );
		await page.waitForSelector( 'body.mizzey-staff--backup' );
		assert.equal( await page.getAttribute( '#authcode', 'placeholder' ), 'xxxx xxxx xxxx xxxx' );
		await page.click( '.mizzey-staff-links__link' );
		await page.waitForSelector( '.mizzey-staff-code__boxes' );
		assert.equal( await page.evaluate( () => window.mizzeyStay ), true, 'no page load' );
		assert.equal( current.gets.length, 2 );
		await context.close();
	} );
	await check( 'script off: a refused 6-digit code shows the field red', async () => {
		const { context, page } = await open( chromium, 'en', 'totp', { script: false } );
		await page.fill( '#authcode', '123457' );
		await Promise.all( [ page.waitForNavigation(), page.click( '#wp-submit' ) ] );
		assert.match( await page.evaluate( () => getComputedStyle( document.querySelector( '#authcode' ) ).boxShadow ), /rgb\(205, 41, 73\) 0px 0px 0px 1\.5px inset/ );
		await context.close();
	} );
	await check( '[en 320] the six boxes fit with no sideways scroll', async () => {
		const { context, page } = await open( chromium, 'en', 'totp', { width: 320, height: 640 } );
		const m = await measure( page );
		assert.equal( m.overflow, 0 );
		assert.ok( m.row.right <= m.panel.right, 'the row inside the panel' );
		await context.close();
	} );

	await check( "the links keep the token colour on hover, focus and after a tap (WordPress's a:hover set aside), the bar's language link too", async () => {
		const { context, page } = await open( chromium, 'en', 'totp' );
		const colour = ( selector ) => page.evaluate( ( s ) => getComputedStyle( document.querySelector( s ) ).color, selector );
		const rest = {};
		for ( const selector of [ '.backup-methods a', '.mizzey-staff-links__link', '.mizzey-staff-bar__language' ] ) {
			rest[ selector ] = await colour( selector );
			await page.hover( selector );
			await page.waitForTimeout( 250 );
			assert.equal( await colour( selector ), rest[ selector ], selector + ' on hover' );
			await page.focus( selector );
			await page.waitForTimeout( 250 );
			assert.equal( await colour( selector ), rest[ selector ], selector + ' on focus' );
		}
		assert.equal( rest[ '.mizzey-staff-links__link' ], 'rgb(38, 59, 115)' );
		await context.close();
	} );

	// Rings for the keyboard only.
	await check( 'no ring after a click on the code or Confirm, nor round the row while a box is active; a full row has it from the keyboard', async () => {
		const { context, page } = await open( chromium, 'en', 'totp' );
		const ring = ( selector ) => page.evaluate( ( s ) => getComputedStyle( document.querySelector( s ) ).outlineStyle, selector );
		await page.click( '#authcode' );
		await page.keyboard.type( '1' );
		assert.equal( await ring( '.mizzey-staff-code__boxes' ), 'none', 'the row after a click' );
		assert.equal( await ring( '#authcode' ), 'none', 'the field after a click' );
		await page.keyboard.press( 'Tab' );
		assert.equal( await ring( '#wp-submit' ), 'solid', 'Confirm from the keyboard' );
		await page.keyboard.press( 'Shift+Tab' );
		// One mark at a time: with a box waiting for a digit that box is the mark, and the row has no ring round it.
		const active = () => page.evaluate( () => [ ...document.querySelectorAll( '.mizzey-staff-code__box' ) ].findIndex( ( box ) => box.classList.contains( 'is-active' ) ) );
		assert.equal( await active(), 1, 'the next box from the keyboard' );
		assert.equal( await ring( '.mizzey-staff-code__boxes' ), 'none', 'no ring round the row while a box is active' );
		for ( const digit of '2345' ) {
			await page.keyboard.press( 'End' );
			await page.keyboard.type( digit );
			assert.equal( await ring( '.mizzey-staff-code__boxes' ), 'none', 'no ring while typing, at digit ' + digit );
		}
		await page.keyboard.press( 'End' );
		await page.keyboard.type( '6' );
		assert.equal( await active(), -1, 'a full row has no active box' );
		assert.equal( await ring( '.mizzey-staff-code__boxes' ), 'none', 'no ring from the last digit' );
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Shift+Tab' );
		assert.equal( await ring( '.mizzey-staff-code__boxes' ), 'solid', 'a full row reached from the keyboard has the ring' );
		await context.close();
	} );
	if ( webkit ) {
		await check( '[WebKit, touch] no ring and no stuck highlight after a tap', async () => {
			const { context, page } = await open( webkit, 'en', 'totp', { width: 390, height: 844, touch: true } );
			for ( const selector of [ '#authcode', '.mizzey-staff-links__link' ] ) {
				await page.tap( selector, { trial: '.mizzey-staff-links__link' === selector } ).catch( () => null );
				if ( '.mizzey-staff-links__link' === selector ) {
					await page.dispatchEvent( selector, 'pointerdown' );
					await page.focus( selector );
				}
				const outline = await page.evaluate( ( s ) => [ getComputedStyle( document.querySelector( s ) ).outlineStyle,
					getComputedStyle( document.querySelector( '.mizzey-staff-code__boxes' ) ).outlineStyle ], selector );
				assert.deepEqual( outline, [ 'none', 'none' ], selector );
			}
			await context.close();
		} );
	} else {
		console.log( 'SKIP: WebKit is not installed here; the touch checks need it.' );
	}

	// WP 2FA's own form still works without our script, and without our styles.
	for ( const [ name, options ] of [ [ 'script off', { script: false } ], [ 'our styles and script absent', { bare: true } ] ] ) {
		await check( `${ name }: WP 2FA's own form shows and posts the plain way`, async () => {
			const { context, page, posts } = await open( chromium, 'en', 'totp', Object.assign( { answer: 'staff' }, options ) );
			assert.ok( await page.isVisible( '#authcode' ) && await page.isVisible( '#wp-submit' ), 'the form shows' );
			await page.fill( '#authcode', '246810' );
			await Promise.all( [ page.waitForURL( ORIGIN + '/wp-admin/' ), page.click( '#wp-submit' ) ] );
			assert.equal( posts.length, 1 );
			assert.match( posts[ 0 ], /authcode=246810/ );
			assert.match( posts[ 0 ], /wp-auth-nonce=N\d+/ );
			await context.close();
		} );
	}

	await chromium.close();
	if ( webkit ) {
		await webkit.close();
	}
	for ( const [ engine, lang, width, frame, m ] of table ) {
		const rowText = m.row ? `boxes ${ m.boxes.length }x${ m.boxes[ 0 ].w }x${ m.boxes[ 0 ].h } row ${ m.row.w } at ${ m.row.x },${ m.row.y }` : `field ${ m.field.w }x${ m.field.h } at ${ m.field.x },${ m.field.y }`;
		console.log( `# ${ engine } ${ lang } ${ width } ${ frame }: panel ${ m.panel.x },${ m.panel.y } ${ m.panel.w }x${ m.panel.h }; head ${ m.head.y }-${ m.head.bottom }; ${ rowText }; `
			+ `${ m.alert ? `alert ${ m.alert.y }-${ m.alert.bottom }; ` : '' }Confirm ${ m.button.w }x${ m.button.h } at ${ m.button.y }; links ${ m.links.map( ( l ) => l.y + '/' + l.h ).join( ' ' ) }; title ${ m.title }/${ m.titleLine }` );
	}
	busyLines.forEach( ( line ) => console.log( line ) );
	server.close();
	if ( failures.length ) {
		console.log( `${ failures.length } failed` );
		process.exitCode = 1;
	}
} )();
