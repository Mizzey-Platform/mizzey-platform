/**
 * Database-free checks of the account letters against their boards (specs/077-emails-invoice-as-drawn, slice 5): the
 * sign-in link (Email-Sign-In), the password reset and set-password emails (Email-Password), the password changed,
 * email address changed and privacy letters (Email-Letters) and the Stay in touch email (Email-Stay-In-Touch), each in
 * English and Arabic at 600 and 375 as the boards draw them, in Chromium and WebKit.
 *
 * MizzeySite\Emails\AccountLetters draws the boards' sample through the PHP command line (WordPress functions stubbed,
 * the plugin's Arabic translations loaded). The email and the board frame are then opened in the same browser and
 * measured by the same code as the slice 3 check (account-emails-unit.cjs). Further cases block the pictures, open
 * each email in dark mode, which no board draws for these emails, and give the longest link and address a 320 screen.
 * Run: node mizzey-site/tests/browser/account-letters-unit.cjs   (add --dump to print what did not pair)
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, REPO } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const SITE = path.join( REPO, 'mizzey-site' );
const BOARD_DIR = path.join( 'design', 'working-briefs', '2026-12-14-final-design', 'returns', 'clay-1797697657-738d' );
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
namespace { require $site . '/src/Emails/Layout.php'; require $site . '/src/Emails/AccountLetters.php';
$f = json_decode($argv[3], true);
echo \\MizzeySite\\Emails\\AccountLetters::html($f); }`;

/** The boards' sample: Mariam, a 15 minute sign-in link, the boards' links and address. */
const KEY = '7f3a9c2e1b8d4f60a5e2c7b9d1f3a8e4c6b2d9f0a7e5c3b1d8f6a4e2c0b9d7f5a3e1c8b6';
const LINKS = { 'sign-in': 'https://mizzey.example/account/sign-in?key=' + KEY + 'd4f2a', reset: 'https://mizzey.example/account/reset?key=' + KEY + 'd4f2a0e', 'set-password': 'https://mizzey.example/account/set-password?key=' + KEY };
const letter = ( kind, language, changes = {} ) => ( {
	kind, language, first_name: language === 'ar' ? 'مريم' : 'Mariam', url: LINKS[ kind ] || 'https://mizzey.example/account/', minutes: 15,
	expires: language === 'ar' ? '5 ديسمبر 2026' : '5 December 2026', email: 'name@example.com', consent: false, ...changes,
} );
const render = ( facts, fonts = false ) => execFileSync( 'php', [ '-r', RENDER, '--', SITE, facts.language, JSON.stringify( facts ), fonts ? 'fonts' : '' ], { encoding: 'utf8' } );

