/**
 * Database-free checks of the staff door (specs/078 slice 1, C1-Staff-Sign-In): WordPress's own sign-in screen as
 * wp-login prints it, with the staff door's head, notice, bar and keycard printed by MizzeySite\Security\StaffDoor
 * through the PHP command line, WordPress's own login styles, the theme's tokens and the staff door's CSS and script,
 * served on a made-up address. Sizes against the board at 1440, 1920 and 390 in English and 1440 and 390 in Arabic;
 * initials as the email is typed; one request per press answered in place (the email kept, the password cleared); a
 * shopper at the door taken to My Account and staff to the dashboard; no ring after a tap (WebKit with touch when it
 * is installed), a ring from the keyboard; reduced motion; with script off, and with our styles absent, WordPress's
 * own form still posts. The page is served as the site serves it: CoreX's own sign-in sheet, script, body classes and
 * "Sign in to your workspace" line are in the input and the door sets them aside; the Arabic words come from the compiled
 * mizzey-site-ar.l10n.php; the form is WordPress 7.2's own markup. The lock wakes the form when its time is up, and the
 * wrong entrance notice has the drawn tile, icon and words. Every request off the page is refused.
 * Run: node mizzey-site/tests/browser/staff-door-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, REPO, THEME } = require( './_theme-preview.cjs' );

const http = require( 'node:http' );

const ORIGIN = 'http://127.0.0.1:48078';
const WP = path.resolve( REPO, '..', '..', 'app', 'wp' );
const SITE = path.join( REPO, 'mizzey-site' );
const COREX = path.resolve( REPO, '..', '..', 'app', 'corex', 'plugins', 'corex-core' );
const FILES = {
	'/wp/dashicons.css': path.join( WP, 'wp-includes', 'css', 'dashicons.min.css' ),
	'/wp/buttons.css': path.join( WP, 'wp-includes', 'css', 'buttons.min.css' ),
	'/wp/forms.css': path.join( WP, 'wp-admin', 'css', 'forms.min.css' ),
	'/wp/l10n.css': path.join( WP, 'wp-admin', 'css', 'l10n.min.css' ),
	'/wp/login.css': path.join( WP, 'wp-admin', 'css', 'login.min.css' ),
	'/wp/buttons-rtl.css': path.join( WP, 'wp-includes', 'css', 'buttons-rtl.min.css' ),
	'/wp/forms-rtl.css': path.join( WP, 'wp-admin', 'css', 'forms-rtl.min.css' ),
	'/wp/l10n-rtl.css': path.join( WP, 'wp-admin', 'css', 'l10n-rtl.min.css' ),
	'/wp/login-rtl.css': path.join( WP, 'wp-admin', 'css', 'login-rtl.min.css' ),
	'/theme/fonts.css': path.join( THEME, 'assets', 'css', 'fonts.css' ),
	'/theme/tokens.css': path.join( THEME, 'assets', 'css', 'tokens.css' ),
	'/theme/tokens-staff.css': path.join( THEME, 'assets', 'css', 'tokens-staff.css' ),
	'/corex/admin-login.css': path.join( COREX, 'assets', 'css', 'corex-admin-login.css' ),
	'/corex/login.js': path.join( COREX, 'assets', 'js', 'corex-login.js' ),
	'/site/staff-door.css': path.join( SITE, 'assets', 'staff-door.css' ),
	'/site/staff-door.js': path.join( SITE, 'assets', 'staff-door.js' ),
	'/site/staff-welcome.js': path.join( SITE, 'assets', 'staff-welcome.js' ),
};
const TYPES = { '.css': 'text/css', '.js': 'text/javascript', '.woff2': 'font/woff2' };

// The staff door's own parts, printed by its class for one language and one state.
const RENDER = `namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; require $argv[2] . '/tests/wp-shim.php'; require_once $argv[2] . '/inc/components.php';
class WP_Error { public array $errors = []; public array $error_data = [];
	public function __construct($c = '', $m = '', $d = '') { if ($c !== '') { $this->errors[$c][] = $m; if ($d !== '') { $this->error_data[$c] = $d; } } }
	public function get_error_code() { return array_keys($this->errors)[0] ?? ''; } public function get_error_codes() { return array_keys($this->errors); }
	public function get_error_message($c = '') { $c = $c ?: $this->get_error_code(); return $this->errors[$c][0] ?? ''; }
	public function get_error_data($c = '') { $c = $c ?: $this->get_error_code(); return $this->error_data[$c] ?? null; }
	public function has_errors() { return [] !== $this->errors; } }
function _x($t, $c, $d = 'default') { $k = $c . "\\4" . $t; $r = __($k, $d); return $r === $k ? __($t, $d) : $r; }
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function esc_attr__($t, $d = 'default') { return esc_attr(__($t, $d)); }
function wp_strip_all_tags($t) { return trim(strip_tags($t)); } function sanitize_text_field($t) { return trim(strip_tags($t)); } function wp_unslash($t) { return $t; } function sanitize_user($t) { return trim($t); }
function admin_url($p = '') { return '${ ORIGIN }/wp-admin/' . $p; } function wc_get_page_permalink($p) { return '${ ORIGIN }/my-account/'; }
function add_query_arg($k, $v, $u) { return $u . (str_contains($u, '?') ? '&' : '?') . $k . '=' . rawurlencode($v); }
function remove_query_arg($k, $u) { foreach ((array) $k as $one) { $u = preg_replace('/([?&])' . $one . '=[^&]*&?/', '$1', $u); } return rtrim($u, '?&'); }
function home_url($p = '') { return '${ ORIGIN }' . $p; } function get_bloginfo($k = '', $f = '') { return 'Mizzey'; }
if (!function_exists('apply_filters')) { function apply_filters($t, $v) { return $v; } } if (!function_exists('did_action')) { function did_action($a) { return 0; } }
if (!function_exists('wp_parse_auth_cookie')) { function wp_parse_auth_cookie() { return false; } }
$GLOBALS['enqueued'] = ['style' => ['corex-admin-login' => true], 'script' => ['corex-admin-login' => true]];
function wp_dequeue_style($h) { unset($GLOBALS['enqueued']['style'][$h]); } function wp_dequeue_script($h) { unset($GLOBALS['enqueued']['script'][$h]); }
function set_url_scheme($u) { return $u; } function is_rtl() { return 'ar' === $GLOBALS['mizzey_preview_locale']; }
require $argv[3] . '/src/Security/SignInMessages.php'; require $argv[3] . '/src/Security/StaffDoor.php';
use MizzeySite\\Security\\StaffDoor;
$_SERVER['HTTP_HOST'] = '127.0.0.1:48078'; $_SERVER['REQUEST_URI'] = '/wp-login.php';
$codes = ['' => ['', null], 'wrong' => ['wrong', 'incorrect_password'], 'locked' => ['locked', 'corex_login_locked'], 'locked-soon' => ['locked', 'corex_login_locked'],
	'signed-out' => ['signed-out', 'loggedout'], 'expired' => ['expired', 'expired']];
$typed = 'nour.hassan@mizzey.com'; $out = [];
/* What CoreX prints on this screen before the door (AdminBranding): its subtitle, its single sign-on block, its classes, its two assets. */
$corex = '<p class="corex-login__subtitle">Sign in to your workspace</p><div class="corex-login__sso"><button type="button" class="corex-login__sso-btn" disabled><span>SSO is not configured yet.</span></button><div class="corex-login__divider"><span>or</span></div></div>';
StaffDoor::quietCorex();
foreach ($codes as $key => [$state, $code]) {
	$_POST = in_array($state, ['wrong', 'locked'], true) ? ['log' => $typed] : [];
	$errors = StaffDoor::errors(null === $code ? new WP_Error() : new WP_Error($code, 'core words', in_array($state, ['signed-out', 'expired'], true) ? 'message' : ''));
	$text = $errors->get_error_message();
	$wait = 'locked-soon' === $key ? 2 : 840;
	if ('locked' === $state) { $text = StaffDoor::lockWords($wait); }
	$notice = '' === $state ? '' : StaffDoor::notice($state, $text);
	ob_start(); StaffDoor::bar(); $bar = ob_get_clean();
	$classes = StaffDoor::bodyClass(array_merge(['login-action-login', 'wp-core-ui', 'admin-color-modern'], is_rtl() ? ['rtl'] : [], ['locale-' . (is_rtl() ? 'ar' : 'en-us'), 'corex-login', 'corex-appearance-dark']));
	$out[$key] = ['state' => $state, 'bar' => $bar, 'head' => StaffDoor::head($corex), 'notice' => $notice, 'message' => in_array($state, ['signed-out', 'expired'], true), 'classes' => implode(' ', $classes),
		'aside' => StaffDoor::aside(in_array($state, ['wrong', 'locked'], true) ? $typed : '', 'locked' === $state ? $wait : null, wc_get_page_permalink('myaccount'), '')];
}
$out['corexInput'] = $corex;
$out['enqueued'] = ['style' => array_keys($GLOBALS['enqueued']['style']), 'script' => array_keys($GLOBALS['enqueued']['script'])];
$out['words'] = ['email' => __('Work email', 'mizzey-site'), 'remember' => __('Keep me signed in on this device', 'mizzey-site'), 'submit' => __('Sign in', 'mizzey-site'),
	'lost' => __('Trouble signing in?', 'mizzey-site'), 'nobody' => _x('Your name', 'staff keycard', 'mizzey-site'), 'member' => __('Staff member', 'mizzey-site'),
	'wrong' => __('Those details do not match. Check both and try again.', 'mizzey-site'), 'eyebrow' => __('Staff entrance', 'mizzey-site'), 'lock' => StaffDoor::lockWords(840), 'entrance' => __('This entrance is for the Mizzey team. We are taking you to your account.', 'mizzey-site'),
	'welcome' => __('Welcome in', 'mizzey-site'), 'busy' => __('Checking', 'mizzey-site')];
