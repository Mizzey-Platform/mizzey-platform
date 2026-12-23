/**
 * Database-free checks of the staff emails against board Email-Staff (specs/077-emails-invoice-as-drawn, slice 6b;
 * NOTF-05, NOTF-13): every frame it draws, in English and Arabic at 600 and 375 and in the dark, in Chromium and WebKit.
 *
 * MizzeySite\Emails\StaffMail draws the sample facts of tests/email-inventory.json through the PHP command line, with
 * WordPress stood in for and the plugin's Arabic loaded. The email and the frame are opened in the same browser and
 * measured by the same code from the top of the strip: the strip, body and footer, every block of words (position, size,
 * type, colour), and the box it sits in. Then every staff email, drawn or not, is opened at 600, 375 and 320, as sent,
 * without what Gmail and others drop, in the dark, and with its pictures blocked.
 * Run: node mizzey-site/tests/browser/staff-emails-unit.cjs   (MIZZEY_ENGINES, MIZZEY_SHOTS and MIZZEY_BOARDS as in the others)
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
const LIST = JSON.parse( fs.readFileSync( path.join( SITE, 'tests', 'email-inventory.json' ), 'utf8' ) );

const RENDER = `define('ABSPATH', __DIR__); $site = $argv[1];
$GLOBALS['mz_ar'] = (require $site . '/languages/mizzey-site-ar.l10n.php')['messages'];
function mz_t($t, $c = '') { if ($GLOBALS['mz_lang'] !== 'ar') { return $t; } $f = $GLOBALS['mz_ar'][$c !== '' ? $c . "\\4" . $t : $t] ?? $t; return is_array($f) ? $f[0] : explode("\\0", $f)[0]; }
function __($t, $d = '') { return mz_t($t); } function _x($t, $c, $d = '') { return mz_t($t, $c); }
function _nx($one, $many, $n, $c, $d = '') {
    $f = $GLOBALS['mz_lang'] === 'ar' ? ($GLOBALS['mz_ar'][$c . "\\4" . $one] ?? null) : null;
    if ($f === null) { return $n == 1 ? $one : $many; }
    $f = is_array($f) ? $f : explode("\\0", $f);
    return $f[$n < 3 ? $n : ($n % 100 >= 3 && $n % 100 <= 10 ? 3 : ($n % 100 >= 11 ? 4 : 5))] ?? $f[0];
}
function _n($one, $many, $n, $d = '') { return _nx($one, $many, $n, '', $d); }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); } function esc_attr($t) { return esc_html($t); } function esc_url($t) { return esc_html($t); }
function esc_html__($t, $d = '') { return esc_html(mz_t($t)); } function esc_attr__($t, $d = '') { return esc_html(mz_t($t)); } function esc_html_x($t, $c, $d = '') { return esc_html(mz_t($t, $c)); }
function plugins_url($p) { return 'http://store.test/plugins/' . $p; } function get_option($k, $d = false) { return $d; } function apply_filters($h, $v, ...$a) { return $v; }
function is_email($e) { return filter_var($e, FILTER_VALIDATE_EMAIL); } function number_format_i18n($n, $d = 0) { return number_format((float) $n, $d); }
function wp_strip_all_tags($t) { return trim(strip_tags((string) $t)); }
function wp_date($format, $time) { return $GLOBALS['mz_lang'] === 'ar' ? strtr(gmdate($format, $time), ['December' => 'ديسمبر']) : gmdate($format, $time); }
spl_autoload_register(static function (string $class) use ($site): void { $file = $site . '/src/' . str_replace('\\\\', '/', substr($class, strlen('MizzeySite\\\\'))) . '.php'; if (is_file($file)) { require $file; } });
$out = [];
foreach (json_decode(stream_get_contents(STDIN), true) as $facts) { $GLOBALS['mz_lang'] = $facts['language']; $out[] = \\MizzeySite\\Emails\\StaffMail::html($facts); }
echo json_encode($out);`;

/** A row's value for one language, as test_email_inventory reads the same file. */
const inLanguage = ( value, language ) => {
	if ( Array.isArray( value ) ) {
		return value.map( ( part ) => inLanguage( part, language ) );
	}
	if ( value && typeof value === 'object' ) {
		if ( Object.keys( value ).sort().join() === 'ar,en' ) {
			return value[ language ];
		}
		const { use, ...own } = value;
		return Object.fromEntries( Object.entries( { ...( use ? LIST.facts[ use ] : {} ), ...own } ).map( ( [ key, part ] ) => [ key, inLanguage( part, language ) ] ) );
	}
	return value === '{lang}' ? language : value;
};
const CASES = LIST.emails.filter( ( row ) => row.audience === 'staff' ).flatMap( ( row ) => ( row.draw || [] ).flatMap( ( draw ) => [ 'en', 'ar' ].map( ( language ) => ( { id: row.id, language, facts: inLanguage( draw.html[ 1 ], language ) } ) ) ) );
const render = ( all ) => JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', SITE ], { encoding: 'utf8', input: JSON.stringify( all ), maxBuffer: 1 << 26 } ) );