/** Each email and the board frames that draw it: [board, frame index] per language and width. */
const EMAILS = [
	{ name: 'sign-in link', facts: ( l ) => letter( 'sign-in', l ), board: 'Email-Sign-In', frames: { en600: 0, ar600: 1, en375: 2, ar375: 3 } },
	{ name: 'password reset', facts: ( l ) => letter( 'reset', l ), board: 'Email-Password', frames: { en600: 0, ar600: 1, en375: 2, ar375: 3 } },
	{ name: 'password reset, no first name', facts: ( l ) => letter( 'reset', l, { first_name: '' } ), board: 'Email-Password', frames: { en375: 6, ar375: 7 } },
	{ name: 'set your password', facts: ( l ) => letter( 'set-password', l ), board: 'Email-Password', frames: { en600: 8, ar375: 9 } },
	{ name: 'password changed', facts: ( l ) => letter( 'password-changed', l ), board: 'Email-Letters', frames: { en600: 0, ar600: 1, en375: 2, ar375: 3 } },
	{ name: 'email address changed', facts: ( l ) => letter( 'email-changed', l ), board: 'Email-Letters', frames: { en600: 4, ar375: 5 } },
	{ name: 'confirm a data export', facts: ( l ) => letter( 'confirm-export', l ), board: 'Email-Letters', frames: { en600: 8, ar375: 9 } },
	{ name: 'confirm an erasure', facts: ( l ) => letter( 'confirm-erase', l ), board: 'Email-Letters', frames: { en600: 6, ar375: 7 } },
	{ name: 'request complete', facts: ( l ) => letter( 'erased', l ), board: 'Email-Letters', frames: { en600: 10, ar375: 11 } },
	{ name: 'your data is ready', facts: ( l ) => letter( 'export-ready', l ), board: 'Email-Letters', frames: { en600: 12, ar375: 13 } },
	{ name: 'stay in touch', facts: ( l ) => letter( 'list', l, { url: 'https://mizzey.example/leave' } ), board: 'Email-Stay-In-Touch', frames: { en600: 0, ar600: 1, en375: 2, ar375: 3 } },
	{ name: 'stay in touch with offers', facts: ( l ) => letter( 'list', l, { url: 'https://mizzey.example/leave', consent: true } ), board: 'Email-Stay-In-Touch', frames: { en600: 5, ar375: 6 } },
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
 * The email measured from its outer grey page (the board frame's root, or the email's .mz-page): words, their boxes,
 * pictures. `frame` picks the n-th drawn email on a board page; null measures the email itself.
 */
const measure = ( tab, frame ) => tab.evaluate( ( index ) => {
	const bands = index === null ? [ document.querySelector( '.mz-band' ) ] : [ ...document.querySelectorAll( 'div' ) ].filter( ( d ) => /gradient/.test( d.style.background + d.style.backgroundImage ) && [ 200, 160 ].includes( Math.round( d.getBoundingClientRect().height ) ) );
	const band = bands[ index === null ? 0 : index ];
	const root = index === null ? document.querySelector( '.mz-page' ) : band.parentElement;
	const card = index === null ? document.querySelector( '.mz-card' ) : band.nextElementSibling;
	if ( index !== null ) {
		// The board's sample tags are not part of the email.
		[ ...root.querySelectorAll( '*' ) ].filter( ( el ) => /^\((Sample|مثال)\)$/.test( el.textContent.trim() ) ).forEach( ( el ) => el.remove() );
			// A sample tag written inside a sentence goes too, so the sentence wraps as the real one does.
			const walker = document.createTreeWalker( root, NodeFilter.SHOW_TEXT );
			for ( let node = walker.nextNode(); node; node = walker.nextNode() ) {
				node.textContent = node.textContent.replace( / ?\((Sample|مثال)\)/g, '' );
			}
	}
	// The band and the card from the grey page; everything else from the card, so one shift is reported once.
	const page = root.getBoundingClientRect();
	let o = card.getBoundingClientRect();
	const box = ( el ) => {
		const r = el.getBoundingClientRect();
		return { x: Math.round( r.left - o.left ), y: Math.round( r.top - o.top ), w: Math.round( r.width ), h: Math.round( r.height ) };
	};
	// A picture's own box without its padding: the email pads the van itself where the board wraps it in a chip.
	const inner = ( el ) => {
		const b = box( el );
		const s = getComputedStyle( el );
		const [ t, r, d, l ] = [ s.paddingTop, s.paddingRight, s.paddingBottom, s.paddingLeft ].map( parseFloat );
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
		root: outer( root ), band: outer( band ), card: { ...outer( card ), bg: cardBg, radius: cs( card ).borderTopLeftRadius },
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
	geometry( 'band', mine.band, board.band, [ 'x', 'w', 'h' ] );
	geometry( 'card', mine.card, board.card, [ 'x', 'y', 'w', 'bg', 'radius' ] );
	const left = [ ...board.runs ];
	const unpaired = [];
	let paired = 0;
	for ( const run of mine.runs ) {
		// A sample tag inside a sentence is not part of the email either.
		const key = ( text ) => kept.reduce( ( t, [ ours, theirs ] ) => t.split( ours ).join( theirs ), text ).replace( /،/g, ',' ).replace( / ?\((Sample|مثال)\)/g, '' );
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

/** The later boards govern; the letters' boards draw nothing the shared layout departs from yet. */
const departures = () => {
	const fits = () => false;
	fits.slack = 0;
	return fits;
};

const KEPT = [];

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

async function boardOf( browser, board, frame, width ) {
	const context = await browser.newContext( { viewport: { width: Math.max( 1600, width ), height: 900 } } );
	// The board's pictures are not beside it: the footer logo stands in for each, so a picture without a drawn height
	// takes the logo's shape, as the email's does.
	const stand = fs.readFileSync( path.join( SITE, 'assets', 'email', 'logo-footer.png' ) );
	await context.route( '**/*', ( route ) => {
		const url = route.request().url();
		if ( url === ORIGIN + '/board' ) {
			return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: fs.readFileSync( path.join( BOARDS, board + '.dc.html' ) ) } );
		}
		return url.startsWith( ORIGIN + '/_blob/' ) ? route.fulfill( { status: 200, contentType: 'image/png', body: stand } ) : route.fulfill( { status: 404, body: '' } );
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
					const accepts = departures();
					const result = compare( mine, board, accepts, KEPT );
					if ( DUMP ) {
						console.log( `  paired ${ result.paired }, heights ${ result.heights.join( ' / ' ) }\n  email only: ${ JSON.stringify( result.unpaired ) }\n  board only: ${ JSON.stringify( result.boardOnly ) }\n  ${ result.diffs.join( '\n  ' ) }` );
					}
					assert.equal( mine.dir, language === 'ar' ? 'rtl' : 'ltr' );
					assert.equal( mine.scroll, width, 'nothing wider than the screen' );
					assert.deepEqual( mine.broken, [] );
					assert.deepEqual( result.diffs, [], 'every paired number matches the board' );
					assert.deepEqual( [ result.unpaired, result.boardOnly ], [ [], [] ], 'the same words as the board' );
					const lower = 0;
					assert.ok( Math.abs( result.heights[ 0 ] + lower - result.heights[ 1 ] ) <= 1 + accepts.slack, `the email is as tall as the frame: ${ result.heights.join( ' / ' ) }` );
				} );
			}
		}
		for ( const facts of [ letter( 'sign-in', 'en' ), letter( 'list', 'ar', { consent: true } ) ] ) {
			await check( `${ engine } ${ facts.kind } ${ facts.language } 600, pictures blocked: nothing wider, the layout holds`, async () => {
				const { context, tab } = await open( browser, render( facts ), 648, 'light', false );
				const mine = await measure( tab, null );
				await context.close();
				assert.equal( mine.scroll, 648 );
				assert.deepEqual( [ mine.band.w, mine.band.h, mine.card.w ], [ 600, 200, 552 ] );
			} );
		}
		// No board draws these emails dark: in dark mode they take the email-dark colours of the shared layout.
		for ( const facts of [ letter( 'reset', 'en' ), letter( 'export-ready', 'ar' ), letter( 'list', 'en' ) ] ) {
			await check( `${ engine } ${ facts.kind } ${ facts.language } dark: the email-dark colours`, async () => {
				const { context, tab } = await open( browser, render( facts ), 648, 'dark' );
				const dark = await tab.evaluate( () => ( { card: getComputedStyle( document.querySelector( '.mz-card' ) ).backgroundColor, scroll: document.documentElement.scrollWidth } ) );
				await context.close();
				assert.equal( dark.card, 'rgb(27, 36, 68)' );
				assert.equal( dark.scroll, 648 );
			} );
		}
		// The written-out link and a long address break inside the card on a 320 screen.
		for ( const language of [ 'en', 'ar' ] ) {
			for ( const facts of [ letter( 'reset', language ), letter( 'list', language, { email: 'abdelrahman.elsharkawy.family.shopping.list@mail-example.com' } ) ] ) {
				await check( `${ engine } ${ facts.kind } ${ language } 320: nothing wider than the screen`, async () => {
					const { context, tab } = await open( browser, render( facts ), 320 );
					const scroll = await tab.evaluate( () => document.documentElement.scrollWidth );
					await context.close();
					assert.equal( scroll, 320 );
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