echo json_encode($out, JSON_UNESCAPED_UNICODE); }`;
const parts = {};
const rendered = ( lang ) => ( parts[ lang ] ??= JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME, SITE ], { encoding: 'utf8' } ) ) );

/** wp-login.php's own screen (WordPress 7.2), with the staff door's parts where its hooks put them. */
function screen( lang, key, options = {} ) {
	const html = rendered( lang );
	const part = html[ key ];
	const state = part.state;
	const words = html.words;
	const rtl = 'ar' === lang;
	/* wp_admin_notice() prints the notice in its own wrapper; the door's box is inside it. */
	const box = '' === state ? '' : ( part.message ? `<div id="login-message" class="notice notice-info message">${ part.notice }</div>` : `<div id="login_error" class="notice notice-error">${ part.notice }</div>` );
	/* WordPress prints its -rtl sheets in place of the left-to-right ones in Arabic. */
	const sheet = ( name ) => `/wp/${ name }${ rtl && 'dashicons' !== name ? '-rtl' : '' }.css`;
	/* CoreX enqueues its sheet and script at 20; the door dequeues them at 21. What is still enqueued is what the page links. */
	const corexStyle = html.enqueued.style.includes( 'corex-admin-login' ) ? [ '/corex/admin-login.css' ] : [];
	const corexScript = html.enqueued.script.includes( 'corex-admin-login' ) ? '<script src="/corex/login.js" defer></script>' : '';
	const styles = [ 'dashicons', 'buttons', 'forms', 'l10n', 'login' ].map( sheet ).concat( corexStyle, options.bare ? [] : [ '/theme/fonts.css', '/theme/tokens.css', '/theme/tokens-staff.css', '/site/staff-door.css' ] );
	return `<!DOCTYPE html><html lang="${ rtl ? 'ar' : 'en-US' }"${ rtl ? ' dir="rtl"' : '' }><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Staff door | Mizzey</title>${ styles.map( ( href ) => `<link rel="stylesheet" href="${ href }">` ).join( '' ) }</head>
<body class="login no-js ${ part.classes }">
<script>document.body.className = document.body.className.replace('no-js','js');</script>
${ part.bar }<h1 class="screen-reader-text">${ words.submit }</h1>
<div id="login"><h1 role="presentation" class="wp-login-logo"><a href="${ ORIGIN }/">Mizzey</a></h1>${ part.head }${ box }
<form name="loginform" id="loginform" action="${ ORIGIN }/wp-login.php" method="post">
<p><label for="user_login">${ words.email }</label><input type="text" name="log" id="user_login" class="input ltr" value="${ state === 'wrong' || state === 'locked' ? 'nour.hassan@mizzey.com' : '' }" size="20" autocapitalize="off" autocomplete="username" required="required"></p>
<div class="user-pass-wrap"><label for="user_pass">Password</label><div class="wp-pwd"><input type="password" name="pwd" id="user_pass" class="input password-input ltr" value="" size="20" autocomplete="current-password" spellcheck="false" required="required">
<button type="button" class="button button-secondary wp-hide-pw hide-if-no-js" data-toggle="0" aria-label="Show password"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button></div></div>
<p class="forgetmenot"><input name="rememberme" type="checkbox" id="rememberme" value="forever"> <label for="rememberme">${ words.remember }</label></p>
<p class="submit"><input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="${ words.submit }"><input type="hidden" name="redirect_to" value="${ ORIGIN }/wp-admin/"><input type="hidden" name="testcookie" value="1"></p>
</form><p id="nav"><a class="wp-login-lost-password" href="${ ORIGIN }/wp-login.php?action=lostpassword">${ words.lost }</a></p>
<p id="backtoblog"><a href="${ ORIGIN }/">&larr; Go to Mizzey</a></p></div>
${ part.aside }
<script>/* WordPress's user-profile.js, the part that shows the password. */ document.querySelector('.wp-hide-pw').addEventListener('click', function () { var p = document.getElementById('user_pass'); p.type = p.type === 'password' ? 'text' : 'password'; });</script>
${ corexScript }${ options.bare ? '' : '<script src="/site/staff-welcome.js" defer></script><script src="/site/staff-door.js" defer></script>' }
</body></html>`;
}

const DASHBOARD = '<div id="wpadminbar"><ul><li id="wp-admin-bar-my-account"><a>Howdy, <span class="display-name">Nour Hassan</span></a></li></ul></div>';

/* One real server on the loopback, so a sign-in's redirect is a real one; the page under test is set per context. */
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
			const answer = current.options.answer || 'wrong';
			/* The server's own time to answer, so the waiting state can be read. */
			setTimeout( () => {
				if ( 'wrong' === answer ) {
					return send( 200, 'text/html', screen( current.lang, 'wrong' ) );
				}
				const to = { shopper: '/my-account/', profile: '/wp-admin/profile.php' }[ answer ] || '/wp-admin/';
				return send( 302, 'text/plain', '', { location: ORIGIN + to } );
			}, current.options.hold || 0 );
		} );
		return;
	}
	if ( url.pathname.startsWith( '/wp-admin/' ) ) {
		/* WordPress's signed-in page: its admin bar names the member (none when the bar is off). */
		current.landed.push( Date.now() );
		return send( 200, 'text/html', `<!doctype html><title>${ url.pathname }</title>${ current.options.nameless ? '' : DASHBOARD }<p>${ url.pathname }</p>` );
	}
	if ( url.pathname === '/my-account/' ) {
		if ( current.options.slowAccount && ++current.hits > 1 ) {
			return setTimeout( () => send( 200, 'text/html', '<!doctype html><p>account</p>' ), 4000 );
		}
		return send( 200, 'text/html', `<!doctype html><title>${ url.pathname }</title><p>${ url.pathname }</p>` );
	}
	return send( 200, 'text/html', screen( current.lang, current.state, current.options ) );
} );

async function open( browser, lang, state, options = {} ) {
	const context = await browser.newContext( { viewport: { width: options.width || 1440, height: options.height || 900 }, reducedMotion: options.motion || 'reduce',
		hasTouch: !! options.touch, isMobile: !! options.touch, javaScriptEnabled: false !== options.script } );
	const posts = [];
	current = { lang, state, options, posts, hits: 0, landed: [] };
	await context.route( ( url ) => ! url.href.startsWith( ORIGIN ), ( route ) => route.abort() );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/wp-login.php' );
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
		return { x: Math.round( rect.left ), right: Math.round( rect.right ), y: Math.round( rect.top ), w: element.offsetWidth, h: element.offsetHeight };
	};
	const style = ( selector, prop ) => getComputedStyle( document.querySelector( selector ) )[ prop ];
	return { overflow: document.documentElement.scrollWidth - innerWidth, bar: box( '.mizzey-staff-bar' ), panel: box( '#login' ), card: box( '.mizzey-staff-card' ),
		reader: box( '.mizzey-staff-reader' ), field: box( '#user_login' ), password: box( '#user_pass' ), button: box( '#wp-submit' ), toggle: box( '#rememberme' ),
		title: style( '.mizzey-staff-head__title', 'fontSize' ), intro: style( '.mizzey-staff-head__intro', 'display' ), wpLogo: style( '.wp-login-logo', 'display' ),
		avatar: box( '.mizzey-staff-card__avatar' ), cardFont: style( '.mizzey-staff-card__label', 'fontFamily' ),
		titleFont: style( '.mizzey-staff-head__title', 'fontFamily' ), titleWeight: style( '.mizzey-staff-head__title', 'fontWeight' ),
		cardDir: document.querySelector( '.mizzey-staff-card' ).getAttribute( 'dir' ), cardSpacing: style( '.mizzey-staff-card__label', 'letterSpacing' ) };
} );

/** FR-009: what the page shows and when, timed on the same clock as the server's answers. */
async function timeline( page ) {
	const seen = {};
	await page.exposeFunction( 'mizzeySeen', ( label, value ) => {
		seen[ label ] = { at: Date.now(), value };
	} );
	await page.evaluate( () => {
		const once = {};
		const note = ( label, value ) => {
			if ( ! once[ label ] ) {
				once[ label ] = true;
				window.mizzeySeen( label, value );
			}
		};
		const card = document.querySelector( '.mizzey-staff-card' );
		const look = () => {
			const html = document.documentElement.classList;
			const button = document.getElementById( 'wp-submit' );
			const loader = document.querySelector( '#loginform .mizzey-loader' );
			if ( button && 'true' === button.getAttribute( 'aria-disabled' ) ) {
				note( 'disabled', getComputedStyle( button ).pointerEvents );
			}
			if ( once.disabled && button && ! button.hasAttribute( 'aria-disabled' ) ) {
				note( 'free', button.value );
			}
			if ( document.querySelector( '.mizzey-staff-notice--wrong' ) ) {
				note( 'notice', '' );
			}
			if ( button && 'true' === button.getAttribute( 'aria-busy' ) && loader ) {
				const word = loader.querySelector( '.mizzey-loader__word' );
				note( 'busy', [ word ? word.textContent : '', loader.querySelectorAll( 'svg' ).length, getComputedStyle( button ).color ] );
			}
			if ( html.contains( 'mizzey-staff-welcome' ) ) {
				note( 'welcome', getComputedStyle( card ).animationName );
			}
			if ( html.contains( 'mizzey-staff-welcome-on' ) ) {
				const edges = ( element ) => { const rect = element.getBoundingClientRect(); return [ rect.left, rect.right ]; };
				note( 'on', [ document.querySelector( '.mizzey-staff-reader__words' ).textContent, edges( card ), edges( document.querySelector( '.mizzey-staff-reader__dot' ) ) ] );
			}
			if ( 'Nour Hassan' === document.querySelector( '.mizzey-staff-card__name' ).textContent ) {
				note( 'name', document.querySelector( '.mizzey-staff-card__avatar' ).textContent );
			}
			const pose = getComputedStyle( card ).transform + ' ' + getComputedStyle( card ).marginBottom;
			if ( pose !== window.mizzeyRest ) {
				note( 'moved', pose );
			}
		};
		window.mizzeyRest = getComputedStyle( card ).transform + ' ' + getComputedStyle( card ).marginBottom;
		document.addEventListener( 'submit', () => note( 'press', '' ), true );
		new MutationObserver( look ).observe( document.documentElement, { subtree: true, childList: true, characterData: true, attributes: true } );
	} );
	return seen;
}
const welcomes = [];
/** The lit dot's ring (--mizzey-elevation-staff-reader-on, 6 px): the card clears it before the light comes on. */
const RING = 6;

/**
 * Items 1 and 3 of the measured review: the welcome moves only the card and the reader, by transform (the reader by its group,
 * the aside, so the reader's front can sit over the card). The swipe runs the card's edge to the reader's edge at each end and
 * never past it, at the reader's real width (the UI review of 21 December, item 3: min of the token's run and half the width
 * difference); the card and the reader close until the card's bottom is 70 into the reader, as the board's Signed in 1 and 2 draw
 * it, but never so far that the avatar or the name line comes within 4 of the slot's top edge (item 4). Every other rect, the
 * aside's own layout box and the page's scroll size stay as they are at rest, frame by frame.
 */
const frames = ( page ) => page.evaluate( () => {
	document.getAnimations().forEach( ( animation ) => animation.finish() );
	const others = [ '.mizzey-staff-bar', '#login', '.mizzey-staff-head__title', '.mizzey-staff-challenge__title', '#user_login', '#user_pass', '#authcode', '#wp-submit' ];
	const aside = document.querySelector( '.mizzey-staff-aside' );
	const rects = () => JSON.stringify( others.filter( ( selector ) => document.querySelector( selector ) ).map( ( selector ) => {
		const rect = document.querySelector( selector ).getBoundingClientRect();
		return [ selector ].concat( [ rect.left, rect.top, rect.width, rect.height ].map( ( n ) => Math.round( n * 10 ) / 10 ) );
	} ).concat( [ [ 'aside layout', aside.offsetLeft, aside.offsetTop, aside.offsetWidth, aside.offsetHeight ], [ document.documentElement.scrollWidth, document.documentElement.scrollHeight ] ] ) );
	const rest = rects();
	const card = document.querySelector( '.mizzey-staff-card' );
	const reader = document.querySelector( '.mizzey-staff-reader' );
	const overlap = card.offsetTop + card.offsetHeight - reader.offsetTop;
	const lowest = [ '.mizzey-staff-card__avatar', '.mizzey-staff-card__name' ].map( ( selector ) => {
		const element = card.querySelector( selector );
		let top = 0;
		for ( let node = element; node && node !== card; node = node.offsetParent ) {
			top += node.offsetTop;
		}
		return top + element.offsetHeight;
	} );
	const clear = card.offsetHeight - Math.max( ...lowest );
	const slotTop = document.querySelector( '.mizzey-staff-reader__slot' ).offsetTop;
	const html = document.documentElement.classList;
	html.remove( 'mizzey-staff-arriving' );
	html.add( 'mizzey-staff-welcome' );
	const playing = document.getAnimations();
	playing.forEach( ( animation ) => animation.pause() );
	const shift = ( element ) => {
		const matrix = new DOMMatrix( getComputedStyle( element ).transform );
		return [ Math.round( matrix.m41 * 10 ) / 10, Math.round( matrix.m42 * 10 ) / 10 ];
	};
	const out = { width: card.offsetWidth, readerWidth: reader.offsetWidth, overlap, clear, slotTop, names: playing.map( ( animation ) => animation.animationName ).sort(), moved: [], card: {}, reader: {}, count: 0 };
	for ( let at = 0; at <= 900; at += 50 ) {
		playing.forEach( ( animation ) => ( animation.currentTime = at ) );
		out.count++;
		const now = rects();
		if ( now !== rest ) {
			out.moved.push( at + ': ' + now );
		}
		if ( 250 === at || 500 === at ) {
			const group = shift( aside );
			out.card[ at ] = shift( card ).map( ( n, i ) => Math.round( ( n + group[ i ] ) * 10 ) / 10 );
			out.reader[ at ] = shift( reader ).map( ( n, i ) => Math.round( ( n + group[ i ] ) * 10 ) / 10 );
		}
	}
	out.rest = rest;
	return out;
} );

/** The frames as the board scales them: [card x, card y] and the reader's rise at 250 and 500 ms. */
function scaled( seen, rtl ) {
	const near = ( a, b, what ) => assert.ok( Math.abs( a - b ) <= 1, `${ what }: ${ a } against ${ b }` );
	const W = seen.width;
	const dir = rtl ? -1 : 1;
	assert.deepEqual( seen.names, [ 'mizzey-staff-cover', 'mizzey-staff-reader-welcome', 'mizzey-staff-welcome' ], 'the card and the reader (by its group) each play the welcome; the reader\'s front, with the slot painted on it, fades in and out' );
	assert.deepEqual( seen.moved, [], 'no other element moves at any frame' );
	// The card's edge runs to the reader's edge at each end and never past it: half the width difference, at the reader's real width.
	const run = Math.max( 0, ( seen.readerWidth - W ) / 2 );
	// The card and the reader close evenly until the card's bottom is 70 into the reader (Signed in 1 and 2), or less where
	// that would take the avatar or the name line within 4 of the slot's top edge: the largest depth that keeps them clear.
	const most = seen.clear + seen.slotTop - 4;
	const depth = seen.overlap + 2 * seen.card[ 250 ][ 1 ];
	assert.ok( depth <= most + 0.5, `the depth ${ depth } keeps the avatar and the name 4 above the slot (at most ${ most })` );
	assert.ok( depth >= Math.min( 70, most ) - 1, `the depth ${ depth } is 70 where it fits, else the largest that keeps them clear (${ Math.min( 70, most ) })` );
	const close = ( depth - seen.overlap ) / 2;
	near( seen.card[ 250 ][ 0 ], -run * dir, 'the swipe out ends with the card\'s edge on the reader\'s edge' );
	near( seen.card[ 500 ][ 0 ], run * dir, 'the swipe across ends with the card\'s edge on the reader\'s edge' );
	near( seen.card[ 250 ][ 1 ], close, 'the card drops half the depth (70 into the reader where the name stays clear, else less)' );
	near( seen.reader[ 250 ][ 1 ], -close, 'the reader rises the other half' );
	near( seen.reader[ 500 ][ 1 ], -close, 'the reader holds its rise' );
	assert.equal( seen.reader[ 250 ][ 0 ], 0, 'the reader does not move sideways' );
	return `card ${ W } on reader ${ seen.readerWidth } (rest overlap ${ seen.overlap }, content ${ seen.clear } above the card's bottom, depth ${ depth }): swipe ${ seen.card[ 250 ][ 0 ] }/${ seen.card[ 500 ][ 0 ] }, drop ${ seen.card[ 250 ][ 1 ] }, reader ${ seen.reader[ 250 ][ 1 ] }; ${ seen.count } frames, none moved anything else`;
}

