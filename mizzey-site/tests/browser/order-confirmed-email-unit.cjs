/**
 * Database-free checks of the Order confirmed email against board C1-Email and, where they differ, Emails-Main (frames
 * Order confirmed EN and AR at 600 and 375, and Dark mode as mail apps show it, EN 600). MizzeySite\Emails\OrderConfirmed draws a made-up order through
 * the PHP command line (WordPress functions stubbed, the plugin's Arabic translations loaded), the HTML is served on a
 * made-up address with the email pictures, and Chromium and WebKit measure it as a mail app at 648 (the 600 column with
 * the page's 24 on each side) and 375 wide would show it, light and dark. specs/077-emails-invoice-as-drawn, slice 1.
 * Slice 6: Order confirmed, Delivered and the lowered cash order with real long names, options, address and amounts, as
 * the Gmail apps show them: with the style block but without what Gmail removes, and with no style block at all.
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
function apply_filters($h, $v) { return $v; } function add_filter(...$a) {} function add_action(...$a) {} function wp_strip_all_tags($t) { return strip_tags((string) $t); } }
namespace MizzeySite\\Storefront { final class ContactLinks { public static function whatsappUrl(string $l): string { return 'https://wa.me/201000000000'; } } final class ProductPage { public const RETURNS_PAGE = 'x'; } }
namespace { require $site . '/src/Emails/Layout.php'; require $site . '/src/Emails/OrderConfirmed.php'; require $site . '/src/Emails/OrderUpdates.php';
$f = json_decode($argv[3], true); echo isset($f['kind']) ? \\MizzeySite\\Emails\\OrderUpdates::html($f) : \\MizzeySite\\Emails\\OrderConfirmed::html($f); }`;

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
const render = ( language, facts = order( language ) ) => execFileSync( 'php', [ '-r', RENDER, '--', SITE, language, JSON.stringify( facts ) ], { encoding: 'utf8' } );

/** Real product names of the store's length, a long address with one unbroken word, amounts with piastres. */
const LONG = {
	en: {
		names: [ 'Vital Proteins Collagen Peptides Powder, Pasture Raised, Grass Fed, Unflavored, Promotes Hair, Nail, Skin, Bone and Joint Health, Zero Sugar, Paleo and Keto Friendly, Dairy and Gluten Free, 24 Ounces Tub', 'Listerine Pocketpaks Breath Strips Kills Bad Breath Germs, Cool Mint Flavor, Model LSTR-PKT-COOLMINT-72CT-X3-2026EDITION/INTL, 24-Strip Pack, 3 Pack', 'Aquaphor Healing Balm Stick, Skin Protectant with Avocado Oil and Shea Butter, For Dry Chapped Skin, Fragrance Free' ],
		options: [ '24 Ounce (Pack of 1), Unflavoured, Subscribe size', '72 strips', '' ], discount: 'Discount code WELCOME10 (10%)', fee: 'Cash on delivery fee',
		delivery: 'Standard delivery to remote areas, 5 to 9 working days', name: 'Mariam Abdelrahman Hassan El-Sayed Mohamed',
		lines: [ 'Building 12B, Sample Compound Phase 3, Gate 4, behind the Sample International School and next to the pharmacy', 'Floor 13, apartment 1308, intercom 77', 'Landmark: mariam.hassan.long.address@example-landmark.test' ],
	},
	ar: {
		names: [ 'فايتال بروتينز بودرة كولاجين ببتيد من أبقار المراعي التي تتغذى على العشب، بدون نكهة، لدعم صحة الشعر والأظافر والبشرة والعظام والمفاصل، خالٍ من السكر والألبان والجلوتين', 'ليسترين بوكت باكس شرائح إنعاش النفس تقضي على جراثيم رائحة الفم، بنكهة النعناع المنعش، موديل LSTR-PKT-COOLMINT-72CT-X3-2026EDITION/INTL، عبوة من 24 شريحة', 'أكوافور إصبع بلسم مرطب واقٍ للبشرة بزيت الأفوكادو وزبدة الشيا، للبشرة الجافة والمتشققة، خالٍ من العطور' ],
		options: [ '24 أونصة (عبوة واحدة)، بدون نكهة، حجم الاشتراك', '72 شريحة', '' ], discount: 'كود الخصم WELCOME10 (10%)', fee: 'رسوم الدفع عند الاستلام',
		delivery: 'توصيل عادي للمناطق البعيدة، من 5 إلى 9 أيام عمل', name: 'مريم عبد الرحمن حسن السيد محمد',
		lines: [ 'مبنى 12 ب، كمبوند تجريبي المرحلة الثالثة، بوابة 4، خلف المدرسة الدولية التجريبية وبجوار الصيدلية', 'الدور 13، شقة 1308، إنتركم 77', 'علامة مميزة: mariam.hassan.long.address@example-landmark.test' ],
	},
};
const longOrder = ( language, changes = {} ) => {
	const t = LONG[ language ];
	return {
		...order( language ), decimals: 2,
		items: t.names.map( ( name, i ) => ( { name, options: t.options[ i ], quantity: [ 12, 2, 1 ][ i ], amount: [ 62400.5, 940, 1500 ][ i ], image: i === 1 ? '' : picture } ) ),
		subtotal: 65215.5, saved: 1375.25, discounts: [ [ t.discount, 6384.03 ] ], delivery: 65, fees: [ [ t.fee, 25 ] ], total: 57546.22,
		address: { name: t.name, lines: t.lines, phone: '+20 100 000 0000' }, delivery_lines: [ t.delivery ], ...changes,
	};
};
const LONG_EMAILS = {
	'order confirmed': ( l ) => longOrder( l ),
	delivered: ( l ) => longOrder( l, { kind: 'delivered', delivered_date: l === 'ar' ? '27 نوفمبر 2026' : '27 November 2026', reviews: LONG[ l ].names.map( ( name, i ) => ( { name, url: `http://store.test/product/${ i }/#reviews`, image: i === 1 ? '' : picture } ) ) } ),
	'cash order updated': ( l ) => longOrder( l, { kind: 'refunded', unpaid: true, refunded: 940, net: null, partial: true, reference: '', refunds: [ { date: l === 'ar' ? '2 ديسمبر 2026' : '2 December 2026', amount: 940 } ], owed: 6700 } ),
};

