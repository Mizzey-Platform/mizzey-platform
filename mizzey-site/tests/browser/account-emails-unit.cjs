/**
 * Database-free checks of the account emails against their boards (specs/077-emails-invoice-as-drawn, slice 3): the
 * Welcome email with the first-order gift, with and without a first name (Emails-Main) and without a gift
 * (Email-Welcome-States), and the email with the code that confirms an address, for a new account and for a changed
 * email (Email-Address), each in English and Arabic at 600 and 375, in Chromium and WebKit.
 *
 * MizzeySite\Emails\AccountWelcome and MizzeySite\Emails\CodeEmail draw the boards' sample through the PHP command line
 * (WordPress functions stubbed, the plugin's Arabic translations loaded). The email and the board frame are then opened
 * in the same browser and measured by the same code as the slice 2 check (order-update-emails-unit.cjs). Further cases
 * block the pictures, load the theme's fonts and open each email in dark mode, which no board draws for these emails.
 * Run: node mizzey-site/tests/browser/account-emails-unit.cjs   (add --dump to print what did not pair)
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, REPO } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const SITE = path.join( REPO, 'mizzey-site' );
const BOARD_DIR = path.join( 'design', 'working-briefs', '2026-12-23-email-header', 'returns' );
const BOARDS = process.env.MIZZEY_BOARDS || [ path.join( REPO, '..', BOARD_DIR ), path.join( REPO, '..', '..', BOARD_DIR ) ].find( ( dir ) => fs.existsSync( dir ) ) || '';
const DUMP = process.argv.includes( '--dump' );

const RENDER = `namespace { define('ABSPATH', __DIR__); $site = $argv[1]; $GLOBALS['mz_lang'] = $argv[2];
$GLOBALS['mz_ar'] = (require $site . '/languages/mizzey-site-ar.l10n.php')['messages'];
function mz_t($t, $c = '') { if ($GLOBALS['mz_lang'] !== 'ar') { return $t; } $f = $GLOBALS['mz_ar'][$c !== '' ? $c . "\\4" . $t : $t] ?? $t; return is_array($f) ? $f[0] : explode("\\0", $f)[0]; }
function __($t, $d = '') { return mz_t($t); } function _x($t, $c, $d = '') { return mz_t($t, $c); }
function _n($s, $p, $n, $d = '') { $f = $GLOBALS['mz_lang'] === 'ar' ? ($GLOBALS['mz_ar'][$s] ?? null) : null; if ($f === null) { return $n == 1 ? $s : $p; } $forms = is_array($f) ? $f : explode("\\0", $f); $i = $n == 0 ? 0 : ($n == 1 ? 1 : ($n == 2 ? 2 : ($n % 100 >= 3 && $n % 100 <= 10 ? 3 : ($n % 100 >= 11 ? 4 : 5)))); return $forms[$i] ?? $forms[0]; }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); } function esc_attr($t) { return esc_html($t); } function esc_url($t) { return esc_html($t); }
function esc_html__($t, $d = '') { return esc_html(mz_t($t)); } function esc_attr__($t, $d = '') { return esc_html(mz_t($t)); } function esc_html_x($t, $c, $d = '') { return esc_html(mz_t($t, $c)); }
function plugins_url($p) { return 'http://store.test/plugins/' . $p; }
function get_option($k, $d = false) { return ['woocommerce_store_address' => '12 Sample Street', 'woocommerce_store_city' => 'Sheikh Zayed, Giza, Egypt', 'x' => 12][$k] ?? $d; }
if (($argv[4] ?? '') === 'fonts') { function wp_get_global_settings($p) { return json_decode(file_get_contents(dirname($GLOBALS['site']) . '/mizzey-theme/theme.json'), true)['settings']['typography']['fontFamilies']; } function get_theme_file_uri($p) { return 'http://store.test/theme/' . $p; } }
class WP_Post { public $ID = 11; } function get_page_by_path($p) { return new WP_Post(); } function get_post_status($id) { return 'publish'; } function get_permalink($id) { return 'http://store.test/p/' . $id; }
function apply_filters($h, $v, ...$a) { return $h === 'wpml_translate_single_string' && ($a[2] ?? '') === 'ar' ? (['woocommerce_store_address' => '12 شارع تجريبي', 'woocommerce_store_city' => 'الشيخ زايد، الجيزة، مصر'][$a[1]] ?? $v) : $v; } function add_filter(...$a) {} function add_action(...$a) {} function wp_strip_all_tags($t) { return strip_tags((string) $t); }
class WC_Email { public $id = ''; } }
namespace MizzeySite\\Storefront { final class ContactLinks { public static function whatsappUrl(string $l): string { return 'https://wa.me/201000000000'; } } final class ProductPage { public const RETURNS_PAGE = 'x'; } }
namespace { require $site . '/src/Emails/Layout.php'; require $site . '/src/Emails/OrderConfirmed.php'; require $site . '/src/Emails/AccountWelcome.php'; require $site . '/src/Emails/LanguageWords.php'; require $site . '/src/Emails/CodeEmail.php';
$f = json_decode($argv[3], true);
echo 'code' === $f['email'] ? \\MizzeySite\\Emails\\CodeEmail::html($f['language'], __('Your Mizzey code', 'mizzey-site'), _x('Your Mizzey verification code', 'email subject', 'mizzey-site'), $f['code'], $f['seconds'], $f['purpose']) : \\MizzeySite\\Emails\\AccountWelcome::html($f); }`;

/** The boards' sample: Mariam, the WELCOME10 gift (10% off, one use, orders over 500, 30 days), the code 493817 for 10 minutes. */
const GIFT = { type: 'percent', amount: 10, code: 'WELCOME10', minimum: 500, days: 30 };
const welcome = ( language, changes = {} ) => ( {
	email: 'welcome', language, first_name: language === 'ar' ? 'مريم' : 'Mariam', account: 'http://store.test/my-account/', password_url: '',
	gift: GIFT, currency: language === 'ar' ? 'ج.م' : 'EGP', decimals: 0, ...changes,
} );
const code = ( language, purpose ) => ( { email: 'code', language, purpose, code: '493817', seconds: 600 } );
const render = ( facts, fonts = false ) => execFileSync( 'php', [ '-r', RENDER, '--', SITE, facts.language, JSON.stringify( facts ), fonts ? 'fonts' : '' ], { encoding: 'utf8' } );