/**
 * The owner's report of 21 December and the board's motion note "On success the card is swiped through the slot": during the
 * swipe the part of the card inside the reader is hidden by the reader's front. At 250 (swipe start), 375 (mid), 500 ms (swipe
 * end) no point of the reader's face from the slot's top edge down, and no point just below the reader, shows the card; the
 * card shows just above the slot. By 900 ms (Signed in 3) the front has faded back out, so the card ends in front of the reader
 * as drawn; at rest before the welcome, and in reduced motion, the card lies in front of the reader too.
 */
const SWIPE = { start: 250, mid: 375, end: 500, final: 900 };
/**
 * The seam limit outside the slot's ends, where only the card's shadow lies (the UI review of 21 December, item 2): 6 with the
 * front off (0 and 900 ms). Mid-swipe the front cuts the card cleanly at the slot's top line (the last UI round preferred that to
 * a soft edge), so the card's shadow is cut there too: a recorded limit (30 in Chromium at 1440, 55 to 58 elsewhere), held under 60.
 */
const SEAM = { 0: 6, 375: 60, 900: 6 };
const through = ( page, at ) => page.evaluate( ( at ) => {
	const style = document.createElement( 'style' );
	style.textContent = '.mizzey-staff-aside, .mizzey-staff-aside * { pointer-events: auto !important; }';
	document.head.appendChild( style );
	const card = document.querySelector( '.mizzey-staff-card' );
	const reader = document.querySelector( '.mizzey-staff-reader' );
	const slot = document.querySelector( '.mizzey-staff-reader__slot' );
	const html = document.documentElement.classList;
	const onCard = ( x, y ) => card.contains( document.elementFromPoint( x, y ) );
	const out = { leaks: [], above: null, rest: null };
	if ( null === at || 'reduce' === at ) {
		document.getAnimations().forEach( ( animation ) => animation.finish() );
		if ( 'reduce' === at ) {
			html.remove( 'mizzey-staff-arriving' );
			html.add( 'mizzey-staff-welcome', 'mizzey-staff-welcome-on' );
		}
	} else {
		html.remove( 'mizzey-staff-arriving' );
		html.add( 'mizzey-staff-welcome' );
		document.getAnimations().forEach( ( animation ) => {
			animation.pause();
			animation.currentTime = at;
		} );
	}
	const r = reader.getBoundingClientRect();
	const s = slot.getBoundingClientRect();
	const c = card.getBoundingClientRect();
	if ( null === at || 'reduce' === at ) {
		const x = c.left + c.width / 2;
		out.rest = onCard( x, r.top + ( card.offsetTop + card.offsetHeight - reader.offsetTop ) - 6 );
	} else {
		const left = Math.max( r.left, c.left ) + 2;
		const right = Math.min( r.right, c.right ) - 2;
		for ( let x = left; x <= right; x += 8 ) {
			for ( let y = s.top + 1; y < r.bottom + 24; y += 4 ) {
				if ( onCard( x, y ) ) {
					out.leaks.push( [ Math.round( x - r.left ), Math.round( y - r.top ) ] );
				}
			}
		}
		out.above = onCard( ( left + right ) / 2, s.top - 2 );
		out.box = { card: [ c.left, c.top, c.right, c.bottom ].map( Math.round ), reader: [ r.left, r.top, r.right, r.bottom ].map( Math.round ), slot: [ s.top, s.bottom ].map( Math.round ) };
		const low = Math.max( ...[ '.mizzey-staff-card__avatar', '.mizzey-staff-card__name' ].map( ( selector ) => card.querySelector( selector ).getBoundingClientRect().bottom ) );
		out.clearance = Math.round( ( s.top - low ) * 10 ) / 10;
		out.edges = [ c.left - r.left, r.right - c.right, c.left, innerWidth - c.right ].map( ( n ) => Math.round( n * 10 ) / 10 );
		out.front = getComputedStyle( reader, '::after' ).opacity;
		// The status sits above the reader's front: the point at the dot's centre belongs to the status, not to the front.
		const d = document.querySelector( '.mizzey-staff-reader__dot' ).getBoundingClientRect();
		const hit = document.elementFromPoint( d.left + d.width / 2, d.top + d.height / 2 );
		out.status = !! ( hit && hit.closest( '.mizzey-staff-reader__status' ) );
	}
	style.remove();
	return out;
}, at );