/** The rules the Gmail apps remove, inline and in the style block: negative margins, position, overflow, background pictures. */
const DROPPED = /^(position|top|left|right|bottom|z-index|overflow(-x|-y)?|background-image|float|transform)\s*:|^background\s*:.*(url|gradient)\(|^margin[a-z-]*\s*:[^;]*-\d/i;
const kept = ( rule ) => rule.trim() !== '' && ! DROPPED.test( rule.trim() );
const inlineKept = ( body ) => body.replace( / style="([^"]*)"/g, ( all, css ) => ` style="${ css.split( ';' ).filter( kept ).join( ';' ) }"` );
/** The two Gmail forms on a phone; both add a margin of 16 on each side of the email. */
const margin = ( body ) => body.replace( /(<body[^>]*>)/i, '$1<div style="margin:0 16px;">' ).replace( /<\/body>/i, '</div></body>' );
const GMAIL = {
	'Gmail, the style block kept': ( body ) => margin( inlineKept( body ).replace( /<style>([\s\S]*?)<\/style>/gi, ( all, css ) => `<style>${ css.replace( /([{;])\s*([a-z-]+\s*:[^;{}]+)(?=[;}])/gi, ( rule, lead, text ) => ( kept( text ) ? rule : lead ) ) }</style>` ) ),
	'Gmail, no style block': ( body ) => margin( inlineKept( body ).replace( /<style>[\s\S]*?<\/style>/gi, '' ) ),
};

