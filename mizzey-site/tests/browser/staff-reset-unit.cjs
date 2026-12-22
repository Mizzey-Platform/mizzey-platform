/**
 * Database-free checks of the staff door's password reset (specs/078 slice 3, C1-Staff-Sign-In: forgotten password,
 * link sent, set a new password, a spent link): WordPress's own lostpassword and resetpass markup as wp-login.php prints
 * it, with the parts MizzeySite\Security\StaffReset prints through WordPress's hooks (CoreX's subtitle and body classes
 * and WordPress's own lost password line in the input, so they are proved set aside), WordPress's own login sheets with
 * their RTL and l10n sheets, the theme's tokens and fonts, the door's and the reset's CSS and script, served on a
 * made-up address. Sizes against the board at 1440 and 390 in English and Arabic, in Chromium and in WebKit with
 * touch when installed; the request answered in place with one answer whatever the address; the strength bar from
 * WordPress's own meter (stubbed here: the page reads wp.passwordStrength.meter), Save held until the store's score (no weak override), Show and
 * Hide in words, the mismatch said in place, the password never written back into the page; rings for the keyboard
 * only; with script off, WordPress's own forms still post. Every request off the page is refused.
 * Run: node mizzey-site/tests/browser/staff-reset-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const http = require( 'node:http' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, REPO, THEME } = require( './_theme-preview.cjs' );

const PORT = 48178;
const ORIGIN = 'http://127.0.0.1:' + PORT;
const WP = path.resolve( REPO, '..', '..', 'app', 'wp' );
const SITE = path.join( REPO, 'mizzey-site' );
const FILES = {
	'/wp/dashicons.css': path.join( WP, 'wp-includes', 'css', 'dashicons.min.css' ),
	'/theme/fonts.css': path.join( THEME, 'assets', 'css', 'fonts.css' ),
	'/theme/tokens.css': path.join( THEME, 'assets', 'css', 'tokens.css' ),
	'/theme/tokens-staff.css': path.join( THEME, 'assets', 'css', 'tokens-staff.css' ),
	'/site/staff-door.css': path.join( SITE, 'assets', 'staff-door.css' ),
	'/site/staff-reset.css': path.join( SITE, 'assets', 'staff-reset.css' ),
	'/site/staff-reset.js': path.join( SITE, 'assets', 'staff-reset.js' ),
};
for ( const name of [ 'buttons', 'forms', 'l10n', 'login' ] ) {
	const dir = 'buttons' === name ? path.join( WP, 'wp-includes', 'css' ) : path.join( WP, 'wp-admin', 'css' );
	FILES[ `/wp/${ name }.css` ] = path.join( dir, `${ name }.min.css` );
	FILES[ `/wp/${ name }-rtl.css` ] = path.join( dir, `${ name }-rtl.min.css` );
}
const TYPES = { '.css': 'text/css', '.js': 'text/javascript', '.woff2': 'font/woff2' };
const STATES = [ 'request', 'sent', 'spent', 'set', 'mismatch' ];

// StaffReset's own parts for one language and each state, through the hooks it registers.
const RENDER = `namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; require $argv[2] . '/tests/wp-shim.php'; require_once $argv[2] . '/inc/components.php';
function _x($t, $c, $d = 'default') { $k = $c . "\\4" . $t; $r = __($k, $d); return $r === $k ? __($t, $d) : $r; }
function _nx($one, $many, $n, $c, $d = 'default') { $k = $c . "\\4" . $one; $r = _n($k, $many, $n, $d); return $r === $k ? _n($one, $many, $n, $d) : $r; }
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function esc_attr__($t, $d = 'default') { return esc_attr(__($t, $d)); } function esc_html_x($t, $c, $d = 'default') { return esc_html(_x($t, $c, $d)); }
function wp_strip_all_tags($t) { return trim(strip_tags($t)); } function wp_unslash($t) { return $t; }
function wp_login_url() { return '${ ORIGIN }/corex-login/'; } function admin_url($p = '') { return '${ ORIGIN }/wp-admin/' . $p; } function add_query_arg(...$a) { $u = array_pop($a); $q = is_array($a[0]) ? $a[0] : [$a[0] => $a[1]]; return $u . (str_contains($u, '?') ? '&' : '?') . http_build_query($q); }
function remove_query_arg($k, $u) { foreach ((array) $k as $one) { $u = preg_replace('/([?&])' . $one . '=[^&]*&?/', '$1', $u); } return rtrim($u, '?&'); }
function home_url($p = '') { return '${ ORIGIN }' . $p; } function get_bloginfo($k = '', $f = '') { return 'Mizzey'; }
if (!function_exists('apply_filters')) { function apply_filters($t, $v) { return $v; } } if (!function_exists('did_action')) { function did_action($a) { return 0; } }
if (!defined('DAY_IN_SECONDS')) { define('MINUTE_IN_SECONDS', 60); define('HOUR_IN_SECONDS', 3600); define('DAY_IN_SECONDS', 86400); }
function add_filter(...$a) {} function add_action(...$a) {} function set_url_scheme($u) { return $u; } function is_rtl() { return 'ar' === $GLOBALS['mizzey_preview_locale']; }
require $argv[3] . '/src/Security/SignInMessages.php'; require $argv[3] . '/src/Security/StaffDoor.php'; require $argv[3] . '/src/Accounts/PasswordRules.php'; require $argv[3] . '/src/Security/StaffReset.php';
use MizzeySite\\Security\\StaffReset; use MizzeySite\\Security\\StaffDoor;
$p = new \\ReflectionProperty(StaffReset::class, 'state'); $out = []; $_SERVER['HTTP_HOST'] = '127.0.0.1:${ PORT }'; $_SERVER['REQUEST_URI'] = '/corex-login/?action=lostpassword';
foreach (['request', 'sent', 'spent', 'set', 'mismatch'] as $state) {
	$p->setValue(null, $state);
	ob_start(); StaffDoor::bar(); $bar = ob_get_clean(); ob_start(); StaffReset::footer(); $aside = ob_get_clean(); ob_start(); StaffReset::correction(); $correction = ob_get_clean();
	$w = static fn (string $t): string => StaffReset::words($t, $t, 'default');
	$out[$state] = ['classes' => implode(' ', StaffReset::bodyClass(['login', 'no-js', 'corex-login', 'corex-appearance-dark', 'login-action-' . (in_array($state, ['set', 'mismatch'], true) ? 'resetpass' : 'lostpassword'), 'wp-core-ui'])),
		'bar' => $bar, 'aside' => $aside, 'correction' => $correction,
		'head' => StaffReset::head('<p class="corex-login__subtitle">CoreX secure sign in</p><p class="message">Please enter your username or email address. You will receive an email message with instructions on how to reset your password.</p>'),
		'hint' => StaffReset::guidance('Hint: The password should be at least twelve characters long.'),
		'words' => ['email' => $w('Username or Email Address'), 'get' => $w('Get New Password'), 'login' => $w('Log in'), 'new' => $w('New password'), 'again' => $w('Confirm new password'), 'save' => $w('Save Password')]];
}
$out['empty'] = (function () use ($p) { $p->setValue(null, 'request'); $_POST = ['user_login' => '']; $r = StaffReset::shown('<strong>Error:</strong> Please enter a username or email address.'); $_POST = []; return $r; })();
$out['show'] = [_x('Show', 'password', 'mizzey-site'), _x('Hide', 'password', 'mizzey-site')];
$out['strong'] = _x('Strong', 'password strength', 'mizzey-site');
echo json_encode($out, JSON_UNESCAPED_UNICODE); }`;
const parts = {};
const rendered = ( lang ) => ( parts[ lang ] ??= JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME, SITE ], { encoding: 'utf8' } ) ) );

/** WordPress's meter, stubbed: 0 to 4 by length and mix, as wp.passwordStrength.meter answers (the page reads it), and -1
 * while zxcvbn has not arrived, as WordPress's meter answers; a late zxcvbn arrives after the page has run. */