/** The welcome's frames as pictures for the reviewer, when MIZZEY_STAFF_FRAMES names a folder. */
async function picture( page, name ) {
	const folder = process.env.MIZZEY_STAFF_FRAMES;
	if ( ! folder ) {
		return;
	}
	const box = await page.evaluate( () => {
		const r = document.querySelector( '.mizzey-staff-aside' ).getBoundingClientRect();
		return { x: Math.max( 0, r.left - 60 ), y: Math.max( 0, r.top - 60 ), width: Math.min( innerWidth - Math.max( 0, r.left - 60 ), r.width + 120 ), height: r.height + 140 };
	} );
	fs.mkdirSync( folder, { recursive: true } );
	await page.screenshot( { path: path.join( folder, name + '.png' ), clip: box } );
}

/** Through the slot, for one browser, language and width. */
async function slotCheck( browser, label, lang, width, touch ) {
	const height = width < 1200 ? 844 : 900;
	const lines = [];
	for ( const [ frame, at ] of Object.entries( SWIPE ) ) {
		const { context, page } = await open( browser, lang, '', { width, height, motion: 'no-preference', touch } );
		const seen = await through( page, at );
		if ( at > 500 ) {
			// The ruling of 21 December: the front has faded back out, so the card ends in front of the reader, as at rest.
			assert.equal( seen.front, '0', `${ frame } (${ at } ms): the reader's front and its slot are gone` );
		} else {
			assert.deepEqual( seen.leaks, [], `${ frame } (${ at } ms): the card shows on the reader's face or below it at ${ JSON.stringify( seen.leaks.slice( 0, 6 ) ) }; ${ JSON.stringify( seen.box ) }` );
			assert.ok( seen.above, `${ frame } (${ at } ms): the card shows just above the slot` );
			assert.ok( Number( seen.front ) > 0.99, `${ frame } (${ at } ms): the reader's front is fully on (${ seen.front })` );
			assert.ok( seen.status, `${ frame } (${ at } ms): the status dot and its words stay above the reader's front` );
			// Items 3 and 4 of the UI review: while the card is straight, its edges stay within the reader's (and the screen's),
			// and the avatar and the name line stay at least 4 above the slot's top edge.
			assert.ok( Math.min( ...seen.edges ) >= -0.5, `${ frame } (${ at } ms): the card stays within the reader and the screen, edges ${ seen.edges }` );
			assert.ok( seen.clearance >= 4, `${ frame } (${ at } ms): the avatar and the name line are ${ seen.clearance } above the slot's top edge, at least 4` );
		}
		await picture( page, `${ label }-${ lang }-${ width }-${ frame }`.toLowerCase().replace( /\s+/g, '-' ) );
		lines.push( `${ frame } ${ at } ms card ${ seen.box.card } reader ${ seen.box.reader } slot ${ seen.box.slot } clear ${ seen.clearance } edges ${ seen.edges }` );
		await context.close();
	}
	for ( const motion of [ 'no-preference', 'reduce' ] ) {
		const { context, page } = await open( browser, lang, '', { width, height, motion, touch } );
		const seen = await through( page, 'reduce' === motion ? 'reduce' : null );
		assert.ok( seen.rest, `${ motion }: at rest the card lies in front of the reader as drawn` );
		await context.close();
	}
	return lines.join( '; ' );
}

/** A screenshot of part of the page as rows of luminance (0 to 255), decoded on a blank page of the same context. */
async function luma( page, decoder, clip ) {
	const png = ( await page.screenshot( { clip } ) ).toString( 'base64' );
	return decoder.evaluate( async ( [ b64, w, h ] ) => {
		const image = new Image();
		image.src = 'data:image/png;base64,' + b64;
		await image.decode();
		const canvas = document.createElement( 'canvas' );
		canvas.width = w;
		canvas.height = h;
		const context = canvas.getContext( '2d' );
		context.drawImage( image, 0, 0, w, h );
		const data = context.getImageData( 0, 0, w, h ).data;
		const rows = [];
		for ( let y = 0; y < h; y++ ) {
			const row = [];
			for ( let x = 0; x < w; x++ ) {
				const i = ( y * w + x ) * 4;
				row.push( 0.2126 * data[ i ] + 0.7152 * data[ i + 1 ] + 0.0722 * data[ i + 2 ] );
			}
			rows.push( row );
		}
		return rows;
	}, [ png, clip.width, clip.height ] );
}

/** The welcome paused at a time (null: at rest, before it starts); the reader's and the slot's boxes, and the columns outside the
 * slot where the card's body is not at the slot's top line (only the card's shadow can be there). */
const pausedAt = ( page, at ) => page.evaluate( ( at ) => {
	const html = document.documentElement.classList;
	if ( html.contains( 'mizzey-staff-arriving' ) ) {
		document.getAnimations().forEach( ( animation ) => animation.finish() );
		html.remove( 'mizzey-staff-arriving' );
	}
	if ( null !== at ) {
		html.add( 'mizzey-staff-welcome' );
		document.getAnimations().forEach( ( animation ) => {
			animation.pause();
			animation.currentTime = at;
		} );
	}
	const style = document.createElement( 'style' );
	style.textContent = '.mizzey-staff-aside, .mizzey-staff-aside * { pointer-events: auto !important; }';
	document.head.appendChild( style );
	const card = document.querySelector( '.mizzey-staff-card' );
	const r = document.querySelector( '.mizzey-staff-reader' ).getBoundingClientRect();
	const s = document.querySelector( '.mizzey-staff-reader__slot' ).getBoundingClientRect();
	const x0 = Math.round( r.left );
	const y0 = Math.round( r.top );
	const line = Math.round( s.top ) - y0;
	const free = [];
	const body = [];
	for ( let x = 3; x < Math.round( r.width ) - 3; x++ ) {
		const outside = x0 + x < s.left - 2 || x0 + x > s.right + 2;
		const near = [ -3, 0, 3 ].some( ( dx ) => [ -2, 2 ].some( ( dy ) => card.contains( document.elementFromPoint( x0 + x + dx, y0 + line + dy ) ) ) );
		if ( outside && ! near ) {
			free.push( x );
		}
		if ( outside && [ -3, 0, 3 ].every( ( dx ) => card.contains( document.elementFromPoint( x0 + x + dx, y0 + line - 2 ) ) ) ) {
			body.push( x );
		}
	}
	// The slot's columns clear of the card's box (with its shadow's near edge), where the slot itself shows at every frame.
	const c = card.getBoundingClientRect();
	const open = [];
	for ( let x = Math.ceil( s.left - x0 ) + 6; x < Math.floor( s.right - x0 ) - 6; x++ ) {
		if ( x0 + x < c.left - 4 || x0 + x > c.right + 4 ) {
			open.push( x );
		}
	}
	style.remove();
	return { x: x0, y: y0, width: Math.round( r.width ), height: Math.round( r.height ), line, slot: Math.round( s.height ), free, body, open };
}, at );

/**
 * The UI reviews of 21 December, in pixels. The reader's front comes in over the drop and goes out as the card returns, so
 * the face below the slot's top edge never steps by more than 10 levels of mean luminance from one 1/60 s frame to the next
 * (0 to 250 and 500 to 900 ms), and the slot's middle row stays within 6 of its rest at every frame. Outside the slot's ends,
 * where only the card's shadow lies, a row steps by at most 6 across the slot's top line with the front off (0 and 900 ms),
 * and by less than the recorded limit of 60 mid-swipe (375 ms), where the front cuts the shadow at that line (SEAM). Where
 * the card's body passes a slot end (250 and 500 ms) it is cut cleanly at the line: nothing of it hangs below.
 */
async function pixelCheck( browser, lang, width, touch ) {
	const { context, page } = await open( browser, lang, '', { width, height: width < 1200 ? 844 : 900, motion: 'no-preference', touch } );
	const decoder = await context.newPage();
	// Every 1/60 s from the rest through 900 ms: the face's mean below the slot's top edge, and the slot's middle row where it is clear of the card.
	const all = [];
	const slots = [];
	for ( const at of [ null ].concat( Array.from( { length: 55 }, ( _, i ) => i * 900 / 54 ) ) ) {
		const box = await pausedAt( page, at );
		const rows = await luma( page, decoder, { x: box.x, y: box.y + box.line, width: box.width, height: box.height - box.line } );
		all.push( rows.flat().reduce( ( a, b ) => a + b, 0 ) / ( rows.length * box.width ) );
		const row = rows[ Math.floor( box.slot / 2 ) ];
		slots.push( box.open.length ? box.open.reduce( ( a, x ) => a + row[ x ], 0 ) / box.open.length : null );
	}
	const means = all.slice( 0, 17 );
	const steps = means.slice( 1 ).map( ( mean, i ) => Math.abs( mean - means[ i ] ) );
	const fade = Math.max( ...steps );
	assert.ok( fade <= 10, `the face steps by ${ fade.toFixed( 1 ) } levels between frames in the first 250 ms (means ${ means.map( ( n ) => n.toFixed( 1 ) ).join( ' ' ) })` );
	// The last UI round of 21 December, item 1: the slot never greys out; its row stays within 6 of the rest at every frame.
	const read = slots.filter( ( n ) => null !== n );
	const drift = Math.max( ...read.map( ( n ) => Math.abs( n - read[ 0 ] ) ) );
	// Where the tilted card covers the slot at rest the first clear frame is the reference; at 320 the card is as wide as the slot,
	// so no column of it is clear of the card at any frame, and that width is reported, not read.
	assert.ok( width <= 320 || read.length > 30, `the slot's row is read at rest and in most frames (${ read.length } of ${ slots.length })` );
	assert.ok( ! read.length || drift <= 6, `the slot's row drifts by ${ drift.toFixed( 1 ) } levels from its rest ${ read.length && read[ 0 ].toFixed( 1 ) } (${ read.map( ( n ) => n.toFixed( 0 ) ).join( ' ' ) })` );
	// The ruling of 21 December: the front fades back out as the card returns, so the card ends in front, as at rest (Signed in 3).
	const back = all.slice( 31 );
	const out = Math.max( ...back.slice( 1 ).map( ( mean, i ) => Math.abs( mean - back[ i ] ) ) );
	assert.ok( out <= 10, `the face steps by ${ out.toFixed( 1 ) } levels between frames from 500 to 900 ms (means ${ back.map( ( n ) => n.toFixed( 1 ) ).join( ' ' ) })` );
	const end = Math.abs( back[ back.length - 1 ] - means[ 0 ] );
	assert.ok( end < 6, `at 900 ms the face is ${ end.toFixed( 1 ) } levels from the rest frame` );
	const shown = await page.evaluate( () => getComputedStyle( document.querySelector( '.mizzey-staff-reader' ), '::after' ).opacity );
	assert.equal( shown, '0', 'at 900 ms the reader\'s front and its slot are gone, so the avatar and the name are whole' );
	const seams = [];
	for ( const at of [ 0, 375, 900 ] ) {
		const box = await pausedAt( page, at );
		const rows = await luma( page, decoder, { x: box.x, y: box.y, width: box.width, height: box.line + 18 } );
		let worst = 0;
		let where = null;
		for ( const x of box.free ) {
			for ( let y = box.line - 3; y < box.line + 15; y++ ) {
				const step = Math.abs( rows[ y + 1 ][ x ] - rows[ y ][ x ] );
				if ( step > worst ) {
					worst = step;
					where = [ x, y ];
				}
			}
		}
		assert.ok( box.free.length > 0, `${ at } ms: there are columns outside the slot to read` );
		assert.ok( worst <= SEAM[ at ], `${ at } ms: outside the slot's ends a row steps by ${ worst.toFixed( 1 ) } levels across the slot's top line at ${ where } (${ box.free.length } columns)` );
		seams.push( `${ at } ms ${ worst.toFixed( 1 ) } over ${ box.free.length } columns` );
	}
	// The last UI round, item 2: where the card's body passes the slot's ends, it is cut cleanly at the slot's top line, so
	// below the line (from its second row) nothing of the card hangs: the rows there step by no more than 6.
	const cuts = [];
	for ( const at of [ 250, 500 ] ) {
		const box = await pausedAt( page, at );
		assert.ok( box.body.length > 0, `${ at } ms: the card's body passes a slot end` );
		const rows = await luma( page, decoder, { x: box.x, y: box.y, width: box.width, height: box.line + 20 } );
		const contrast = Math.max( ...box.body.map( ( x ) => Math.abs( rows[ box.line - 2 ][ x ] - rows[ box.line + 2 ][ x ] ) ) );
		let hang = 0;
		for ( const x of box.body ) {
			for ( let y = box.line + 1; y < box.line + 18; y++ ) {
				hang = Math.max( hang, Math.abs( rows[ y + 1 ][ x ] - rows[ y ][ x ] ) );
			}
		}
		assert.ok( hang <= 6, `${ at } ms: below the slot's top line the card's body still shows, a row steps by ${ hang.toFixed( 1 ) } (${ box.body.length } columns)` );
		cuts.push( `${ at } ms cut ${ contrast.toFixed( 0 ) } at the line, ${ hang.toFixed( 1 ) } below over ${ box.body.length } columns` );
	}
	await context.close();
	return `fade max step ${ fade.toFixed( 1 ) }; fade-out max step ${ out.toFixed( 1 ) }; 900 vs rest ${ end.toFixed( 1 ) }; slot row ${ read.length ? read[ 0 ].toFixed( 1 ) + ' drift ' + drift.toFixed( 1 ) : 'under the card' } over ${ read.length } frames; seam ${ seams.join( ', ' ) }; ${ cuts.join( ', ' ) }`;
}

