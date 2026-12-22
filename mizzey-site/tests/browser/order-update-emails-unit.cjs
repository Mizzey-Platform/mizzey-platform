/**
 * Database-free checks of the order update emails against their boards (specs/077-emails-invoice-as-drawn, slice 2):
 * Payment failed (Emails-Main), payment being confirmed (Email-Order-Other 1.5), Shipped with and without tracking and
 * the tracking follow-up (Email-Shipped), Delivered with the review ask (Email-Delivered), and the full and partial
 * refund (Email-Refund), each in English and Arabic at 600 and 375, and Shipped dark at 600, in Chromium and WebKit.
 *
 * MizzeySite\Emails\OrderUpdates draws the board's sample order through the PHP command line (WordPress functions
 * stubbed, the plugin's Arabic translations loaded). The email and the board frame are then opened in the same browser
 * and measured by the same code from the outer grey page: every line of words found in both (position, width, type,
 * colour), the box each line sits in (size, fill, radius, padding, line), the pictures (size, place), the band and the
 * card, and the page's scroll width. A last case blocks the pictures. Board pictures are not served, so both sides
 * measure the sizes they declare.
 * Run: node mizzey-site/tests/browser/order-update-emails-unit.cjs   (add --dump to print what did not pair)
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
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); } function esc_attr($t) { return esc_html($t); } function esc_url($t) { return esc_html($t); }
function esc_html__($t, $d = '') { return esc_html(mz_t($t)); } function esc_attr__($t, $d = '') { return esc_html(mz_t($t)); } function esc_html_x($t, $c, $d = '') { return esc_html(mz_t($t, $c)); }
function plugins_url($p) { return 'http://store.test/plugins/' . $p; }
function get_option($k, $d = false) { return ['woocommerce_store_address' => '12 Sample Street', 'woocommerce_store_city' => 'Sheikh Zayed, Giza, Egypt', 'x' => 12][$k] ?? $d; }
if (($argv[4] ?? '') === 'fonts') { function wp_get_global_settings($p) { return json_decode(file_get_contents(dirname($GLOBALS['site']) . '/mizzey-theme/theme.json'), true)['settings']['typography']['fontFamilies']; } function get_theme_file_uri($p) { return 'http://store.test/theme/' . $p; } }
class WP_Post { public $ID = 11; } function get_page_by_path($p) { return new WP_Post(); } function get_post_status($id) { return 'publish'; } function get_permalink($id) { return 'http://store.test/p/' . $id; }
function apply_filters($h, $v, ...$a) { return $h === 'wpml_translate_single_string' && ($a[2] ?? '') === 'ar' ? (['woocommerce_store_address' => '12 شارع تجريبي', 'woocommerce_store_city' => 'الشيخ زايد، الجيزة، مصر'][$a[1]] ?? $v) : $v; } function add_filter(...$a) {} function add_action(...$a) {} function wp_strip_all_tags($t) { return strip_tags((string) $t); } }
namespace MizzeySite\\Storefront { final class ContactLinks { public static function whatsappUrl(string $l): string { return 'https://wa.me/201000000000'; } } final class ProductPage { public const RETURNS_PAGE = 'x'; } }
namespace { require $site . '/src/Emails/Layout.php'; require $site . '/src/Emails/OrderConfirmed.php'; require $site . '/src/Emails/OrderUpdates.php';
echo \\MizzeySite\\Emails\\OrderUpdates::html(json_decode($argv[3], true)); }`;

const picture = 'http://store.test/plugins/mizzey-site/assets/email/logo-footer.png';
const PAY = 'http://store.test/checkout/order-pay/77/?pay_for_order=true&key=wc_order_abc';
/** The boards' sample order. */
const ITEMS = {
	en: [ [ 'Vital Proteins Collagen Peptides, Pasture Raised, Grass Fed', '24 oz, Unflavoured', 1, 5200 ], [ 'Listerine Pocketpaks, Oral Care Strips, Cool Mint', '72 strips', 2, 940 ], [ 'Aquaphor Healing Balm Stick with Avocado Oil and Shea Butter', '0.65 oz stick', 1, 1500 ] ],
	ar: [ [ 'فايتال بروتينز كولاجين ببتيد، من أبقار المراعي', '24 أونصة، بدون نكهة', 1, 5200 ], [ 'ليسترين بوكت باكس، شرائح العناية بالفم، نعناع منعش', '72 شريحة', 2, 940 ], [ 'أكوافور بلسم مرطب بزيت الأفوكادو وزبدة الشيا', '0.65 أونصة', 1, 1500 ] ],
};
/** The address as Emails-Main and Email-Order-Other draw it; Email-Shipped draws the longer one with a landmark. */
const ADDRESS = {
	en: { name: 'Mariam Hassan', lines: [ '12 Sample Street, floor 3, apartment 8', 'Sheikh Zayed, Giza' ], phone: '+20 100 000 0000' },
	ar: { name: 'مريم حسن', lines: [ '12 شارع تجريبي، الدور 3، شقة 8', 'الشيخ زايد، الجيزة' ], phone: '+20 100 000 0000' },
};
const LONG_ADDRESS = {
	en: { name: 'Mariam Hassan', lines: [ '12 Sample Street', 'Floor 3, apartment 8', 'Sheikh Zayed, Giza', 'Near the sample landmark' ], phone: '+20 100 000 0000' },
	ar: { name: 'مريم حسن', lines: [ '12 شارع تجريبي', 'الدور 3، شقة 8', 'الشيخ زايد، الجيزة', 'بجوار المعلم التجريبي' ], phone: '+20 100 000 0000' },
};
const order = ( language, kind, changes = {} ) => ( {
	language, kind, first_name: language === 'ar' ? 'مريم' : 'Mariam', number: 'MZ-10482', date: language === 'ar' ? '22 نوفمبر 2026' : '22 November 2026',
	currency: language === 'ar' ? 'ج.م' : 'EGP', decimals: 0,
	items: ITEMS[ language ].map( ( [ name, options, quantity, amount ] ) => ( { name, options, quantity, amount, image: picture } ) ),
	subtotal: 8015, saved: 375, discounts: [], delivery: 0, fees: [], total: 7640,
	address: ADDRESS[ language ],
	payment: 'cod', method_title: 'Cash on delivery', delivery_lines: [ 'Standard delivery, 2 to 4 days' ],
	track: 'http://store.test/track-your-order/', view: 'http://store.test/my-account/view-order/77/',
	...( typeof changes === 'function' ? changes( language ) : changes ),
} );
const render = ( language, kind, changes, fonts = false ) => execFileSync( 'php', [ '-r', RENDER, '--', SITE, language, JSON.stringify( order( language, kind, changes ) ), fonts ? 'fonts' : '' ], { encoding: 'utf8' } );