const METER = ( late ) => `<script>window.wp = window.wp || {}; ${ late ? 'setTimeout(function () { window.zxcvbn = function () {}; }, 700);' : 'window.zxcvbn = function () {};' }
window.wp.passwordStrength = { userInputDisallowedList: function () { return []; }, meter: function (v) {
	if (typeof window.zxcvbn === 'undefined') { return -1; } if (!v) { return 0; } var s = v.length >= 8 ? 1 : 0; if (v.length >= 12) { s++; } if (/\\d/.test(v)) { s++; } if (/[^A-Za-z0-9]/.test(v)) { s++; } return Math.min(4, s); } };</script>`;

/** wp-login.php's own markup for the state, with StaffReset's parts where its hooks put them. */
function screen( lang, state, options = {} ) {
	const part = rendered( lang )[ state ];
	const rtl = 'ar' === lang;
	const set = 'set' === state || 'mismatch' === state;
	const sheet = ( name ) => `/wp/${ name }${ rtl ? '-rtl' : '' }.css`;
	const styles = [ '/wp/dashicons.css' ].concat( [ 'buttons', 'forms', 'l10n', 'login' ].map( sheet ) )
		.concat( options.bare ? [] : [ '/theme/fonts.css', '/theme/tokens.css', '/theme/tokens-staff.css', '/site/staff-door.css', '/site/staff-reset.css' ] );
	const error = options.error ? `<div id="login_error" class="notice notice-error">${ options.error }</div>` : '';
	const lost = `<form name="lostpasswordform" id="lostpasswordform" action="${ ORIGIN }/corex-login/?action=lostpassword" method="post">
<p><label for="user_login">${ part.words.email }</label>
<input type="text" name="user_login" id="user_login" class="input" value="" size="20" autocapitalize="off" autocomplete="username" required="required" /></p>
<input type="hidden" name="redirect_to" value="" />
<p class="submit"><input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="${ part.words.get }" /></p>
</form>`;
	const reset = `<form name="resetpassform" id="resetpassform" action="${ ORIGIN }/corex-login/?action=resetpass" method="post" autocomplete="off">
<input type="hidden" id="user_login" value="nour" autocomplete="off" />
<div class="user-pass1-wrap"><p><label for="pass1">${ part.words.new }</label></p>
<div class="wp-pwd"><input type="password" name="pass1" id="pass1" class="input password-input ltr" size="24" value="" autocomplete="new-password" spellcheck="false" data-reveal="1" data-pw="Xq7!generated-by-wordpress" aria-describedby="pass-strength-result" />
<button type="button" class="button button-secondary wp-hide-pw hide-if-no-js" data-toggle="0" aria-label="Hide password"><span class="dashicons dashicons-hidden" aria-hidden="true"></span></button>
<div id="pass-strength-result" class="hide-if-no-js" aria-live="polite">Strength indicator</div></div>
<div class="pw-weak"><input type="checkbox" name="pw_weak" id="pw-weak" class="pw-checkbox" /><label for="pw-weak">Confirm use of weak password</label></div></div>
<p class="user-pass2-wrap"><label for="pass2">${ part.words.again }</label><input type="password" name="pass2" id="pass2" class="input" size="20" value="" autocomplete="new-password" spellcheck="false" /></p>
<p class="description indicator-hint">${ part.hint }</p><br class="clear" />
${ part.correction }<input type="hidden" name="rp_key" value="K3yFromTheLetter" />
<p class="submit reset-pass-submit"><button type="button" class="button wp-generate-pw hide-if-no-js skip-aria-expanded">Generate Password</button>
<input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="${ part.words.save }" /></p>
</form>`;
	return `<!DOCTYPE html><html lang="${ rtl ? 'ar' : 'en-US' }"${ rtl ? ' dir="rtl"' : '' }><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Staff door | Mizzey</title>${ styles.map( ( href ) => `<link rel="stylesheet" href="${ href }">` ).join( '' ) }</head>
<body class="${ part.classes }${ rtl ? ' rtl' : '' } locale-${ rtl ? 'ar' : 'en-us' }">
<script>document.body.className = document.body.className.replace('no-js','js');</script>
${ part.bar }<div id="login"><h1 class="wp-login-logo"><a href="${ ORIGIN }/">Mizzey</a></h1>${ part.head }
${ error }${ set ? reset : lost }
<p id="nav"><a class="wp-login-log-in" href="${ ORIGIN }/corex-login/">${ part.words.login }</a></p>
<p id="backtoblog"><a href="${ ORIGIN }/">Go to Mizzey</a></p></div>
${ part.aside }${ set && ! options.noMeter ? METER( options.lateZxcvbn ) : '' }
${ options.bare ? '' : '<script src="/site/staff-reset.js" defer></script>' }
</body></html>`;
}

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
		request.on( 'end', () => {
			current.posts.push( body );
			// wp-login.php: any address gets the same redirect to Check your email; a saved password goes to the door.
			const to = 'resetpass' === url.searchParams.get( 'action' ) ? '/corex-login/?password=changed' : '/corex-login/?checkemail=confirm';
			return send( 302, 'text/plain', '', { location: ORIGIN + to } );
		} );
		return;
	}
	if ( 'confirm' === url.searchParams.get( 'checkemail' ) ) {
		return send( 200, 'text/html', screen( current.lang, 'sent' ) );
	}
	if ( 'changed' === url.searchParams.get( 'password' ) ) {
		current.arrived = true;
		return send( 200, 'text/html', '<!doctype html><title>door</title><p>/corex-login/?password=changed</p>' );
	}
	if ( 'lostpassword' === url.searchParams.get( 'action' ) && ! url.searchParams.has( 'first' ) ) {
		return send( 200, 'text/html', screen( current.lang, 'request' ) );
	}
	return send( 200, 'text/html', screen( current.lang, current.state, current.options ) );
} );