/** What a long email must keep: its width, whole words, whole amounts, labels on one line where the row has room. */
const reading = ( tab ) => tab.evaluate( () => {
	const all = ( node, from = 0, to = node.length ?? node.childNodes.length ) => {
		const range = document.createRange();
		range.setStart( node, from );
		range.setEnd( node, to );
		const rects = [ ...range.getClientRects() ].filter( ( r ) => r.width > 0 );
		return { lines: new Set( rects.map( ( r ) => Math.round( r.bottom / 6 ) ) ).size, width: rects.reduce( ( sum, r ) => sum + r.width, 0 ), left: Math.min( ...rects.map( ( r ) => r.left ) ), right: Math.max( ...rects.map( ( r ) => r.right ) ) };
	};
	const block = ( el ) => ( /^(inline|contents)$/.test( getComputedStyle( el ).display ) ? block( el.parentElement ) : el );
	const inner = ( el ) => el.getBoundingClientRect().width - [ 'paddingLeft', 'paddingRight', 'borderLeftWidth', 'borderRightWidth' ].reduce( ( sum, k ) => sum + parseFloat( getComputedStyle( el )[ k ] ), 0 );
	const broken = [];
	const outside = [];
	const walker = document.createTreeWalker( document.querySelector( '.mz-card' ), NodeFilter.SHOW_TEXT );
	for ( let node = walker.nextNode(); node; node = walker.nextNode() ) {
		const holder = block( node.parentElement );
		if ( ! holder.getClientRects().length ) {
			continue;
		}
		const box = node.parentElement.closest( '.mz-box' );
		for ( const word of node.data.matchAll( /\S+/g ) ) {
			const at = all( node, word.index, word.index + word[ 0 ].length );
			// A long code may break at its own hyphens and slashes, as any program breaks it.
			if ( at.lines > 1 && at.width < inner( holder ) - 1 && ! /[A-Za-z0-9][-/@.]/.test( word[ 0 ] ) ) {
				broken.push( `${ word[ 0 ] } (${ Math.round( at.width ) } of ${ Math.round( inner( holder ) ) })` );
			}
			if ( box && ( at.left < box.getBoundingClientRect().left + 15 || at.right > box.getBoundingClientRect().right - 15 ) ) {
				outside.push( word[ 0 ] );
			}
		}
	}
	const rows = [ ...document.querySelectorAll( 'tr' ) ].filter( ( row ) => row.children.length === 2 && ! row.querySelector( 'table, img, a, .mz-rn' ) && row.children[ 1 ].textContent.trim() ).map( ( row ) => {
		const [ label, value ] = [ ...row.children ].map( ( cell ) => ( { text: cell.textContent.trim(), ...all( cell ) } ) );
		return { label: label.text, value: value.text, lines: label.lines, valueLines: value.lines, fits: label.width + value.width + 12 < row.getBoundingClientRect().width, amount: /^-?\s*[\d,.]+\D*$|^\D{0,6}[\d,.]+$/.test( value.text ) };
	} );
	const rect = ( el ) => el.getBoundingClientRect();
	return {
		scroll: document.documentElement.scrollWidth, card: rect( document.querySelector( '.mz-card' ) ).width, room: inner( document.querySelector( '.mz-in' ) ), padding: getComputedStyle( document.querySelector( '.mz-in' ) ).padding, broken, outside, rows,
		boxes: [ ...document.querySelectorAll( '.mz-col > div, .mz-col2 > div' ) ].map( ( el ) => ( { x: rect( el ).left, y: rect( el ).top, bottom: rect( el ).bottom, w: rect( el ).width } ) ),
		reviews: [ ...document.querySelectorAll( 'a[href$="#reviews"]' ) ].map( ( a ) => ( { name: a.previousElementSibling ? rect( a.previousElementSibling ).bottom : null, top: rect( a ).top, h: rect( a ).height, row: rect( a.closest( 'table' ) ).width, w: a.previousElementSibling ? rect( a.previousElementSibling ).width : 0 } ) ),
	};
} );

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
	const steps = [ ...document.querySelectorAll( '.mz-at' ) ];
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