/** The board's frame => the email it draws. Its language, width and colours are in its name. */
const FRAMES = {
	S1: [ 'new-order-en-600', 'new-order-ar-600', 'new-order-en-375', 'new-order-ar-375', 'new-order-en-600-dark' ],
	S2: [ 'order-cancelled-en-600' ], S3: [ 'payment-failed-en-600', 'payment-failed-ar-375' ], S4: [ 'payment-method-en-600' ],
	S5: [ 'low-stock-en-600', 'low-stock-ar-375' ], S6: [ 'out-of-stock-en-600' ], S7: [ 'backorder-en-375' ],
	S8: [ 'review-en-600', 'review-en-375', 'review-ar-375-dark' ], S9: [ 'erp-waiting-en-375' ], S10: [ 'erp-refused-en-600', 'erp-refused-en-375-dark' ],
	S11: [ 'erp-working-en-600' ], S12: [ 'erp-differences-en-600', 'erp-differences-ar-600', 'erp-differences-en-600-dark' ],
	S14: [ 'security-burst-ar-375' ], S15: [ 'security-summary-en-600', 'security-summary-ar-375' ], S16: [ 'email-test-ar-375' ],
	S18: [ 'data-request-en-600' ], S21: [ 'report-ready-en-375' ],
};

/** Neutral words for the board's, and the ERP screen's own button names: decided in the spec (S6-6). */
const WORDS = [
	[ 'طلب جديد من مريم حسن: 4 منتجات.', 'طلبت مريم حسن 4 منتجات.' ],
	[ 'تقييم من مريم للمنتج «عطر الشعر أمبر شورز، 50 مل».', 'كتبت مريم تقييمًا للمنتج «عطر الشعر أمبر شورز، 50 مل».' ],
	[ 'Discard (never sent)', 'Discard' ],
];
const reworded = ( text ) => WORDS.reduce( ( all, [ ours, board ] ) => all.replace( ours, board ), text );

async function open( browser, body, width, colorScheme = 'light', images = true ) {
	const context = await browser.newContext( { viewport: { width, height: 900 }, colorScheme } );
	await context.route( '**/*', async ( route ) => {
		const url = new URL( route.request().url() );
		if ( url.origin === ORIGIN && url.pathname === '/email' ) {
			return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body } );
		}
		const file = path.join( SITE, url.pathname.replace( /^\/plugins\/(mizzey-site\/)?/, '' ) );
		return url.origin === ORIGIN && images && fs.existsSync( file ) && fs.statSync( file ).isFile() ? route.fulfill( { status: 200, contentType: 'image/png', body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
	} );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/email' );
	return { context, tab };
}