const SHIPMENT = { carrier: 'Bosta', tracking: '48213907', carrier_url: 'https://bosta.co/tracking-shipments?shipment-number=48213907' };
// The product names in the review ask are content, so they come in the email's language as the board draws them.
const REVIEWS = ( l ) => [ 'a', 'b', 'c' ].map( ( slug, index ) => ( { name: ITEMS[ l ][ index ][ 0 ], url: `http://store.test/product/${ slug }/#reviews`, image: picture } ) );
const REFUND = ( l ) => ( { refunded: 7640, net: 0, partial: false, refunds: [ { date: l === 'ar' ? '2 ديسمبر 2026' : '2 December 2026', amount: 7640 } ], reference: 'RF-7Q2K9M41' } );
const PARTIAL = ( l ) => ( { ...REFUND( l ), partial: true, refunded: 940, net: 6700, reference: '', refunds: [ { date: l === 'ar' ? '1 ديسمبر 2026' : '1 December 2026', amount: 500 }, { date: l === 'ar' ? '2 ديسمبر 2026' : '2 December 2026', amount: 440 } ] } );
const DELIVERED = ( l ) => ( l === 'ar' ? '27 نوفمبر 2026' : '27 November 2026' );

/** Each email and the board frames that draw it: [board, frame index] per language and width. */
const EMAILS = [
	{ name: 'payment failed', kind: 'failed', changes: { pay: PAY, other_ways: true }, board: 'Emails-Main', frames: { en600: 13, ar600: 14, en375: 15, ar375: 16 } },
	{ name: 'payment being confirmed', kind: 'on-hold', changes: ( l ) => ( { payment: 'waiting', method_title: l === 'ar' ? 'بطاقة' : 'Card', delivery_lines: [] } ), board: 'Email-Order-Other', frames: { en600: 0, ar600: 1, en375: 2, ar375: 3 } },
	{ name: 'shipped with tracking', kind: 'shipped', changes: ( l ) => ( { ...SHIPMENT, address: LONG_ADDRESS[ l ] } ), board: 'Email-Shipped', frames: { en600: 0, ar600: 1, en375: 2, ar375: 3 }, dark: 4 },
	// Email-Shipped draws "to follow" with neither carrier nor number; a carrier alone shows its own row, which no board
	// draws (the coordinator's ruling, proven in tools/tests/test_order_update_emails.py).
	{ name: 'shipped, tracking to follow', kind: 'shipped', changes: ( l ) => ( { carrier: '', tracking: '', carrier_url: '', address: LONG_ADDRESS[ l ] } ), board: 'Email-Shipped', frames: { en600: 7, ar375: 8 } },
	{ name: 'tracking follow-up', kind: 'tracking', changes: ( l ) => ( { ...SHIPMENT, address: LONG_ADDRESS[ l ] } ), board: 'Email-Shipped', frames: { en600: 9, ar600: 10, en375: 11, ar375: 12 } },
	{ name: 'delivered with the review ask', kind: 'delivered', changes: ( l ) => ( { delivered_date: DELIVERED( l ), reviews: REVIEWS( l ) } ), board: 'Email-Delivered', frames: { en600: 0, ar600: 1, en375: 2, ar375: 3 } },
	{ name: 'delivered without the review ask', kind: 'delivered', changes: ( l ) => ( { delivered_date: DELIVERED( l ), reviews: [] } ), board: 'Email-Delivered', frames: { en600: 4, ar375: 5 } },
	{ name: 'full refund', kind: 'refunded', changes: REFUND, board: 'Email-Refund', frames: { en600: 0, ar600: 1, en375: 2, ar375: 3 } },
	{ name: 'partial refund', kind: 'refunded', changes: PARTIAL, board: 'Email-Refund', frames: { en600: 5, ar375: 6 } },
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
 * Where an older board differs from the boards drawn after it, the later ones and the spec govern, as slice 1 measured:
 * Emails-Main and C1-Email draw the Arabic card under the band (no 72 rise) and Arabic body text in Tahoma, while
 * Email-Order-Other, Email-Shipped, Email-Delivered and Email-Refund and the spec's type line raise it and set Tajawal.
 */
const departures = ( board, language, drawn, dark = false, engine = 'chromium' ) => {
	const older = language === 'ar' && board === 'Emails-Main';
	// Emails-Main's page also sets p { text-wrap: pretty }, which no later board's page and no email sets: WebKit then
	// breaks its lines elsewhere, so a line there may sit wider or narrower, though no taller or lower.
	const pretty = engine === 'webkit' && board === 'Emails-Main';
	// The boards leave the line of a second action (an underlined link) to the page font: 22 px in Chromium, which the
	// email sets, and 19 to 20 in WebKit, so under that link WebKit draws everything up to 3 px higher.
	const link = drawn.runs.filter( ( run ) => /^(Choose another way to pay|View your order|اختر طريقة دفع أخرى|عرض الطلب)$/.test( run.text ) ).map( ( run ) => run.y );
	const under = engine === 'webkit' && link.length ? Math.min( ...link ) : Infinity;
	// The help row: its first link's top and the height of two rows of links.
	const help = drawn.runs.find( ( run ) => /WhatsApp|واتساب/.test( run.text ) );
	const row = help && help.holder ? [ help.holder.y - 4, help.holder.y + 2 * ( help.holder.h + 8 ) ] : [ 0, -1 ];
	const fits = ( label, key, mine, theirs, at ) => ( key === 'y' && theirs >= under - 30 && Math.abs( mine - theirs ) <= 3 ) || ( pretty && [ 'x', 'w' ].includes( key ) && /^"/.test( label ) ) || ( older && ( ( label === 'card' && key === 'y' ) || ( key === 'family' && mine === 'Tajawal' && theirs === 'Tahoma' )
		|| ( key === 'y' && /^picture 1 \(logo/.test( label ) ) || ( [ 'x', 'w' ].includes( key ) && /^"تصلك/.test( label ) )
		// Emails-Main draws its one Arabic button 16/40 padded and bold; every later board draws the shared 14/24 button.
		|| ( /^("حاول مجددًا"|button 1)/.test( label ) && [ 'x', 'w', 'line', 'weight', 'padding' ].includes( key ) ) ) )
		// A line in the kept Emails-Main words is as wide as those words.
		|| ( [ 'x', 'w' ].includes( key ) && [ ...KEPT, ...HELP ].some( ( [ ours ] ) => label.includes( ours.slice( 0, 8 ) ) ) )
		// The Arabic help label takes the later boards' words, so the row's links sit a little apart from Emails-Main's.
		|| ( language === 'ar' && older && [ 'x', 'w' ].includes( key ) && at && at.y >= row[ 0 ] && at.y <= row[ 1 ] );
	fits.slack = Number.isFinite( under ) ? 3 : 0;
	return fits;
};
/** The Arabic words Emails-Main draws, kept where a later board words them differently (slice 1, the coordinator's word). */
const KEPT = [ [ 'شكرًا لك يا', 'شكرًا يا' ], [ 'وفّرت من العروض', 'التوفير من العروض' ] ];
/**
 * The emails' Arabic WhatsApp label follows the later boards, Emails-Main words it differently (slice 3, the
 * coordinator's ruling): [the email's words, Emails-Main's].
 */
const HELP = [ [ 'المحادثة عبر واتساب', 'تحدث عبر واتساب' ] ];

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
			const html = { en: render( 'en', email.kind, email.changes ), ar: render( 'ar', email.kind, email.changes ) };
			const shots = Object.entries( email.frames ).map( ( [ key, frame ] ) => [ key.slice( 0, 2 ), Number( key.slice( 2 ) ), frame, 'light' ] );
			if ( email.dark !== undefined ) {
				shots.push( [ 'en', 600, email.dark, 'dark' ] );
			}
			for ( const [ language, size, frame, scheme ] of shots ) {
				const width = size === 600 ? 648 : 375;
				await check( `${ engine } ${ email.name } ${ language } ${ size }${ scheme === 'dark' ? ' dark' : '' }: as ${ email.board } frame ${ frame } draws it`, async () => {
					const { context, tab } = await open( browser, html[ language ], width, scheme );
					const mine = await measure( tab, null );
					await context.close();
					const board = await boardOf( browser, email.board, frame, width );
					const accepts = departures( email.board, language, board, scheme === 'dark', engine );
					const result = compare( mine, board, accepts, email.board === 'Emails-Main' ? HELP : KEPT );
					if ( DUMP ) {
						console.log( `  paired ${ result.paired }, heights ${ result.heights.join( ' / ' ) }\n  email only: ${ JSON.stringify( result.unpaired ) }\n  board only: ${ JSON.stringify( result.boardOnly ) }` );
					}
					assert.equal( mine.dir, language === 'ar' ? 'rtl' : 'ltr' );
					assert.equal( mine.scroll, width, 'nothing wider than the screen' );
					assert.deepEqual( mine.broken, [] );
					assert.deepEqual( result.diffs, [], 'every paired number matches the board' );
					assert.deepEqual( [ result.unpaired, result.boardOnly ], [ [], [] ], 'the same words as the board' );
					const lower = email.board === 'Emails-Main' && language === 'ar' ? ( size === 600 ? 72 : 56 ) : 0;
					assert.ok( Math.abs( result.heights[ 0 ] + lower - result.heights[ 1 ] ) <= 1 + accepts.slack, `the email is as tall as the frame: ${ result.heights.join( ' / ' ) }` );
				} );
			}
		}
		await check( `${ engine } shipped en 600, pictures blocked: nothing wider, the layout holds`, async () => {
			const { context, tab } = await open( browser, render( 'en', 'shipped', { ...SHIPMENT, address: LONG_ADDRESS.en } ), 648, 'light', false );
			const mine = await measure( tab, null );
			await context.close();
			assert.equal( mine.scroll, 648 );
			assert.deepEqual( [ mine.band.w, mine.band.h, mine.card.w ], [ 600, 200, 552 ] );
		} );
		// The theme's own Inter and Tajawal, as a mail program that loads web fonts shows them (FR-002): the email names
		// the theme's files, they load, and with them the layout still holds at 600 and 375.
		for ( const [ language, family, weight ] of [ [ 'en', 'Inter', 'bold' ], [ 'ar', 'Tajawal', '900' ] ] ) {
			for ( const width of [ 648, 375 ] ) {
				await check( `${ engine } delivered ${ language } ${ width }, the theme's fonts loaded: ${ family } is used and the layout holds`, async () => {
					const body = render( language, 'delivered', { delivered_date: DELIVERED( language ), reviews: REVIEWS( language ) }, true );
					const { context, tab } = await open( browser, body, width );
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
