/**
 * Database-free checks of the Order confirmed email against board C1-Email and, where they differ, Emails-Main (frames
 * Order confirmed EN and AR at 600 and 375, and Dark mode as mail apps show it, EN 600). MizzeySite\Emails\OrderConfirmed draws a made-up order through
 * the PHP command line (WordPress functions stubbed, the plugin's Arabic translations loaded), the HTML is served on a
 * made-up address with the email pictures, and Chromium and WebKit measure it as a mail app at 648 (the 600 column with
 * the page's 24 on each side) and 375 wide would show it, light and dark. specs/077-emails-invoice-as-drawn, slice 1.
 * Run: node mizzey-site/tests/browser/order-confirmed-email-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, REPO } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const SITE = path.join( REPO, 'mizzey-site' );

const RENDER = `namespace { define('ABSPATH', __DIR__); $site = $argv[1]; $GLOBALS['mz_lang'] = $argv[2];
$GLOBALS['mz_ar'] = (require $site . '/languages/mizzey-site-ar.l10n.php')['messages'];
function mz_t($t, $c = '') { if ($GLOBALS['mz_lang'] !== 'ar') { return $t; } $f = $GLOBALS['mz_ar'][$c !== '' ? $c . "\\4" . $t : $t] ?? $t; return is_array($f) ? $f[0] : explode("\\0", $f)[0]; }
function __($t, $d = '') { return mz_t($t); } function _x($t, $c, $d = '') { return mz_t($t, $c); }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); } function esc_attr($t) { return esc_html($t); } function esc_url($t) { return esc_html($t); }
function esc_html__($t, $d = '') { return esc_html(mz_t($t)); } function esc_attr__($t, $d = '') { return esc_html(mz_t($t)); } function esc_html_x($t, $c, $d = '') { return esc_html(mz_t($t, $c)); }
function plugins_url($p) { return 'http://store.test/plugins/' . $p; } function get_option($k, $d = false) { return $d; } function get_page_by_path($p) { return null; }
function apply_filters($h, $v) { return $v; } function wp_strip_all_tags($t) { return strip_tags((string) $t); } }
namespace MizzeySite\\Storefront { final class ContactLinks { public static function whatsappUrl(string $l): string { return 'https://wa.me/201000000000'; } } final class ProductPage { public const RETURNS_PAGE = 'x'; } }
namespace { require $site . '/src/Emails/Layout.php'; require $site . '/src/Emails/OrderConfirmed.php';
echo \\MizzeySite\\Emails\\OrderConfirmed::html(json_decode($argv[3], true)); }`;

const picture = 'http://store.test/plugins/mizzey-site/assets/email/logo-footer.png';
const order = ( language ) => ( {
	language, first_name: language === 'ar' ? 'مريم' : 'Mariam', number: 'MZ-10482', date: language === 'ar' ? '22 نوفمبر 2026' : '22 November 2026',
	currency: language === 'ar' ? 'ج.م' : 'EGP', decimals: 0,
	items: [
		{ name: 'Peach Perfect Creatine Monohydrate Powder with Collagen and BCAAs', options: '24 oz, Unflavoured', quantity: 1, amount: 5640, image: picture },
		{ name: 'MySweetSmile Toothpaste with Strawberry Flavour', options: '72 strips', quantity: 2, amount: 3500, image: picture },
		{ name: 'LOKDLAWEN Beard Grooming Care Kit', options: '0.65 oz stick', quantity: 1, amount: 1400, image: picture },
	],
	subtotal: 10770, saved: 230, discounts: [], delivery: 0, fees: [], total: 10540,
	address: { name: 'Mariam Hassan', lines: [ '12 Nile Street, floor 3, apartment 8', 'Sheikh Zayed, Giza' ], phone: '+20 100 000 0000' },
	payment: 'cod', method_title: 'Cash on delivery', delivery_lines: [ 'Standard delivery, 2 to 4 days' ],
	track: 'http://store.test/track-your-order/', view: 'http://store.test/my-account/view-order/77/',
} );
const render = ( language ) => execFileSync( 'php', [ '-r', RENDER, '--', SITE, language, JSON.stringify( order( language ) ) ], { encoding: 'utf8' } );

async function open( browser, body, width, colorScheme = 'light', images = true ) {
	const context = await browser.newContext( { viewport: { width, height: 900 }, colorScheme } );
	await context.route( '**/*', async ( route ) => {
		const url = new URL( route.request().url() );
		if ( url.origin !== ORIGIN ) {
			return route.abort();
		}
		if ( url.pathname.startsWith( '/plugins/mizzey-site/' ) && ! images ) {
			return route.fulfill( { status: 404, body: '' } );
		}
		if ( url.pathname.startsWith( '/plugins/mizzey-site/' ) ) {
			const file = path.join( SITE, url.pathname.replace( /^\/plugins\/mizzey-site\//, '' ) );
			return fs.existsSync( file ) ? route.fulfill( { status: 200, contentType: 'image/png', body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
		}
		return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body } );
	} );
	const tab = await context.newPage();
	await tab.goto( ORIGIN + '/email' );
	return { context, tab };
}