/** The strip, the body, the footer and every block of words, from the strip's corner. The board and the email alike. */
const measure = ( tab, frame ) => tab.evaluate( ( name ) => {
	const cs = ( el ) => getComputedStyle( el );
	const column = name && document.querySelector( `[data-shot="staff-${ name }"] div[lang]` );
	const [ strip, body, foot ] = name ? [ ...column.children ] : [ '.mz-strip', '.mz-sin', '.mz-sfoot' ].map( ( one ) => document.querySelector( one ) );
	const o = strip.getBoundingClientRect();
	const box = ( el ) => {
		const r = el.getBoundingClientRect();
		return { x: Math.round( r.left - o.left ), y: Math.round( r.top - o.top ), w: Math.round( r.width ), h: Math.round( r.height ) };
	};
	const side = ( el ) => ( { ...box( el ), fill: cs( el ).backgroundColor, line: cs( el ).borderLeftWidth + ' ' + cs( el ).borderLeftColor } );
	const filled = ( el ) => cs( el ).backgroundColor !== 'rgba(0, 0, 0, 0)';
	const blocks = [];
	for ( const part of [ strip, body, foot ] ) {
		const walker = document.createTreeWalker( part, NodeFilter.SHOW_TEXT );
		for ( let node = walker.nextNode(); node; node = walker.nextNode() ) {
			let block = node.parentElement;
			while ( block !== part && cs( block ).display === 'inline' ) {
				block = block.parentElement;
			}
			if ( node.textContent.trim() !== '' && ! blocks.includes( block ) && block.getClientRects().length ) {
				blocks.push( block );
			}
		}
	}
	return {
		dir: document.documentElement.dir, scroll: document.documentElement.scrollWidth, page: cs( document.querySelector( '.mz-page' ) || document.body ).backgroundColor,
		left: Math.round( o.left ), strip: { ...box( strip ), fill: cs( strip ).backgroundColor, gradient: cs( strip ).backgroundImage }, body: side( body ), foot: { ...side( foot ), radius: cs( foot ).borderBottomLeftRadius },
		logo: ( ( { width, height, left, top } ) => [ width, height, left - o.left, top - o.top ].map( Math.round ) )( strip.querySelector( 'img' ).getBoundingClientRect() ),
		blocks: blocks.map( ( el ) => {
			const range = document.createRange();
			range.selectNodeContents( el );
			const r = range.getBoundingClientRect();
			let holder = el;
			while ( ! filled( holder ) && ! [ strip, body, foot ].includes( holder ) ) {
				holder = holder.parentElement;
			}
			// The type of the first words in it: a table cell may only hold them.
			const first = document.createTreeWalker( el, NodeFilter.SHOW_TEXT );
			let words = first.nextNode();
			while ( words && words.textContent.trim() === '' ) {
				words = first.nextNode();
			}
			const s = cs( words.parentElement );
			const inside = ! [ strip, body, foot ].includes( holder );
			return {
				text: el.textContent.replace( /[\u200b\u200c\u2060]/g, '' ).replace( /\s+/g, ' ' ).trim(),
				x: Math.round( r.left - o.left ), y: Math.round( r.top - o.top ), w: Math.round( r.width ), h: Math.round( r.height ),
				type: [ s.fontSize, s.lineHeight, s.fontWeight, s.letterSpacing === 'normal' ? '0px' : s.letterSpacing, s.color, s.fontFamily.split( ',' )[ 0 ].replace( /"/g, '' ) ].join( ' ' ),
				holder: inside ? { ...box( holder ), look: [ cs( holder ).backgroundColor, cs( holder ).borderTopLeftRadius, cs( holder ).borderTopRightRadius ].join( ' ' ) } : null,
				rule: [ strip, body, foot ].includes( el ) || cs( el ).borderBottomWidth === '0px' ? '' : cs( el ).borderBottomWidth + ' ' + cs( el ).borderBottomColor,
			};
		} ),
	};
}, frame );

/** Every number and word of the email that is not the board's, one pixel allowed. */
function differences( mine, board ) {
	const found = [];
	const same = ( label, a, b ) => {
		for ( const key of Object.keys( b ) ) {
			if ( b[ key ] && typeof b[ key ] === 'object' && a[ key ] && typeof a[ key ] === 'object' ) {
				same( `${ label } ${ key }`, a[ key ], b[ key ] );
			} else if ( typeof b[ key ] === 'number' && typeof a[ key ] === 'number' ? Math.abs( a[ key ] - b[ key ] ) > 1 : a[ key ] !== b[ key ] ) {
				found.push( `${ label } ${ key }: email ${ JSON.stringify( a[ key ] ) }, board ${ JSON.stringify( b[ key ] ) }` );
			}
		}
	};
	// The board's strip is the gradient alone; ours also names a colour for the programs that drop it, checked below.
	delete board.strip.fill;
	for ( const part of [ 'strip', 'body', 'foot', 'logo' ] ) {
		same( part, mine[ part ], board[ part ] );
	}
	const words = ( m, change ) => m.blocks.map( ( { text } ) => change( text ) );
	assert.deepEqual( words( mine, reworded ), words( board, ( text ) => text ), 'the words of the board, in its order' );
	mine.blocks.forEach( ( block, index ) => {
		const { text, ...numbers } = board.blocks[ index ];
		// Other words are another width; where they start and what they look like is still the board's.
		if ( text !== block.text ) {
			delete numbers.w;
			delete numbers.x;
		}
		same( `"${ text.slice( 0, 30 ) }"`, block, numbers );
	} );
	return found;
}

/** What Gmail and other programs drop: the style block, and inline position, overflow, flex, grid and gradients. */
const DROPPED = /^(position|top|left|right|bottom|overflow|z-index|transform|float|flex[a-z-]*|grid[a-z-]*|background-image)\s*:/i;
const stripped = ( html ) => html.replace( /<style[\s\S]*?<\/style>/gi, '' ).replace( / style="([^"]*)"/g, ( all, css ) => ` style="${ css.split( ';' ).filter( ( rule ) => ! DROPPED.test( rule.trim() ) && ! /gradient\(/.test( rule ) ).join( ';' ) }"` );

const failures = [];
let passed = 0;
async function check( name, run ) {
	try {
		await run();
		passed++;
		console.log( `ok - ${ name }` );
	} catch ( error ) {
		failures.push( name );
		console.log( `not ok - ${ name }\n  ${ String( error.message ).split( '\n' ).join( '\n  ' ) }` );
	}
}

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'skip - Playwright is not installed' );
		return;
	}
	const drawn = render( CASES.map( ( { facts } ) => facts ) );
	const html = ( id, language ) => drawn[ CASES.findIndex( ( one ) => one.id === id && one.language === language ) ];
	await check( 'no position, overflow, flex, grid, float or negative margin in any staff email', () => {
		for ( const one of drawn ) {
			assert.ok( ! /[^-]position\s*:|overflow\s*:|float\s*:|display\s*:\s*(flex|grid|inline-flex)|margin[a-z-]*\s*:[^;"]*-\d/i.test( one ) );
		}
	} );
	// A name and a code from the ERP with no place to break, and long words in a review.
	const long = inLanguage( LIST.emails.find( ( row ) => row.id === 'S1' ).draw[ 0 ].html[ 1 ], 'en' );
	const [ endless ] = render( [ { ...long, items: long.items.map( ( item ) => ( { ...item, name: 'W'.repeat( 60 ), sku: 'M'.repeat( 40 ) } ) ) } ] );
	for ( const engine of ( process.env.MIZZEY_ENGINES || 'chromium,webkit' ).split( ',' ) ) {
		const browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : { headless: true } );
		if ( BOARDS === '' ) {
			console.log( 'skip - the board is not on this machine' );
		} else {
			const context = await browser.newContext( { viewport: { width: 2340, height: 900 } } );
			await context.route( '**/*', ( route ) => ( route.request().url() === ORIGIN + '/board' ? route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: fs.readFileSync( path.join( BOARDS, 'Email-Staff.dc.html' ) ) } ) : route.fulfill( { status: 404, body: '' } ) ) );
			const board = await context.newPage();
			await board.goto( ORIGIN + '/board' );
			// The page the frames are laid out on balances headings; a mail program does not.
			await board.addStyleTag( { content: 'h1{text-wrap:wrap !important}' } );
			for ( const [ id, frames ] of Object.entries( FRAMES ) ) {
				for ( const frame of frames ) {
					await check( `${ engine } ${ frame }: as the board draws it`, async () => {
						const [ , language, size, dark ] = frame.match( /-(en|ar)-(\d+)(-dark)?$/ );
						const { context: mail, tab } = await open( browser, html( id, language ), size === '600' ? 648 : 375, dark ? 'dark' : 'light' );
						const mine = await measure( tab );
						if ( process.env.MIZZEY_SHOTS ) {
							await tab.screenshot( { path: path.join( process.env.MIZZEY_SHOTS, `staff-${ engine }-${ frame }.png` ), fullPage: true } );
						}
						await mail.close();
						assert.deepEqual( differences( mine, await measure( board, frame ) ), [] );
					} );
				}
			}
			await context.close();
		}
		await check( `${ engine } a product name of one endless word stays inside its column at 320`, async () => {
			const { context, tab } = await open( browser, endless, 320 );
			const { scroll, foot } = await measure( tab );
			await context.close();
			assert.deepEqual( [ scroll, foot.w ], [ 320, 296 ] );
		} );
		for ( const [ how, change, scheme, images ] of [ [ 'as sent', ( one ) => one, 'light', true ], [ 'without what Gmail drops', stripped, 'light', true ], [ 'dark, pictures blocked', ( one ) => one, 'dark', false ] ] ) {
			for ( const [ width, x, w ] of [ [ 648, 48, 552 ], [ 375, 12, 351 ], [ 320, 12, 296 ] ] ) {
				await check( `${ engine } every staff email, both languages, ${ width }, ${ how }: one column, nothing wider, a button a thumb can hit`, async () => {
					const { context, tab } = await open( browser, '<!DOCTYPE html>', width, scheme, images );
					for ( const [ index, { id, language } ] of CASES.entries() ) {
						await tab.setContent( change( drawn[ index ] ), { waitUntil: 'load' } );
						const m = await measure( tab );
						const wide = await tab.evaluate( () => [ ...document.querySelectorAll( '.mz-sin *' ) ].filter( ( el ) => el.getBoundingClientRect().right > document.querySelector( '.mz-sin' ).getBoundingClientRect().right || el.getBoundingClientRect().left < document.querySelector( '.mz-sin' ).getBoundingClientRect().left ).length );
						const button = await tab.evaluate( () => ( ( a ) => a && Math.round( a.getBoundingClientRect().height ) )( document.querySelector( '.mz-btn' ) ) );
						const label = `${ id } ${ language }`;
						assert.equal( m.dir, language === 'ar' ? 'rtl' : 'ltr', label );
						assert.deepEqual( [ m.scroll, wide ], [ width, 0 ], `${ label }: nothing wider than its place` );
						assert.deepEqual( [ m.left, m.strip.w, m.body.x, m.body.w, m.foot.x, m.foot.w ], [ x, w, 0, w, 0, w ], label );
						assert.deepEqual( [ m.strip.h, m.body.y, m.foot.y ], [ 65, 65, m.body.y + m.body.h ], `${ label }: no gap and no overlap` );
						assert.equal( m.strip.fill, 'rgb(38, 59, 115)', label );
						assert.ok( button === null || button >= 44, `${ label }: ${ button }` );
						assert.equal( m.body.fill, scheme === 'dark' ? 'rgb(27, 36, 68)' : 'rgb(255, 255, 255)', label );
					}
					await context.close();
				} );
			}
		}
		await browser.close();
	}
	console.log( `\n${ passed } ok, ${ failures.length } failed${ failures.length ? ': ' + failures.join( '; ' ) : '' }` );
	process.exitCode = failures.length ? 1 : 0;
} )();
