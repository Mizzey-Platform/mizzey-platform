/**
 * Database-free checks of the staff door (specs/078 slice 1, C1-Staff-Sign-In): WordPress's own sign-in screen as
 * wp-login prints it, with the staff door's head, notice, bar and keycard printed by MizzeySite\Security\StaffDoor
 * through the PHP command line, WordPress's own login styles, the theme's tokens and the staff door's CSS and script,
 * served on a made-up address. Sizes against the board at 1440, 1920 and 390 in English and 1440 and 390 in Arabic;
 * initials as the email is typed; one request per press answered in place (the email kept, the password cleared); a
 * shopper at the door taken to My Account and staff to the dashboard; no ring after a tap (WebKit with touch when it
 * is installed), a ring from the keyboard; reduced motion; with script off, and with our styles absent, WordPress's
 * own form still posts. Every request off the page is refused.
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
	'/site/staff-door.css': path.join( SITE, 'assets', 'staff-door.css' ),
	'/site/staff-door.js': path.join( SITE, 'assets', 'staff-door.js' ),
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
function set_url_scheme($u) { return $u; } function is_rtl() { return 'ar' === $GLOBALS['mizzey_preview_locale']; }
require $argv[3] . '/src/Security/SignInMessages.php'; require $argv[3] . '/src/Security/StaffDoor.php';
use MizzeySite\\Security\\StaffDoor;
$_SERVER['HTTP_HOST'] = '127.0.0.1:48078'; $_SERVER['REQUEST_URI'] = '/wp-login.php';
$codes = ['' => null, 'wrong' => 'incorrect_password', 'locked' => 'corex_login_locked', 'signed-out' => 'loggedout', 'expired' => 'expired'];
$typed = 'nour.hassan@mizzey.com'; $out = [];
foreach ($codes as $state => $code) {
	$_POST = in_array($state, ['wrong', 'locked'], true) ? ['log' => $typed] : [];
	$errors = StaffDoor::errors(null === $code ? new WP_Error() : new WP_Error($code, 'core words', in_array($state, ['signed-out', 'expired'], true) ? 'message' : ''));
	$text = $errors->get_error_message();
	if ('locked' === $state) { $text = StaffDoor::lockWords(840); }
	$notice = '' === $state ? '' : StaffDoor::notice($state, $text);
	ob_start(); StaffDoor::bar(); $bar = ob_get_clean();
	$out[$state] = ['bar' => $bar, 'head' => StaffDoor::head(''), 'notice' => $notice, 'message' => in_array($state, ['signed-out', 'expired'], true),
		'aside' => StaffDoor::aside(in_array($state, ['wrong', 'locked'], true) ? $typed : '', 'locked' === $state ? 840 : null, wc_get_page_permalink('myaccount'), '')];
}
$out['words'] = ['email' => __('Work email', 'mizzey-site'), 'remember' => __('Keep me signed in on this device', 'mizzey-site'), 'submit' => __('Sign in', 'mizzey-site'),
	'lost' => __('Trouble signing in?', 'mizzey-site'), 'nobody' => _x('Your name', 'staff keycard', 'mizzey-site'), 'member' => __('Staff member', 'mizzey-site'),
	'wrong' => __('Those details do not match. Check both and try again.', 'mizzey-site')];
echo json_encode($out, JSON_UNESCAPED_UNICODE); }`;
const parts = {};
const rendered = ( lang ) => ( parts[ lang ] ??= JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME, SITE ], { encoding: 'utf8' } ) ) );

/** wp-login.php's own screen (WordPress 7.2), with the staff door's parts where its hooks put them. */
function screen( lang, state, options = {} ) {
	const html = rendered( lang );
	const part = html[ state ];
	const words = html.words;
	const rtl = 'ar' === lang;
	const box = '' === state ? '' : ( part.message ? `<div id="login-message" class="notice notice-info message">${ part.notice }</div>` : `<div id="login_error" class="notice notice-error">${ part.notice }</div>` );
	/* WordPress prints its -rtl sheets in place of the left-to-right ones in Arabic. */
	const sheet = ( name ) => `/wp/${ name }${ rtl && 'dashicons' !== name ? '-rtl' : '' }.css`;
	const styles = [ 'dashicons', 'buttons', 'forms', 'l10n', 'login' ].map( sheet ).concat( options.bare ? [] : [ '/theme/fonts.css', '/theme/tokens.css', '/theme/tokens-staff.css', '/site/staff-door.css' ] );
	return `<!DOCTYPE html><html lang="${ rtl ? 'ar' : 'en-US' }"${ rtl ? ' dir="rtl"' : '' }><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Staff door | Mizzey</title>${ styles.map( ( href ) => `<link rel="stylesheet" href="${ href }">` ).join( '' ) }</head>
<body class="login no-js login-action-login wp-core-ui${ rtl ? ' rtl' : '' } locale-${ rtl ? 'ar' : 'en-us' } mizzey-staff${ state ? ' mizzey-staff--' + state : '' }">
<script>document.body.className = document.body.className.replace('no-js','js');</script>
${ part.bar }<h1 class="screen-reader-text">${ words.submit }</h1>
<div id="login"><h1 class="wp-login-logo"><a href="${ ORIGIN }/">Mizzey</a></h1>${ part.head }${ box }
<form name="loginform" id="loginform" action="${ ORIGIN }/wp-login.php" method="post">
<p><label for="user_login">${ words.email }</label><input type="text" name="log" id="user_login" class="input" value="${ state === 'wrong' || state === 'locked' ? 'nour.hassan@mizzey.com' : '' }" size="20" autocapitalize="off" autocomplete="username" required="required"></p>
<div class="user-pass-wrap"><label for="user_pass">Password</label><div class="wp-pwd"><input type="password" name="pwd" id="user_pass" class="input password-input" value="" size="20" autocomplete="current-password" spellcheck="false" required="required">
<button type="button" class="button button-secondary wp-hide-pw hide-if-no-js" data-toggle="0" aria-label="Show password"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button></div></div>
<p class="forgetmenot"><input name="rememberme" type="checkbox" id="rememberme" value="forever"> <label for="rememberme">${ words.remember }</label></p>
<p class="submit"><input type="submit" name="wp-submit" id="wp-submit" class="button button-primary button-large" value="${ words.submit }"><input type="hidden" name="redirect_to" value="${ ORIGIN }/wp-admin/"><input type="hidden" name="testcookie" value="1"></p>
</form><p id="nav"><a class="wp-login-lost-password" href="${ ORIGIN }/wp-login.php?action=lostpassword">${ words.lost }</a></p>
<p id="backtoblog"><a href="${ ORIGIN }/">Go to Mizzey</a></p></div>
${ part.aside }
<script>/* WordPress's user-profile.js, the part that shows the password. */ document.querySelector('.wp-hide-pw').addEventListener('click', function () { var p = document.getElementById('user_pass'); p.type = p.type === 'password' ? 'text' : 'password'; });</script>
${ options.bare ? '' : '<script src="/site/staff-door.js" defer></script>' }
</body></html>`;
}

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
			if ( 'wrong' === answer ) {
				return send( 200, 'text/html', screen( current.lang, 'wrong' ) );
			}
			return send( 302, 'text/plain', '', { location: 'shopper' === answer ? ORIGIN + '/my-account/' : ORIGIN + '/wp-admin/' } );
		} );
		return;
	}
	if ( url.pathname === '/my-account/' || url.pathname === '/wp-admin/' ) {
		return send( 200, 'text/html', `<!doctype html><title>${ url.pathname }</title><p>${ url.pathname }</p>` );
	}
	return send( 200, 'text/html', screen( current.lang, current.state, current.options ) );
} );

async function open( browser, lang, state, options = {} ) {
	const context = await browser.newContext( { viewport: { width: options.width || 1440, height: options.height || 900 }, reducedMotion: options.motion || 'reduce',
		hasTouch: !! options.touch, isMobile: !! options.touch, javaScriptEnabled: false !== options.script } );
	const posts = [];
	current = { lang, state, options, posts };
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
		await webkit.close();
	} else {
		console.log( 'SKIP: WebKit is not installed here; the touch check needs it.' );
	}

	for ( const [ lang, width, m ] of table ) {
		console.log( `# ${ lang } ${ width }: panel ${ m.panel.x },${ m.panel.y } ${ m.panel.w }x${ m.panel.h }; card ${ m.card.w }x${ m.card.h } at ${ m.card.x },${ m.card.y }; reader ${ m.reader.w }x${ m.reader.h } at ${ m.reader.x },${ m.reader.y }; field ${ m.field.h }; button ${ m.button.h }; title ${ m.title }` );
	}
	server.close();
	if ( failures.length ) {
		console.log( `${ failures.length } failed` );
		process.exitCode = 1;
	}
} )();