/** The drawn parts' boxes and styles, in whole pixels. */
const measure = ( tab ) => tab.evaluate( () => {
	const box = ( el ) => {
		const r = el.getBoundingClientRect();
		return { x: Math.round( r.left ), y: Math.round( r.top ), w: Math.round( r.width ), h: Math.round( r.height ), right: Math.round( r.right ), bottom: Math.round( r.bottom ) };
	};
	const style = ( el ) => getComputedStyle( el );
	const card = document.querySelector( '.mz-in' );
	const h1 = document.querySelector( 'h1' );
	const button = document.querySelector( '.mz-btn' );
	const boxes = [ ...document.querySelectorAll( '.mz-col > div, .mz-col2 > div' ) ];
	const steps = [ ...document.querySelectorAll( '.mz-step' ) ];
	const firstItem = document.querySelector( '.mz-bd tr' );
	const cells = firstItem ? [ ...firstItem.children ] : [];
	const track = document.querySelector( '.mz-track' );
	const shown = ( el ) => el && getComputedStyle( el ).display !== 'none';
	const marks = steps.map( ( step ) => [ ...step.querySelectorAll( 'span' ) ].find( ( el ) => el.getBoundingClientRect().width >= 18 && el.getBoundingClientRect().width <= 26 ) );
	const footLogo = [ ...document.querySelectorAll( '.mz-foot img' ) ].find( shown );
	const chips = [ ...document.querySelectorAll( '.mz-chip' ) ];
	const van = document.querySelector( '.mz-track img' );
	const stripLogo = document.querySelector( '.mz-strip img' );
	return {
		scroll: document.documentElement.scrollWidth,
		strip: box( document.querySelector( '.mz-strip' ) ), foot: box( document.querySelector( '.mz-foot' ) ),
		card: box( card ), cardBg: style( card ).backgroundColor,
		inner: style( document.querySelector( '.mz-in' ) ).padding,
		h1: { ...box( h1 ), size: style( h1 ).fontSize, line: style( h1 ).lineHeight, colour: style( h1 ).color, lines: h1.querySelectorAll( 'br' ).length + 1 },
		button: { ...box( button ), padding: style( button ).padding, bg: style( button ).backgroundColor, size: style( button ).fontSize },
		boxes: boxes.map( box ), boxRadius: boxes.map( ( el ) => style( el ).borderRadius ),
		total: style( document.querySelector( '.mz-total' ) ).borderRadius,
		steps: steps.map( box ),
		track: track ? box( track ) : null,
		marks: marks.map( ( el ) => ( el ? { ...box( el ), bg: style( el ).backgroundColor, ring: style( el ).borderTopColor + ' ' + style( el ).borderTopWidth, imgs: el.querySelectorAll( 'img' ).length } : null ) ),
		stepImages: steps.map( ( step ) => [ ...step.querySelectorAll( 'img' ) ].filter( shown ).length ),
		name: cells.length > 1 ? box( cells[ 1 ].firstElementChild ) : null,
		pictureImg: cells.length ? box( cells[ 0 ].querySelector( 'img' ) ) : null,
		footLogo: footLogo ? { ...box( footLogo ), src: footLogo.getAttribute( 'src' ).split( '/' ).pop(), bg: style( footLogo ).backgroundColor, pad: style( footLogo ).padding } : null,
		chips: chips.map( ( el ) => ( { ...box( el ), radius: style( el ).borderRadius, bg: style( el ).backgroundColor, src: el.getAttribute( 'src' ).split( '/' ).pop() } ) ),
		promiseImages: [ ...document.querySelectorAll( '.mz-in > table:last-child img' ) ].filter( shown ).map( ( el ) => ( { src: el.getAttribute( 'src' ).split( '/' ).pop(), bg: style( el ).backgroundColor } ) ),
		amounts: [ ...document.querySelectorAll( '.mz-amt' ) ].map( ( el ) => style( el ).color ),
		van: van ? box( van ) : null,
		stripLogo: stripLogo ? { ...box( stripLogo ), colour: style( stripLogo ).color, font: style( stripLogo ).fontFamily } : null,
		pictures: cells.length ? box( cells[ 0 ].firstElementChild ) : null, pictureTop: cells.length ? Math.round( cells[ 0 ].firstElementChild.getBoundingClientRect().top - cells[ 0 ].getBoundingClientRect().top ) : null, amount: cells.length ? box( cells[ cells.length - 1 ] ) : null,
		broken: [ ...document.images ].filter( ( img ) => ! img.complete || img.naturalWidth === 0 ).map( ( img ) => img.src ),
		dir: document.documentElement.dir,
	};
} );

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

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'skip - Playwright is not installed' );
		return;
	}
	const html = { en: render( 'en' ), ar: render( 'ar' ) };
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		let browser;
		try {
			browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : { headless: true } );
		} catch ( error ) {
			failures.push( `${ engine } launch` );
			console.log( `not ok - ${ engine } launch\n  ${ error.message.split( '\n' )[ 0 ] }` );
			continue;
		}
		for ( const language of [ 'en', 'ar' ] ) {
			await check( `${ engine } ${ language } 600: the strip 86 high, the body right under it, the footer under that, all 552, heading 30/38 on two lines, the boxes side by side`, async () => {
				const { context, tab } = await open( browser, html[ language ], 648 );
				const m = await measure( tab );
				await context.close();
				assert.equal( m.dir, language === 'ar' ? 'rtl' : 'ltr' );
				assert.equal( m.scroll, 648 );
				assert.deepEqual( [ m.strip.x, m.strip.y, m.strip.w, m.strip.h ], [ 48, 24, 552, 86 ] );
				assert.deepEqual( [ m.card.x, m.card.w, m.card.y - m.strip.bottom ], [ 48, 552, 0 ] );
				assert.deepEqual( [ m.foot.x, m.foot.w, m.foot.y - m.card.bottom ], [ 48, 552, 0 ] );
				assert.equal( m.inner, '32px 39px' );
				assert.deepEqual( [ m.h1.size, m.h1.line, m.h1.lines, m.h1.h ], [ '30px', '38px', 2, 76 ] );
				assert.deepEqual( [ m.button.padding, m.button.size, m.button.h ], [ '14px 24px', '16px', 52 ] );
				assert.equal( m.boxes.length, 2 );
				assert.equal( m.boxes[ 0 ].y, m.boxes[ 1 ].y, 'the two boxes share a row' );
				assert.equal( Math.abs( m.boxes[ 0 ].right - m.boxes[ 1 ].x ) === 16 || Math.abs( m.boxes[ 1 ].right - m.boxes[ 0 ].x ) === 16, true, 'a 16 gap between the boxes' );
				assert.deepEqual( m.boxRadius, [ '16px', '16px' ] );
				assert.equal( m.total, '20px' );
				assert.equal( m.steps.length, 4 );
				assert.ok( m.steps.every( ( s ) => Math.abs( s.w - m.steps[ 0 ].w ) <= 1 ), 'four equal steps' );
				assert.deepEqual( [ m.pictures.w, m.pictures.h, m.pictureTop ], [ 64, 64, 13 ], 'the 64 picture box, its 1 px line included, 12 under the row line' );
				assert.deepEqual( [ Math.abs( m.pictureImg.x - m.pictures.x ) === 8 || Math.abs( m.pictureImg.right - m.pictures.right ) === 8, m.pictureImg.y - m.pictures.y ], [ true, 9 ], 'the 48 picture 8 in and 9 down, as drawn' );
				if ( language === 'en' ) {
					assert.equal( m.name.x, 164, 'the name column starts at 164 (Emails-Main)' );
				}
				// The boards leave the gap under the van to the line's fallback font: 6 px in Inter, 4 in the Arabic Tahoma (077 slice 2).
				assert.equal( m.track.h, language === 'ar' ? 73 : 75, 'the progress row is 75 tall, 73 in Arabic' );
				assert.deepEqual( m.marks.map( ( mark ) => [ mark.w, mark.h ] ), [ [ 24, 24 ], [ 20, 20 ], [ 20, 20 ], [ 20, 20 ] ], 'a 24 mark reached, 20 rings not reached' );
				assert.equal( m.marks[ 0 ].bg, 'rgb(38, 59, 115)' );
				assert.deepEqual( m.marks.slice( 1 ).map( ( mark ) => [ mark.ring, mark.imgs ] ), Array( 3 ).fill( [ 'rgb(123, 132, 160) 2px', 0 ] ), 'hollow 2 px Indigo 300 rings, nothing inside' );
				assert.deepEqual( m.marks.map( ( mark ) => mark.y - m.track.y ), language === 'ar' ? [ 27, 26, 26, 26 ] : [ 29, 28, 28, 28 ], 'the marks across the line (39 to 41 down), 29 and 28 down as drawn' );
				assert.deepEqual( m.stepImages, [ 2, 0, 0, 0 ], 'the van and the white check only' );
				if ( language === 'ar' ) {
					assert.ok( m.amount.x < m.pictures.x, 'Arabic: the amount on the left, the picture on the right' );
				} else {
					assert.ok( m.amount.x > m.pictures.x, 'English: the picture on the left, the amount on the right' );
				}
				assert.deepEqual( m.broken, [] );
			} );
			await check( `${ engine } ${ language } 375: the strip 86 high, the body and the footer under it, all 351, padding 23, heading 25/32, the boxes stacked 12 apart`, async () => {
				const { context, tab } = await open( browser, html[ language ], 375 );
				const m = await measure( tab );
				await context.close();
				assert.equal( m.scroll, 375, 'nothing wider than the screen' );
				assert.deepEqual( [ m.strip.x, m.strip.w, m.strip.h ], [ 12, 351, 86 ] );
				assert.deepEqual( [ m.card.x, m.card.w, m.card.y - m.strip.bottom ], [ 12, 351, 0 ] );
				assert.deepEqual( [ m.foot.x, m.foot.w, m.foot.y - m.card.bottom ], [ 12, 351, 0 ] );
				assert.equal( m.inner, '24px 23px 32px' );
				assert.deepEqual( [ m.h1.size, m.h1.line ], [ '25px', '32px' ] );
				assert.equal( m.boxes.length, 2 );
				assert.equal( m.boxes[ 1 ].y - m.boxes[ 0 ].bottom, 12 );
				assert.deepEqual( [ m.boxes[ 0 ].w, m.boxes[ 1 ].w ], [ 303, 303 ] );
				if ( language === 'en' ) {
					assert.equal( m.name.x, 112, 'the name column starts at 112 (Emails-Main)' );
				}
			} );
		}
		await check( `${ engine } en dark: as Emails-Main's dark frame draws it, the email-dark tokens: card and footer #1B2444, heading Indigo 50, button #4A66B8`, async () => {
			const { context, tab } = await open( browser, html.en, 648, 'dark' );
			const m = await measure( tab );
			await context.close();
			assert.equal( m.cardBg, 'rgb(27, 36, 68)' );
			assert.equal( m.h1.colour, 'rgb(238, 241, 250)' );
			assert.equal( m.button.bg, 'rgb(74, 102, 184)' );
			assert.deepEqual( m.footLogo && [ m.footLogo.src, m.footLogo.w, m.footLogo.h, m.footLogo.bg, m.footLogo.pad ], [ 'logo-white.png', 140, 47, 'rgba(0, 0, 0, 0)', '0px' ], 'the White logo in the footer, 140 wide, no chip' );
			assert.deepEqual( m.chips.map( ( c ) => [ c.src, c.w, c.h, c.radius, c.bg ] ), [ [ 'promise-van.png', 48, 21, '6px', 'rgb(255, 255, 255)' ] ], 'only the van on a chip, 48 by 21, radius 6' );
			assert.deepEqual( m.promiseImages.filter( ( p ) => ! p.src.startsWith( 'promise-van' ) ), [ { src: 'promise-authentic-dark.png', bg: 'rgba(0, 0, 0, 0)' }, { src: 'promise-returns-dark.png', bg: 'rgba(0, 0, 0, 0)' } ], 'authentic and returns plain, in their dark colours' );
			assert.ok( m.amounts.length > 0 && m.amounts.every( ( c ) => c === 'rgb(174, 188, 240)' ), 'amounts in the board\'s dark link colour, #AEBCF0' );
			assert.deepEqual( m.broken, [] );
		} );
		await check( `${ engine } en, pictures blocked: the van's words stay in 48 by 23, the logo's in White`, async () => {
			const { context, tab } = await open( browser, html.en, 648, 'light', false );
			const m = await measure( tab );
			await context.close();
			assert.deepEqual( [ m.van.w, m.van.h ], [ 48, 23 ] );
			assert.equal( m.stripLogo.colour, 'rgb(255, 255, 255)' );
			assert.match( m.stripLogo.font, /^Inter/ );
			assert.equal( m.track.h, 75, 'the row keeps its height' );
		} );
		await browser.close();
	}
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed: ${ failures.join( '; ' ) }` );
		process.exitCode = 1;
	}
} )();