/** Each email and the board frames that draw it: [board, frame index] per language and width. */
const EMAILS = [
	{ name: 'welcome with the gift', facts: ( l ) => welcome( l ), board: 'Emails-Main', frames: { en600: 21, ar600: 22, en375: 23, ar375: 24 } },
	{ name: 'welcome with the gift, no first name', facts: ( l ) => welcome( l, { first_name: '' } ), board: 'Emails-Main', frames: { en600: 25, ar600: 26, en375: 27, ar375: 28 } },
	{ name: 'welcome without a gift', facts: ( l ) => welcome( l, { gift: null } ), board: 'Email-Welcome-States', frames: { en600: 0, ar375: 1 } },
	{ name: 'welcome with the gift, later board', facts: ( l ) => welcome( l ), board: 'Email-Welcome-States', frames: { en600: 2, ar375: 3 } },
	{ name: 'code for a new account', facts: ( l ) => code( l, 'registration' ), board: 'Email-Address', frames: { en600: 0, ar600: 1, en375: 2, ar375: 3 } },
	{ name: 'code for a changed email', facts: ( l ) => code( l, 'email_change' ), board: 'Email-Address', frames: { en600: 4, ar600: 5, en375: 6, ar375: 7 } },
];

async function open( browser, body, width, colorScheme = 'light', images = true ) {
	const context = await browser.newContext( { viewport: { width, height: 900 }, colorScheme } );
	await context.route( '**/*', async ( route ) => {
		const url = new URL( route.request().url() );
		if ( url.origin !== ORIGIN ) {
			return route.abort();
		}
		if ( url.pathname.startsWith( '/theme/' ) ) {
			const file = path.join( REPO, 'mizzey-theme', url.pathname.replace( /^\/theme\//, '' ) );
			return fs.existsSync( file ) ? route.fulfill( { status: 200, contentType: 'font/woff2', body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
		}
		if ( url.pathname.startsWith( '/plugins/mizzey-site/' ) ) {
			const file = path.join( SITE, url.pathname.replace( /^\/plugins\/mizzey-site\//, '' ) );
			return images && fs.existsSync( file ) ? route.fulfill( { status: 200, contentType: 'image/png', body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
		}
		return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body } );
	} );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/email' );
	return { context, tab };
}

/**
 * The email measured from its outer page (the board frame's root, or the email's .mz-page): words, their boxes,
 * pictures. `frame` picks the n-th drawn email on a board page; null measures the email itself.
 */
const measure = ( tab, frame ) => tab.evaluate( ( index ) => {
	// The one-piece header: a strip 86 high, the body right under it, the footer right under that, in one column.
	const strips = index === null ? [ document.querySelector( '.mz-strip' ) ] : [ ...document.querySelectorAll( 'div' ) ].filter( ( d ) => /gradient/.test( d.style.background + d.style.backgroundImage ) && Math.round( d.getBoundingClientRect().height ) === 86 );
	const strip = strips[ index === null ? 0 : index ];
	const root = index === null ? document.querySelector( '.mz-page' ) : strip.parentElement.parentElement;
	const card = index === null ? document.querySelector( '.mz-in' ) : strip.nextElementSibling;
	const foot = index === null ? document.querySelector( '.mz-foot' ) : card.nextElementSibling;
	if ( index !== null ) {
		// The board's sample tags are not part of the email.
		[ ...root.querySelectorAll( '*' ) ].filter( ( el ) => /^\((Sample|مثال)\)$/.test( el.textContent.trim() ) ).forEach( ( el ) => el.remove() );
	}
	// The strip, the body and the footer from the page; everything else from the body, so one shift is reported once.
	const page = root.getBoundingClientRect();
	let o = card.getBoundingClientRect();
	const box = ( el ) => {
		const r = el.getBoundingClientRect();
		return { x: Math.round( r.left - o.left ), y: Math.round( r.top - o.top ), w: Math.round( r.width ), h: Math.round( r.height ) };
	};
	// A picture's own box without its padding: the email pads the van itself where the board wraps it in a chip.
	const inner = ( el ) => {
		const b = box( el );
		// The email's footer logo carries 8 px of white round the artwork (item 7 of the design check).
		const room = el.matches( '.mz-foot img.mz-lt' ) ? 8 : 0;
		const s = getComputedStyle( el );
		const [ t, r, d, l ] = [ s.paddingTop, s.paddingRight, s.paddingBottom, s.paddingLeft ].map( ( v ) => parseFloat( v ) + room );
		return { x: Math.round( b.x + l ), y: Math.round( b.y + t ), w: Math.round( b.w - l - r ), h: Math.round( b.h - t - d ) };
	};
	const outer = ( el ) => {
		const keep = o;
		o = page;
		const b = box( el );
		o = keep;
		return b;
	};
	const cs = ( el ) => getComputedStyle( el );
	const clear = ( c ) => c === 'rgba(0, 0, 0, 0)' || c === 'transparent';
	const cardBg = cs( card ).backgroundColor;
	const holder = ( el ) => {
		for ( let up = el; up && up !== card && up !== root; up = up.parentElement ) {
			const s = cs( up );
			const filled = ! clear( s.backgroundColor ) && s.backgroundColor !== cardBg;
			const lined = parseFloat( s.borderTopWidth ) > 0 && s.borderTopStyle !== 'none' && parseFloat( s.borderLeftWidth ) > 0;
			if ( filled || lined || parseFloat( s.borderTopLeftRadius ) > 0 ) {
				return { ...box( up ), bg: s.backgroundColor, radius: s.borderTopLeftRadius, line: lined ? s.borderTopWidth + ' ' + s.borderTopColor : '' };
			}
		}
		return null;
	};
	const runs = [];
	const blocks = new Map();
	for ( const el of root.querySelectorAll( '*' ) ) {
		const own = [ ...el.childNodes ].some( ( n ) => n.nodeType === 3 && n.textContent.trim() !== '' );
		if ( ! own || el.closest( 'svg' ) || el.getClientRects().length === 0 || cs( el ).display === 'none' || cs( el ).visibility === 'hidden' ) {
			continue;
		}
		// A line of words is the nearest block holding it; its type is the first piece's.
		let block = el;
		while ( block !== root && cs( block ).display.startsWith( 'inline' ) && ! cs( block ).display.startsWith( 'inline-block' ) ) {
			block = block.parentElement;
		}
		if ( ! blocks.has( block ) ) {
			blocks.set( block, el );
		}
	}
	for ( const [ block, el ] of blocks ) {
		const s = cs( el );
		const range = document.createRange();
		range.selectNodeContents( block );
		const r = range.getBoundingClientRect();
		runs.push( {
			text: block.textContent.replace( /\s+/g, ' ' ).trim(),
			x: Math.round( r.left - o.left ), y: Math.round( r.top - o.top ), w: Math.round( r.width ), h: Math.round( r.height ),
			size: s.fontSize, line: s.lineHeight, weight: s.fontWeight, colour: s.color, family: s.fontFamily.split( ',' )[ 0 ].replace( /"/g, '' ), fallback: ( s.fontFamily.split( ',' )[ 1 ] || '' ).replace( /"/g, '' ).trim(), align: s.textAlign,
			holder: holder( block ),
		} );
	}
	const shown = ( el ) => el.getClientRects().length > 0 && cs( el ).display !== 'none';
	const pictures = [ ...root.querySelectorAll( 'img, svg, [role="img"]' ) ].filter( ( el ) => ! el.parentElement.closest( 'svg, [role="img"]' ) && shown( el ) && el.getBoundingClientRect().width > 0 ).map( ( el ) => ( { ...inner( el ), src: el.tagName === 'IMG' ? ( el.getAttribute( 'src' ) || '' ).split( '/' ).pop() : el.tagName.toLowerCase(), sized: el.tagName !== 'IMG' || /height/.test( el.getAttribute( 'style' ) || '' ) || el.hasAttribute( 'height' ) } ) );
	const buttons = [ ...root.querySelectorAll( 'a' ) ].filter( ( a ) => ! clear( cs( a ).backgroundColor ) ).map( ( a ) => ( { ...box( a ), bg: cs( a ).backgroundColor, radius: cs( a ).borderTopLeftRadius, padding: cs( a ).padding, size: cs( a ).fontSize, text: a.textContent.trim() } ) );
	return {
		root: outer( root ), strip: { ...outer( strip ), radius: cs( strip ).borderTopLeftRadius + ' ' + cs( strip ).borderBottomLeftRadius },
		card: { ...outer( card ), bg: cardBg, line: cs( card ).borderLeftWidth + ' ' + cs( card ).borderLeftColor }, foot: { ...outer( foot ), bg: cs( foot ).backgroundColor, radius: cs( foot ).borderTopLeftRadius + ' ' + cs( foot ).borderBottomLeftRadius, line: cs( foot ).borderLeftWidth + ' ' + cs( foot ).borderLeftColor },
		scroll: document.documentElement.scrollWidth, runs, pictures, buttons,
		broken: index === null ? [ ...document.images ].filter( ( img ) => ! img.complete || img.naturalWidth === 0 ).map( ( img ) => img.src.split( '/' ).pop() ) : [],
		dir: index === null ? document.documentElement.dir : '',
	};
}, frame );

/** Pairs the words of the email with the board's, in reading order, and lists every number that differs. */
function compare( mine, board, accepted = () => false, kept = [] ) {
	const diffs = [];
	const near = ( a, b, tolerance = 1 ) => Math.abs( a - b ) <= tolerance;
	const geometry = ( label, a, b, keys ) => {
		for ( const key of keys ) {
			if ( ( typeof a[ key ] === 'number' ? ! near( a[ key ], b[ key ] ) : a[ key ] !== b[ key ] ) && ! accepted( label, key, a[ key ], b[ key ], b, a ) ) {
				diffs.push( `${ label } ${ key }: email ${ a[ key ] }, board ${ b[ key ] }` );
			}
		}
	};
	geometry( 'strip', mine.strip, board.strip, [ 'x', 'y', 'w', 'h', 'radius' ] );
	geometry( 'body', mine.card, board.card, [ 'x', 'y', 'w', 'h', 'bg', 'line' ] );
	geometry( 'footer', mine.foot, board.foot, [ 'x', 'y', 'w', 'h', 'bg', 'radius', 'line' ] );
	const left = [ ...board.runs ];
	const unpaired = [];
	let paired = 0;
	for ( const run of mine.runs ) {
		const key = ( text ) => kept.reduce( ( t, [ ours, theirs ] ) => t.split( ours ).join( theirs ), text ).replace( /،/g, ',' );
		const at = left.findIndex( ( b ) => key( b.text ) === key( run.text ) );
		if ( at < 0 ) {
			unpaired.push( run.text );
			continue;
		}
		const b = left.splice( at, 1 )[ 0 ];
		paired++;
		const label = `"${ run.text.slice( 0, 28 ) }"`;
		geometry( label, run, b, [ 'x', 'y', 'w', 'h', 'size', 'line', 'weight', 'colour', 'family' ] );
		if ( ( run.holder === null ) !== ( b.holder === null ) ) {
			diffs.push( `${ label } box: email ${ JSON.stringify( run.holder ) }, board ${ JSON.stringify( b.holder ) }` );
		} else if ( run.holder ) {
			geometry( label + ' box', run.holder, b.holder, [ 'x', 'y', 'w', 'h', 'bg', 'radius', 'line' ] );
		}
	}
	if ( mine.pictures.length !== board.pictures.length ) {
		diffs.push( `pictures: email ${ mine.pictures.length } (${ mine.pictures.map( ( p ) => p.w + 'x' + p.h ).join( ' ' ) }), board ${ board.pictures.length } (${ board.pictures.map( ( p ) => p.w + 'x' + p.h ).join( ' ' ) })` );
	} else {
		mine.pictures.forEach( ( p, i ) => geometry( `picture ${ i + 1 } (${ p.src })`, p, board.pictures[ i ], board.pictures[ i ].sized ? [ 'x', 'y', 'w', 'h' ] : [ 'x', 'y', 'w' ] ) );
	}
	if ( mine.buttons.length !== board.buttons.length ) {
		diffs.push( `buttons: email ${ mine.buttons.length }, board ${ board.buttons.length }` );
	} else {
		mine.buttons.forEach( ( button, i ) => geometry( `button ${ i + 1 }`, button, board.buttons[ i ], [ 'x', 'y', 'w', 'h', 'bg', 'radius', 'padding', 'size' ] ) );
	}
	return { diffs, paired, unpaired, boardOnly: left.map( ( b ) => b.text ), heights: [ mine.root.h, board.root.h ] };
}


/**
 * Slice 6 puts one sentence right above the code ("Your verification code is:", 18 px and 8 below it), which Email-Address does
 * not draw, and centres the digits with a pad of their own letter spacing where the board pulls a margin. Checked here
 * to the pixel, then taken out, so everything else is still held to the board.
 */
function withoutSentence( mine ) {
	const digits = mine.runs.find( ( run ) => run.text === '493817' );
	const at = mine.runs.findIndex( ( run ) => /^(Your verification code is|رمز التحقق هو):$/.test( run.text ) );
	assert.ok( at >= 0 && digits, `the sentence and the code: ${ JSON.stringify( mine.runs.map( ( run ) => run.text ) ) }` );
	const [ sentence ] = mine.runs.splice( at, 1 );
	const top = digits.holder.y;
	const rise = 18 + 8;
	assert.equal( mine.runs.indexOf( digits ), at, 'nothing stands between the sentence and the code' );
	assert.ok( Math.abs( top - rise - sentence.y ) <= 2, `the sentence sits 8 px above the box: ${ sentence.y }, ${ top }` );
	const lift = ( box ) => {
		box.y -= box.y >= top ? rise : 0;
	};
	mine.runs.forEach( ( run ) => {
		lift( run );
		if ( run.holder ) {
			lift( run.holder );
		}
	} );
	[ ...mine.pictures, ...mine.buttons ].forEach( lift );
	mine.card.h -= rise;
	mine.foot.y -= rise;
	mine.root.h -= rise;
	const pad = Math.round( 0.3 * parseFloat( digits.size ) );
	digits.x += pad;
	digits.w -= pad;
}

/** The rule over the footer's words: the header's SPEC.md writes the emails' hairline and says its boards draw #E3E7F0. */
const rule = ( key, mine, theirs ) => key === 'line' && mine === '1px rgba(38, 59, 115, 0.12)' && theirs === '1px rgb(227, 231, 240)';

/**
 * Where an older board differs from the boards drawn after it, the later ones and the spec govern, as slices 1 and 2
 * measured: Emails-Main draws Arabic body text in Tahoma and its Arabic button 16/40 padded and bold, while
 * Email-Welcome-States, Email-Address and the spec's type line set Tajawal and draw the shared 14/24 button.
 */
const departures = ( board, language, drawn, dark = false, engine = 'chromium', narrow = false ) => {
	const older = language === 'ar' && board === 'Emails-Main';
	// Emails-Main's page also sets p { text-wrap: pretty }, which no later board's page and no email sets: WebKit then
	// breaks its lines elsewhere, so a line there may sit wider or narrower, though no taller or lower.
	const pretty = engine === 'webkit' && board === 'Emails-Main';
	// The boards leave the line of a gift term's tick to the page font: a 29 px row in Chromium, which the email sets,
	// and 28 in WebKit, so from the terms down WebKit draws everything up to 3 px higher and the gift panel 3 px shorter;
	// WebKit also sets each tick 2 px higher in its row, so the last tick sits up to 4 px higher.
	const term = drawn.runs.find( ( run ) => /^(One use, on your first order|استخدام واحد، على أول طلب)$/.test( run.text ) );
	const terms = engine === 'webkit' && term ? term.y - 8 : Infinity;
	const help = drawn.runs.find( ( run ) => /WhatsApp|واتساب/.test( run.text ) );
	const row = help && help.holder ? [ help.holder.y - 4, help.holder.y + 2 * ( help.holder.h + 8 ) ] : [ 0, -1 ];
	const fits = ( label, key, mine, theirs, at ) => rule( key, mine, theirs ) || ( Number.isFinite( terms ) && ( label === 'body' ? key === 'h' : label === 'footer' && key === 'y' ) && Math.abs( mine - theirs ) <= 3 ) || ( key === 'y' && theirs >= terms && Math.abs( mine - theirs ) <= ( /^picture \d+ \(check/.test( label ) ? 4 : 3 ) )
		|| ( Number.isFinite( terms ) && key === 'h' && / box$/.test( label ) && mine - theirs === 3 && at && at.y < terms ) || ( pretty && [ 'x', 'w' ].includes( key ) && /^"/.test( label ) ) || ( older && ( ( key === 'family' && mine === 'Tajawal' && theirs === 'Tahoma' ) || ( [ 'x', 'w' ].includes( key ) && /^"(تصلك|منتجات أصلية)/.test( label ) )
		// Emails-Main's Arabic Welcome leaves the gift code to the page's Tahoma; Email-Welcome-States, drawn after it,
		// sets the code in Inter as the English frames do, and the email follows it.
		|| /^"WELCOME10"/.test( label )
		|| ( /^("الانتقال إلى حسابك"|button 1)/.test( label ) && [ 'x', 'w', 'line', 'weight', 'padding' ].includes( key ) ) ) )
		// A line in the Emails-Main words the later boards replace is as wide as those words.
		|| ( [ 'x', 'w' ].includes( key ) && KEPT.some( ( [ ours ] ) => label.includes( ours.slice( 0, 8 ) ) ) )
		// The Arabic help label takes the later boards' words, so the row's links sit a little apart from Emails-Main's.
		|| ( language === 'ar' && older && [ 'x', 'w' ].includes( key ) && at && at.y >= row[ 0 ] && at.y <= row[ 1 ] )
		// At 600 and under the gift chip is smaller than the boards' 375 frames draw it (16 px code, 8/12 padding, the
		// coordinator's ruling of slice 3), so the real code, welcome- and ten letters, stays on one line from 320 up.
		|| ( narrow && /^"WELCOME10"/.test( label ) && ( [ 'x', 'w', 'h', 'size' ].includes( key ) || ( key === 'y' && Math.abs( mine - theirs ) <= 2 ) ) );
	fits.slack = Number.isFinite( terms ) ? 3 : 0;
	return fits;
};
/**
 * The Arabic words the emails take from the two governing boards (Email-Welcome-States, Email-Address) where the older
 * Emails-Main words them differently (slice 3, the coordinator's ruling): [the email's words, Emails-Main's].
 */
const KEPT = [ [ 'المحادثة عبر واتساب', 'تحدث عبر واتساب' ] ];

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

/**
 * The status chip's glyph, drawn without the chip's fill at twice the size: the alpha of each pixel. `body` is an email;
 * without it the n-th chip of `board` is drawn.
 */
async function glyph( browser, body, board, frame = 0 ) {
	const context = await browser.newContext( { viewport: { width: 1600, height: 900 }, deviceScaleFactor: 2 } );
	await context.route( '**/*', ( route ) => {
		const url = new URL( route.request().url() );
		if ( url.pathname.startsWith( '/plugins/mizzey-site/' ) ) {
			const file = path.join( SITE, url.pathname.replace( /^\/plugins\/mizzey-site\//, '' ) );
			return fs.existsSync( file ) ? route.fulfill( { status: 200, contentType: 'image/png', body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
		}
		return url.origin === ORIGIN && ! url.pathname.startsWith( '/_blob/' ) ? route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: body || fs.readFileSync( path.join( BOARDS, board + '.dc.html' ) ) } ) : route.fulfill( { status: 404, body: '' } );
	} );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/page' );
	await tab.evaluate( ( n ) => {
		const chip = [ ...document.querySelectorAll( 'span[role=img]' ) ][ n ];
		chip.id = 'mz-glyph';
		chip.style.background = 'transparent';
		const only = document.createElement( 'style' );
		only.textContent = '* { visibility: hidden !important; } #mz-glyph, #mz-glyph * { visibility: visible !important; } html, body { background: transparent !important; }';
		document.head.append( only );
	}, frame );
	const png = await tab.locator( '#mz-glyph' ).screenshot( { omitBackground: true } );
	if ( process.env.MIZZEY_GLYPH_DIR ) {
		fs.writeFileSync( path.join( process.env.MIZZEY_GLYPH_DIR, `${ body ? 'email' : board }-${ frame }.png` ), png );
	}
	const alpha = await tab.evaluate( async ( b64 ) => {
		const image = new Image();
		await new Promise( ( done ) => { image.onload = done; image.src = 'data:image/png;base64,' + b64; } );
		const canvas = document.createElement( 'canvas' );
		[ canvas.width, canvas.height ] = [ image.width, image.height ];
		const draw = canvas.getContext( '2d' );
		draw.drawImage( image, 0, 0 );
		const data = draw.getImageData( 0, 0, image.width, image.height ).data;
		return { size: `${ image.width }x${ image.height }`, alpha: [ ...data ].filter( ( v, i ) => i % 4 === 3 ) };
	}, png.toString( 'base64' ) );
	await context.close();
	return alpha;
}

async function boardOf( browser, board, frame, width ) {
	const context = await browser.newContext( { viewport: { width: Math.max( 1600, width ), height: 900 } } );
	// The board's pictures are not beside it: one of the footer logo's shape stands in for each, so a picture without
	// a drawn height takes that shape, as the email's artwork does.
	const stand = '<svg xmlns="http://www.w3.org/2000/svg" width="280" height="96"/>';
	await context.route( '**/*', ( route ) => {
		const url = route.request().url();
		if ( url === ORIGIN + '/board' ) {
			return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: fs.readFileSync( path.join( BOARDS, board + '.dc.html' ) ) } );
		}
		return url.startsWith( ORIGIN + '/_blob/' ) ? route.fulfill( { status: 200, contentType: 'image/svg+xml', body: stand } ) : route.fulfill( { status: 404, body: '' } );
	} );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/board' );
	const m = await measure( tab, frame );
	await context.close();
	return m;
}

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'skip - Playwright is not installed' );
		return;
	}
	if ( ! BOARDS ) {
		console.log( 'skip - the boards are not beside this repository' );
		return;
	}
	for ( const engine of ( process.env.MIZZEY_ENGINES || 'chromium,webkit' ).split( ',' ) ) {
		let browser;
		try {
			browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : { headless: true } );
		} catch ( error ) {
			failures.push( `${ engine } launch` );
			console.log( `not ok - ${ engine } launch\n  ${ error.message.split( '\n' )[ 0 ] }` );
			continue;
		}
		for ( const email of EMAILS ) {
			const html = { en: render( email.facts( 'en' ) ), ar: render( email.facts( 'ar' ) ) };
			for ( const [ key, frame ] of Object.entries( email.frames ) ) {
				const [ language, size ] = [ key.slice( 0, 2 ), Number( key.slice( 2 ) ) ];
				const width = size === 600 ? 648 : 375;
				await check( `${ engine } ${ email.name } ${ language } ${ size }: as ${ email.board } frame ${ frame } draws it`, async () => {
					const { context, tab } = await open( browser, html[ language ], width );
					const mine = await measure( tab, null );
					await context.close();
					const board = await boardOf( browser, email.board, frame, width );
					const accepts = departures( email.board, language, board, false, engine, size === 375 );
					if ( /^code /.test( email.name ) ) {
						withoutSentence( mine );
					}
					const result = compare( mine, board, accepts, email.board === 'Emails-Main' ? KEPT : [] );
					if ( DUMP ) {
						console.log( `  paired ${ result.paired }, heights ${ result.heights.join( ' / ' ) }\n  email only: ${ JSON.stringify( result.unpaired ) }\n  board only: ${ JSON.stringify( result.boardOnly ) }\n  ${ result.diffs.join( '\n  ' ) }` );
					}
					assert.equal( mine.dir, language === 'ar' ? 'rtl' : 'ltr' );
					assert.equal( mine.scroll, width, 'nothing wider than the screen' );
					assert.deepEqual( mine.broken, [] );
					assert.deepEqual( result.diffs, [], 'every paired number matches the board' );
					assert.deepEqual( [ result.unpaired, result.boardOnly ], [ [], [] ], 'the same words as the board' );
					assert.ok( Math.abs( result.heights[ 0 ] - result.heights[ 1 ] ) <= 1 + accepts.slack, `the email is as tall as the frame: ${ result.heights.join( ' / ' ) }` );
				} );
			}
		}
		for ( const [ name, facts ] of [ [ 'welcome', welcome( 'en' ) ], [ 'code', code( 'en', 'registration' ) ] ] ) {
			await check( `${ engine } ${ name } en 600, pictures blocked: nothing wider, the layout holds`, async () => {
				const { context, tab } = await open( browser, render( facts ), 648, 'light', false );
				const mine = await measure( tab, null );
				await context.close();
				assert.equal( mine.scroll, 648 );
				assert.deepEqual( [ mine.strip.w, mine.strip.h, mine.card.w, mine.foot.w ], [ 552, 86, 552, 552 ] );
			} );
		}
		// No board draws these emails dark: in dark mode they take the email-dark colours of the shared layout, the gift's
		// ticks turn light, and the gift code and the confirmation code stay readable.
		for ( const [ name, facts ] of [ [ 'welcome', welcome( 'en' ) ], [ 'code', code( 'ar', 'registration' ) ] ] ) {
			await check( `${ engine } ${ name } dark: the email-dark colours, readable codes`, async () => {
				const { context, tab } = await open( browser, render( facts ), 648, 'dark' );
				const dark = await tab.evaluate( () => {
					const cs = ( el ) => el && getComputedStyle( el );
					const tick = document.querySelector( 'img.mz-dk' );
					const chip = document.querySelector( '.mz-box span[dir="ltr"]' );
					const digits = document.querySelector( '.mz-code' );
					return { card: cs( document.querySelector( '.mz-in' ) ).backgroundColor, box: cs( document.querySelector( '.mz-box' ) ).backgroundColor,
						tick: tick ? cs( tick ).display : '', chip: chip ? [ cs( chip ).color, cs( chip ).backgroundColor, cs( chip ).borderTopColor ] : [], digits: digits ? cs( digits ).color : '', scroll: document.documentElement.scrollWidth };
				} );
				await context.close();
				assert.equal( dark.card, 'rgb(27, 36, 68)' );
				assert.equal( dark.box, 'rgb(38, 50, 87)' );
				assert.equal( dark.scroll, 648 );
				if ( name === 'welcome' ) {
					assert.equal( dark.tick, 'inline-block' );
					// The gift chip on the email-dark card colour, its dashes and code in the light indigo.
					assert.deepEqual( dark.chip, [ 'rgb(174, 188, 240)', 'rgb(27, 36, 68)', 'rgb(174, 188, 240)' ] );
				} else {
					assert.equal( dark.digits, 'rgb(238, 241, 250)' );
				}
			} );
		}
		// The status picture is the board's glyph: the email's chip and the board's, drawn without their fill at twice
		// the size, cover the same pixels (the envelope for the code email, the heart for the Welcome).
		for ( const [ name, facts, board, frame ] of [ [ 'welcome', welcome( 'en', { gift: null } ), 'Email-Welcome-States', 0 ], [ 'code', code( 'en', 'registration' ), 'Email-Address', 0 ] ] ) {
			await check( `${ engine } ${ name }: the status glyph is the one ${ board } draws, pixel for pixel`, async () => {
				const mine = await glyph( browser, render( facts ), null );
				const theirs = await glyph( browser, null, board, frame );
				// WebKit sets the board's inline SVG by its own font metrics, up to 1 px from where Chromium sets it, while
				// the picture is the same everywhere: there the glyph may sit 1 px off, never more.
				const side = Math.sqrt( mine.alpha.length );
				const reach = engine === 'webkit' ? 2 : 0;
				let differ = Infinity;
				for ( let dy = -reach; dy <= reach; dy++ ) {
					for ( let dx = -reach; dx <= reach; dx++ ) {
						let n = 0;
						for ( let y = 0; y < side; y++ ) {
							for ( let x = 0; x < side; x++ ) {
								const [ tx, ty ] = [ x + dx, y + dy ];
								const other = tx >= 0 && ty >= 0 && tx < side && ty < side ? theirs.alpha[ ty * side + tx ] : 0;
								n += Math.abs( mine.alpha[ y * side + x ] - other ) > 96 ? 1 : 0;
							}
						}
						differ = Math.min( differ, n );
					}
				}
				const ink = theirs.alpha.filter( ( a ) => a > 96 ).length;
				assert.equal( mine.size, theirs.size );
				assert.ok( ink > 200 && differ <= ink * 0.04, `pixels that differ: ${ differ } of the board's ${ ink } inked` );
			} );
		}
		// The real gift code (welcome- and ten letters) stays on one line, upper case, from 320 to 600, in the theme's
		// fonts and in the fallbacks; a long unbroken first name wraps inside the heading instead of widening the page.
		for ( const language of [ 'en', 'ar' ] ) {
			for ( const fonts of [ true, false ] ) {
				for ( const width of [ 320, 375, 600, 648 ] ) {
					await check( `${ engine } welcome ${ language } ${ width } ${ fonts ? 'theme fonts' : 'fallback fonts' }: the real gift code on one line, a long name wraps`, async () => {
						const facts = welcome( language, { gift: { ...GIFT, code: 'welcome-k3m9q2x7ab' }, first_name: 'Wolfeschlegelsteinhausenbergerdorffvoralternwarengewissenhaft' } );
						const { context, tab } = await open( browser, render( facts, fonts ), width );
						const seen = await tab.evaluate( async () => {
							await document.fonts.ready;
							await Promise.all( [ ...document.fonts ].map( ( face ) => face.load().catch( () => null ) ) );
							const chip = document.querySelector( '.mz-gift' );
							const range = document.createRange();
							range.selectNodeContents( chip );
							const lines = new Set( [ ...range.getClientRects() ].map( ( r ) => Math.round( r.top ) ) ).size;
							const box = chip.getBoundingClientRect();
							const holder = chip.parentElement.getBoundingClientRect();
							return { text: chip.textContent, lines, inside: box.left >= holder.left - 0.5 && box.right <= holder.right + 0.5, scroll: document.documentElement.scrollWidth };
						} );
						await context.close();
						assert.equal( seen.text, 'WELCOME-K3M9Q2X7AB' );
						assert.equal( seen.lines, 1, 'the code on one line' );
						assert.ok( seen.inside, 'the chip inside its panel' );
						assert.equal( seen.scroll, width, 'nothing wider than the screen' );
					} );
				}
			}
		}
		// The theme's own Inter and Tajawal, as a mail program that loads web fonts shows them (FR-002).
		for ( const [ language, family, weight ] of [ [ 'en', 'Inter', 'bold' ], [ 'ar', 'Tajawal', '900' ] ] ) {
			for ( const width of [ 648, 375 ] ) {
				await check( `${ engine } welcome ${ language } ${ width }, the theme's fonts loaded: ${ family } is used and the layout holds`, async () => {
					const { context, tab } = await open( browser, render( welcome( language ), true ), width );
					const fonts = await tab.evaluate( async ( [ f, w ] ) => {
						await document.fonts.ready;
						await Promise.all( [ ...document.fonts ].map( ( face ) => face.load().catch( () => null ) ) );
						return { loaded: [ ...document.fonts ].filter( ( face ) => face.status === 'loaded' ).map( ( face ) => face.family.replace( /["']/g, '' ) ), check: document.fonts.check( `${ w } 16px ${ f }` ) };
					}, [ family, weight ] );
					const mine = await measure( tab, null );
					await context.close();
					assert.ok( fonts.loaded.includes( family ), `the email loads the theme's ${ family }: ${ JSON.stringify( fonts.loaded ) }` );
					assert.ok( fonts.check, `${ family } ${ weight } is ready to draw` );
					assert.equal( mine.scroll, width, 'nothing wider than the screen' );
					assert.deepEqual( mine.broken, [] );
					assert.equal( mine.card.w, width === 648 ? 552 : 351 );
				} );
			}
		}
		await browser.close();
	}
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed: ${ failures.join( '; ' ) }` );
		process.exitCode = 1;
	}
} )();
