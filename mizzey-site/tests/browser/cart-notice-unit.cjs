/**
 * Database-free checks of the cart's notices and toasts (specs/072-cart-screens; C1-Notices, C1-Cart-Desktop,
 * C1-Cart-Phone): a closed notice leaves the page as one without a notice, a very long product name takes two lines,
 * what needs script is not drawn without it, and where the focus goes. The notices, the grouped notice and the toasts'
 * templates are the ones mizzey-theme/inc/cart-page.php prints; the lines are its shape. Served by Playwright's request
 * routing on a made-up address, so no site is touched.
 * Run: node mizzey-site/tests/browser/cart-notice-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const { execFileSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const SRC = path.join( __dirname, '..', '..', 'src', 'Cart' );
const CSS = [ 'tokens', 'base', 'components', 'cart-page', 'cart-only' ].map( ( file ) => fs.readFileSync( path.join( THEME, 'assets', 'css', file + '.css' ), 'utf8' ) ).join( '\n' );
const MODULES = [ 'stepper', 'toast', 'saved-moves', 'saved-refusal', 'saved-flight', 'saved-room' ];
// 265 characters, as long as the longest real title.
const long = ( words ) => ( words + ' ' ).repeat( 20 ).slice( 0, 264 ).trimEnd().padEnd( 265, 'x' );
const NAME = { en: long( 'Smart wireless over-ear headphones with noise cancelling' ), ar: long( 'سماعة رأس لاسلكية ذكية مع خاصية عزل الضوضاء' ) };

const PHP = `namespace {
$GLOBALS['mizzey_preview_locale'] = $argv[1];
[, , $theme, $src] = $argv;
$name = json_decode('"' . $argv[4] . '"');
function is_rtl() { return 'ar' === $GLOBALS['mizzey_preview_locale']; }
require $theme . '/tests/wp-shim.php';
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); }
function add_action(...$a) {}
function add_filter(...$a) {}
function wc_get_account_endpoint_url($e) { return '/wishlist/'; }
function wp_json_encode($v) { return json_encode($v); }
if (! function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($v) { return strip_tags($v); } }
foreach (['icons', 'components', 'cart-page'] as $file) { require_once $theme . '/inc/' . $file . '.php'; }
require $src . '/CartAttention.php';
require $src . '/SavedForLater.php';
}
namespace MizzeySite\\Theme\\CartPage {
$isolated = str_replace('%s', isolated('%s'), __('%s removed.', 'mizzey-site'));
function undone($name) { return \\MizzeySite\\Theme\\Components\\notice(['type' => 'success', 'close' => false, 'text' => sprintf(__('%s removed.', 'mizzey-site'), isolated($name)), 'action' => ['url' => '/cart/?undo_item=a1', 'label' => __('Undo', 'mizzey-site')]]); }
echo json_encode([
    'changed' => above(first([], null, [], [], false, [], [$name])),
    'four' => above(first([], null, [], [], false, [], [$name]) . first([], null, ['Short'], [], false, [], [$name]) . first([], null, [], [[1, $name]]) . undone($name)),
    'undo' => above(undone($name)),
    'messages' => messages(['site' => '/api/', 'store' => '/api/', 'failed' => 'Failed', 'removed' => $isolated, 'cleared' => __('Your cart is empty.', 'mizzey-site'), 'changed' => 'Cart updated.', 'restNonce' => 'n', 'cartNonce' => 'n']),
]);
}`;
const drawn = Object.fromEntries( [ 'en', 'ar' ].map( ( lang ) => [ lang, JSON.parse( execFileSync( 'php', [ '-r', PHP, '--', lang, THEME, SRC, NAME[ lang ].replace( /[^\x20-\x7e]/g, ( c ) => '\\u' + c.charCodeAt( 0 ).toString( 16 ).padStart( 4, '0' ) ) ], { encoding: 'utf8' } ) ) ] ) );

const button = ( kind, off ) => `<button type="submit" class="mizzey-stepper__button mizzey-cart__${ kind }" aria-label="${ kind }"${ off ? ' disabled' : '' }>${ 'more' === kind ? '+' : '-' }</button>`;
const line = ( key, name, full ) => `<li class="mizzey-cart__line" data-key="${ key }"><span class="mizzey-cart__tile" aria-hidden="true"></span>
<div class="mizzey-cart__main"><a class="mizzey-cart__name" id="mizzey-cart-${ key }" href="#">${ name }</a><div class="mizzey-cart__row">
<span class="mizzey-stepper mizzey-cart__stepper" role="group">${ button( 'less' ) }<span class="mizzey-stepper__value"><span class="mizzey-cart__qty">2</span></span>${ button( 'more', full ) }</span></div>
<div class="mizzey-cart__links"><a class="mizzey-cart__link" href="#remove">Remove</a></div></div></li>`;
/** The page's own HTML, as contents() prints it, for these lines. */
const cart = ( { lines, notices = '' } ) => lines.length ? `<div class="mizzey-cart__head"><h1 class="mizzey-cart__title" tabindex="-1">Your cart</h1><span class="mizzey-cart__count">3 items</span>
<button class="mizzey-cart__link mizzey-cart__clear" form="mizzey-cart-form" name="mizzey_clear" value="1">Remove all</button></div>
<div class="mizzey-cart__grid">${ notices }
<section class="mizzey-cart__lines"><form class="mizzey-cart__form" id="mizzey-cart-form"><ul class="mizzey-cart__list" role="list">${ lines.join( '' ) }</ul></form><div class="mizzey-cart__toasts-spot"></div></section>
<aside class="mizzey-cart__summary"><h2 class="mizzey-cart__summary-title">Order summary</h2><p style="block-size:90px">Total</p></aside></div>`
	: '<h1 class="mizzey-cart__empty-title" tabindex="-1">Your cart is empty</h1><div class="mizzey-cart__toasts-spot"></div>';