async function open( browser, lang, state, options = {} ) {
	const context = await browser.newContext( { viewport: { width: options.width || 1440, height: options.height || 900 }, reducedMotion: 'reduce',
		hasTouch: !! options.touch, isMobile: !! options.touch, javaScriptEnabled: false !== options.script } );
	const posts = [];
	current = { lang, state, options, posts };
	await context.route( ( url ) => ! url.href.startsWith( ORIGIN ), ( route ) => route.abort() );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/corex-login/?action=' + ( 'set' === state || 'mismatch' === state ? 'rp' : 'lostpassword' ) + '&first=1' );
	await tab.waitForLoadState( 'load' );
	await tab.evaluate( () => document.fonts && document.fonts.ready );
	return { context, page: tab, posts };
}

/** The numbers the board gives, read from the page. */
const measure = ( page ) => page.evaluate( () => {
	const visible = ( element ) => element && ( element.offsetParent !== null ) && 'hidden' !== getComputedStyle( element ).visibility;
	const box = ( selector ) => {
		const element = document.querySelector( selector );
		if ( ! visible( element ) ) {
			return null;
		}
		const rect = element.getBoundingClientRect();
		return { x: Math.round( rect.left ), right: Math.round( rect.right ), y: Math.round( rect.top ), bottom: Math.round( rect.bottom ), w: Math.round( rect.width ), h: Math.round( rect.height ) };
	};
	const style = ( selector, prop ) => {
		const element = document.querySelector( selector );
		return element ? getComputedStyle( element )[ prop ] : null;
	};
	const shown = Array.from( document.querySelectorAll( '#login *' ) ).filter( visible )
		.map( ( element ) => Array.from( element.childNodes ).filter( ( node ) => 3 === node.nodeType ).map( ( node ) => node.textContent.trim() ).join( '' ) ).join( ' ' );
	const pill = document.querySelector( '.mizzey-staff-head :is(.mizzey-staff-button, .mizzey-staff-back)' );
	return { overflow: document.documentElement.scrollWidth - innerWidth, panel: box( '#login' ), head: box( '.mizzey-staff-head' ), intro: box( '.mizzey-staff-head__intro' ),
		title: style( '.mizzey-staff-head__title', 'fontSize' ), titleLine: style( '.mizzey-staff-head__title', 'lineHeight' ), titleSpacing: style( '.mizzey-staff-head__title', 'letterSpacing' ),
		titleFont: style( '.mizzey-staff-head__title', 'fontFamily' ), titleWrap: style( '.mizzey-staff-head__title', 'textWrap' ),
		pill: box( '.mizzey-staff-head :is(.mizzey-staff-button, .mizzey-staff-back)' ), pillText: pill ? pill.textContent.trim() : null,
		pillBg: pill ? getComputedStyle( pill ).backgroundColor : null, pillColor: pill ? getComputedStyle( pill ).color : null, pillFont: pill ? getComputedStyle( pill ).fontSize + '/' + getComputedStyle( pill ).fontWeight : null,
		email: box( '#user_login' ), emailHolder: document.querySelector( '#user_login' ) ? document.querySelector( '#user_login' ).getAttribute( 'placeholder' ) : null,
		label1: box( 'label[for="pass1"]' ), pass1: box( '#pass1' ), show: box( '#pass1 ~ .wp-hide-pw' ), showText: document.querySelector( '#pass1 ~ .wp-hide-pw' ) ? document.querySelector( '#pass1 ~ .wp-hide-pw' ).textContent.trim() : null,
		bar: box( '.mizzey-staff-strength__bar' ), segments: Array.from( document.querySelectorAll( '.mizzey-staff-strength__segment' ) ).map( ( s ) => [ Math.round( s.getBoundingClientRect().height ), getComputedStyle( s ).backgroundColor ] ),
		words: box( '#mizzey-staff-strength' ), wordsText: document.querySelector( '#mizzey-staff-strength' ) ? document.querySelector( '#mizzey-staff-strength' ).textContent.trim() : null,
		label2: box( 'label[for="pass2"]' ), pass2: box( '#pass2' ), correction: box( '#mizzey-staff-correction' ), hint: box( '.indicator-hint' ),
		button: box( '#wp-submit' ), buttonText: document.querySelector( '#wp-submit' ) ? document.querySelector( '#wp-submit' ).value : null, nav: box( '#nav a' ),
		generate: box( '.wp-generate-pw' ), meterCore: box( '#pass-strength-result' ), weak: box( '.pw-weak' ), wpLogo: style( '.wp-login-logo', 'display' ),
		backTo: style( '#backtoblog', 'display' ), bodyClass: document.body.className, shown, pass1Value: document.querySelector( '#pass1' ) ? document.querySelector( '#pass1' ).value : null };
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
	const WHITE = 'rgb(255, 255, 255)';
	const INDIGO = 'rgb(38, 59, 115)';

	const chromium = await loaded.pw.chromium.launch( loaded.launch );
	const webkit = await loaded.pw.webkit.launch( { headless: true } ).catch( () => null );
	const engines = [ [ 'Chromium', chromium ] ].concat( webkit ? [ [ 'WebKit', webkit ] ] : [] );

	for ( const [ engine, browser ] of engines ) {
		for ( const lang of [ 'en', 'ar' ] ) {
			const ar = 'ar' === lang;
			for ( const width of [ 1440, 390 ] ) {
				const desk = 1440 === width;
				const step = desk ? 24 : 14;
				const touch = 'WebKit' === engine && ! desk;
				for ( const state of [ 'request', 'sent', 'spent', 'set' ] ) {
					await check( `[${ engine } ${ lang } ${ width }] ${ state }: as drawn; CoreX and WordPress's own words set aside`, async () => {
						const { context, page } = await open( browser, lang, state, { width, height: desk ? 900 : 844, touch } );
						const m = await measure( page );
						table.push( [ engine, lang, width, state, m ] );
						assert.equal( m.overflow, 0, 'no sideways scroll' );
						assert.doesNotMatch( m.bodyClass, /corex-/, "CoreX's body classes are set aside" );
						assert.doesNotMatch( m.shown, /CoreX|Please enter your username|Get New Password|Generate Password|Strength indicator|Lost your password/, 'their words are not shown: ' + m.shown );
						assert.equal( m.wpLogo, 'none', 'no WordPress logo' );
						assert.equal( m.backTo, 'none', 'no Go to Mizzey' );
						assert.equal( m.title, desk ? '49px' : '31px', 'title size' );
						assert.equal( Math.round( parseFloat( m.titleLine ) ), desk ? 56 : 38, 'title line' );
						assert.equal( m.titleWrap, 'balance', 'balanced title' );
						if ( ar ) {
							assert.equal( m.titleSpacing, 'normal', 'Arabic letter-spacing 0' );
							assert.match( m.titleFont, /Tajawal/, 'Tajawal' );
						}
						assert.ok( m.intro || 'set' === state, 'the line under the title' );
						if ( desk ) {
							assert.equal( m.panel.w, 520, 'panel 520' );
						} else {
							assert.deepEqual( [ m.panel.x, m.panel.w ], [ 0, 390 ], 'the sheet is full width' );
						}
						if ( 'request' === state ) {
							assert.equal( m.email.h, 56, 'field 56' );
							assert.equal( m.emailHolder, 'name@mizzey.com', 'placeholder' );
							assert.equal( m.button.h, 56, 'Send the link 56' );
							assert.equal( m.buttonText, ar ? 'إرسال الرابط' : 'Send the link' );
							assert.equal( gap( m.email, m.button ), step, `field to button ${ step }` );
							assert.equal( m.nav.h, 44, 'Go to sign in 44 high' );
							assert.equal( gap( m.button, m.nav ), step, `button to Go to sign in ${ step }` );
						}
						if ( 'sent' === state || 'spent' === state ) {
							assert.equal( m.email, null, 'no form' );
							assert.equal( m.nav, null, 'no second link' );
							assert.equal( m.pill.h, 56, 'pill 56' );
							if ( desk ) {
								assert.equal( m.panel.y + m.panel.h - m.pill.bottom, 40, 'the pill ends the panel: padding 40' );
							}
							assert.equal( gap( m.intro, m.pill ), step, `line to pill ${ step }` );
							assert.deepEqual( [ m.pillBg, m.pillColor, m.pillFont ], [ WHITE, INDIGO, '16px/700' ], 'white pill, indigo 16/700' );
							assert.equal( m.pillText, 'sent' === state ? ( ar ? 'الذهاب إلى تسجيل الدخول' : 'Go to sign in' ) : ( ar ? 'إرسال رابط جديد' : 'Send a new link' ) );
						}
						if ( 'set' === state ) {
							assert.equal( gap( m.label1, m.pass1 ), 6, 'label to field 6' );
							assert.equal( m.pass1.h, 56, 'field 56' );
							assert.equal( m.show.h, 44, 'Show 44' );
							assert.equal( m.showText, rendered( lang ).show[ 0 ], 'Show in words' );
							assert.equal( gap( m.pass1, m.bar ), step, `field to bar ${ step }` );
							assert.deepEqual( m.segments.map( ( s ) => s[ 0 ] ), [ 6, 6, 6, 6 ], 'four segments 6 high' );
							assert.equal( gap( m.bar, m.words ), 6, 'bar to words 6' );
							assert.equal( gap( m.words, m.label2 ), step, `words to Type it again ${ step }` );
							assert.equal( gap( m.label2, m.pass2 ), 6, 'label to field 6' );
							assert.equal( gap( m.pass2, m.button ), step, `field to Save ${ step }` );
							assert.equal( m.button.h, 56, 'Save 56' );
							assert.equal( m.buttonText, ar ? 'حفظ كلمة المرور' : 'Save password' );
							assert.equal( m.nav, null, 'no link under Save' );
							assert.equal( m.generate, null, 'no Generate Password' );
							assert.equal( m.meterCore, null, "WordPress's strength box set aside" );
							assert.equal( m.hint, null, 'the hint is said by the meter line' );
							assert.equal( m.pass1Value, '', "WordPress's generated password is not filled in" );
						}
						await context.close();
					} );
				}
			}
		}
	}

	await check( 'B3: the meter fills the drawn bar, states the store rule, and Save waits for Good; no weak override', async () => {
		const { context, page } = await open( chromium, 'en', 'set' );
		assert.equal( await page.$( '.pw-weak' ), null, 'WordPress\'s weak password confirmation is gone' );
		assert.equal( await page.isDisabled( '#wp-submit' ), true, 'an empty field keeps Save disabled' );
		await page.fill( '#pass1', 'abc' );
		let m = await measure( page );
		assert.deepEqual( m.segments.map( ( s ) => s[ 1 ] ), [ INDIGO, 'rgb(223, 229, 246)', 'rgb(223, 229, 246)', 'rgb(223, 229, 246)' ], 'one of four, indigo on the glow panel' );
		assert.match( m.wordsText, /^Weak\.? At least 10 characters, rated Good or better on the meter\.$/ );
		assert.equal( await page.isDisabled( '#wp-submit' ), true, 'a weak password keeps Save disabled' );
		await page.fill( '#pass1', 'harbourlantern' );
		assert.equal( await page.isDisabled( '#wp-submit' ), true, 'Fair is not enough' );
		await page.fill( '#pass1', 'harbour-lantern-42!' );
		m = await measure( page );
		assert.deepEqual( m.segments.map( ( s ) => s[ 1 ] ), Array( 4 ).fill( INDIGO ), 'four of four' );
		assert.match( m.wordsText, /^Strong\.? / );
		assert.equal( await page.isDisabled( '#wp-submit' ), false );
		assert.doesNotMatch( await page.evaluate( () => document.body.innerText ), /harbour-lantern/, 'the password is never written into the page' );
		await page.click( '#pass1 ~ .wp-hide-pw' );
		assert.equal( await page.getAttribute( '#pass1', 'type' ), 'text', 'Show shows' );
		assert.equal( await page.textContent( '#pass1 ~ .wp-hide-pw' ), 'Hide' );
		assert.equal( await page.getAttribute( '#pass1 ~ .wp-hide-pw', 'aria-label' ), 'Hide', 'the name changes' );
		assert.equal( await page.getAttribute( '#pass1 ~ .wp-hide-pw', 'aria-pressed' ), null, 'and only the name' );
		await context.close();
	} );

	await check( 'B3, UI 6: before zxcvbn arrives Save stays disabled; when it arrives the meter scores the typed password', async () => {
		const { context, page } = await open( chromium, 'en', 'set', { lateZxcvbn: true } );
		await page.fill( '#pass1', 'harbour-lantern-42!' );
		assert.equal( await page.isDisabled( '#wp-submit' ), true, 'not yet scored, not yet strong' );
		await page.waitForFunction( () => ! document.getElementById( 'wp-submit' ).disabled, null, { timeout: 5000 } );
		assert.match( ( await measure( page ) ).wordsText, /^Strong\.? / );
		await context.close();
	} );

	await check( 'UI 2: the disabled Save keeps the board\'s dimmed indigo, over WordPress\'s own disabled look', async () => {
		const { context, page } = await open( chromium, 'en', 'set' );
		const look = await page.evaluate( () => {
			const style = getComputedStyle( document.getElementById( 'wp-submit' ) );
			return [ style.backgroundColor, style.color, style.opacity ];
		} );
		assert.deepEqual( look, [ 'rgb(38, 59, 115)', 'rgb(255, 255, 255)', '0.45' ] );
		await context.close();
	} );

	await check( 'a mismatch is said under Type it again, in place, with no post; matching clears it; a match posts and lands on the door', async () => {
		const { context, page, posts } = await open( chromium, 'ar', 'set' );
		await page.fill( '#pass1', 'harbour-lantern-42!' );
		await page.fill( '#pass2', 'harbour-lantern-43!' );
		await page.click( '#wp-submit' );
		const line = await page.textContent( '#mizzey-staff-correction' );
		assert.equal( line.trim(), 'كلمتا المرور غير متطابقتين. اكتبها مرة أخرى.' );
		assert.equal( posts.length, 0, 'nothing sent' );
		const m = await measure( page );
		assert.ok( m.correction && m.correction.y > m.pass2.bottom && m.correction.bottom <= m.button.y, 'between Type it again and Save' );
		await page.fill( '#pass2', 'harbour-lantern-42!' );
		assert.equal( await page.$( '#mizzey-staff-correction' ), null, 'cleared once they match' );
		await Promise.all( [ page.waitForURL( /password=changed/ ), page.click( '#wp-submit' ) ] );
		assert.equal( posts.length, 1 );
		assert.match( posts[ 0 ], /pass1=harbour-lantern-42%21&pass2=harbour-lantern-42%21/ );
		assert.match( posts[ 0 ], /rp_key=K3yFromTheLetter/ );
		await context.close();
	} );

	await check( 'WordPress\'s refused mismatch (no script ran) prints the drawn correction, with no alert above', async () => {
		const { context, page } = await open( chromium, 'en', 'mismatch' );
		const m = await measure( page );
		assert.ok( m.correction, 'the correction shows' );
		assert.match( await page.textContent( '#mizzey-staff-correction' ), /The two passwords do not match\. Type it again\./ );
		await context.close();
	} );

	await check( 'the request answers in place: Check your email, the same for any address, focus on the title, the address bar updated', async () => {
		const { context, page, posts } = await open( chromium, 'en', 'request' );
		await page.evaluate( () => ( window.stayed = true ) );
		await page.click( '#wp-submit' );
		assert.equal( ( await page.textContent( '#login_error' ) ).trim(), rendered( 'en' ).empty.replace( /<[^>]+>/g, '' ).trim(), 'empty: Type your work email.' );
		assert.equal( posts.length, 0, 'an empty field is not sent' );
		await page.fill( '#user_login', 'nobody@nowhere.test' );
		await page.click( '#wp-submit' );
		await page.waitForSelector( 'body.mizzey-staff--sent' );
		assert.equal( await page.evaluate( () => window.stayed ), true, 'no page load' );
		assert.match( page.url(), /checkemail=confirm/ );
		assert.match( posts[ 0 ], /user_login=nobody%40nowhere\.test/ );
		assert.equal( await page.evaluate( () => document.activeElement.className ), 'mizzey-staff-head__title' );
		assert.equal( await page.evaluate( () => getComputedStyle( document.activeElement ).outlineStyle ), 'none', 'no ring on the moved focus' );
		const m = await measure( page );
		assert.equal( m.pillText, 'Go to sign in' );
		assert.match( m.shown, /If that address belongs to a staff account, a link is on its way\. It works for 24 hours\./ );
		await context.close();
	} );

	await check( 'Send a new link opens the request in place', async () => {
		const { context, page } = await open( chromium, 'en', 'spent' );
		await page.evaluate( () => ( window.stayed = true ) );
		await page.click( '.mizzey-staff-button' );
		await page.waitForSelector( 'body.mizzey-staff--request' );
		assert.equal( await page.evaluate( () => window.stayed ), true, 'no page load' );
		assert.match( page.url(), /action=lostpassword/ );
		assert.ok( await page.isVisible( '#user_login' ) );
		await context.close();
	} );

	await check( 'no ring after a click; rings from the keyboard', async () => {
		const { context, page } = await open( chromium, 'en', 'set' );
		const ring = ( selector ) => page.evaluate( ( s ) => getComputedStyle( document.querySelector( s ) ).outlineStyle, selector );
		await page.click( '#pass1 ~ .wp-hide-pw' );
		assert.equal( await ring( '#pass1 ~ .wp-hide-pw' ), 'none', 'Show after a click' );
		await page.click( '#pass1' );
		await page.keyboard.press( 'Tab' );
		assert.equal( await ring( '#pass1 ~ .wp-hide-pw' ), 'solid', 'Show from the keyboard' );
		await context.close();
	} );

	await check( 'UI 1: WordPress\'s own focus on the first field shows no ring at first paint; a key brings the rings back', async () => {
		for ( const [ state, field ] of [ [ 'request', '#user_login' ], [ 'set', '#pass1' ] ] ) {
			const { context, page } = await open( chromium, 'en', state );
			// A ring is one that shows: WordPress's own "#pass1:focus { outline: 2px solid transparent }" draws none.
			const ring = ( selector ) => page.evaluate( ( s ) => {
				const style = getComputedStyle( document.querySelector( s ) );
				return 'none' !== style.outlineStyle && ! /rgba\(.*,\s*0\)|transparent/.test( style.outlineColor ) ? 'shown' : 'none';
			}, selector );
			// wp-login.php focuses the first field from its own script after the page has run.
			await page.evaluate( ( s ) => document.querySelector( s ).focus(), field );
			assert.equal( await ring( field ), 'none', state + ': no ring at rest' );
			await page.keyboard.press( 'Shift+Tab' );
			await page.keyboard.press( 'Tab' );
			assert.equal( await ring( field ), 'shown', state + ': the keyboard ring' );
			if ( 'set' === state ) {
				await page.keyboard.press( 'Tab' );
				await page.keyboard.press( 'Tab' );
				assert.equal( await page.evaluate( () => document.activeElement.id ), 'pass2' );
				assert.equal( await ring( '#pass2' ), 'shown', 'set: the keyboard ring on Type it again' );
			}
			await context.close();
		}
	} );

	if ( webkit ) {
		await check( '[WebKit, touch] no ring and no stuck highlight after a tap on the pill and on Show', async () => {
			for ( const state of [ 'sent', 'set' ] ) {
				const { context, page } = await open( webkit, 'en', state, { width: 390, height: 844, touch: true } );
				const target = 'sent' === state ? '.mizzey-staff-back' : '#pass1 ~ .wp-hide-pw';
				if ( 'sent' === state ) {
					await page.evaluate( ( s ) => document.querySelector( s ).addEventListener( 'click', ( e ) => e.preventDefault() ), target );
				}
				await page.tap( target );
				const after = await page.evaluate( ( s ) => {
					const style = getComputedStyle( document.querySelector( s ) );
					// This WebKit build does not read the property back when it does not support it; the sheet's rule is checked by tools/tests.
					return [ style.outlineStyle, CSS.supports( '-webkit-tap-highlight-color', 'transparent' ) ? style.getPropertyValue( '-webkit-tap-highlight-color' ) : 'rgba(0, 0, 0, 0)' ];
				}, target );
				assert.deepEqual( after, [ 'none', 'rgba(0, 0, 0, 0)' ], state );
				await context.close();
			}
		} );
	}

	for ( const state of [ 'request', 'set' ] ) {
		await check( `script off: WordPress's own ${ state } form shows and posts the plain way`, async () => {
			const { context, page, posts } = await open( chromium, 'en', state, { script: false } );
			if ( 'request' === state ) {
				await page.fill( '#user_login', 'nour@mizzey.com' );
				await Promise.all( [ page.waitForURL( /checkemail=confirm/ ), page.click( '#wp-submit' ) ] );
			} else {
				assert.ok( await page.isVisible( '#pass2' ), 'Type it again shows' );
				await page.fill( '#pass1', 'harbour-lantern-42!' );
				await page.fill( '#pass2', 'harbour-lantern-42!' );
				await Promise.all( [ page.waitForURL( /password=changed/ ), page.click( '#wp-submit' ) ] );
			}
			assert.equal( posts.length, 1 );
			await context.close();
		} );
	}

	await chromium.close();
	if ( webkit ) {
		await webkit.close();
	}
	const at = ( b ) => ( b ? `${ b.y }+${ b.h }` : '-' );
	for ( const [ engine, lang, width, state, m ] of table ) {
		console.log( `# ${ engine } ${ lang } ${ width } ${ state }: panel ${ m.panel.x },${ m.panel.y } ${ m.panel.w }x${ m.panel.h }; head ${ m.head.y }-${ m.head.bottom }; title ${ m.title }/${ m.titleLine }; `
			+ `intro ${ at( m.intro ) }; pill ${ at( m.pill ) }; email ${ at( m.email ) }; pass1 ${ at( m.pass1 ) }; bar ${ at( m.bar ) }; words ${ at( m.words ) }; pass2 ${ at( m.pass2 ) }; button ${ at( m.button ) }; nav ${ at( m.nav ) }` );
	}
	server.close();
	if ( failures.length ) {
		console.log( `${ failures.length } failed` );
		process.exitCode = 1;
	}
} )();