const assertReads = ( m ) => {
	assert.deepEqual( m.broken, [], 'no word is broken while it fits a line of its own' );
	assert.deepEqual( m.outside, [], 'every word inside its box' );
	assert.ok( m.rows.length >= 5, 'the totals are measured' );
	assert.deepEqual( m.rows.filter( ( row ) => row.fits && row.lines > 1 ), [], 'a label takes one line while the row has room' );
	assert.deepEqual( m.rows.filter( ( row ) => row.amount && row.valueLines > 1 ), [], 'an amount stays whole' );
	assert.deepEqual( m.rows.filter( ( row ) => ! row.amount && row.lines > 1 ), [], 'beside a long value the label stays whole' );
};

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
	const long = Object.fromEntries( Object.entries( LONG_EMAILS ).flatMap( ( [ name, facts ] ) => [ 'en', 'ar' ].map( ( language ) => [ `${ name } ${ language }`, render( language, facts( language ) ) ] ) ) );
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
		for ( const scheme of [ 'light', 'dark' ] ) {
			await check( `${ engine } ar at 360, ${ scheme }: a progress label on two lines moves no mark`, async () => {
				const { context, tab } = await open( browser, GMAIL[ 'Gmail, the style block kept' ]( html.ar ), 360, scheme );
				const [ before, after, lines ] = await tab.evaluate( () => {
					const tops = () => [ ...document.querySelectorAll( '.mz-at > span:last-of-type' ) ].map( ( el ) => el.getBoundingClientRect().top - document.querySelector( '.mz-track' ).getBoundingClientRect().top );
					const label = document.querySelectorAll( '.mz-step' )[ 2 ];
					const was = tops();
					const high = label.getBoundingClientRect().height;
					label.textContent = 'في الطريق إليك الآن';
					return [ was, tops(), label.getBoundingClientRect().height - high ];
				} );
				await context.close();
				assert.equal( lines, 18, 'the longer label takes a second line' );
				assert.equal( before.length, 4 );
				assert.deepEqual( after, before );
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
		for ( const name of Object.keys( LONG_EMAILS ) ) {
			for ( const language of [ 'en', 'ar' ] ) {
				const body = long[ `${ name } ${ language }` ];
				for ( const [ form, change ] of Object.entries( GMAIL ) ) {
					for ( const width of [ 375, 360 ] ) {
						await check( `${ engine } ${ name } ${ language } at ${ width }, ${ form }: one width, whole words and amounts, labels on one line, the boxes stacked, the review link under its name`, async () => {
							const { context, tab } = await open( browser, change( body ), width );
							const m = await reading( tab );
							await context.close();
							assert.deepEqual( [ m.scroll, Math.round( m.card ) ], [ width, width - 56 ], 'the screen, and the card inside the margins' );
							assert.equal( m.padding, '24px 23px 32px', 'the phone paddings' );
							assertReads( m );
							assert.equal( m.boxes.length, name === 'order confirmed' ? 2 : 0, 'only Order confirmed draws the two boxes' );
							assert.ok( m.boxes.every( ( b ) => Math.abs( b.w - m.room ) < 1 ), `both boxes as wide as the card's inside: ${ JSON.stringify( m.boxes ) }` );
							if ( m.boxes.length ) {
								assert.equal( Math.round( m.boxes[ 1 ].y - m.boxes[ 0 ].bottom ), 12, 'stacked, 12 apart' );
							}
							assert.equal( m.reviews.length, name === 'delivered' ? 3 : 0 );
							for ( const review of m.reviews ) {
								assert.ok( review.name !== null && review.top >= review.name && review.h >= 44 && Math.abs( review.w - ( review.row - 60 ) ) < 1, `the link under a full-width name, 44 high: ${ JSON.stringify( review ) }` );
							}
						} );
					}
				}
				for ( const width of [ 320, 375, 480, 600 ] ) {
					await check( `${ engine } ${ name } ${ language } at ${ width }: a long unbroken address word stays inside its box, labels on one line`, async () => {
						const { context, tab } = await open( browser, body, width );
						const m = await reading( tab );
						await context.close();
						assert.deepEqual( [ m.scroll, Math.round( m.card ) ], [ width, Math.min( 552, width - 24 ) ] );
						assertReads( m );
					} );
				}
			}
		}
		await browser.close();
	}
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed: ${ failures.join( '; ' ) }` );
		process.exitCode = 1;
	}
} )();