/** Item 2: the loader as C1-Components draws it, read while it shows. */
const loaderShape = ( page ) => page.evaluate( () => {
	const button = document.getElementById( 'wp-submit' );
	const loader = document.querySelector( '#loginform .mizzey-loader' );
	const dots = [ ...loader.querySelectorAll( 'svg' ) ].map( ( svg ) => svg.getBoundingClientRect() );
	const word = loader.querySelector( '.mizzey-loader__word' );
	const wordBox = word.getBoundingClientRect();
	const b = button.getBoundingClientRect();
	const rtl = 'rtl' === getComputedStyle( loader ).direction;
	const ordered = rtl ? dots.slice().reverse() : dots;
	const left = Math.min( dots[ 0 ].left, wordBox.left, dots[ 2 ].left );
	const right = Math.max( dots[ 0 ].right, wordBox.right, dots[ 2 ].right );
	return { dot: [ Math.round( dots[ 0 ].width * 100 ) / 100, Math.round( dots[ 0 ].height * 100 ) / 100 ],
		gaps: [ ordered[ 1 ].left - ordered[ 0 ].right, ordered[ 2 ].left - ordered[ 1 ].right ].map( ( n ) => Math.round( n * 100 ) / 100 ),
		toWord: Math.round( ( rtl ? dots[ 2 ].left - wordBox.right : wordBox.left - dots[ 2 ].right ) * 100 ) / 100,
		centre: Math.round( ( ( left + right ) / 2 - ( b.left + b.right ) / 2 ) * 10 ) / 10,
		middle: Math.round( ( ( dots[ 0 ].top + dots[ 0 ].bottom ) / 2 - ( b.top + b.bottom ) / 2 ) * 10 ) / 10,
		word: word.textContent, visible: word.offsetWidth > 0 && 'hidden' !== getComputedStyle( word ).visibility,
		colour: getComputedStyle( word ).color, dotColour: getComputedStyle( loader ).color, width: b.width, bg: getComputedStyle( button ).backgroundColor };
} );