const PAGE = ( lang, state ) => `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><style>${ CSS } body { margin: 0; }</style>
<script type="importmap">${ JSON.stringify( { imports: Object.fromEntries( MODULES.map( ( m ) => [ 'mizzey-theme/' + m, `/${ m }.js` ] ) ) } ) }</script></head>
<body class="mizzey-cart-page"><div class="mizzey-cart">${ cart( state ) }</div>${ drawn[ lang ].messages }
${ '' /* ui.js's own dismiss, wherever the page still asks for it: it reaches the button first */ }<script>for ( const b of document.querySelectorAll( '.mizzey-cart__notices .mizzey-notice__close[data-wp-on--click]' ) ) b.addEventListener( 'click', () => b.closest( '.mizzey-notice' )?.remove() );</script>
<script type="module" src="/cart-page.js"></script></body></html>`;

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const browser = await loaded.pw.chromium.launch( loaded.launch );
	const failures = [];
	const check = async ( name, body ) => {
		try {
			await body();
			console.log( 'ok - ' + name );
		} catch ( error ) {
			failures.push( name );
			console.log( 'not ok - ' + name + '\n' + error.message );
		}
	};
	const LINES = [ line( 'a1', 'One' ), line( 'a2', 'Two' ) ];
	const open = async ( width, state = {}, { lang = 'en', after = [], ...how } = {} ) => {
		const context = await browser.newContext( { viewport: { width, height: 900 }, ...how } );
		const page = await context.newPage();
		await page.route( ORIGIN + '/**', ( route ) => {
			const url = new URL( route.request().url() );
			if ( url.pathname.endsWith( '.js' ) ) {
				return route.fulfill( { contentType: 'text/javascript', body: fs.readFileSync( path.join( THEME, 'assets', 'js', url.pathname.slice( 1 ) ), 'utf8' ) } );
			}
			if ( url.pathname.startsWith( '/api/' ) ) {
				const lines = after.shift() || [];
				return route.fulfill( { json: { keys: [ 'a1', 'a2' ], items_count: lines.length, mizzey_page: { html: cart( { lines } ), count: lines.length, saved: 0, nonce: 'n', items: [] } } } );
			}
			return route.fulfill( { contentType: 'text/html; charset=utf-8', body: PAGE( lang, { lines: LINES, ...state } ) } );
		} );
		await page.goto( ORIGIN + '/cart/' );
		if ( false !== how.javaScriptEnabled ) await page.waitForLoadState( 'networkidle' );
		/* The sentence's words outside the name (after it in English, before it in Arabic) are drawn inside the notice. */
		if ( false !== how.javaScriptEnabled ) await page.evaluate( () => {
			window.said = ( all, name ) => {
				const box = all.closest( '.mizzey-notice' ).getBoundingClientRect();
				const walk = document.createTreeWalker( all, NodeFilter.SHOW_TEXT );
				let words = '', inside = true;
				while ( walk.nextNode() ) {
					// Of the name's own box, the Arabic words that stand before the name in it (components.php's sentence()).
					const node = walk.currentNode, end = name?.contains( node ) ? Math.max( 0, node.data.search( /[\u2066\u2067]/ ) ) : node.length;
					if ( ! node.data.slice( 0, end ).trim() ) continue;
					words += node.data.slice( 0, end );
					const range = document.createRange();
					range.setStart( node, 0 );
					range.setEnd( node, end );
					const at = range.getBoundingClientRect();
					inside &&= at.height > 0 && at.top >= box.top && at.bottom <= box.bottom && at.left >= box.left && at.right <= box.right;
				}
				return words.trim().length > 3 && ! /^\s*[:.]/.test( words ) && inside;
			};
		} );
		page.done = () => context.close();
		return page;
	};
	const top = ( page, selector ) => page.$eval( selector, ( el ) => el.getBoundingClientRect().top );
	const css = ( page, selector, prop ) => page.$eval( selector, ( el, p ) => getComputedStyle( el )[ p ], prop );
	const active = ( page ) => page.evaluate( () => ( document.activeElement.closest( '[data-key]' )?.dataset.key || '' ) + '.' + [ ...document.activeElement.classList ].at( -1 ) );

	for ( const width of [ 1440, 390 ] ) {
		await check( `072 D4 at ${ width }: closing the notice leaves the page as one without a notice, and glides there`, async () => {
			const plain = await open( width );
			const want = [ await top( plain, '.mizzey-cart__line' ), await top( plain, '.mizzey-cart__summary' ) ];
			await plain.done();
			const page = await open( width, { notices: drawn.en.changed } );
			const before = await top( page, '.mizzey-cart__line' );
			assert.ok( before - want[ 0 ] > 40, 'the notice takes its own room' );
			await page.hover( '.mizzey-notice__close' );
			await page.waitForTimeout( 300 );
			const seen = await page.evaluate( async () => {
				const tops = [];
				document.querySelector( '.mizzey-cart__notices .mizzey-notice__close' ).click();
				const end = performance.now() + 900;
				while ( performance.now() < end ) {
					await new Promise( requestAnimationFrame );
					tops.push( document.querySelector( '.mizzey-cart__line' ).getBoundingClientRect().top );
				}
				return tops;
			} );
			assert.ok( new Set( seen.filter( ( y ) => y < before - 1 && y > want[ 0 ] + 1 ) ).size > 3, `the lines glide: ${ before } to ${ seen.slice( 0, 5 ) }` );
			assert.deepEqual( [ await top( page, '.mizzey-cart__line' ), await top( page, '.mizzey-cart__summary' ) ], want );
			assert.equal( await active( page ), '.mizzey-cart__title' );
			await page.done();
		} );
	}
	await check( '072 D4 reduced motion: the notice goes and the lines are in their place at once', async () => {
		const plain = await open( 1440 );
		const want = await top( plain, '.mizzey-cart__line' );
		await plain.done();
		const page = await open( 1440, { notices: drawn.en.changed }, { reducedMotion: 'reduce' } );
		await page.hover( '.mizzey-notice__close' );
		await page.waitForTimeout( 200 );
		assert.equal( await page.evaluate( () => {
			document.querySelector( '.mizzey-cart__notices .mizzey-notice__close' ).click();
			return document.querySelector( '.mizzey-cart__line' ).getBoundingClientRect().top;
		} ), want );
		await page.done();
	} );

	for ( const lang of [ 'en', 'ar' ] ) {
		for ( const width of [ 390, 1440 ] ) {
			await check( `C1-Notices ${ lang } ${ width }: a name of 265 characters takes two lines, all of it kept, the words after it seen`, async () => {
				const page = await open( width, { notices: drawn[ lang ].four }, { lang } );
				const names = await page.$$eval( '.mizzey-notice__name', ( all ) => all.map( ( el ) => {
					const notice = el.closest( '.mizzey-notice' ).getBoundingClientRect();
					const said = window.said( el.closest( 'li, .mizzey-notice__text' ), el );
					return { lines: Math.round( el.getBoundingClientRect().height / parseFloat( getComputedStyle( el ).lineHeight ) ), chars: [ ...el.textContent.replace( /^[^\u2066\u2067]+(?=[\u2066\u2067])|[\u2066-\u2069]|[.:]$/g, '' ) ].length, rest: said, inside: el.getBoundingClientRect().right <= notice.right + 1 && el.getBoundingClientRect().left >= notice.left - 1 };
				} ) );
				if ( process.env.SHOTS ) await page.screenshot( { path: path.join( process.env.SHOTS, `notice-${ lang }-${ width }.png` ), clip: { x: 0, y: 0, width: Math.min( width, 1000 ), height: 560 } } );
				assert.deepEqual( names, Array( 4 ).fill( { lines: 2, chars: 265, rest: true, inside: true } ) );
				assert.equal( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), true );
				await page.done();
			} );
			await check( `C1-Notices ${ lang } ${ width }: the removed toast shows two lines of the name, "removed" and Undo`, async () => {
				const page = await open( width, { lines: [ line( 'a1', NAME[ lang ] ), line( 'a2', 'Two' ) ] }, { lang, after: [ [ LINES[ 1 ] ] ] } );
				await page.click( '[data-key=a1] .mizzey-cart__link' );
				await page.waitForSelector( '.mizzey-cart-toasts .mizzey-notice' );
				await page.waitForTimeout( 700 );
				const toast = await page.$eval( '.mizzey-cart-toasts .mizzey-notice', ( el ) => {
					const name = el.querySelector( '.mizzey-notice__name' );
					const text = el.querySelector( '.mizzey-notice__text' );
					const undo = el.querySelector( '.mizzey-notice__action' );
					return { name: name && Math.round( name.getBoundingClientRect().height / parseFloat( getComputedStyle( name ).lineHeight ) ), full: text.textContent.replace( /[\u2066-\u2069]/g, '' ).length > 265, removed: window.said( text, name ), clipped: text.scrollHeight > text.clientHeight + 1, undo: undo.getBoundingClientRect().height > 40, weight: getComputedStyle( undo ).fontWeight, font: getComputedStyle( text ).fontSize + '/' + Math.round( parseFloat( getComputedStyle( text ).lineHeight ) ) + 'px' };
				} );
				assert.deepEqual( toast, { name: 2, full: true, removed: true, clipped: false, undo: true, weight: '500', font: 'ar' === lang ? '14px/22px' : '13px/20px' } );
				await page.done();
			} );
		}
	}
	// The longest name that is still part of its sentence, on the narrowest phone: nothing of the sentence is cut.
	for ( const [ lang, name ] of [ [ 'en', 'Wide Wool Wrap for Women in Mauve with a Long Fringe and P' ], [ 'ar', 'سماعة رأس لاسلكية ذكية سوداء مع خاصية عزل الضوضاء ومايك مد' ] ] ) {
		await check( `C1-Notices ${ lang } 320: a name of ${ [ ...name ].length } characters leaves "removed" seen`, async () => {
			const page = await open( 320, { lines: [ line( 'a1', name ), line( 'a2', 'Two' ) ] }, { lang, after: [ [ LINES[ 1 ] ] ] } );
			await page.click( '[data-key=a1] .mizzey-cart__link' );
			await page.waitForSelector( '.mizzey-cart-toasts .mizzey-notice' );
			await page.waitForTimeout( 700 );
			assert.deepEqual( await page.$eval( '.mizzey-cart-toasts .mizzey-notice__text', ( el ) => [ el.scrollHeight - el.clientHeight, el.querySelectorAll( '.mizzey-notice__name' ).length ] ), [ 0, 0 ] );
			await page.done();
		} );
	}
	await check( 'C1-Notices: the page\'s own notice has Undo at 500, and Arabic words 14/22', async () => {
		const page = await open( 390, { notices: drawn.ar.undo }, { lang: 'ar' } );
		assert.equal( await css( page, '.mizzey-cart__notices .mizzey-notice__action', 'fontWeight' ), '500' );
		assert.equal( await css( page, '.mizzey-cart__notices .mizzey-notice__text', 'fontSize' ) + '/' + await css( page, '.mizzey-cart__notices .mizzey-notice__text', 'lineHeight' ), '14px/22px' );
		await page.done();
	} );
	await check( 'C1-Cart-Arabic: the grouped notice\'s words are 14/22', async () => {
		const page = await open( 1440, { notices: drawn.ar.four }, { lang: 'ar' } );
		const text = '.mizzey-cart__notice--grouped .mizzey-notice__text';
		assert.equal( await css( page, text, 'fontSize' ) + '/' + await css( page, text, 'lineHeight' ), '14px/22px' );
		await page.done();
	} );
	await check( '072 without script: Close, which needs it, is not shown', async () => {
		const page = await open( 390, { notices: drawn.en.changed }, { javaScriptEnabled: false } );
		assert.equal( await page.isVisible( '.mizzey-cart__notices .mizzey-notice' ), true );
		assert.equal( await page.isVisible( '.mizzey-notice__close' ), false );
		await page.done();
	} );

	await check( 'C1-Cart: Remove all is 44 high, not underlined, and takes the Tint ground under a pointer', async () => {
		const page = await open( 1440 );
		const all = '.mizzey-cart__clear';
		assert.equal( await page.$eval( all, ( el ) => el.getBoundingClientRect().height ), 44 );
		assert.equal( await css( page, all, 'paddingInlineStart' ), '12px' );
		const apart = ( on ) => on.evaluate( () => Math.round( document.querySelector( '.mizzey-cart__clear' ).getBoundingClientRect().left - document.querySelector( '.mizzey-cart__count' ).getBoundingClientRect().right ) );
		const phone = await open( 390 );
		assert.deepEqual( [ await apart( page ), await apart( phone ) ], [ 32, 16 ], 'as far from the count as drawn' );
		await phone.done();
		assert.equal( await css( page, all, 'textDecorationLine' ), 'none' );
		assert.equal( await css( page, all, 'backgroundColor' ), 'rgba(0, 0, 0, 0)' );
		await page.hover( all );
		await page.waitForTimeout( 400 );
		assert.equal( await css( page, all, 'backgroundColor' ), 'rgb(238, 241, 250)' );
		await page.done();
	} );
	await check( 'C1-Cart: after Undo of Remove all by keyboard the focus is on Remove all', async () => {
		const page = await open( 1440, {}, { after: [ [], LINES ] } );
		await page.focus( '.mizzey-cart__clear' );
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( '.mizzey-cart-toasts .mizzey-notice__action' );
		await page.focus( '.mizzey-cart-toasts .mizzey-notice__action' );
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( '[data-key=a1]' );
		await page.waitForTimeout( 500 );
		assert.equal( await active( page ), '.mizzey-cart__clear' );
		await page.done();
	} );
	await check( '072: a line removed by keyboard before one whose "+" is off gives the focus to that line, and its Undo to a control that is on', async () => {
		const full = [ line( 'a1', 'One', true ), line( 'a2', 'Two', true ) ];
		const page = await open( 1440, { lines: full }, { after: [ [ full[ 1 ] ], full ] } );
		await page.focus( '[data-key=a1] .mizzey-cart__link' );
		await page.keyboard.press( 'Enter' );
		assert.equal( await active( page ), 'a2.mizzey-cart__less' );
		await page.waitForSelector( '.mizzey-cart-toasts .mizzey-notice__action' );
		await page.waitForTimeout( 500 );
		assert.equal( await active( page ), 'a2.mizzey-cart__less' );
		await page.focus( '.mizzey-cart-toasts .mizzey-notice__action' );
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( '[data-key=a1]' );
		await page.waitForTimeout( 500 );
		assert.equal( await active( page ), 'a1.mizzey-cart__less' );
		await page.done();
	} );

	await browser.close();
	if ( failures.length ) {
		console.log( failures.length + ' failed.' );
		process.exitCode = 1;
	}
} )();