/** One password-only sign-in at the given size, timed phase by phase. */
async function signIn( engine, name, lang, width, options = {} ) {
	const words = rendered( lang ).words;
	const { context, page, posts } = await open( engine, lang, '', Object.assign( { width, height: 900, motion: 'no-preference', answer: 'staff', hold: 600 }, options ) );
	const seen = await timeline( page );
	await page.fill( '#user_login', 'nour.hassan@mizzey.com' );
	await page.fill( '#user_pass', 'secret' );
	await ( options.touch ? page.tap( '#wp-submit' ) : page.click( '#wp-submit' ) );
	const ring = await page.evaluate( () => getComputedStyle( document.getElementById( 'wp-submit' ) ).outlineStyle );
	await page.waitForURL( ORIGIN + '/wp-admin/', { timeout: 5000 } );
	await context.close();
	const landed = current.landed;
	assert.equal( posts.length, 1, 'one request' );
	assert.equal( ring, 'none', 'no ring on Sign in after a ' + ( options.touch ? 'tap' : 'click' ) );
	assert.ok( seen.disabled && seen.disabled.at - seen.press.at < 100, 'not pressable within 100 ms of the press' );
	assert.equal( seen.disabled.value, 'none', 'the disabled button takes no pointer' );
	assert.ok( seen.busy, 'the button is busy while the server answers' );
	assert.deepEqual( seen.busy.value, [ words.busy, 3, 'rgba(0, 0, 0, 0)' ], 'the loader with three dots and the busy word, in place of the label' );
	const loaderAt = seen.busy.at - seen.press.at;
	assert.ok( loaderAt >= 380 && loaderAt <= 550, 'the loader and the busy word from 400 ms: ' + loaderAt );
	assert.ok( seen.name && seen.name.at >= landed[ 0 ], 'no name before the server confirms' );
	assert.equal( seen.name.value, 'NH', 'the initials of the name' );
	const reduced = 'reduce' === options.motion;
	const navigated = landed[ 1 ] - seen.welcome.at;
	if ( reduced ) {
		assert.equal( seen.welcome.value, 'none', 'reduced motion: no animation' );
		assert.ok( ! seen.moved, 'reduced motion: the card never moves from its rest' );
		assert.ok( navigated < 100, 'reduced motion: on at once: ' + navigated );
	} else {
		const lit = seen.on.at - seen.welcome.at;
		assert.equal( seen.welcome.value, 'mizzey-staff-welcome', 'the welcome animation plays' );
		/* The loader, once shown, holds 500 ms (C1-Components, Honest feedback); the welcome starts once the page has landed and that hold is over. */
		const ready = Math.max( landed[ 0 ], seen.busy.at + 500 );
		assert.ok( seen.welcome.at >= seen.busy.at + 490, 'the loader stays at least 500 ms: ' + ( seen.welcome.at - seen.busy.at ) );
		assert.ok( seen.welcome.at - ready < 150, 'the welcome starts as the page lands: ' + ( seen.welcome.at - ready ) );
		assert.ok( lit >= 250 && lit <= 520, 'the reader lights in the 250 to 500 ms frame: ' + lit );
		const [ said, card, dot ] = seen.on.value;
		assert.equal( said, words.welcome, 'Welcome in' );
		assert.ok( card[ 0 ] >= dot[ 1 ] + RING || card[ 1 ] <= dot[ 0 ] - RING, `lit only once the card has cleared the dot and its ring: card ${ card } dot ${ dot }` );
		assert.ok( navigated >= 880 && navigated <= 1050, 'on to the back office at 900 ms: ' + navigated );
		welcomes.push( `# ${ name } ${ lang } ${ width }: disabled +${ seen.disabled.at - seen.press.at } ms, loader +${ loaderAt } ms after the press; server answered after ${ landed[ 0 ] - seen.press.at } ms; welcome +${ seen.welcome.at - landed[ 0 ] } ms after landing; lit +${ lit } ms (card ${ card.map( Math.round ) }, dot ${ dot.map( Math.round ) }); navigated +${ navigated } ms` );
	}
}

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	await new Promise( ( done ) => server.listen( 48078, '127.0.0.1', done ) );
	const browser = await loaded.pw.chromium.launch( loaded.launch );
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

	// K-1 and K-3: the drawn sizes. Desktop: the panel at the start inside the content width, the card and reader at the end.
	for ( const [ lang, width ] of [ [ 'en', 1440 ], [ 'en', 1920 ], [ 'ar', 1440 ] ] ) {
		await check( `[${ lang } ${ width }] the panel, card and reader at the board's sizes, side by side`, async () => {
			const { context, page } = await open( browser, lang, '', { width } );
			const m = await measure( page );
			table.push( [ lang, width, m ] );
			const gutter = Math.max( 84, ( width - 1272 ) / 2 );
			assert.equal( m.overflow, 0, 'no sideways scroll' );
			assert.equal( m.bar.h, 88, 'bar 88' );
			assert.equal( m.panel.w, 520, 'panel 520' );
			if ( 'ar' === lang ) {
				assert.equal( width - m.panel.right, gutter, 'panel at the start (right) gutter' );
				assert.ok( m.card.right < m.panel.x, 'card on the end side' );
			} else {
				assert.equal( m.panel.x, gutter, 'panel at the start gutter' );
				assert.ok( m.card.x > m.panel.right, 'card on the end side' );
			}
			assert.deepEqual( [ m.card.w, m.card.h ], [ 440, 277 ], 'card 440 x 277' );
			assert.deepEqual( [ m.reader.w, m.reader.h ], [ 560, 112 ], 'reader 560 x 112' );
			assert.deepEqual( [ m.field.h, m.password.h, m.button.h ], [ 56, 56, 56 ], 'fields and button 56' );
			assert.deepEqual( [ m.toggle.w, m.toggle.h ], [ 52, 32 ], 'switch 52 x 32' );
			assert.equal( m.title, '49px', 'title 49' );
			assert.equal( m.intro, 'block', 'the line under the title' );
			if ( 'ar' === lang ) {
				/* Item 2 and 3: the title beats WordPress's .rtl h1 (Arial 600); the card is the mirrored Arabic one, Tajawal with no tracking. */
				assert.match( m.titleFont, /Tajawal/, 'the Arabic title in Tajawal' );
				assert.equal( m.titleWeight, '900', 'the Arabic title at 900' );
				assert.equal( m.cardDir, 'rtl', 'the Arabic card is mirrored' );
				assert.match( m.cardFont, /Tajawal/, 'the Arabic card label in Tajawal' );
				assert.ok( [ '0px', 'normal' ].includes( m.cardSpacing ), 'no tracking on Arabic' );
			}
			assert.equal( m.wpLogo, 'none', "WordPress's logo heading is replaced by the bar" );
			assert.equal( m.avatar.w, 114, 'avatar 114' );
			assert.match( m.cardFont, /Inter/, 'the card keeps the latin type in Arabic too' );
			await context.close();
		} );
	}
	for ( const lang of [ 'en', 'ar' ] ) {
		await check( `[${ lang } 390] the phone: the card and reader first, the panel below as a sheet, no intro`, async () => {
			const { context, page } = await open( browser, lang, '', { width: 390, height: 844 } );
			const m = await measure( page );
			table.push( [ lang, 390, m ] );
			assert.equal( m.overflow, 0, 'no sideways scroll' );
			assert.ok( m.card.y < m.panel.y && m.reader.y < m.panel.y, 'the picture comes first' );
			assert.deepEqual( [ m.panel.x, m.panel.w ], [ 0, 390 ], 'the sheet is full width' );
			assert.deepEqual( [ m.card.w, m.card.h ], [ 250, 157 ], 'card 250 x 157' );
			assert.deepEqual( [ m.reader.w, m.reader.h ], [ 326, 112 ], 'reader 326 x 112' );
			assert.deepEqual( [ m.field.h, m.button.h ], [ 56, 56 ], 'field and button 56' );
			assert.equal( m.title, '31px', 'title 31' );
			assert.equal( m.intro, 'none', 'no line under the title on the phone' );
			assert.equal( m.avatar.w, 65, 'avatar 65' );
			await context.close();
		} );
	}

	// K-2: the card prints initials as the email is typed, and "Your name" when there is none.
	for ( const lang of [ 'en', 'ar' ] ) {
		await check( `[${ lang }] the card reads the typed email: NH and the member word, then back to the empty name`, async () => {
			const words = rendered( lang ).words;
			const { context, page } = await open( browser, lang, '' );
			const card = () => page.evaluate( () => [ document.querySelector( '.mizzey-staff-card__avatar' ).textContent, document.querySelector( '.mizzey-staff-card__name' ).textContent,
				document.querySelector( '.mizzey-staff-card' ).classList.contains( 'is-named' ) ] );
			assert.deepEqual( await card(), [ '', words.nobody, false ] );
			await page.fill( '#user_login', 'nour.hassan@mizzey.com' );
			assert.deepEqual( await card(), [ 'NH', words.member, true ] );
			await page.fill( '#user_login', '' );
			assert.deepEqual( await card(), [ '', words.nobody, false ] );
			assert.equal( await page.getAttribute( '.mizzey-staff-aside', 'aria-hidden' ), 'true', 'a picture only' );
			await context.close();
		} );
	}

	// K-4 and K-5: one request per press, answered in place.
	await check( 'a refusal is answered in place: one request, the notice and the card swap, the email kept, the password cleared', async () => {
		const { context, page, posts } = await open( browser, 'en', '' );
		await page.evaluate( () => { window.stayed = true; } );
		await page.fill( '#user_login', 'nour.hassan@mizzey.com' );
		await page.fill( '#user_pass', 'not-the-password' );
		await page.click( '#wp-submit' );
		await page.waitForSelector( '.mizzey-staff-notice--wrong' );
		await page.waitForFunction( () => ! document.querySelector( '#loginform[aria-busy]' ) );
		const after = await page.evaluate( () => ( { stayed: window.stayed, email: document.getElementById( 'user_login' ).value, password: document.getElementById( 'user_pass' ).value,
			notice: document.querySelector( '.mizzey-staff-notice' ).textContent, role: document.querySelector( '.mizzey-staff-notice' ).getAttribute( 'role' ),
			state: document.body.classList.contains( 'mizzey-staff--wrong' ), intro: !! document.querySelector( '.mizzey-staff-head__intro' ) } ) );
		assert.deepEqual( after, { stayed: true, email: 'nour.hassan@mizzey.com', password: '', notice: rendered( 'en' ).words.wrong, role: 'alert', state: true, intro: false } );
		assert.equal( posts.length, 1, 'one request' );
		await context.close();
	} );
	for ( const [ answer, where ] of [ [ 'shopper', '/my-account/' ], [ 'staff', '/wp-admin/' ] ] ) {
		await check( `a ${ answer } signing in goes to ${ where } after one request`, async () => {
			const { context, page, posts } = await open( browser, 'en', '', { answer } );
			await page.fill( '#user_login', 'someone@example.com' );
			await page.fill( '#user_pass', 'secret' );
			await Promise.all( [ page.waitForURL( ORIGIN + where ), page.click( '#wp-submit' ) ] );
			assert.equal( posts.length, 1, 'one request' );
			await context.close();
		} );
	}

	// FR-009 on the password-only door (the defect): the busy button while the server answers, then the challenge's welcome.
	for ( const lang of [ 'en', 'ar' ] ) {
		for ( const width of [ 1440, 390 ] ) {
			await check( `[Chromium ${ lang } ${ width }] Signed in: disabled at once, Checking from 400 ms, the name only from the signed-in page, lit once the card clears the dot, on at 900 ms`, () => signIn( browser, 'Chromium', lang, width ) );
		}
	}
	await check( 'Signed in (reduced motion): the name, Welcome in, and straight on; the card never moves', () => signIn( browser, 'Chromium', 'en', 1440, { motion: 'reduce' } ) );
	for ( const [ lang, width ] of [ [ 'en', 1440 ], [ 'ar', 1440 ], [ 'ar', 390 ], [ 'en', 390 ] ] ) {
		await check( `[${ lang } ${ width }] the welcome ends on the card's own rest (its tilt mirrored in Arabic)`, async () => {
			const { context, page } = await open( browser, lang, '', { width, motion: 'no-preference' } );
			const read = () => page.evaluate( () => getComputedStyle( document.querySelector( '.mizzey-staff-card' ) ).transform + ' ' + getComputedStyle( document.querySelector( '.mizzey-staff-card' ) ).marginBottom );
			await page.evaluate( () => document.getAnimations().forEach( ( a ) => a.finish() ) );
			const rest = await read();
			await page.evaluate( () => { document.documentElement.classList.remove( 'mizzey-staff-arriving' ); document.documentElement.classList.add( 'mizzey-staff-welcome' ); } );
			assert.equal( await page.evaluate( () => getComputedStyle( document.querySelector( '.mizzey-staff-card' ) ).animationName ), 'mizzey-staff-welcome' );
			await page.evaluate( () => document.getAnimations().forEach( ( a ) => a.finish() ) );
			assert.equal( await read(), rest );
			await context.close();
		} );
	}
	for ( const [ name, options, where ] of [ [ 'no name on the signed-in page', { nameless: true }, '/wp-admin/' ], [ 'a redirect that is not the form\'s destination', { answer: 'profile' }, '/wp-admin/profile.php' ] ] ) {
		await check( `Signed in with ${ name }: straight on, nobody named, no welcome`, async () => {
			const { context, page } = await open( browser, 'en', '', Object.assign( { motion: 'no-preference', answer: 'staff' }, options ) );
			const seen = await timeline( page );
			await page.fill( '#user_login', 'nour.hassan@mizzey.com' );
			await page.fill( '#user_pass', 'secret' );
			await Promise.all( [ page.waitForURL( ORIGIN + where, { timeout: 5000 } ), page.click( '#wp-submit' ) ] );
			await context.close();
			assert.ok( ! seen.name && ! seen.welcome, 'nobody named, no welcome' );
		} );
	}
	/* Item 2: C1-Components, Honest feedback, on Sign in. */
	const refuse = async ( engine, lang, hold, probe ) => {
		const { context, page, posts } = await open( engine, lang, '', { hold, width: 390, height: 844 } );
		const rest = await page.evaluate( () => ( { bg: getComputedStyle( document.getElementById( 'wp-submit' ) ).backgroundColor, colour: getComputedStyle( document.getElementById( 'wp-submit' ) ).color,
			width: document.getElementById( 'wp-submit' ).getBoundingClientRect().width, label: document.getElementById( 'wp-submit' ).value } ) );
		const seen = await timeline( page );
		await page.fill( '#user_login', 'nour.hassan@mizzey.com' );
		await page.fill( '#user_pass', 'not-the-password' );
		await page.click( '#wp-submit' );
		const during = probe ? await probe( page, posts ) : null;
		await page.waitForSelector( '.mizzey-staff-notice--wrong' );
		await page.waitForFunction( () => ! document.getElementById( 'wp-submit' ).hasAttribute( 'aria-disabled' ) );
		const after = await page.evaluate( () => ( { loader: !! document.querySelector( '.mizzey-loader' ), busy: document.getElementById( 'wp-submit' ).getAttribute( 'aria-busy' ),
			value: document.getElementById( 'wp-submit' ).value, colour: getComputedStyle( document.getElementById( 'wp-submit' ) ).color } ) );
		await context.close();
		assert.ok( seen.disabled && seen.disabled.at - seen.press.at < 100, 'not pressable within 100 ms' );
		assert.deepEqual( [ after.loader, after.busy, after.value, after.colour ], [ false, null, rest.label, rest.colour ], 'the button returns: label, no loader, free' );
		return { seen, rest, during, posts };
	};
	for ( const lang of [ 'en', 'ar' ] ) {
		await check( `[${ lang }] a fast refusal (under 400 ms) shows no loader; the button returns with the notice`, async () => {
			const { seen } = await refuse( browser, lang, 150 );
			assert.ok( ! seen.busy, 'no loader for a fast answer' );
			assert.ok( Math.abs( seen.notice.at - seen.free.at ) < 100, 'the notice and the free button together' );
		} );
		await check( `[${ lang }] a slow refusal: disabled at once, no hover change, a second press sends nothing; Checking with the loader from 400 ms for 500 ms; then the notice`, async () => {
			const { seen, rest, during, posts } = await refuse( browser, lang, 450, async ( page, posts ) => {
				await page.hover( '#wp-submit', { force: true } );
				await page.press( '#user_pass', 'Enter' );
				const hovered = await page.evaluate( () => ( { bg: getComputedStyle( document.getElementById( 'wp-submit' ) ).backgroundColor, events: getComputedStyle( document.getElementById( 'wp-submit' ) ).pointerEvents,
					colour: getComputedStyle( document.getElementById( 'wp-submit' ) ).color } ) );
				await page.waitForSelector( '#loginform .mizzey-loader__word', { timeout: 3000 } );
				return { hovered, shape: await loaderShape( page ), sent: posts.length };
			} );
			const words = rendered( lang ).words;
			assert.equal( posts.length, 1, 'a second press sends nothing' );
			assert.equal( during.hovered.bg, rest.bg, 'no hover change while busy' );
			assert.equal( during.hovered.events, 'none', 'not pressable' );
			assert.equal( during.hovered.colour, rest.colour, 'the label keeps its colour until the loader takes its place' );
			const shape = during.shape;
			assert.equal( shape.word, words.busy, 'the busy word' );
			assert.ok( shape.visible, 'the word is visible' );
			assert.ok( Math.abs( shape.dot[ 0 ] - 12 ) <= 0.05 && Math.abs( shape.dot[ 1 ] - 10.33 ) <= 0.05, 'dots 12 x 10.33: ' + shape.dot );
			assert.deepEqual( shape.gaps, [ 4, 4 ], 'dots 4 apart' );
			assert.ok( Math.abs( shape.toWord - 8 ) <= 0.5, '8 px to the word: ' + shape.toWord );
			assert.ok( Math.abs( shape.centre ) <= 1 && Math.abs( shape.middle ) <= 1, `centred: ${ shape.centre }, ${ shape.middle }` );
			assert.equal( shape.colour, rest.colour, 'the word in the button\'s text colour' );
			assert.equal( shape.dotColour, rest.colour, 'the dots in the button\'s text colour' );
			assert.equal( shape.width, rest.width, 'the width locked' );
			assert.equal( shape.bg, rest.bg, 'the button keeps its look' );
			const shown = seen.busy.at - seen.press.at;
			assert.ok( shown >= 380 && shown <= 470, 'the loader from 400 ms: ' + shown );
			assert.ok( seen.free.at - seen.busy.at >= 490, 'shown at least 500 ms: ' + ( seen.free.at - seen.busy.at ) );
			assert.ok( Math.abs( seen.notice.at - seen.free.at ) < 100, 'the notice comes with the button' );
			welcomes.push( `# busy ${ lang } 390: disabled +${ seen.disabled.at - seen.press.at } ms, loader +${ shown } ms, released +${ seen.free.at - seen.press.at } ms (held ${ seen.free.at - seen.busy.at } ms); dots ${ shape.dot.join( ' x ' ) }, gaps ${ shape.gaps }, to the word ${ shape.toWord }, centre ${ shape.centre }/${ shape.middle }` );
		} );
	}
	for ( const [ lang, width ] of [ [ 'en', 1440 ], [ 'ar', 1440 ], [ 'en', 390 ], [ 'ar', 390 ], [ 'en', 375 ], [ 'ar', 375 ], [ 'en', 320 ], [ 'ar', 320 ] ] ) {
		await check( `[Chromium ${ lang } ${ width }] the welcome moves only the card and the reader, by transform, scaled to the card`, async () => {
			const { context, page } = await open( browser, lang, '', { width, height: width < 1200 ? 844 : 900, motion: 'no-preference' } );
			const line = scaled( await frames( page ), 'ar' === lang );
			await context.close();
			welcomes.push( `# frames Chromium ${ lang } ${ width }: ${ line }` );
		} );
		await check( `[Chromium ${ lang } ${ width }] the card is swiped through the slot: the reader's front hides the part inside it`, async () => {
			welcomes.push( `# slot Chromium ${ lang } ${ width }: ${ await slotCheck( browser, 'chromium', lang, width, false ) }` );
		} );
		await check( `[Chromium ${ lang } ${ width }] the reader's front comes in over the drop, cuts the card cleanly at the slot line, keeps the shadow seam within its limit and fades out as the card returns`, async () => {
			welcomes.push( `# pixels Chromium ${ lang } ${ width }: ${ await pixelCheck( browser, lang, width, false ) }` );
		} );
	}

	// The code review of 21 December: at 1200 with a scrollbar the aside is narrower than the reader's token width while the
	// viewport is not, so the swipe holds only because the aside is the size container (100cqi is its width, not the viewport's).
	await check( '[Chromium en 1200, scrollbar] the swipe is measured on the aside, not the viewport: the card\'s edge meets the reader\'s edge', async () => {
		const { context, page } = await open( browser, 'en', '', { width: 1200, height: 900, motion: 'no-preference' } );
		// The test browser hides scrollbars, so a classic desktop scrollbar is stood in for by taking its 17 from the layout
		// (html's padding), while the viewport, and so 100vw, stays 1200.
		await page.addStyleTag( { content: 'html { overflow-y: scroll; padding-inline-end: 17px; }' } );
		const room = await page.evaluate( () => [ innerWidth, document.documentElement.clientWidth, document.querySelector( '.mizzey-staff-aside' ).offsetWidth ] );
		const line = scaled( await frames( page ), false );
		await context.close();
		welcomes.push( `# frames Chromium en 1200 scrollbar (viewport ${ room[ 0 ] }, client ${ room[ 1 ] }, aside ${ room[ 2 ] }): ${ line }` );
	} );

	// K-6: the lock and the quiet notices.
	await check( 'the lock: the notice and the reader name the minutes, the fields fade', async () => {
		const { context, page } = await open( browser, 'en', 'locked' );
		const seen = await page.evaluate( () => [ document.querySelector( '.mizzey-staff-notice__text' ).textContent, document.querySelector( '.mizzey-staff-reader__words' ).textContent,
			getComputedStyle( document.querySelector( '#wp-submit' ) ).opacity ] );
		assert.deepEqual( seen, [ 'Too many attempts. Try again in 14 minutes.', 'Try again in 14 minutes', '0.45' ] );
		await context.close();
	} );
	for ( const state of [ 'signed-out', 'expired' ] ) {
		await check( `${ state }: a status notice where the intro was`, async () => {
			const { context, page } = await open( browser, 'ar', state, { width: 390, height: 844 } );
			const seen = await page.evaluate( () => [ document.querySelector( '.mizzey-staff-notice' ).getAttribute( 'role' ), !! document.querySelector( '.mizzey-staff-head__intro' ),
				document.documentElement.scrollWidth - innerWidth ] );
			assert.deepEqual( seen, [ 'status', false, 0 ] );
			await context.close();
		} );
	}

	// FR-001, AC-3: CoreX's own sign-in branding is in the page as CoreX prints it, and the door sets it aside.
	for ( const lang of [ 'en', 'ar' ] ) {
		await check( `[${ lang }] CoreX's sheet, script, body classes and "Sign in to your workspace" are set aside on the door`, async () => {
			const html = rendered( lang );
			assert.match( html.corexInput, /Sign in to your workspace/, 'the input does carry CoreX\'s subtitle' );
			assert.match( html.corexInput, /corex-login__sso/, 'and its single sign-on block' );
			assert.deepEqual( html.enqueued, { style: [], script: [] }, 'both CoreX assets are dequeued' );
			const { context, page } = await open( browser, lang, '' );
			const seen = await page.evaluate( () => ( {
				classes: document.body.className,
				sheets: [ ...document.querySelectorAll( 'link[rel=stylesheet]' ) ].map( ( link ) => link.getAttribute( 'href' ) ),
				scripts: [ ...document.scripts ].map( ( script ) => script.getAttribute( 'src' ) || '' ),
				text: document.body.innerText,
				wrapped: !! document.querySelector( '.corex-login__field, .corex-login__subtitle, .corex-login__sso' ),
				userParent: document.getElementById( 'user_login' ).parentElement.tagName,
			} ) );
			assert.ok( ! /corex-login|corex-appearance/.test( seen.classes ), 'no CoreX body class: ' + seen.classes );
			assert.ok( /mizzey-staff/.test( seen.classes ), 'the door\'s body class' );
			assert.ok( ! seen.sheets.some( ( href ) => /corex/.test( href ) ), 'no CoreX stylesheet' );
			assert.ok( ! seen.scripts.some( ( src ) => /corex/.test( src ) ), 'no CoreX script' );
			assert.ok( ! /workspace|SSO is not configured/i.test( seen.text ), 'no CoreX words on the screen' );
			assert.equal( seen.wrapped, false, 'no CoreX markup, and its script did not wrap the field' );
			assert.equal( seen.userParent, 'P', 'the email field stays where WordPress put it' );
			await context.close();
		} );
	}
	await check( 'the Arabic door reads from the compiled Arabic file, the English door from the source words', async () => {
		const [ en, ar ] = [ rendered( 'en' ).words, rendered( 'ar' ).words ];
		assert.equal( en.eyebrow, 'Staff entrance' );
		assert.match( ar.eyebrow, /^[\u0600-\u06FF\s]+$/, 'the Arabic eyebrow is Arabic: ' + ar.eyebrow );
		assert.match( ar.lock, /[\u0600-\u06FF]/, 'the Arabic lock words are Arabic' );
		assert.match( ar.wrong, /[\u0600-\u06FF]/, 'the Arabic refusal is Arabic' );
		assert.notEqual( ar.wrong, en.wrong );
		assert.match( rendered( 'ar' ).wrong.notice, /[\u0600-\u06FF]/, 'and so is the refusal the door prints' );
	} );

	// K-6: the lock wakes the form when its time is up, with no page load.
	for ( const lang of [ 'en', 'ar' ] ) {
		await check( `[${ lang }] the lock wakes: the notice goes, the form and the reader wake, the line under the title returns`, async () => {
			const { context, page, posts } = await open( browser, lang, 'locked-soon' );
			const before = await page.evaluate( () => ( { locked: document.body.classList.contains( 'mizzey-staff--locked' ), notice: !! document.querySelector( '#login_error .mizzey-staff-notice--locked' ),
				submit: getComputedStyle( document.getElementById( 'wp-submit' ) ).opacity, intro: !! document.querySelector( '.mizzey-staff-head__intro' ) } ) );
			assert.deepEqual( before, { locked: true, notice: true, submit: '0.45', intro: false }, 'locked at first' );
			await page.evaluate( () => { window.stayed = true; } );
			await page.waitForFunction( () => ! document.body.classList.contains( 'mizzey-staff--locked' ), null, { timeout: 8000 } );
			const after = await page.evaluate( () => ( { stayed: window.stayed, notice: !! document.getElementById( 'login_error' ),
				submit: getComputedStyle( document.getElementById( 'wp-submit' ) ).opacity, field: getComputedStyle( document.querySelector( '#loginform > p:first-child' ) ).opacity,
				reader: document.querySelector( '.mizzey-staff-reader' ).classList.contains( 'is-locked' ), words: document.querySelector( '.mizzey-staff-reader__words' ).textContent,
				intro: document.querySelector( '.mizzey-staff-head__intro' ) ? document.querySelector( '.mizzey-staff-head__intro' ).textContent : '', described: document.getElementById( 'user_login' ).hasAttribute( 'aria-describedby' ) } ) );
			assert.deepEqual( after, { stayed: true, notice: false, submit: '1', field: '1', reader: false, words: after.words, intro: after.intro, described: false } );
			assert.ok( after.words.length > 0 && after.intro.length > 0, 'the reader and the line are worded again' );
			await page.fill( '#user_login', 'nour.hassan@mizzey.com' );
			assert.equal( await page.inputValue( '#user_login' ), 'nour.hassan@mizzey.com', 'the email can be typed' );
			assert.equal( posts.length, 0, 'the wake asked the server nothing' );
			await context.close();
		} );
	}

	// AC-7: the wrong entrance notice as drawn for the other notices: a 32px tile in the pale indigo, a 20px icon, its words.
	await check( 'the wrong entrance notice: a 32px #eef1fa tile, a 20px icon, the words, a status', async () => {
		const { context, page } = await open( browser, 'en', '', { answer: 'shopper', slowAccount: true } );
		/* The fetch is answered at once; the page's own move to My Account (the second request) is held by the server, so the notice can be read. */
		await page.fill( '#user_login', 'someone@example.com' );
		await page.fill( '#user_pass', 'secret' );
		/* Read in the page the moment the notice is drawn: the move to My Account follows it. */
		const reading = page.evaluate( () => new Promise( ( done ) => {
			const read = () => {
				const tile = document.querySelector( '.mizzey-staff-notice--entrance .mizzey-staff-notice__icon' );
				if ( ! tile ) {
					return false;
				}
				const text = document.querySelector( '.mizzey-staff-notice--entrance .mizzey-staff-notice__text' );
				const icon = getComputedStyle( tile, '::before' );
				done( { tile: [ tile.offsetWidth, tile.offsetHeight ], background: getComputedStyle( tile ).backgroundColor, icon: [ icon.width, icon.height ], role: document.querySelector( '.mizzey-staff-notice--entrance' ).getAttribute( 'role' ),
					text: text.textContent, weight: getComputedStyle( text ).fontWeight, size: getComputedStyle( text ).fontSize, email: document.getElementById( 'user_login' ).value } );
				return true;
			};
			new MutationObserver( ( list, observer ) => read() && observer.disconnect() ).observe( document.body, { childList: true, subtree: true } );
		} ) );
		await page.click( '#wp-submit' );
		const look = await reading;
		console.log( '# entrance notice text: weight ' + look.weight + ', size ' + look.size );
		assert.deepEqual( look.tile, [ 32, 32 ], 'tile 32' );
		assert.equal( look.background, 'rgb(238, 241, 250)', 'tile #eef1fa' );
		assert.deepEqual( look.icon, [ '20px', '20px' ], 'icon 20' );
		assert.equal( look.role, 'status' );
		assert.equal( look.text, rendered( 'en' ).words.entrance, 'the drawn words' );
		assert.equal( look.email, '', 'the form is emptied' );
		await context.close();
	} );

	// Rings for the keyboard only; motion only when allowed.
	await check( 'no ring after a click on the button or the switch; a ring from the keyboard', async () => {
		const { context, page } = await open( browser, 'en', '' );
		const ring = ( selector ) => page.evaluate( ( s ) => getComputedStyle( document.querySelector( s ) ).outlineStyle, selector );
		/* Item 13: a clicked field shows no ring, even once a key is typed into it. */
		await page.click( '#user_login' );
		await page.keyboard.type( 'n' );
		assert.equal( await ring( '#user_login' ), 'none', 'a clicked field after typing' );
		await page.click( '#rememberme' );
		assert.equal( await ring( '#rememberme' ), 'none', 'switch after a click' );
		await page.click( '.wp-hide-pw' );
		assert.equal( await ring( '.wp-hide-pw' ), 'none', 'Show after a click' );
		await page.keyboard.press( 'Shift+Tab' );
		assert.equal( await ring( '#user_pass' ), 'solid', 'a ring from the keyboard' );
		await context.close();
	} );
	await check( 'Show and Hide in words', async () => {
		const { context, page } = await open( browser, 'en', '' );
		assert.equal( ( await page.textContent( '.wp-hide-pw' ) ).trim(), 'Show' );
		await page.click( '.wp-hide-pw' );
		await page.waitForFunction( () => document.querySelector( '.wp-hide-pw' ).textContent.trim() === 'Hide' );
		await context.close();
	} );
	await check( 'the card arrives in motion only when motion is allowed', async () => {
		const still = await open( browser, 'en', '', { motion: 'reduce' } );
		assert.equal( await still.page.evaluate( () => getComputedStyle( document.querySelector( '.mizzey-staff-card' ) ).animationName ), 'none' );
		await still.context.close();
		const moving = await open( browser, 'en', '', { motion: 'no-preference' } );
		assert.equal( await moving.page.evaluate( () => getComputedStyle( document.querySelector( '.mizzey-staff-card' ) ).animationName ), 'mizzey-staff-arrival' );
		await moving.context.close();
	} );

	// K-7: WordPress's own form still works without our script, and without our styles.
	for ( const [ name, options ] of [ [ 'script off', { script: false } ], [ 'our styles and script absent', { bare: true } ] ] ) {
		await check( `${ name }: WordPress's own form shows and posts the plain way`, async () => {
			const { context, page, posts } = await open( browser, 'en', '', Object.assign( { answer: 'staff' }, options ) );
			assert.ok( await page.isVisible( '#user_login' ) && await page.isVisible( '#user_pass' ) && await page.isVisible( '#wp-submit' ), 'the form shows' );
			await page.fill( '#user_login', 'staff@mizzey.com' );
			await page.fill( '#user_pass', 'secret' );
			await Promise.all( [ page.waitForURL( ORIGIN + '/wp-admin/' ), page.click( '#wp-submit' ) ] );
			assert.equal( posts.length, 1 );
			assert.match( posts[ 0 ], /log=staff%40mizzey\.com/ );
			await context.close();
		} );
	}
	await browser.close();

	const webkit = await loaded.pw.webkit.launch( { headless: true } ).catch( () => null );
	if ( webkit ) {
		await check( '[WebKit, touch] no ring and no stuck highlight after a tap', async () => {
			const { context, page } = await open( webkit, 'en', '', { width: 390, height: 844, touch: true } );
			for ( const selector of [ '#rememberme', '.wp-hide-pw', '#user_login' ] ) {
				await page.tap( selector );
				const outline = await page.evaluate( ( s ) => getComputedStyle( document.querySelector( s ) ).outlineStyle, selector );
				assert.equal( outline, 'none', selector );
			}
			await context.close();
		} );
		for ( const lang of [ 'en', 'ar' ] ) {
			await check( `[WebKit, touch, ${ lang } 390] Signed in: disabled at once, Checking from 400 ms, lit once the card clears the dot, on at 900 ms, no ring after the tap`, () => signIn( webkit, 'WebKit touch', lang, 390, { touch: true } ) );
			await check( `[WebKit ${ lang } 1440] Signed in: disabled at once, Checking from 400 ms, lit once the card clears the dot, on at 900 ms`, () => signIn( webkit, 'WebKit', lang, 1440 ) );
			for ( const width of [ 1440, 390, 375, 320 ] ) {
				await check( `[WebKit ${ lang } ${ width }] the welcome moves only the card and the reader, by transform, scaled to the card`, async () => {
					const { context, page } = await open( webkit, lang, '', { width, height: width < 1200 ? 844 : 900, motion: 'no-preference', touch: width < 1200 } );
					const line = scaled( await frames( page ), 'ar' === lang );
					await context.close();
					welcomes.push( `# frames WebKit ${ lang } ${ width }: ${ line }` );
				} );
				await check( `[WebKit ${ lang } ${ width }] the card is swiped through the slot: the reader's front hides the part inside it`, async () => {
					welcomes.push( `# slot WebKit ${ lang } ${ width }: ${ await slotCheck( webkit, 'webkit', lang, width, width < 1200 ) }` );
				} );
				await check( `[WebKit ${ lang } ${ width }] the reader's front comes in over the drop, cuts the card cleanly at the slot line, keeps the shadow seam within its limit and fades out as the card returns`, async () => {
					welcomes.push( `# pixels WebKit ${ lang } ${ width }: ${ await pixelCheck( webkit, lang, width, width < 1200 ) }` );
				} );
			}
			await check( `[WebKit ${ lang }] a fast refusal shows no loader`, async () => {
				const { seen } = await refuse( webkit, lang, 150 );
				assert.ok( ! seen.busy, 'no loader for a fast answer' );
			} );
		}
		await webkit.close();
	} else {
		console.log( 'SKIP: WebKit is not installed here; the touch check needs it.' );
	}

	for ( const [ lang, width, m ] of table ) {
		console.log( `# ${ lang } ${ width }: panel ${ m.panel.x },${ m.panel.y } ${ m.panel.w }x${ m.panel.h }; card ${ m.card.w }x${ m.card.h } at ${ m.card.x },${ m.card.y }; reader ${ m.reader.w }x${ m.reader.h } at ${ m.reader.x },${ m.reader.y }; field ${ m.field.h }; button ${ m.button.h }; title ${ m.title }` );
	}
	welcomes.forEach( ( line ) => console.log( line ) );
	server.close();
	if ( failures.length ) {
		console.log( `${ failures.length } failed` );
		process.exitCode = 1;
	}
} )();
