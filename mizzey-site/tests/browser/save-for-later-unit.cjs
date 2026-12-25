/**
 * Database-free checks of Saved for later's Mizzey box (specs/076, the C1-Save-For-Later board) in a real browser: the
 * markup cart-page.php prints for the box is served with the theme's own tokens.css, cart-page.css, cart-only.css and
 * cart-page.js on a made-up address, so no site and no database are touched. English and Arabic, at 390 and 1440, and WebKit with touch
 * for no ring after a tap. Every request off the page is refused.
 *
 * The mini cart under an empty cart with saves (C1-Save-For-Later "Mini cart"): its markup is mini-cart.php's own
 * render(), printed by the PHP command line through the theme's test shim, with mini-cart.js on the Interactivity API
 * the local WordPress ships (read only); the Store API and mizzey/v1/saved are answered here.
 * Run: node mizzey-site/tests/browser/save-for-later-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const read = ( ...parts ) => fs.readFileSync( path.join( THEME, 'assets', ...parts ) );
const CSS = [ 'tokens.css', 'cart-page.css', 'cart-only.css', 'mini-cart.css' ].map( ( name ) => read( 'css', name ).toString() ).join( '\n' );
const FILES = {
	'/cart-page.js': [ 'text/javascript', read( 'js', 'cart-page.js' ) ],
	'/stepper.js': [ 'text/javascript', '' ],
	'/saved-moves.js': [ 'text/javascript', read( 'js', 'saved-moves.js' ) ],
	'/saved-refusal.js': [ 'text/javascript', read( 'js', 'saved-refusal.js' ) ],
	'/saved-flight.js': [ 'text/javascript', read( 'js', 'saved-flight.js' ) ],
	'/saved-room.js': [ 'text/javascript', read( 'js', 'saved-room.js' ) ],
	'/coming-soon.webp': [ 'image/webp', read( 'images', 'coming-soon-112.webp' ) ],
};

const EN = { dir: 'ltr', lang: 'en', title: 'Saved for later', aside: 'Not part of your order', cart: 'Move to cart', remove: 'Remove', wish: 'Move to Wishlist',
	all: 'Show all 12 saved items', fewer: 'Show fewer', kept: 'Saved items are kept for 180 days.', dropped: 'Price dropped', rose: 'Price rose', was: 'Was', gone: 'Not available now', sold: 'No longer sold', save: 'Save for later', wishLine: 'Move to wishlist' };
const AR = { dir: 'rtl', lang: 'ar', title: 'محفوظ لوقت لاحق', aside: 'ليست ضمن طلبك', cart: 'انقل إلى السلة', remove: 'إزالة', wish: 'انقل إلى المفضلة',
	all: 'عرض كل المنتجات المحفوظة (12)', fewer: 'عرض أقل', kept: 'تبقى المنتجات المحفوظة 180 يومًا.', dropped: 'انخفض السعر', rose: 'ارتفع السعر', was: 'كان', gone: 'غير متوفر حاليًا', sold: 'لم يعد متاحًا للبيع', save: 'احفظ لوقت لاحق', wishLine: 'انقل إلى المفضلة' };

/** A price as saved_row() prints it: English one left-to-right run; Arabic as the cart line, the digits isolated in the page's direction. */
const money = ( amount, w = EN ) => w.dir === 'rtl' ? `<span class="mizzey-cart__money"><span dir="ltr">${ amount }</span>&nbsp;ج.م</span>` : `<bdi dir="ltr" class="mizzey-cart__money">EGP ${ amount }</bdi>`;
const note = ( text, extra = '' ) => `<p class="mizzey-saved__note${ extra }"><svg class="mizzey-icon" width="16" height="16" aria-hidden="true"></svg><span>${ text }</span></p>`;

/** One card as saved_row() prints it; `kind` picks the board's price or availability state. */
function card( w, id, kind ) {
	const prices = kind === 'sold' ? '' : `<div class="mizzey-saved__prices"><span class="mizzey-saved__price">${ money( '1,750', w ) }</span>${
		kind === 'dropped' ? `<s class="mizzey-saved__was"><span class="mizzey-visually-hidden">${ w.was }</span> ${ money( '2,035', w ) }</s>` : '' }</div>`;
	const notes = kind === 'dropped' ? `<span class="mizzey-saved__flag mizzey-saved__flag--dropped">${ w.dropped }</span>`
		: kind === 'rose' ? `<p class="mizzey-saved__note mizzey-saved__note--rose"><svg class="mizzey-icon" width="16" height="16" aria-hidden="true"></svg><span>${ w.rose }</span> <span class="mizzey-saved__then">${ w.was } ${ money( '3,650', w ) }</span></p>`
			: kind === 'gone' ? note( w.gone, ' mizzey-saved__note--off' ) : kind === 'sold' ? note( w.sold, ' mizzey-saved__note--off' ) : '';
	const move = kind === 'gone' || kind === 'sold' ? '' : `<button class="mizzey-saved__cart" type="submit" name="mizzey_saved" value="cart" aria-describedby="mizzey-saved-${ id }">${ w.cart }</button>`;
	return `<li class="mizzey-saved__row${ kind === 'gone' || kind === 'sold' ? ' mizzey-saved__row--off' : '' }" data-saved="${ id }" data-quantity="2"><div class="mizzey-saved__lead"><a class="mizzey-saved__tile" href="#p" tabindex="-1" aria-hidden="true"><img class="mizzey-saved__image" alt="" width="128" height="128" loading="lazy" sizes="auto, 128px" srcset="/coming-soon.webp 112w" src="/coming-soon.webp"></a>${ prices }</div>
<div class="mizzey-saved__main"><a class="mizzey-saved__name" id="mizzey-saved-${ id }" href="#p" title="A long product title that runs over two lines on the card for sure">A long product title that runs over two lines on the card for sure</a>
<p class="mizzey-saved__options">150 g<span class="mizzey-saved__qty"> · Qty 2</span></p>${ notes }</div>
<form class="mizzey-saved__form" method="post" action="/cart/">${ move }<div class="mizzey-cart__links"><button class="mizzey-cart__link mizzey-saved__remove" type="submit" name="mizzey_saved" value="remove">${ w.remove }</button>${ kind === 'sold' ? '' : `<button class="mizzey-cart__link mizzey-saved__wishlist" type="submit" name="mizzey_saved" value="wishlist">${ w.wish }</button>` }</div></form></li>`;
}

/** The box as saved_section() prints it, with `count` cards (folded with Show all from 12); `kinds` repeat over the cards. */
function box( w, count, kinds = [ 'dropped', 'rose', 'gone', 'sold', '' ], ids = Array.from( { length: count }, ( _, i ) => i + 1 ) ) {
	const rows = ids.map( ( id, i ) => card( w, id, kinds[ i % kinds.length ] ) ).join( '' );
	const more = count >= 12 ? `<button class="mizzey-saved__more" type="button" aria-expanded="false" aria-controls="mizzey-saved-list" data-all="${ w.all }" data-fewer="${ w.fewer }">${ w.all }</button>` : '';
	return `<details class="mizzey-saved" id="saved" open data-saved-count="${ count }"><summary class="mizzey-saved__summary"><img class="mizzey-saved__picture" src="/coming-soon.webp" alt="" width="112" height="112">
<h2 class="mizzey-saved__title">${ w.title } <span class="mizzey-saved__count"><bdi>(${ count })</bdi></span></h2><span class="mizzey-saved__aside">${ w.aside }</span><svg class="mizzey-saved__chevron" width="20" height="20"></svg></summary>
<div class="mizzey-saved__box"><div class="mizzey-saved__inside"><svg class="mizzey-saved__wave" viewBox="0 0 172 24" preserveAspectRatio="none" aria-hidden="true"><path d="M0 12C28 0 52 22 86 12S144 2 172 12V24H0Z"/></svg>
<ul class="mizzey-saved__list${ count >= 12 ? ' mizzey-saved__list--folded' : '' }" id="mizzey-saved-list" role="list">${ rows }</ul></div></div>${ more }<p class="mizzey-saved__kept">${ w.kept }</p></details>`;
}

/** One cart line's links as line() prints them (Remove, Save for later, Move to wishlist). */
const line = ( w ) => `<ul class="mizzey-cart__lines" role="list" style="list-style:none;margin:0;padding:0"><li class="mizzey-cart__line"><span class="mizzey-cart__tile" aria-hidden="true"></span><div class="mizzey-cart__main"><div class="mizzey-cart__links"><a class="mizzey-cart__link" href="#r">${ w.remove }</a><button class="mizzey-cart__link mizzey-cart__save" type="submit">${ w.save }</button><button class="mizzey-cart__link mizzey-cart__move" type="submit">${ w.wishLine }</button></div></div></li></ul>`;

const STEPPER = `<template id="mizzey-cart-saved-stepper"><span class="mizzey-stepper mizzey-cart__stepper mizzey-saved__stepper" role="group" data-label="Quantity of %s"><button type="button" class="mizzey-stepper__button mizzey-cart__less" aria-label="Decrease quantity"><svg width="22" height="22"></svg></button><span class="mizzey-stepper__value" dir="ltr"><span class="mizzey-cart__qty"></span></span><button type="button" class="mizzey-stepper__button mizzey-cart__more" aria-label="Increase quantity"><svg width="22" height="22"></svg></button></span></template>`;

const page = ( w, count, empty = false, kinds = undefined ) => `<!doctype html><html lang="${ w.lang }" dir="${ w.dir }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>${ CSS }</style>
<script type="importmap">{"imports":{"mizzey-theme/stepper":"/stepper.js","mizzey-theme/toast":"/stepper.js","mizzey-theme/saved-moves":"/saved-moves.js","mizzey-theme/saved-refusal":"/saved-refusal.js","mizzey-theme/saved-flight":"/saved-flight.js","mizzey-theme/saved-room":"/saved-room.js"}}</script></head><body style="margin:0">
<main class="mizzey-cart${ empty ? ' mizzey-cart--empty' : '' }" style="max-inline-size:840px;padding:16px;margin-inline:auto">${ empty ? '<div class="mizzey-empty mizzey-cart__empty"><a class="mizzey-cart__start" href="#s" style="display:block">Start shopping</a></div>' : line( w ) }${ box( w, count, kinds ) }</main>
<div data-cart-status='{"site":"/wp-json/mizzey/v1/","store":"/wp-json/wc/store/v1/cart"}' role="status"></div>
<template id="mizzey-cart-error"><p class="mizzey-cart__error" role="alert"><svg width="20" height="20"></svg><span></span></p></template>
<template id="mizzey-cart-updating"><span class="mizzey-loader" role="img" aria-label="Updating"><i></i><i></i><i></i></span></template>
${ STEPPER }
<script type="module" src="/cart-page.js"></script></body></html>`;

/* ---- The moves (C1-Account-Motion-Additions 5.1, 5.2) and where focus goes after them (16b) ------------------------- */

FILES[ '/header-lazy.js' ] = [ 'text/javascript', read( 'js', 'header-lazy.js' ) ];
FILES[ '/going.js' ] = [ 'text/javascript', read( 'js', 'going.js' ) ];
FILES[ '/css/going.css' ] = [ 'text/css', read( 'css', 'going.css' ) ];
FILES[ '/toast.js' ] = [ 'text/javascript', read( 'js', 'toast.js' ) ];
// The real press of header.js, as press-unit.cjs runs it (`press`).
FILES[ '/press-wp.js' ] = [ 'text/javascript', 'export const store = () => ( { state: {}, actions: {} } ); export const getContext = () => ( {} ); export const getElement = () => ( {} ); export const withSyncEvent = ( f ) => f;' ];
FILES[ '/header.js' ] = [ 'text/javascript', read( 'js', 'header.js' ) + '\npressFeedback();' ];

/** A cart line as line() prints it, with its picture, name, stepper and links (Save for later posts value "save"). */
const cartLine = ( w, key ) => `<li class="mizzey-cart__line" data-key="${ key }" style="padding-block:16px;border-block-end:1px solid #ccc"><a class="mizzey-cart__tile" href="#t" tabindex="-1" aria-hidden="true"><img alt="" width="96" height="96" loading="lazy" sizes="auto, 80px" srcset="/coming-soon.webp 112w" src="/coming-soon.webp"></a>
<div><a class="mizzey-cart__name" href="#t">Tea ${ key }</a><form class="mizzey-cart__form" method="post"><span class="mizzey-stepper"><button class="mizzey-stepper__button mizzey-cart__more" type="submit" name="q" value="more">+</button></span><div class="mizzey-cart__links">${ w.takes ? `<a class="mizzey-cart__link" href="#r">${ w.remove }</a>` : '' }<button class="mizzey-cart__link mizzey-cart__save" type="submit" name="mizzey_line" value="save">${ w.save }</button>${ w.moves ? `<button class="mizzey-cart__link mizzey-cart__move" type="submit" name="mizzey_move" value="${ key }">${ w.wishLine }</button>` : '' }</div></form></div></li>`;
const grid = ( w, keys, count, ids = undefined, boxed = count ) => `<div class="mizzey-cart__grid"><section class="mizzey-cart__lines">${ w.clear || '' }<ul role="list" style="list-style:none;margin:0;padding:0">${ keys.map( ( key ) => cartLine( w, key ) ).join( '' ) }</ul><div class="mizzey-cart__toasts-spot"></div><a class="mizzey-cart__continue" href="#shop">Continue shopping</a></section>${ w.summary?.call ? w.summary( keys ) : w.summary || '' }${ boxed ? box( w, count, w.kinds || [ '' ], ids ) : '' }</div>`;
/** The page's inside as the server prints it: the lines and the box, or the empty cart (no lines) with the box under it. */
const inside = ( w, keys, count, ids = undefined, boxed = count ) => keys.length ? '<h1 tabindex="-1">Cart</h1>' + grid( w, keys, count, ids, boxed )
	: `<div class="mizzey-empty mizzey-cart__empty"><div style="block-size:220px"></div><h1 class="mizzey-empty__title" tabindex="-1">Your cart is empty</h1><a class="mizzey-cart__start" href="#s" style="display:block">Start shopping</a></div>${ boxed ? box( w, count, w.kinds || [ '' ], ids ) : '' }<div class="mizzey-cart__toasts-spot"></div>`;

const FAILED = 'Something went wrong. Try again.';
const REFUSED = 'This item could not be saved. Try again.';

/** WooCommerce's own notices over the lines, as a ?add-to-cart= leaves them: on the page as sent, in no answer after it. */
const above = ( count = 0 ) => count ? `<div class="mizzey-cart__notices">${ '<div class="mizzey-notice" style="block-size:64px">Added to your cart</div>'.repeat( count ) }</div>` : '';

/** The cart page with lines and the box, the real toast module and the cart's notices; `api` answers as the routes do.
    (As on the page: .mizzey-cart has no padding, and what stands around it holds the margins that leave it.) */
async function openMoves( browser, w, keys, count, options = {} ) {
	// The saved ids as the box holds them: an id leaves with its card and comes back with an Undo.
	const state = { keys: [ ...keys ], ids: Array.from( { length: count }, ( _, i ) => i + 1 ), sent: [] };
	// `late`: the answer's pictures are other files, slow to come.
	const late = ( text ) => options.late ? text.replaceAll( '/coming-soon.webp', '/late.webp' ) : text;
	const answer = ( extra ) => JSON.stringify( { ...extra, mizzey_page: { html: late( inside( w, state.keys, state.ids.length, state.ids ) ), count: state.keys.length, saved: state.ids.length, nonce: 'n', items: [] } } );
	const kept = ( body ) => {
		const said = JSON.parse( body );
		said.mizzey_page.html = said.mizzey_page.html.replace( /<details class="mizzey-saved"[\s\S]*<\/details>|$/, '<div data-saved-keep hidden></div>' );
		return JSON.stringify( said );
	};
	const html = `<!doctype html><html lang="${ w.lang }" dir="${ w.dir }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><style>${ CSS }</style>
<style>${ options.real ? read( 'css', 'components.css' ) : '.mizzey-cart-toasts{position:fixed;inset-block-end:24px;inset-inline-end:24px;display:flex;flex-direction:column}' }</style>
<script type="importmap">{"imports":{"mizzey-theme/stepper":"/stepper.js","mizzey-theme/toast":"/toast.js","mizzey-theme/saved-moves":"/saved-moves.js","mizzey-theme/saved-refusal":"/saved-refusal.js","mizzey-theme/saved-flight":"/saved-flight.js","mizzey-theme/saved-room":"/saved-room.js","@wordpress/interactivity":"/wp-interactivity.js","mizzey-theme/header-lazy":"/header-lazy.js","mizzey-theme/going":"/going.js"}}</script></head><body style="margin:0">${ options.ways || '' }
<div class="mizzey-cart-page" style="display:flow-root"><main class="mizzey-cart${ keys.length ? '' : ' mizzey-cart--empty' }" style="max-inline-size:840px;margin-inline:auto">${ inside( w, keys, count ).replace( '<div class="mizzey-cart__grid">', '$&' + above( options.above ) ) }${ w.rail || '' }</main></div>${ options.foot || '' }
${ options.real ? toasts( w, { site: '/wp-json/mizzey/v1/', store: '/wp-json/wc/store/v1/cart', failed: FAILED, note: options.arrived || '' } ) : `<div class="mizzey-cart-toasts" aria-live="polite" data-home=".mizzey-cart__toasts-spot"></div>
<div data-cart-status='{"site":"/wp-json/mizzey/v1/","store":"/wp-json/wc/store/v1/cart","failed":"${ FAILED }","removed":"%s removed","cleared":"All items removed"}' role="status"></div>` }
${ options.real ? '' : [ 'saved', 'unsaved', 'note', 'moved', 'removed' ].map( ( kind ) => `<template id="mizzey-cart-toast-${ kind }"><div class="mizzey-notice" role="status"><p class="mizzey-notice__text"></p><a class="mizzey-notice__action" href="#undo">Undo</a></div></template>` ).join( '' ) }
<template id="mizzey-cart-updating"><span class="mizzey-loader" role="img" aria-label="Updating"><i></i><i></i><i></i></span></template>
<template id="mizzey-cart-error"><p class="mizzey-cart__error" role="alert"><svg width="20" height="20"></svg><span></span></p></template>
${ STEPPER }
<script type="module" src="/cart-page.js"></script></body></html>`;
	const made = await browser.newContext( { viewport: { width: 1440, height: 1400 }, ...options.context } );
	await made.route( '**/*', async ( route ) => {
		const url = new URL( route.request().url() );
		if ( url.origin !== ORIGIN ) return route.abort();
		// A failed download of saved-moves.js (a dropped connection).
		if ( options.noMoves && url.pathname === '/saved-moves.js' ) return route.abort( undefined, state.asked = ( state.asked || 0 ) + 1 );
		if ( url.pathname === '/late.webp' ) await new Promise( ( done ) => setTimeout( done, options.late ) );
		const file = FILES[ url.pathname.replace( 'late', 'coming-soon' ) ];
		// A slow connection: the motion's two modules take their time.
		if ( options.slow && /saved-(moves|flight)\.js$/.test( url.pathname ) ) await new Promise( ( done ) => setTimeout( done, options.slow ) );
		if ( file ) return route.fulfill( { contentType: file[ 0 ], body: file[ 1 ] } ).catch( () => null );
		if ( ! url.pathname.startsWith( '/wp-json/' ) ) return route.fulfill( { contentType: 'text/html', body: options.press ? html.replace( '"/wp-interactivity.js"', '"/press-wp.js"' ).replace( '</body>', '<script type="module" src="/header.js"></script></body>' ) : html } );
		// Only a saved route prints the box; every other answer keeps the one on the page (cart-page.php, data-saved-keep).
		const json = ( body ) => route.fulfill( { contentType: 'application/json', body: url.pathname.includes( '/v1/saved/' ) ? body : kept( body ) } );
		// The read after a refused write: the cart as the server has it.
		if ( route.request().method() === 'GET' ) return json( answer( {} ) );
		const [ , id, kind ] = url.pathname.match( /saved\/(\w+)\/?(\w*)$/ ) || [];
		state.sent.push( url.pathname );
		// The server takes a moment, as it does (`delay`, 150 ms unless a check says otherwise).
		await new Promise( ( done ) => setTimeout( done, options.delay ?? 150 ) );
		if ( options.refuse ? options.refuse === id : options.refuseRemove ) return route.fulfill( { status: 409, contentType: 'application/json', body: JSON.stringify( { message: REFUSED, code: options.code || 'mizzey_saved_refused' } ) } );
		// The cart's own Move to wishlist.
		if ( url.pathname.endsWith( 'wishlist/from-cart' ) ) {
			const { key } = JSON.parse( route.request().postData() );
			state.keys = state.keys.filter( ( one ) => one !== key );
			return json( answer( {} ) );
		}
		// The cart's own Remove and its Undo.
		if ( url.pathname.endsWith( 'remove-item' ) ) {
			state.took = JSON.parse( route.request().postData() ).key;
			state.was = state.keys.indexOf( state.took );
			state.keys = state.keys.filter( ( one ) => one !== state.took );
			return json( answer( {} ) );
		}
		if ( url.pathname.endsWith( 'cart/remove-all' ) ) {
			[ state.took, state.was, state.keys ] = [ state.keys, 0, [] ];
			return json( answer( { keys: state.took } ) );
		}
		if ( url.pathname.endsWith( 'cart/undo' ) ) {
			state.keys.splice( state.was, 0, ...[ state.took ].flat() );
			return json( answer( {} ) );
		}
		if ( id === 'save' ) {
			const { key } = JSON.parse( route.request().postData() );
			state.was = state.keys.indexOf( key );
			state.keys = state.keys.filter( ( one ) => one !== key );
			// The newest save stands first, as the server lists them (SavedForLater).
			state.ids.unshift( Math.max( 0, ...state.ids ) + 1 );
			return json( answer( { id: state.ids[ 0 ], message: options.say || 'Saved for later', note: options.note } ) );
		}
		state.ids = state.ids.filter( ( one ) => one !== Number( id ) );
		if ( kind === 'cart' ) {
			// An Undo of a save says so, and the server puts the line back in its old place (SavedForLater::place()).
			const place = JSON.parse( route.request().postData() ).undo ? state.was : state.keys.length;
			state.keys.splice( place, 0, 'k' + id );
			return json( answer( { key: 'k' + id, message: 'Moved to cart' } ) );
		}
		if ( kind === 'undo' ) state.ids = [ ...state.ids, Number( id ) ].sort( ( a, b ) => a - b );
		return json( answer( { message: options.say || ( 'wishlist' === kind ? 'Moved to your wishlist' : 'Removed' ), token: 't', ...( kind === 'undo' && options.undoNote ? { note: options.undoNote } : {} ) } ) );
	} );
	const tab = await made.newPage();
	await tab.goto( ORIGIN + '/cart/' + ( options.hash || '' ) );
	await tab.waitForFunction( () => performance.getEntriesByType( 'resource' ).some( ( e ) => e.name.endsWith( '/cart-page.js' ) ) );
	await tab.waitForTimeout( 50 );
	return { made, tab, state };
}

/** The cart's notices and words as messages() prints them, from cart-page.php itself on the test shim. */
const MESSAGES = `namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; $theme = $argv[2]; require $theme . '/tests/wp-shim.php';
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function add_action(...$a) {} function add_filter(...$a) {}
function wc_get_account_endpoint_url($e) { return '/wishlist/'; } function wp_json_encode($v) { return json_encode($v); }
require_once $theme . '/inc/icons.php'; require_once $theme . '/inc/components.php'; require_once $theme . '/inc/cart-page.php'; require $argv[3];
echo \\MizzeySite\\Theme\\CartPage\\messages(json_decode($argv[4], true)); }`;
/** The saved box's logo as cart-page.php reads it, where the footer of this language is the theme file, with no logo in it. */
const LOGO = `namespace { $GLOBALS['mizzey_preview_locale'] = 'ar'; $theme = $argv[1]; require $theme . '/tests/wp-shim.php'; const FOOTER = '{"darkLogo":77}';
function add_action(...$a) {} function add_filter(...$a) {} function get_stylesheet() { return 'mizzey-theme'; }
function get_block_template(...$a) { return (object) ['content' => '{}']; }
function get_posts($q) { return !empty($q['suppress_filters']) && 'wp_template_part' === $q['post_type'] && 'footer' === $q['name'] && 'mizzey-theme' === $q['tax_query'][0]['terms'] ? [(object) ['post_content' => FOOTER]] : []; }
function parse_blocks($c) { return [['blockName' => 'core/group', 'attrs' => [], 'innerBlocks' => [['blockName' => 'mizzey/site-footer', 'attrs' => json_decode($c, true), 'innerBlocks' => []]]]]; }
function wp_get_attachment_image($id, ...$a) { return '<img data-id="' . $id . '">'; }
require_once $theme . '/inc/icons.php'; require_once $theme . '/inc/components.php'; require_once $theme . '/inc/cart-page.php'; echo \\MizzeySite\\Theme\\CartPage\\saved_logo(); }`;
const toasts = ( w, config ) => execFileSync( 'php', [ '-r', MESSAGES, '--', w.lang, THEME, path.join( __dirname, '..', '..', 'src', 'Cart', 'SavedForLater.php' ), JSON.stringify( config ) ], { encoding: 'utf8' } );
const NEWEST = { en: 'We kept your 50 most recent saved items.', ar: 'احتفظنا بأحدث 50 منتجًا محفوظًا.' };

/** The room lent to a scroll has gone again: no screen of blank page under the cart. */
const level = async ( tab ) => assert.equal( await tab.locator( 'main' ).evaluate( ( el ) => el.style.marginBlockEnd ), '', 'No room left under the cart' );

/** Where each selector stands, frame by frame, for about a second from now. */
const track = ( tab, selectors ) => tab.evaluate( ( list ) => {
	window.frames_ = [];
	window.times_ = [];
	const loop = ( now ) => {
		window.times_.push( now );
		window.frames_.push( list.map( ( one ) => document.querySelector( one )?.getBoundingClientRect().y ?? null ) );
		if ( window.frames_.length < 75 ) requestAnimationFrame( loop );
	};
	requestAnimationFrame( loop );
}, selectors );

/** Where one selector's box stands (x, y, width), frame by frame, for about a second from now. */
const trackBox = ( tab, selector ) => tab.evaluate( ( one ) => {
	window.boxes_ = [];
	const loop = () => {
		const box = document.querySelector( one )?.getBoundingClientRect();
		window.boxes_.push( box ? [ box.x, box.y, box.width, box.bottom ] : null );
		if ( window.boxes_.length < 75 ) requestAnimationFrame( loop );
	};
	requestAnimationFrame( loop );
}, selector );

/**
 * Every frame of a move for `ms`: where the moving picture is seen (its line, its flight, its card) and anything of the
 * page that jumped more than 40 px in one frame with nothing animating it.
 */
const watch = ( tab, from, to, ms = 2600 ) => tab.evaluate( ( [ from, to, ms ] ) => {
	const start = performance.now();
	const seen = window.watched_ = { pictures: [], jumps: [], veil: 0, scroll: [], empty: [] };
	// By what each one is, not by its element: a repaint makes new elements, and its jump is the one to see.
	const named = ( el ) => el.dataset.key ? 'line ' + el.dataset.key : el.dataset.saved ? 'card ' + el.dataset.saved : el.classList[ 0 ] || el.tagName;
	let was = new Map();
	const shows = ( el ) => {
		let light = 1;
		for ( let at = el; at && at.nodeType === 1; at = at.parentElement ) {
			const style = getComputedStyle( at );
			if ( style.visibility === 'hidden' ) return 0;
			light *= style.opacity;
		}
		return el.checkVisibility() ? light : 0;
	};
	const moved = ( el ) => {
		for ( let at = el; at; at = at.parentElement ) if ( at.getAnimations().some( ( one ) => one.playState === 'running' ) ) return true;
		return document.querySelector( 'main' ).getAnimations( { subtree: true } ).some( ( one ) => [ 'height', 'maxBlockSize', 'blockSize' ].some( ( key ) => key in ( one.effect.getKeyframes()[ 0 ] || {} ) ) );
	};
	const loop = () => {
		const now = Math.round( performance.now() - start );
		const best = [ [ 'flight', '.mizzey-cart--flight [class$="__tile"]' ], [ 'from', from + ':not(.is-saving) [class$="__tile"]' ], [ 'to', to + ' [class$="__tile"]' ] ].map( ( [ name, one ] ) => {
			const el = [ ...document.querySelectorAll( one ) ].find( ( each ) => ! each.closest( '.mizzey-cart--veil, [data-saved="0"]' ) );
			const box = el?.getBoundingClientRect();
			return { name, light: el ? shows( el ) : 0, x: box?.x, y: box?.y, w: box?.width };
		} ).filter( ( one ) => one.light > 0.15 && one.w > 4 );
		seen.pictures.push( [ now, best ] );
		seen.scroll.push( scrollY );
		const veil = document.querySelector( '.mizzey-cart--veil' );
		if ( veil && [ ...veil.children ].some( ( one ) => shows( one ) < 1 ) ) seen.veil++;
		const none = document.querySelector( '.mizzey-cart__empty' );
		if ( none ) seen.empty.push( shows( none ) );
		const stands = new Map();
		for ( const el of document.querySelectorAll( 'main > h1, .mizzey-cart__line, .mizzey-saved__row, .mizzey-saved__summary, .mizzey-cart__continue, .mizzey-saved__box' ) ) {
			if ( el.closest( '[inert]' ) || ! shows( el ) ) continue;
			const box = el.getBoundingClientRect(), name = named( el ), before = was.get( name );
			const at = [ box.x, box.y + scrollY ];
			if ( before && Math.hypot( at[ 0 ] - before[ 0 ], at[ 1 ] - before[ 1 ] ) > 40 && ! moved( el ) ) seen.jumps.push( [ now, name, before.map( Math.round ).join(), at.map( Math.round ).join() ] );
			stands.set( name, at );
		}
		was = stands;
		if ( now < ms ) requestAnimationFrame( loop );
	};
	requestAnimationFrame( loop );
}, [ from, to, ms ] );

/** The frames of a watch() that show no picture between its first and `until`, and where the flight ended by the card. */
async function flown( tab, label ) {
	const seen = await tab.evaluate( () => window.watched_ );
	const gone = seen.pictures.filter( ( [ , best ] ) => ! best.length ).map( ( [ now ] ) => now );
	const both = seen.pictures.filter( ( [ , best ] ) => best.some( ( one ) => one.name === 'flight' ) && best.some( ( one ) => one.name === 'to' ) ).at( -1 );
	assert.deepEqual( seen.jumps, [], `${ label }: nothing jumps without a motion` );
	const named = ( name ) => seen.pictures.map( ( [ , best ] ) => best.find( ( one ) => one.name === name ) );
	const flights = named( 'flight' );
	const first = flights.findIndex( Boolean );
	const stood = first > 0 && named( 'from' ).slice( 0, first ).filter( Boolean ).at( -1 );
	if ( stood ) assert.ok( Math.hypot( flights[ first ].x - stood.x, flights[ first ].y - stood.y ) < 12, `${ label }: the picture leaves from where it stood (${ stood.x },${ stood.y } then ${ flights[ first ].x },${ flights[ first ].y })` );
	return { ...seen, gone, both: both && [ both[ 1 ].find( ( one ) => one.name === 'flight' ), both[ 1 ].find( ( one ) => one.name === 'to' ) ] };
}

/** A smooth move: it went the whole way over several frames, never more than a third of it in one. */
function smooth( frames, column, label ) {
	const ys = frames.map( ( row ) => row[ column ] ).filter( ( y ) => y !== null );
	const total = Math.abs( ys[ ys.length - 1 ] - ys[ 0 ] );
	const steps = ys.slice( 1 ).map( ( y, i ) => Math.abs( y - ys[ i ] ) );
	assert.ok( total > 40, `${ label } moved (${ Math.round( total ) } px)` );
	assert.ok( steps.filter( ( step ) => step > 0.5 ).length >= 5, `${ label } moved over several frames` );
	assert.ok( Math.max( ...steps ) < total / 3, `${ label }: no one-frame jump (largest step ${ Math.round( Math.max( ...steps ) ) } of ${ Math.round( total ) } px)` );
	return ys;
}

async function open( browser, w, count, width, options = {} ) {
	const made = await browser.newContext( { viewport: { width, height: 900 }, ...options } );
	await made.route( '**/*', ( route ) => {
		const url = new URL( route.request().url() );
		if ( url.origin !== ORIGIN ) return route.abort();
		const file = FILES[ url.pathname ];
		if ( url.pathname.startsWith( '/wp-json/' ) ) return options.api ? options.api( route ) : route.fulfill( { status: 404, contentType: 'application/json', body: '{}' } );
		// The refusal's own module, held back as a slow connection would (the loader stays until it answers).
		if ( url.pathname === '/saved-refusal.js' && options.refusalLate ) return options.refusalLate.then( () => route.fulfill( { contentType: file[ 0 ], body: file[ 1 ] } ) );
		return file ? route.fulfill( { contentType: file[ 0 ], body: file[ 1 ] } ) : route.fulfill( { contentType: 'text/html', body: page( w, count, options.empty, options.kinds ) } );
	} );
	const tab = await made.newPage();
	await tab.goto( ORIGIN + '/cart/' );
	await tab.waitForFunction( () => document.querySelector( '.mizzey-saved' ) && performance.getEntriesByType( 'resource' ).some( ( e ) => e.name.endsWith( '/cart-page.js' ) ) );
	await tab.waitForTimeout( 50 );
	return { made, tab };
}

const box4 = ( tab, selector ) => tab.locator( selector ).first().evaluate( ( el ) => {
	const r = el.getBoundingClientRect();
	const s = getComputedStyle( el );
	return { w: Math.round( r.width ), h: Math.round( r.height ), x: Math.round( r.x ), y: Math.round( r.y ), radius: s.borderRadius, pad: s.padding, bg: s.backgroundColor, display: s.display, font: s.fontSize + '/' + ( Math.round( parseFloat( s.lineHeight ) * 100 ) / 100 ) + 'px ' + s.fontWeight };
} );


/* ---- The mini cart under an empty cart with saves ---------------------------------------------------------------- */

const INTERACTIVITY = ( () => {
	for ( let dir = path.resolve( THEME, '..' ); dir !== path.dirname( dir ); dir = path.dirname( dir ) ) {
		const file = path.join( dir, 'app', 'wp', 'wp-includes', 'js', 'dist', 'script-modules', 'interactivity', 'index.min.js' );
		if ( fs.existsSync( file ) ) return file;
	}
	return process.env.MIZZEY_WP_PATH ? path.join( process.env.MIZZEY_WP_PATH, 'wp-includes', 'js', 'dist', 'script-modules', 'interactivity', 'index.min.js' ) : null;
} )();

if ( INTERACTIVITY && fs.existsSync( INTERACTIVITY ) ) FILES[ '/wp-interactivity.js' ] = [ 'text/javascript', fs.readFileSync( INTERACTIVITY ) ];

/** render() and its state, from mini-cart.php itself (the shim stands in for WordPress). */
const RENDER = `namespace MizzeySite\\Theme\\AccountHub { function saved_items(): int { return 0; } }
namespace MizzeySite\\Theme\\Header { function classes(string ...$n): string { return implode(' ', $n); } }
namespace MizzeySite\\Theme\\CartPage { function saved_logo(): string { return '<span class="mizzey-saved__logo" aria-hidden="true"><img class="mizzey-saved__logo-image" alt="" width="280" height="96" src="/coming-soon.webp"></span>'; } }
namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; $theme = $argv[2]; require $theme . '/tests/wp-shim.php';
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function _x($t, $c, $d = 'default') { return __($t, $d); }
function _nx($s, $p, $n, $c, $d = 'default') { return _n($s, $p, $n, $d); } function esc_url_raw($u) { return $u; }
function rest_url($p = '') { return 'http://store.test/wp-json/' . $p; } function wp_create_nonce($a) { return 'rest-nonce'; }
function is_user_logged_in() { return '1' === $GLOBALS['argv'][3]; } function wc_get_cart_url() { return 'http://store.test/cart/'; }
function wc_get_checkout_url() { return 'http://store.test/checkout/'; } function wc_get_page_permalink($p) { return 'http://store.test/shop/'; }
function home_url($p = '') { return 'http://store.test' . $p; } function get_theme_file_uri($p) { return '/' . $p; }
function get_theme_file_path($p) { return '/none/' . $p; } function add_action(...$a) {} function add_filter(...$a) {} function wp_enqueue_style(...$a) {}
function wp_interactivity_state($s, $st) { $GLOBALS['mini_state'] = $st; } function get_option($o) { return 'excl'; } function is_admin() { return false; }
function WC() { return null; } require $theme . '/inc/icons.php'; require $theme . '/inc/components.php'; require $theme . '/inc/mini-cart.php';
echo json_encode(['html' => \\MizzeySite\\Theme\\MiniCart\\render(), 'state' => $GLOBALS['mini_state']]); }`;
const rendered = ( lang, signed ) => JSON.parse( execFileSync( 'php', [ '-r', RENDER, '--', lang, THEME, signed ? '1' : '0' ], { encoding: 'utf8' } ) );

const PRICES = { currency_minor_unit: 2, currency_thousand_separator: ',', currency_decimal_separator: '.', currency_prefix: 'EGP ', currency_suffix: '' };
// The options as the server's own code sends them (SavedForLater::labels()), never a shape written here.
const asked = ( ...args ) => JSON.parse( execFileSync( 'php', [ path.join( __dirname, '_saved-server.php' ), ...args ], { encoding: 'utf8' } ) );
const OPTIONS = asked( 'options' );
const SAVES = [ 1, 2, 3 ].map( ( id ) => ( { id, product_id: 10 + id, variation_id: 0, name: 'A long product title that runs over two lines on the card for sure ' + id, url: '#p' + id,
	options: id === 2 ? [] : OPTIONS, quantity: id === 1 ? 2 : 1, price: 'EGP 1,750', was: '', price_change: null, price_note: '', availability: id === 2 ? 'not_available' : 'available',
	label: id === 2 ? 'Not available now' : '', image: '/coming-soon.webp', srcset: '' } ) );
const LINE = { key: 'k1', name: 'Tea', permalink: '#t', images: [], variation: [], prices: { price: '175000', ...PRICES }, quantity: 1, quantity_limits: { minimum: 1, maximum: 10, multiple_of: 1, editable: true } };

/** The two ways to the saved list (specs/076 FR-010, FR-011) as account_menu() and section_links() print them. */
const WAYS = `namespace MizzeySite\\Cart { class SavedForLater { static function count(): int { return (int) $GLOBALS['argv'][3]; } } }
namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; $theme = $argv[2]; require $theme . '/tests/wp-shim.php';
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function _x($t, $c, $d = 'default') { return __($t, $d); }
function add_action(...$a) {} function add_filter(...$a) {} function get_current_user_id() { return 7; } function wp_interactivity_state(...$a) {}
class WP_User { public $ID = 7; public $first_name = 'Nour'; public $user_email = 'nour@example.test'; } function wp_get_current_user() { return new WP_User(); } function wp_hash($d) { return md5($d); }
function wc_get_cart_url() { return '/cart/'; } function wc_get_account_endpoint_url($e) { return '/account/' . $e . '/'; } function wc_logout_url() { return '/out/'; }
foreach (['icons', 'components', 'mini-cart', 'account-hub', 'header'] as $file) { require_once $theme . '/inc/' . $file . '.php'; }
echo json_encode(['menu' => \\MizzeySite\\Theme\\Header\\account_menu(), 'pills' => \\MizzeySite\\Theme\\AccountHub\\section_links('orders')]); }`;
const wayParts = ( lang, count ) => JSON.parse( execFileSync( 'php', [ '-r', WAYS, '--', lang, THEME, String( count ) ], { encoding: 'utf8' } ) );
/** Both on one page, with the real Interactivity runtime and header-lazy.js started as header.js starts it. */
const ways = ( w, count ) => {
	const { menu, pills } = wayParts( w.lang, count );
	return `<style>.mizzey-header__account-list:not(:popover-open){display:none}</style><div id="pills">${ pills }</div><button type="button" popovertarget="mizzey-header-account-menu" id="menu-button">Account</button>${ menu }
<script type="application/json" id="wp-script-module-data-@wordpress/interactivity">${ JSON.stringify( { state: { 'mizzey/mini-cart': { savedCount: count || '' } } } ) }</script>
<script type="module">import '@wordpress/interactivity'; import { tuck } from 'mizzey-theme/header-lazy'; const root = document.createElement( 'div' );
root.dataset.wpContext = '{"rest":"/wp-json/mizzey/v1/header","nonce":"n"}'; tuck( root, () => {} ); document.documentElement.dataset.lazy = '';</script>`;
};
/** What each way says now: its number and its hidden words, both empty with nothing saved; "hidden" if it is not shown. */
const wayWords = ( tab ) => tab.evaluate( () => [ ...document.querySelectorAll( '[data-saved-way]' ) ].map( ( li ) => ( li.hidden ? 'hidden' : li.querySelector( 'bdi' ).textContent + ( li.querySelector( '.mizzey-visually-hidden' )?.textContent || '' ) ) ) );
const waysSay = async ( tab, want, label = '' ) => {
	for ( let i = 0; i < 50 && JSON.stringify( await wayWords( tab ) ) !== JSON.stringify( want ); i++ ) await tab.waitForTimeout( 100 );
	assert.deepEqual( await wayWords( tab ), want, label );
};
const allWays = ( count, copies = 1 ) => Array( copies ).fill( count ? [ String( count ), `${ count }, ${ count } saved item${ count > 1 ? 's' : '' }` ] : [ '', '' ] ).flat();

/** A shop page with the mini cart open at `width`; the server is this test: `seen` keeps every request to the APIs. */
async function openMini( browser, w, width, options = {} ) {
	const { html, state } = rendered( w.lang, options.signed );
	const seen = [];
	// The ids removed; `options.slow` holds every read after the first back that long, as a slow server would.
	const gone = new Set();
	let reads = 0;
	// `options.lines` starts the cart with a line; `options.count` is the saved count the cart reports; `options.listFails` fails the list read.
	let lines = options.lines ? [ LINE ] : [];
	const count = options.count ?? null;
	const made = await browser.newContext( { viewport: { width, height: 900 }, ...options.context } );
	await made.route( '**/*', async ( route ) => {
		const request = route.request();
		const url = new URL( request.url() );
		if ( url.origin !== ORIGIN ) return route.abort();
		const json = ( body, status = 200 ) => route.fulfill( { status, contentType: 'application/json', body: JSON.stringify( body ) } );
		if ( url.pathname.startsWith( '/wp-json/' ) ) {
			seen.push( { path: url.pathname, method: request.method(), headers: request.headers(), body: request.postData() } );
			if ( url.pathname.endsWith( '/cart' ) && request.method() === 'GET' && url.pathname.includes( 'wc/store' ) ) {
				if ( reads++ && options.slow ) await new Promise( ( done ) => setTimeout( done, options.slow ) );
				return json( { items: lines, items_count: lines.length, totals: { total_items: lines.length ? '175000' : '0', ...PRICES }, extensions: { ...( options.delivery && lines.length ? { mizzey: { free_shipping: { free: false, amount_needed: 250, amount_minimum: 2000 } } } : {} ), 'mizzey-saved': { count: options.one ? 1 - gone.size : count ?? ( lines.length ? 2 : 3 ) } } } );
			}
			if ( url.pathname === '/wp-json/mizzey/v1/saved' && options.listFails ) return json( { message: 'no' }, 500 );
			if ( url.pathname === '/wp-json/mizzey/v1/saved' ) {
				const items = ( options.one ? SAVES.slice( 0, 1 ) : lines.length ? SAVES.slice( 1 ) : SAVES ).filter( ( item ) => ! gone.has( item.id ) ).map( ( item ) => ( options.sold && item.id === 2 ? { ...item, availability: 'no_longer_sold', label: 'No longer sold', price: '' } : item ) );
				return json( { items, note: '', nonce: 'cart-nonce' } );
			}
			const act = url.pathname.match( /saved\/(\d+)\/(\w+)$/ );
			if ( act && options.held ) await new Promise( ( done ) => setTimeout( done, options.held ) );
			if ( act && options.dropped ) return route.abort( 'internetdisconnected' );
			if ( act && act[ 2 ] === 'cart' ) {
				lines = [ LINE ];
				return json( { status: 200, message: 'Moved to your cart' } );
			}
			if ( act ) gone[ act[ 2 ] === 'undo' ? 'delete' : 'add' ]( Number( act[ 1 ] ) );
			if ( act && act[ 2 ] === 'remove' ) return json( { status: 200, message: 'Removed', token: 'a'.repeat( 32 ), undo_seconds: 5 } );
			if ( act && act[ 2 ] === 'undo' ) return json( { status: 200, message: 'Back in your saved items', note: options.undoNote || '' } );
			return json( { message: 'no' }, 404 );
		}
		const file = { '/mini-cart.js': [ 'text/javascript', read( 'js', 'mini-cart.js' ) ], '/mini-cart-saves.js': [ 'text/javascript', read( 'js', 'mini-cart-saves.js' ) ], '/mini-cart-gap.js': [ 'text/javascript', read( 'js', 'mini-cart-gap.js' ) ], '/header-lazy.js': FILES[ '/header-lazy.js' ], '/going.js': FILES[ '/going.js' ], '/css/going.css': FILES[ '/css/going.css' ], '/stepper.js': [ 'text/javascript', '' ], '/wp-interactivity.js': [ 'text/javascript', fs.readFileSync( INTERACTIVITY ) ],
			'/assets/css/mini-cart-saves.css': [ 'text/css', read( 'css', 'mini-cart-saves.css' ) ],
			'/assets/images/coming-soon-112.webp': [ 'image/webp', read( 'images', 'coming-soon-112.webp' ) ], '/coming-soon.webp': [ 'image/webp', read( 'images', 'coming-soon-112.webp' ) ] }[ url.pathname ];
		if ( file ) return route.fulfill( { contentType: file[ 0 ], body: file[ 1 ] } );
		const css = [ 'tokens.css', 'components.css', 'mini-cart.css' ].map( ( name ) => read( 'css', name ).toString() ).join( '\n' );
		return route.fulfill( { contentType: 'text/html', body: `<!doctype html><html lang="${ w.lang }" dir="${ w.dir }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>${ css }</style>${ options.context?.hasTouch ? `<script>${ read( 'js', 'early-taps.js' ) }</script>` : '' }
<script type="importmap">{"imports":{"@wordpress/interactivity":"/wp-interactivity.js","mizzey-theme/stepper":"/stepper.js","mizzey-theme/mini-cart-saves":"/mini-cart-saves.js","mizzey-theme/mini-cart-gap":"/mini-cart-gap.js","mizzey-theme/header-lazy":"/header-lazy.js","mizzey-theme/going":"/going.js"}}</script>
<script type="application/json" id="wp-script-module-data-@wordpress/interactivity">${ JSON.stringify( { state: { 'mizzey/mini-cart': { ...state, savedCount: options.waysCount ?? state.savedCount } } } ) }</script></head><body style="margin:0">${ options.ways || '' }${ html }
<script type="module">import '/wp-interactivity.js'; import { openMiniCart } from '/mini-cart.js'; window.told = []; document.addEventListener( 'mizzey-cart-changed', ( e ) => window.told.push( e.detail.count ) ); window.openMini = openMiniCart; document.documentElement.setAttribute( 'data-mizzey-ready', '' );</script></body></html>` } );
	} );
	const tab = await made.newPage();
	await tab.goto( ORIGIN + '/shop/' );
	await tab.waitForFunction( () => typeof window.openMini === 'function' );
	await tab.evaluate( () => window.openMini() );
	await tab.locator( options.lines || options.count === 0 || options.listFails ? '#mizzey-mini-cart[data-state="ready"]' : '.mizzey-minicart__saves:not([hidden])' ).waitFor( { state: 'attached', timeout: 5000 } );
	await tab.evaluate( () => Promise.all( document.getAnimations().map( ( a ) => a.finished.catch( () => null ) ) ) );
	await tab.waitForTimeout( 400 );
	return { made, tab, seen };
}

/** On a touch screen a tap leaves :hover behind; the notices still go after their five seconds, on the page and in the drawer. */
async function touchNotes( browser, name, check ) {
	const touch = { hasTouch: true, isMobile: true };
	const tap = async ( tab, spot ) => {
		await spot.scrollIntoViewIfNeeded();
		const r = await spot.boundingBox();
		await tab.touchscreen.tap( r.x + r.width / 2, r.y + r.height / 2 );
	};
	await check( `${ name } touch, page: a notice that was tapped goes after five seconds`, async () => {
		const { made, tab } = await openMoves( browser, EN, [ 'k1', 'k2' ], 2, { real: true, context: { ...touch, viewport: { width: 390, height: 1400 } } } );
		await tap( tab, tab.locator( '[data-key="k1"] .mizzey-cart__save' ) );
		const notice = tab.locator( '.mizzey-cart-toasts .mizzey-notice' );
		await notice.waitFor( { timeout: 5000 } );
		await tab.waitForTimeout( 600 );
		await tap( tab, notice.locator( '.mizzey-notice__text' ) );
		await tab.waitForTimeout( 1000 );
		assert.equal( await notice.count(), 1, 'A tap does not close it' );
		await tab.waitForTimeout( 5200 );
		assert.equal( await notice.count(), 0, 'Gone' );
		await made.close();
	} );
	if ( ! INTERACTIVITY || ! fs.existsSync( INTERACTIVITY ) ) return;
	await check( `${ name } touch, mini cart: the note goes five seconds after a tap on it, and after a tapped Undo`, async () => {
		const { made, tab } = await openMini( browser, EN, 390, { context: touch } );
		const note = tab.locator( '.mizzey-minicart__note-box' );
		await tap( tab, tab.locator( '.mizzey-minicart__card-link' ).first() );
		const undo = tab.locator( '.mizzey-minicart__undo' );
		await undo.waitFor( { state: 'visible', timeout: 5000 } );
		await tab.waitForTimeout( 300 );
		const ringed = () => tab.evaluate( () => document.querySelectorAll( ':focus-visible' ).length );
		assert.equal( await ringed(), 0, 'No ring after the tap on Remove' );
		assert.equal( await note.evaluate( ( el ) => el.matches( ':focus-within' ) ), false, 'The tap does not put the focus on Undo, which would hold the note' );
		await tap( tab, undo );
		await tab.waitForTimeout( 300 );
		assert.equal( await ringed(), 0, 'No ring after the tap on Undo' );
		await tab.waitForTimeout( 1000 );
		assert.equal( await undo.isVisible(), false, 'Undo is used' );
		assert.equal( await note.isVisible(), true, 'Its answer shows' );
		await tab.waitForTimeout( 5000 );
		assert.equal( await note.isVisible(), false, 'Gone after a tapped Undo' );
		await tap( tab, tab.locator( '.mizzey-minicart__card-link' ).first() );
		await undo.waitFor( { state: 'visible', timeout: 5000 } );
		await tap( tab, note.locator( 'span' ).last() );
		await tab.waitForTimeout( 5900 );
		assert.equal( await note.isVisible(), false, 'Gone after a tap on its words' );
		await made.close();
	} );
}

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const failures = [];
	const check = async ( name, body ) => {
		// MZ_ONLY runs only the checks whose name holds it, for a quick loop.
		if ( process.env.MZ_ONLY && ! name.includes( process.env.MZ_ONLY ) ) return;
		try {
			await body();
			console.log( 'ok - ' + name );
		} catch ( error ) {
			failures.push( name );
			console.log( 'not ok - ' + name + '\n  ' + String( error.message ).split( '\n' ).slice( 0, +( process.env.MZ_LINES || 4 ) ).join( '\n  ' ) );
		}
	};
	const chromium = await loaded.pw.chromium.launch( loaded.launch );

	for ( const w of [ EN, AR ] ) {
		const ar = w.dir === 'rtl';
		const pick = ( en, arabic ) => ( ar ? arabic : en );
		const shadow = ( tab, selector ) => tab.locator( selector ).first().evaluate( ( el ) => getComputedStyle( el ).boxShadow );
		// The 1px ring at Royal Indigo 8% (the colour may compute as rgba or as color(srgb ...)).
		const RING = /(rgba\(38, 59, 115, 0\.08\)|color\(srgb 0\.149\d* 0\.231\d* 0\.45\d* \/ 0\.08\)) 0px 0px 0px 1px/;
		const end = ( b ) => b.y + b.h;

		await check( `${ w.lang } 1440: the lid, the box and three cards to a row, measured against the board`, async () => {
			const { made, tab } = await open( chromium, w, 3, 1440, { kinds: [ '' ] } );
			assert.equal( await tab.locator( '.mizzey-saved' ).evaluate( ( el ) => el.open ), true, 'Open from 768' );
			const lid = await box4( tab, '.mizzey-saved__summary' );
			assert.deepEqual( [ lid.w, lid.h, lid.radius, lid.pad ], [ 840, 72, '20px', pick( '0px 24px 0px 10px', '0px 10px 0px 24px' ) ], 'Lid 840x72, radius 20, padding 0 24 0 10' );
			assert.ok( ( await shadow( tab, '.mizzey-saved__summary' ) ).match( RING ), 'Lid ring shadow' );
			assert.equal( await tab.locator( '.mizzey-saved__chevron' ).isVisible(), false, 'No chevron on the desktop lid' );
			const pic = await box4( tab, '.mizzey-saved__picture' );
			assert.deepEqual( [ pic.w, pic.h, pic.radius ], [ 52, 52, '14px' ], 'Coming soon picture 52 at radius 14' );
			assert.ok( ( await shadow( tab, '.mizzey-saved__picture' ) ).match( RING ), 'Picture tile ring shadow' );
			assert.equal( ( await box4( tab, '.mizzey-saved__title' ) ).font, pick( '20px/28px 900', '21px/30px 900' ), 'Heading 20/28 900 (Arabic 21/30)' );
			assert.equal( ( await box4( tab, '.mizzey-saved__count' ) ).font, pick( '16px/24px 500', '17px/28.05px 500' ), 'Count 16/24 500 (Arabic 17/28)' );
			const aside = await box4( tab, '.mizzey-saved__aside' );
			assert.equal( aside.font, pick( '13px/20px 400', '14px/22px 400' ), 'Not part of your order 13/20 (Arabic 14/22)' );
			assert.equal( ar ? aside.x - lid.x : lid.x + lid.w - ( aside.x + aside.w ), 24, 'The aside ends 24 from the lid edge' );
			const outer = await box4( tab, '.mizzey-saved__box' );
			assert.deepEqual( [ outer.w, outer.x - lid.x, outer.pad, outer.radius ], [ 824, 8, '10px', '28px' ], 'White box 824 inset 8, padding 10, radius 28' );
			assert.ok( ( await shadow( tab, '.mizzey-saved__box' ) ).match( RING ), 'Box ring shadow' );
			assert.equal( outer.y - end( lid ), 10, 'Box 10 under the lid' );
			const inside = await box4( tab, '.mizzey-saved__inside' );
			assert.deepEqual( [ inside.w, inside.pad, inside.radius ], [ 804, '18px 20px 20px', '20px' ], 'Indigo inside 804: padding 18 20 20, radius 20 (the logo at 110)' );
			assert.match( await tab.locator( '.mizzey-saved__inside' ).evaluate( ( el ) => getComputedStyle( el ).backgroundImage ), /linear-gradient/ );
			assert.equal( ( await box4( tab, '.mizzey-saved__wave' ) ).h, 44, 'One wave, 44 high' );
			const ys = await tab.locator( '.mizzey-saved__row' ).evaluateAll( ( els ) => els.map( ( el ) => Math.round( el.getBoundingClientRect().y ) ) );
			assert.equal( new Set( ys ).size, 1, 'Three cards on one row' );
			const one = await box4( tab, '.mizzey-saved__row' );
			// The board's Arabic card is 357 because its options line falls back to a 23 high face; ours is the 22 token line.
			assert.deepEqual( [ one.w, one.h, one.radius, one.pad, one.bg ], [ 244, pick( 346, 356 ), '20px', '12px 12px 4px', 'rgb(255, 255, 255)' ], 'Card 244x346 (Arabic 357), white, radius 20, padding 12 12 4' );
			const image = await box4( tab, '.mizzey-saved__tile' );
			assert.deepEqual( [ image.w, image.h, image.y - one.y ], [ 128, 128, 12 ], 'Picture 128, 12 under the card top' );
			const price = await box4( tab, '.mizzey-saved__price' );
			assert.equal( price.font, pick( '17px/24px 700', '18px/24px 700' ), 'Price 17/24 700 (Arabic 18/24)' );
			assert.equal( price.y - end( image ), 8, 'Price 8 under the picture' );
			assert.equal( await tab.locator( '.mizzey-saved__price' ).first().evaluate( ( el ) => getComputedStyle( el ).color ), 'rgb(38, 59, 115)', 'Price Indigo' );
			const name = await box4( tab, '.mizzey-saved__name' );
			assert.equal( name.font, pick( '16px/24px 500', '17px/28.05px 500' ), 'Name 16/24 500 (Arabic 17/28)' );
			assert.equal( name.y - end( price ), 2, 'Name 2 under the price' );
			assert.ok( name.h <= pick( 48, 56 ), 'Name clamps at two lines' );
			const move = await box4( tab, '.mizzey-saved__cart' );
			assert.deepEqual( [ move.w, move.h, move.radius, move.bg, move.font ], [ 220, 44, '999px', 'rgb(238, 241, 250)', pick( '15px/24px 500', '16px/24px 500' ) ], 'Move to cart: tinted pill 220x44, 15/24 (Arabic 16/24)' );
			const links = await box4( tab, '.mizzey-saved__row .mizzey-cart__links' );
			assert.equal( links.y, end( move ), 'The links straight under Move to cart' );
			assert.equal( end( one ) - end( links ), 4, 'Card ends 4 under the links' );
			assert.equal( await tab.locator( '.mizzey-saved__row .mizzey-cart__links' ).first().evaluate( ( el ) => getComputedStyle( el ).columnGap ), '16px', 'Links 16 apart' );
			assert.match( await tab.locator( '.mizzey-saved__remove' ).first().evaluate( ( el ) => getComputedStyle( el ).textDecorationLine ), /underline/, 'Links underlined' );
			assert.ok( ( await box4( tab, '.mizzey-saved__remove' ) ).h >= 44, 'Remove 44 high' );
			const kept = await box4( tab, '.mizzey-saved__kept' );
			assert.deepEqual( [ kept.x - lid.x, kept.w, kept.pad ], [ 8, 824, '12px 10px 4px' ], 'Kept line under the box, padding 12 10 4' );
			assert.equal( await tab.locator( '.mizzey-saved__kept' ).evaluate( ( el ) => getComputedStyle( el ).textAlign ), 'start' );
			assert.equal( await tab.locator( '.mizzey-saved__kept' ).textContent(), w.kept );
			if ( ar ) {
				const [ a, b ] = await tab.locator( '.mizzey-saved__row' ).evaluateAll( ( els ) => els.slice( 0, 2 ).map( ( el ) => el.getBoundingClientRect().x ) );
				assert.ok( a > b, 'Arabic: the first card stands on the right' );
			}
			await made.close();
		} );

		await check( `${ w.lang } 1440: the board's price and availability states as notes under the options, the feet in line`, async () => {
			const { made, tab } = await open( chromium, w, 5, 1440 );
			const rows = tab.locator( '.mizzey-saved__row' );
			const at = async ( n, selector ) => rows.nth( n ).locator( selector ).first().evaluate( ( el ) => {
				const r = el.getBoundingClientRect();
				const s = getComputedStyle( el );
				return { y: Math.round( r.y ), bottom: Math.round( r.bottom ), font: s.fontSize + '/' + s.lineHeight + ' ' + s.fontWeight, color: s.color, bg: s.backgroundColor, opacity: s.opacity };
			} );
			assert.equal( await rows.nth( 0 ).locator( 's.mizzey-saved__was' ).count(), 1, 'A drop strikes the old price' );
			const flag = await at( 0, '.mizzey-saved__flag--dropped' );
			assert.deepEqual( [ flag.bg, flag.color, flag.font ], [ 'rgb(255, 106, 74)', 'rgb(30, 30, 30)', pick( '12px/24px 700', '13px/24px 700' ) ], 'Price dropped: Ink 12/24 700 on Persimmon (Arabic 13/24)' );
			assert.equal( flag.y - ( await at( 0, '.mizzey-saved__options' ) ).bottom, 4, 'The label 4 under the options' );
			assert.equal( ( await at( 0, '.mizzey-saved__cart' ) ).y - flag.bottom, 12, 'Move to cart 12 under the label' );
			assert.equal( await rows.nth( 1 ).locator( 's' ).count(), 0, 'A rise is never struck' );
			const rose = await at( 1, '.mizzey-saved__note--rose' );
			assert.deepEqual( [ rose.font, rose.color ], [ pick( '13px/20px 500', '14px/22px 500' ), 'rgb(110, 117, 140)' ].map( ( v, i ) => ( i === 1 ? rose.color : v ) ), 'Price rose 13/20 500' );
			assert.equal( rose.color, await rows.nth( 1 ).locator( '.mizzey-saved__options' ).evaluate( ( el ) => getComputedStyle( el ).color ), 'Price rose: muted' );
			assert.equal( await rows.nth( 1 ).locator( '.mizzey-saved__note--rose svg' ).evaluate( ( el ) => Math.round( el.getBoundingClientRect().width ) ), 16, 'A 16 icon' );
			assert.match( ( await rows.nth( 1 ).locator( '.mizzey-saved__then' ).textContent() ).replace( /\u00a0/g, ' ' ), ar ? new RegExp( '^' + w.was + ' 3,650 ج.م$' ) : /^Was EGP 3,650$/ );
			const gone = await at( 2, '.mizzey-saved__note' );
			assert.deepEqual( [ gone.font, gone.color ], [ pick( '13px/20px 500', '14px/22px 500' ), 'rgb(30, 30, 30)' ], 'Not available now: 13/20 500 Ink' );
			assert.equal( ( await at( 2, '.mizzey-saved__image' ) ).opacity, '0.4', 'Not available: picture at 40%' );
			const off = await at( 2, '.mizzey-saved__price' );
			assert.equal( off.font.split( ' ' )[ 1 ], '500', 'Not available: price 500' );
			assert.equal( off.color, rose.color, 'Not available: price muted' );
			assert.equal( await rows.nth( 2 ).locator( '.mizzey-saved__cart' ).count(), 0, 'Not available now: no Move to cart' );
			assert.equal( await rows.nth( 3 ).locator( '.mizzey-saved__price, .mizzey-saved__cart' ).count(), 0, 'No longer sold: no price, Remove only' );
			assert.equal( ( await at( 3, '.mizzey-saved__image' ) ).opacity, '0.4', 'No longer sold: picture at 40%' );
			const feet = await rows.evaluateAll( ( els ) => els.slice( 0, 3 ).map( ( el ) => Math.round( el.querySelector( '.mizzey-cart__links' ).getBoundingClientRect().y ) ) );
			assert.equal( new Set( feet ).size, 1, 'The links line up along the row, got ' + feet );
			assert.doesNotMatch( await tab.locator( '.mizzey-saved' ).textContent(), /\b\d+ (left|in stock)\b/i );
			if ( ar ) {
				const order = await tab.locator( '.mizzey-saved__price .mizzey-cart__money' ).first().evaluate( ( el ) => {
					const digits = el.querySelector( '[dir="ltr"]' ).getBoundingClientRect();
					const all = el.getBoundingClientRect();
					return { digitsEnd: Math.round( all.right - digits.right ), digitsStart: Math.round( digits.left - all.left ) };
				} );
				assert.ok( order.digitsEnd <= 1 && order.digitsStart > 10, 'Arabic: the digits on the right, the currency on the left, got ' + JSON.stringify( order ) );
			}
			await made.close();
		} );

		for ( const width of [ 1440, 390 ] ) {
			await check( `${ w.lang } ${ width }: E2, the box's last measures as the board draws them`, async () => {
				const { made, tab } = await open( chromium, w, 4, width, { kinds: [ '', 'rose', '', 'sold' ] } );
				const big = width >= 768;
				// N6: the logo 18 under the inside top on the desktop (logo at 110), the cards 16 under it (12 on a phone).
				await tab.evaluate( () => document.querySelector( '.mizzey-saved__list' ).insertAdjacentHTML( 'beforebegin', '<span class="mizzey-saved__logo" aria-hidden="true"><img class="mizzey-saved__logo-image" alt="" src="/coming-soon.webp"></span>' ) );
				const inside = await box4( tab, '.mizzey-saved__inside' );
				const logo = await box4( tab, '.mizzey-saved__logo-image' );
				const list = await box4( tab, '.mizzey-saved__list' );
				if ( big ) assert.equal( logo.y - inside.y, 18, 'Logo 18 under the inside top' );
				assert.equal( list.y - end( logo ), big ? 16 : 12, 'Cards under the logo' );
				// N6: the count 6 after the title, on its baseline.
				const gap = await tab.locator( '.mizzey-saved__title' ).evaluate( ( el, rtl ) => {
					const range = document.createRange();
					range.selectNodeContents( el.firstChild );
					const words = range.getBoundingClientRect();
					const count = el.querySelector( '.mizzey-saved__count' ).getBoundingClientRect();
					return Math.round( rtl ? words.left - count.right : count.left - words.right );
				}, ar );
				assert.equal( gap, 6, 'The count 6 after the title' );
				// N6: the name 12 under the card top on a phone; 8 under the picture of a card no longer sold.
				const one = await box4( tab, '.mizzey-saved__row' );
				if ( ! big ) assert.equal( ( await box4( tab, '.mizzey-saved__name' ) ).y, one.y + 12, 'Name 12 under the card top' );
				const sold = tab.locator( '.mizzey-saved__row' ).nth( 3 );
				const soldGap = await sold.evaluate( ( el ) => Math.round( el.querySelector( '.mizzey-saved__name' ).getBoundingClientRect().y - el.querySelector( '.mizzey-saved__tile' ).getBoundingClientRect().bottom ) );
				if ( big ) assert.equal( soldGap, 8, 'No longer sold: name 8 under the picture' );
				// N6: a wrapped "Was EGP 3,650" starts flush with the name.
				const flush = await tab.locator( '.mizzey-saved__row' ).nth( 1 ).evaluate( ( el, rtl ) => {
					const then = el.querySelector( '.mizzey-saved__then' ).getClientRects()[ 0 ];
					const said = el.querySelector( '.mizzey-saved__note--rose > span' ).getBoundingClientRect();
					const name = el.querySelector( '.mizzey-saved__name' ).getBoundingClientRect();
					return { wrapped: then.top >= said.bottom - 1, off: Math.round( rtl ? name.right - then.right : then.left - name.left ) };
				}, ar );
				if ( flush.wrapped ) assert.equal( flush.off, 0, 'Was flush with the name' );
				// N6: a move in flight keeps its links underlined.
				await tab.locator( '.mizzey-saved__row' ).first().evaluate( ( el ) => el.classList.add( 'is-moving' ) );
				assert.match( await tab.locator( '.mizzey-saved__row .mizzey-saved__remove' ).first().evaluate( ( el ) => getComputedStyle( el ).textDecorationLine ), /none/, 'The waiting card\'s links carry no underline (board 8)' );
				// N6: names on one line keep the two-line height (Arabic as English).
				const before = ( await box4( tab, '.mizzey-saved__row' ) ).h;
				await tab.evaluate( () => document.querySelectorAll( '.mizzey-saved__name' ).forEach( ( el ) => { el.textContent = 'Tea'; } ) );
				if ( big ) assert.equal( ( await box4( tab, '.mizzey-saved__row' ) ).h, before, 'Short names keep the card height' );
				// N6: a title with no spaces breaks at the card's edge within the clamp.
				const cut = await tab.locator( '.mizzey-saved__name' ).first().evaluate( ( el ) => { el.textContent = 'W'.repeat( 96 ); return [ el.scrollWidth, el.clientWidth ]; } );
				assert.ok( cut[ 0 ] <= cut[ 1 ], 'No cut letter, got ' + cut );
				// #4: Arabic digits in Inter, as the cart line.
				const faces = await tab.evaluate( () => [ '.mizzey-saved__price [dir="ltr"]', '.mizzey-saved__count bdi' ].map( ( s ) => getComputedStyle( document.querySelector( s ) ).fontFamily ) );
				for ( const face of faces ) assert.match( face, /^"?Inter"?,/, 'Digits in Inter, got ' + face );
				await made.close();
			} );
		}

		for ( const width of [ 1440, 390 ] ) {
			await check( `${ w.lang } ${ width }: AC-9 no script, the quantity field 80 by 52 beside Move to cart in one row, its label for screen readers only`, async () => {
				const { made, tab } = await open( chromium, w, 4, width, { kinds: [ '', 'rose', '', 'sold' ] } );
				// The theme's screen-reader-only rule (components.css is not in this harness's styles).
				const hidden = /\.mizzey-visually-hidden\.mizzey-visually-hidden\s*\{[^}]*\}/.exec( read( 'css', 'components.css' ).toString() )[ 0 ];
				await tab.addStyleTag( { content: hidden } );
				// A phone opens folded: the lid opens the box.
				if ( width < 768 ) await tab.locator( '.mizzey-saved__summary' ).click();
				// The row as saved_row() prints it when ?mizzey_fewer names the card.
				await tab.locator( '.mizzey-saved__row .mizzey-saved__cart' ).first().evaluate( ( el ) => {
					el.outerHTML = '<div class="mizzey-saved__amount-row"><label class="mizzey-saved__amount-label mizzey-visually-hidden" for="mizzey-saved-quantity-1">Quantity</label><input class="mizzey-saved__amount" id="mizzey-saved-quantity-1" type="number" name="quantity" min="1" max="2" value="2" inputmode="numeric">' + el.outerHTML + '</div>';
				} );
				const row = await box4( tab, '.mizzey-saved__amount-row' );
				const field = await box4( tab, '.mizzey-saved__amount' );
				const move = await box4( tab, '.mizzey-saved__amount-row .mizzey-saved__cart' );
				const label = await box4( tab, '.mizzey-saved__amount-label' );
				assert.equal( row.display, 'flex', 'The row is flex' );
				assert.ok( label.w <= 1 && label.h <= 1, 'The label is for screen readers only, got ' + JSON.stringify( label ) );
				assert.equal( field.h, 52, 'Field 52 high' );
				assert.equal( field.w, 80, 'Field 80 wide' );
				assert.equal( field.y, move.y, 'Field and Move to cart on one line' );
				assert.equal( ar ? field.x - ( move.x + move.w ) : move.x - ( field.x + field.w ), 8, 'Move to cart 8 after the field' );
				assert.equal( field.w + 8 + move.w, row.w, 'Move to cart takes the rest of the row' );
				const s = await tab.locator( '.mizzey-saved__amount' ).evaluate( ( el ) => {
					const c = getComputedStyle( el );
					return { align: c.textAlign, family: c.fontFamily, border: c.borderTopWidth + ' ' + c.borderTopStyle, radius: c.borderTopLeftRadius };
				} );
				assert.equal( s.align, 'center', 'Centred number' );
				assert.match( s.family, /^"?Inter"?,/, 'Latin digits, got ' + s.family );
				assert.match( s.border, /^1(\.5)?px solid$/, 'The field border (1.5, drawn 1 at 1x), got ' + s.border );
				assert.equal( s.radius, '16px', 'The field radius' );
				// Rings only for the keyboard: a tap leaves no outline.
				await tab.locator( '.mizzey-saved__amount' ).click();
				assert.equal( await tab.locator( '.mizzey-saved__amount' ).evaluate( ( el ) => getComputedStyle( el ).outlineStyle ), 'none', 'No ring after a tap' );
				await tab.keyboard.press( 'Shift+Tab' );
				await tab.keyboard.press( 'Tab' );
				assert.equal( await tab.locator( '.mizzey-saved__amount' ).evaluate( ( el ) => el === document.activeElement && getComputedStyle( el ).outlineStyle ), 'solid', 'The ring for the keyboard' );
				await made.close();
			} );
		}

		await check( `${ w.lang } 1440: E2, the kept line under Show all is 24 high`, async () => {
			const { made, tab } = await open( chromium, w, 12, 1440 );
			assert.equal( ( await box4( tab, '.mizzey-saved__kept' ) ).h, pick( 24, 26 ), 'Kept 24 under Show all (Arabic 26, its 22 line)' );
			await made.close();
		} );

		await check( `${ w.lang } 1440: twelve fold to the first row, Show all opens in place under the box, Show fewer folds back`, async () => {
			const { made, tab } = await open( chromium, w, 12, 1440 );
			const seen = () => tab.locator( '.mizzey-saved__row:visible' ).count();
			assert.equal( await seen(), 3, 'The first row only' );
			const more = tab.locator( '.mizzey-saved__more' );
			assert.equal( await more.textContent(), w.all );
			const m = await box4( tab, '.mizzey-saved__more' );
			const inside = await box4( tab, '.mizzey-saved__inside' );
			const outer = await box4( tab, '.mizzey-saved__box' );
			assert.ok( m.y >= outer.y + outer.h, 'Under the box' );
			assert.equal( ar ? inside.x + inside.w - ( m.x + m.w ) : m.x - inside.x, 0, 'Start-aligned with the inside' );
			assert.deepEqual( [ m.h, m.font ], [ 48, pick( '16px/24px 500', '17px/28.05px 500' ) ], 'Show all 48 high, 16/24 500' );
			assert.equal( await more.evaluate( ( el ) => getComputedStyle( el ).color ), 'rgb(38, 59, 115)', 'Indigo' );
			await more.click();
			assert.equal( await seen(), 12 );
			assert.equal( await more.textContent(), w.fewer );
			assert.equal( await more.getAttribute( 'aria-expanded' ), 'true' );
			await more.click();
			assert.equal( await seen(), 3 );
			await made.close();
		} );

		await check( `${ w.lang } 390: folded at first, the lid is the button with the closed box under it`, async () => {
			const { made, tab } = await open( chromium, w, 3, 390 );
			assert.equal( await tab.locator( '.mizzey-saved' ).evaluate( ( el ) => el.open ), false, 'Folded below 768' );
			const lid = await box4( tab, '.mizzey-saved__summary' );
			assert.deepEqual( [ lid.w, lid.h, lid.pad ], [ 358, 60, pick( '1px 12px 1px 10px', '1px 10px 1px 12px' ) ], 'Phone lid 358x60, padding 1 12 1 10' );
			const pic = await box4( tab, '.mizzey-saved__picture' );
			assert.deepEqual( [ pic.w, pic.h, pic.radius ], [ 40, 40, '14px' ], 'Picture 40 at radius 14' );
			assert.equal( ( await box4( tab, '.mizzey-saved__title' ) ).font, pick( '16px/24px 900', '17px/28.05px 900' ), 'Heading 16/24 900 (Arabic 17/28)' );
			assert.equal( ( await box4( tab, '.mizzey-saved__count' ) ).font, pick( '13px/20px 500', '14px/22px 500' ), 'Count 13/20 (Arabic 14/22)' );
			const chevron = await box4( tab, '.mizzey-saved__chevron' );
			assert.equal( chevron.w, 24, 'Chevron 24' );
			assert.equal( ar ? chevron.x - lid.x : lid.x + lid.w - ( chevron.x + chevron.w ), 12, 'Chevron 12 from the lid edge' );
			assert.equal( await tab.locator( '.mizzey-saved__aside' ).isVisible(), false );
			assert.equal( ( await box4( tab, '.mizzey-saved' ) ).h, 77, 'Folded: the lid and the closed box strip, 77 in all' );
			const strip = await tab.locator( '.mizzey-saved' ).evaluate( ( el ) => {
				const s = getComputedStyle( el, '::after' );
				return [ s.width, s.height, s.marginTop, s.borderRadius ];
			} );
			assert.deepEqual( strip, [ '346px', '14px', '3px', '4px 4px 16px 16px' ], 'The closed box strip 346x14, 3 under, radius 4 4 16 16' );
			await made.close();
		} );

		await check( `${ w.lang } 390: open, the box and the card in two columns as the board`, async () => {
			const { made, tab } = await open( chromium, w, 3, 390, { kinds: [ '' ] } );
			await tab.locator( '.mizzey-saved__summary' ).click();
			const lid = await box4( tab, '.mizzey-saved__summary' );
			const outer = await box4( tab, '.mizzey-saved__box' );
			assert.deepEqual( [ outer.w, outer.x - lid.x, outer.radius, outer.pad ], [ 346, 6, '24px', '8px' ], 'Box 346 inset 6, radius 24, padding 8' );
			const inside = await box4( tab, '.mizzey-saved__inside' );
			assert.deepEqual( [ inside.w, inside.radius, inside.pad ], [ 330, '18px', '6px 10px 10px' ], 'Inside 330, radius 18, padding 6 10 10' );
			assert.equal( ( await box4( tab, '.mizzey-saved__wave' ) ).h, 34, 'Wave 34' );
			const rows = await tab.locator( '.mizzey-saved__row' ).evaluateAll( ( els ) => els.map( ( el ) => Math.round( el.getBoundingClientRect().y ) ) );
			const one = await box4( tab, '.mizzey-saved__row' );
			assert.equal( rows[ 1 ] - ( rows[ 0 ] + one.h ), 10, 'Cards 10 apart' );
			assert.deepEqual( [ one.w, one.h, one.radius, one.pad ], [ 310, pick( 176, 178 ), '18px', pick( '10px 12px 2px 10px', '10px 10px 2px 12px' ) ], 'Card 310x176, radius 18, padding 10 12 2 10' );
			const tile = await box4( tab, '.mizzey-saved__tile' );
			assert.deepEqual( [ tile.w, tile.h ], [ 92, 92 ], 'Picture 92' );
			const price = await box4( tab, '.mizzey-saved__price' );
			assert.ok( price.y >= tile.y + tile.h, 'The price under the picture' );
			assert.equal( price.font, pick( '15px/22px 700', '16px/22px 700' ), 'Price 15/22 700 (Arabic 16/22)' );
			const name = await box4( tab, '.mizzey-saved__name' );
			assert.equal( name.font, pick( '13px/20px 500', '14px/22px 500' ), 'Name 13/20 500 (Arabic 14/22)' );
			assert.equal( ar ? one.x + one.w - ( name.x + name.w ) : name.x - one.x, 114, 'The right column 114 in' );
			assert.equal( name.y, one.y + 12, 'Name 12 under the card top (N6)' );
			const move = await box4( tab, '.mizzey-saved__cart' );
			assert.equal( move.w, 184, 'Move to cart 184 in the right column' );
			assert.equal( move.x, name.x + ( ar ? name.w - 184 : 0 ), 'Move to cart in the name\'s column' );
			const links = await box4( tab, '.mizzey-saved__row .mizzey-cart__links' );
			assert.equal( ar ? one.x + one.w - ( links.x + links.w ) : links.x - one.x, 10, 'The links from the card padding start' );
			assert.equal( await tab.locator( '.mizzey-saved__row .mizzey-cart__links' ).first().evaluate( ( el ) => getComputedStyle( el ).columnGap ), '20px', 'Links 20 apart' );
			assert.equal( ( await box4( tab, '.mizzey-saved__kept' ) ).pad, '12px 8px 4px', 'Kept line padding 12 8 4' );
			const doc = await tab.evaluate( () => document.documentElement.scrollWidth );
			assert.ok( doc <= 390, 'Nothing overflows at 390, got ' + doc );
			await made.close();
		} );

		for ( const width of [ 320, 360, 375, 390, 1440 ] ) {
			await check( `${ w.lang } ${ width }: N3, a cart line's links stay inside the line, one row from the line's edge under the picture (ui fix 5)`, async () => {
				const { made, tab } = await open( chromium, w, 1, width );
				const links = tab.locator( '.mizzey-cart__line .mizzey-cart__links' );
				const edge = await tab.locator( '.mizzey-cart__line' ).evaluate( ( el ) => { const r = el.getBoundingClientRect(); return [ r.left, r.right ]; } );
				const boxes = await links.locator( '.mizzey-cart__link' ).evaluateAll( ( els ) => els.map( ( el ) => { const r = el.getBoundingClientRect(); return [ r.left, r.right, Math.round( r.y ), Math.round( r.height ) ]; } ) );
				for ( const [ l, r ] of boxes ) assert.ok( l >= edge[ 0 ] - 0.5 && r <= edge[ 1 ] + 0.5, `Inside the line ${ edge }, got ${ l }..${ r }` );
				const rows = [ ...new Set( boxes.map( ( x ) => x[ 2 ] ) ) ];
				assert.equal( rows.length, 1, 'One row, got ' + rows );
				if ( width < 768 ) assert.ok( Math.abs( ar ? edge[ 1 ] - boxes[ 0 ][ 1 ] : boxes[ 0 ][ 0 ] - edge[ 0 ] ) <= 0.5, `From the line's edge ${ edge }, got ${ boxes[ 0 ] }` );
				assert.equal( await links.evaluate( ( el ) => getComputedStyle( el ).columnGap ), width < 768 ? '8px' : '16px' );
				const doc = await tab.evaluate( () => document.documentElement.scrollWidth );
				assert.ok( doc <= width, 'Nothing overflows, got ' + doc );
				await made.close();
			} );
		}

		for ( const width of [ 320, 390, 1440 ] ) await check( `${ w.lang } ${ width }: ui fix 7, 9, 13 and 14, the landing, the waiting card, the state icons and the digits as the board`, async () => {
			const { made, tab } = await open( chromium, w, 5, width );
			const seen = await tab.evaluate( ( desktop ) => {
				const one = ( selector ) => document.querySelector( selector );
				const style = ( el ) => getComputedStyle( el );
				const at = ( el ) => { const r = el.getBoundingClientRect(); return { x: r.x, y: r.y, w: r.width, h: r.height, r: r.right }; };
				if ( desktop ) document.documentElement.style.setProperty( '--mizzey-header-visible-bottom', '121px' );
				const head = document.createElement( 'i' );
				head.style.cssText = 'position:absolute;block-size:calc(var(--mizzey-control-strip-phone) + var(--mizzey-control-header-phone))';
				document.body.append( head );
				const rose = one( '.mizzey-saved__note--rose' );
				const words = at( rose.querySelector( 'span' ) );
				const off = one( '.mizzey-saved__note--off svg' );
				const offColour = style( off ).color;
				const stroke = style( off ).strokeWidth;
				off.parentElement.className = 'mizzey-saved__note mizzey-saved__note--back';
				const row = one( '.mizzey-saved__row' );
				const button = row.querySelector( '.mizzey-saved__cart' );
				button.innerHTML = '<span class="mizzey-loader"><span class="mizzey-loader__dot"></span><span class="mizzey-loader__dot"></span><span class="mizzey-loader__dot"></span></span>';
				row.classList.add( 'is-moving' );
				// components.css, not in this fixture, lays the loader out as a row of blocks.
				button.firstChild.style.display = 'inline-flex';
				const dots = [ ...button.querySelectorAll( '.mizzey-loader__dot' ) ].map( ( el ) => ( { x: el.offsetLeft, w: el.offsetWidth } ) ).sort( ( a, b ) => a.x - b.x );
				const was = one( '.mizzey-saved__was' );
				return {
					margin: parseFloat( style( one( '.mizzey-saved' ) ).scrollMarginBlockStart ) || 0, header: desktop ? 121 : head.offsetHeight,
					offColour, back: style( off ).color, stroke, roseColour: style( rose ).color,
					words, then: at( rose.querySelector( '.mizzey-saved__then' ) ),
					row: style( row ).backgroundColor, faded: [ ...row.children ].map( ( el ) => style( el ).opacity ),
					dots, links: [ ...row.querySelectorAll( '.mizzey-cart__link' ) ].map( ( el ) => style( el ).textDecorationLine ),
					digits: [ '.mizzey-saved__price [dir="ltr"]', '.mizzey-saved__was [dir="ltr"]', '.mizzey-saved__count', '.mizzey-saved__then [dir="ltr"]' ].map( ( s ) => style( one( s ) ).fontVariantNumeric ),
					was: [ style( was ).fontSize, style( was ).lineHeight ], flag: [ style( one( '.mizzey-saved__flag' ) ).fontSize, style( one( '.mizzey-saved__flag' ) ).lineHeight ],
				};
			}, width === 1440 );
			assert.ok( seen.header > 0, 'The header tokens resolve' );
			assert.equal( seen.margin, 0, 'The header keeps the room of its own (scroll-padding), the box adds none' );
			assert.deepEqual( [ seen.offColour, seen.back, seen.roseColour ], [ 'rgb(91, 100, 128)', 'rgb(38, 59, 115)', 'rgb(91, 100, 128)' ], 'State colours' );
			assert.equal( parseFloat( seen.stroke ), 2.25 );
			if ( width < 768 ) assert.ok( seen.then.y >= seen.words.y + 16, 'Was on a row of its own' );
			else {
				assert.ok( Math.abs( seen.then.y - seen.words.y ) < 2, 'Was on the same row' );
				const gap = ar ? seen.words.x - seen.then.r : seen.then.x - seen.words.r;
				assert.ok( Math.abs( gap - 8 ) <= 0.5, '8 before Was, got ' + gap );
			}
			assert.equal( seen.row, 'rgb(255, 255, 255)', 'The card stays white' );
			assert.ok( seen.faded.every( ( o ) => o === '0.6' ), 'What it holds at 60%: ' + seen.faded );
			assert.deepEqual( seen.dots.map( ( d ) => d.w ), [ 6, 6, 6 ] );
			assert.equal( seen.dots[ 2 ].x + 6 - seen.dots[ 0 ].x, 22, 'The loader is 22 wide' );
			assert.ok( seen.links.every( ( l ) => l === 'none' ), 'Plain links while it waits' );
			assert.ok( seen.digits.every( ( d ) => d.includes( 'tabular-nums' ) ), 'Tabular digits: ' + seen.digits );
			if ( ar ) assert.deepEqual( [ seen.was, seen.flag ], [ [ '13px', '20px' ], [ '13px', '24px' ] ], 'Arabic sizes' );
			await made.close();
		} );

		await check( `${ w.lang } 390 and 1440: under an empty cart the box stands 40 under its card (1440: 56 under Start shopping)`, async () => {
			for ( const [ width, gap ] of [ [ 390, 40 ], [ 1440, 56 ] ] ) {
				const { made, tab } = await open( chromium, w, 3, width, { empty: true } );
				assert.equal( await tab.locator( '.mizzey-saved' ).evaluate( ( el ) => el.open ), true );
				const over = width < 1024 ? '.mizzey-cart__empty' : '.mizzey-cart__start';
				const start = await box4( tab, over );
				const lid = await box4( tab, '.mizzey-saved__summary' );
				assert.equal( lid.y - end( start ), gap, width + ': ' + gap + ' under ' + over );
				if ( width === 390 ) assert.deepEqual( [ lid.x, lid.w ], [ 16, 358 ], 'Lid x16 w358' );
				else assert.equal( lid.w, 840, 'On the 840 measure' );
				await made.close();
			}
		} );

		await check( `${ w.lang }: a pressed Save for later is the soft tint pill at 96%`, async () => {
			const { made, tab } = await open( chromium, w, 1, 1440 );
			// #14: base.css presses every button to .97; Save for later presses once, to .96 as drawn.
			await tab.addStyleTag( { content: fs.readFileSync( path.join( THEME, 'assets', 'css', 'base.css' ), 'utf8' ) } );
			const save = tab.locator( '.mizzey-cart__save' );
			const before = await box4( tab, '.mizzey-cart__save' );
			const b = await save.boundingBox();
			await tab.mouse.move( b.x + 4, b.y + b.height / 2 );
			await tab.mouse.down();
			// The class as header.js sets it on the press (press-unit.cjs has the real one).
			await save.evaluate( ( el ) => el.classList.add( 'is-pressed' ) );
			await tab.waitForTimeout( 200 );
			const pressed = await save.evaluate( ( el ) => {
				const s = getComputedStyle( el );
				return [ s.backgroundColor, s.paddingInline || s.paddingLeft + ' ' + s.paddingRight, s.borderRadius, s.transform + ' ' + s.scale ];
			} );
			const during = await box4( tab, '.mizzey-cart__save' );
			await tab.mouse.up();
			assert.equal( pressed[ 0 ], 'rgb(223, 229, 246)', 'Soft tint' );
			assert.match( pressed[ 1 ], /^8px/, 'Padding 0 8, so the ring clears its neighbours (ui fix 15)' );
			assert.equal( pressed[ 2 ], '999px', 'A pill' );
			assert.equal( pressed[ 3 ], 'none 0.96', 'At 96%, one scale only' );
			assert.equal( during.y + during.h / 2, before.y + before.h / 2, 'Nothing moves (it settles about its centre)' );
			await made.close();
		} );
	}

	await check( 'reduced motion: a saved line fades only, nothing travels', async () => {
		const { made, tab } = await open( chromium, EN, 3, 1440, { reducedMotion: 'reduce' } );
		const name = await tab.evaluate( () => {
			const li = document.createElement( 'li' );
			li.className = 'mizzey-cart__line is-saving';
			document.querySelector( 'main' ).prepend( li );
			return getComputedStyle( li ).animationName;
		} );
		assert.equal( name, 'mizzey-saved-fade' );
		await made.close();
	} );
	for ( const w of [ EN, AR ] ) {
		await check( `${ w.lang }, 7a (5.1): Save for later, the line travels to the box, the line under it and the box close the gap without a jump`, async () => {
			const { made, tab } = await openMoves( chromium, w, [ 'k1', 'k2' ], 2 );
			await track( tab, [ '[data-key="k2"]', '.mizzey-saved__summary', '.mizzey-cart__continue' ] );
			await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
			await tab.waitForTimeout( 250 );
			const during = await tab.evaluate( () => {
				const ghost = document.querySelector( '.mizzey-cart--flight .mizzey-cart__line.is-flying' );
				return [ !! ghost, ghost?.closest( '[inert]' ) !== null, getComputedStyle( document.querySelector( '.mizzey-saved__picture' ) ).transform ];
			} );
			assert.deepEqual( during.slice( 0, 2 ), [ true, true ], 'Its ghost travels, out of reach and unread' );
			await tab.waitForTimeout( 1000 );
			const frames = await tab.evaluate( () => window.frames_ );
			smooth( frames, 0, 'The line under it' );
			smooth( frames, 1, 'The box' );
			smooth( frames, 2, 'Continue shopping' );
			assert.match( during[ 2 ], /matrix\(1, 0, 0, 1, 0, -[1-4]/, 'The lid lifts (to 4)' );
			assert.equal( await tab.locator( '.mizzey-cart--flight' ).count(), 0, 'The ghost is gone by the end' );
			assert.equal( await tab.locator( '.mizzey-saved__row' ).count(), 3, 'The box holds it' );
			await made.close();
		} );

		await check( `${ w.lang }, 7a (5.1) with a quick server: Continue shopping glides the rest of the way, and the notice stands still`, async () => {
			const { made, tab } = await openMoves( chromium, w, [ 'k1', 'k2' ], 2, { delay: 0 } );
			await track( tab, [ '.mizzey-cart__continue' ] );
			await trackBox( tab, '.mizzey-cart-toasts' );
			await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
			await tab.waitForTimeout( 1250 );
			smooth( await tab.evaluate( () => window.frames_ ), 0, 'Continue shopping' );
			// N1: the notice is fixed to the window; nothing around it may carry it (a transformed ancestor would).
			const feet = ( await tab.evaluate( () => window.boxes_ ) ).map( ( box ) => box[ 3 ] );
			assert.ok( Math.max( ...feet ) - Math.min( ...feet ) < 1, `The notice stands at its place on every frame (${ Math.round( Math.min( ...feet ) ) } to ${ Math.round( Math.max( ...feet ) ) })` );
			assert.equal( await tab.locator( '.mizzey-cart-toasts .mizzey-notice' ).count(), 1, 'Its notice is up' );
			await made.close();
		} );

		await check( `${ w.lang }, 7b (5.2): Move to cart, the card travels to the end of the cart and the box moves down without a jump`, async () => {
			const { made, tab } = await openMoves( chromium, w, [ 'k1' ], 3 );
			const card = await box4( tab, '[data-saved="3"]' );
			await track( tab, [ '[data-key="k3"]', '.mizzey-saved__summary', '[data-saved="1"]', '.mizzey-cart__continue' ] );
			await tab.locator( '[data-saved="3"] .mizzey-saved__cart' ).click();
			await tab.waitForTimeout( 1250 );
			const frames = await tab.evaluate( () => window.frames_ );
			const ys = smooth( frames, 0, 'The line out of the box' );
			assert.ok( Math.abs( ys[ 0 ] - card.y ) < 40, `It starts where the card stood (${ Math.round( ys[ 0 ] ) } by ${ card.y })` );
			smooth( frames, 1, 'The box' );
			smooth( frames, 2, 'A card that stays in the box' );
			smooth( frames, 3, 'Continue shopping' );
			assert.equal( await tab.locator( '[data-key="k3"] .mizzey-cart__links' ).evaluate( ( el ) => getComputedStyle( el ).opacity ), '1', 'Its links in by the end' );
			await made.close();
		} );
	}

	for ( const w of [ EN, AR ] ) for ( const delay of [ 50, 1100 ] ) {
		await check( `flight, ${ w.lang }, the server answers in ${ delay }: a saved picture is on screen on every frame and lands on its card's picture`, async () => {
			const { made, tab } = await openMoves( chromium, w, [ 'k1', 'k2' ], 2, { delay } );
			await watch( tab, '[data-key="k1"]', '[data-saved="3"]' );
			await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
			await tab.waitForTimeout( 2700 );
			const seen = await flown( tab, 'Save for later' );
			assert.deepEqual( seen.gone, [], 'No frame without the picture' );
			assert.ok( seen.both, 'The flight and its card meet' );
			for ( const side of [ 'x', 'y', 'w' ] ) assert.ok( Math.abs( seen.both[ 0 ][ side ] - seen.both[ 1 ][ side ] ) <= 2, `Lands within 2 px (${ side } ${ seen.both[ 0 ][ side ] } by ${ seen.both[ 1 ][ side ] })` );
			assert.equal( await tab.locator( '.mizzey-cart--flight, [data-saved="0"]' ).count(), 0, 'Nothing of the flight stays' );
			await made.close();
		} );

		await check( `flight, ${ w.lang }, the server answers in ${ delay }: the first save waits where its box opens, then lands on its card`, async () => {
			const { made, tab } = await openMoves( chromium, w, [ 'k1', 'k2' ], 0, { delay } );
			await watch( tab, '[data-key="k1"]', '[data-saved="1"]' );
			await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
			await tab.waitForTimeout( 2700 );
			const seen = await flown( tab, 'The first save' );
			assert.deepEqual( seen.gone, [], 'No frame without the picture' );
			// One picture at the handover: the flight's last place is the card's first.
			const named = ( name ) => seen.pictures.map( ( [ , best ] ) => best.find( ( one ) => one.name === name ) ).filter( Boolean );
			const [ from, to ] = [ named( 'flight' ).at( -1 ), named( 'to' )[ 0 ] ];
			for ( const side of [ 'x', 'y', 'w' ] ) assert.ok( Math.abs( from[ side ] - to[ side ] ) <= 2, `Lands within 2 px (${ side } ${ from[ side ] } by ${ to[ side ] })` );
			assert.equal( await tab.locator( '.mizzey-cart--flight, [data-saved="0"]' ).count(), 0, 'Nothing of the flight stays' );
			await made.close();
		} );
	}

	for ( const count of [ 0, 2 ] ) await check( `flight, a phone with ${ count } saved: the box is under the summary and closed, and the picture goes in under its lid`, async () => {
		const w = { ...EN, summary: '<aside class="mizzey-cart__summary" style="block-size:200px">Total</aside>' };
		const { made, tab } = await openMoves( chromium, w, [ 'k1', 'k2' ], count, { delay: 1100, context: { viewport: { width: 390, height: 1100 } } } );
		await tab.evaluate( () => {
			window.rows = [];
			const y = ( el ) => el?.getBoundingClientRect();
			const loop = () => {
				const [ flight, lid ] = [ '.mizzey-cart--flight [class$="__tile"]', '.mizzey-saved__summary' ].map( ( one ) => y( document.querySelector( one ) ) );
				window.rows.push( { flight: flight && [ flight.y, flight.width ], lid: lid && [ lid.y, lid.bottom ] } );
				requestAnimationFrame( loop );
			};
			loop();
		} );
		await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
		await tab.waitForTimeout( 2600 );
		const rows = await tab.evaluate( () => window.rows );
		const last = rows.filter( ( row ) => row.flight ).at( -1 );
		assert.ok( last.lid && last.flight[ 1 ] <= 30, `It has closed to the size of the lid's picture (${ last.flight[ 1 ] })` );
		assert.ok( last.flight[ 0 ] >= last.lid[ 0 ] - 12 && last.flight[ 0 ] + last.flight[ 1 ] <= last.lid[ 1 ] + 4, `It goes in at the lid (${ last.flight[ 0 ] } by ${ last.lid })` );
		assert.equal( await tab.locator( '.mizzey-cart--flight, [data-saved="0"]' ).count(), 0, 'Nothing of the flight stays' );
		await made.close();
	} );

	for ( const w of [ EN, AR ] ) await check( `flight, ${ w.lang }, a phone: neither way does the page grow wider than the screen`, async () => {
		const { made, tab } = await openMoves( chromium, w, [ 'k1', 'k2' ], 2, { delay: 300, context: { viewport: { width: 390, height: 1100 }, isMobile: true, hasTouch: true } } );
		await tab.evaluate( () => {
			window.widest = 0;
			const loop = () => {
				window.widest = Math.max( window.widest, document.documentElement.scrollWidth, innerWidth );
				requestAnimationFrame( loop );
			};
			loop();
		} );
		await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).tap();
		await tab.waitForTimeout( 1500 );
		assert.equal( await tab.evaluate( () => window.widest ), 390, 'Save for later' );
		await tab.locator( '.mizzey-saved__summary' ).tap();
		await tab.locator( '[data-saved="1"] .mizzey-saved__cart' ).tap();
		await tab.waitForTimeout( 1500 );
		assert.equal( await tab.evaluate( () => window.widest ), 390, 'Move to cart' );
		await made.close();
	} );

	await check( 'flight, the products under the cart glide with it: they never change place in one frame', async () => {
		const w = { ...EN, rail: '<section class="mizzey-products" data-cart-rail="suggestions" style="block-size:200px">Add to your order</section>' };
		const { made, tab } = await openMoves( chromium, w, [ 'k1', 'k2' ], 2, { delay: 300 } );
		await track( tab, [ '[data-cart-rail]' ] );
		await tab.locator( '[data-saved="2"] .mizzey-saved__cart' ).click();
		await tab.waitForTimeout( 1250 );
		smooth( await tab.evaluate( () => window.frames_ ), 0, 'Add to your order' );
		await made.close();
	} );

	await check( 'flight, Move to cart: the picture is on screen on every frame from its card to its line', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k7' ], 3, { delay: 900 } );
		await watch( tab, '[data-saved="2"]', '[data-key="k2"]' );
		await tab.locator( '[data-saved="2"] .mizzey-saved__cart' ).click();
		await tab.waitForTimeout( 2700 );
		assert.deepEqual( ( await flown( tab, 'Move to cart' ) ).gone, [], 'No frame without the picture' );
		await made.close();
	} );

	// The ruling of 22 December (S2): the page never scrolls by itself; what the shopper looks at keeps its place.
	for ( const reducedMotion of [ 'no-preference', 'reduce' ] ) await check( `flight, ${ reducedMotion }, Move to cart with the cart's end out of view: the box keeps its place on the screen, and a shopper's own scroll is kept`, async () => {
		for ( const scrolls of [ 0, 30 ] ) {
			const { made, tab } = await openMoves( chromium, EN, [ 'k11', 'k12', 'k13', 'k14', 'k15', 'k16' ], 3, { delay: 500, foot: '<div style="block-size:1200px"></div>', context: { reducedMotion, viewport: { width: 1440, height: 420 } } } );
			await tab.evaluate( () => scrollTo( 0, document.querySelector( '[data-saved="3"]' ).getBoundingClientRect().y + scrollY - 60 ) );
			const was = ( await box4( tab, '.mizzey-saved' ) ).y;
			await tab.locator( '[data-saved="3"] .mizzey-saved__cart' ).click();
			await tab.waitForTimeout( 150 );
			await tab.evaluate( ( by ) => scrollBy( 0, -by ), scrolls );
			await track( tab, [ '.mizzey-saved' ] );
			await tab.waitForTimeout( 2000 );
			const ys = ( await tab.evaluate( () => window.frames_ ) ).map( ( [ y ] ) => y );
			assert.ok( Math.max( ...ys.map( ( y ) => Math.abs( y - was - scrolls ) ) ) < 2, `The box stands still (${ was }, scrolled ${ scrolls }: ${ Math.min( ...ys ) } to ${ Math.max( ...ys ) })` );
			assert.ok( ( await box4( tab, '[data-key="k3"]' ) ).y < 0, 'The new line stays out of view' );
			await level( tab );
			await made.close();
		}
	} );

	const DESK = { width: 1440, height: 900 }, HAND = { width: 390, height: 844 };

	await check( 'hold, a repaint that drops the notices above the lines: what is on screen stays where it is', async () => {
		for ( const viewport of [ DESK, HAND ] ) {
			const { made, tab } = await openMoves( chromium, EN, [ 'k11', 'k12', 'k13', 'k14', 'k15', 'k16', 'k17', 'k18' ], 2, { above: 5, context: { viewport } } );
			// Any change's repaint (a quantity, a code, the mini cart), here as another part of the page answers it.
			const seen = await tab.evaluate( () => {
				const at = () => document.querySelector( '[data-key="k14"]' ).getBoundingClientRect().y;
				const repaint = () => {
					const fresh = document.querySelector( 'main' ).cloneNode( true );
					fresh.querySelector( '.mizzey-cart__notices' )?.remove();
					document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { count: 8, cart: { mizzey_page: { html: fresh.innerHTML, count: 8, nonce: 'n', items: [] } } } } ) );
				};
				const notices = document.querySelector( '.mizzey-cart__notices' ).outerHTML;
				const out = [];
				// Far enough down, then nearer the top than the notices are high: it stops at the top of the page.
				for ( const deep of [ 500, 100 ] ) {
					if ( ! document.querySelector( '.mizzey-cart__notices' ) ) document.querySelector( '.mizzey-cart__grid' ).insertAdjacentHTML( 'afterbegin', notices );
					scrollTo( 0, deep );
					const was = at();
					repaint();
					out.push( [ at() - was, scrollY ] );
				}
				return out;
			} );
			assert.ok( Math.abs( seen[ 0 ][ 0 ] ) < 1 && seen[ 0 ][ 1 ] < 500, `${ viewport.width }: the line keeps its place (moved ${ seen[ 0 ] })` );
			assert.equal( seen[ 1 ][ 1 ], 0, `${ viewport.width }: near the top, the top of the page` );
			await made.close();
		}
	} );

	await check( 'hold, a summary taller than the window: a repaint keeps it scrolling with the page, so it does not slide in from elsewhere', async () => {
		const w = { ...EN, summary: '<aside class="mizzey-cart__summary" style="block-size:900px">Total</aside>' };
		const { made, tab } = await openMoves( chromium, w, [ 'k11', 'k12', 'k13', 'k14', 'k15', 'k16', 'k17', 'k18' ], 2, { context: { viewport: { width: 1440, height: 700 } } } );
		// As header-lazy.js marks it.
		await tab.evaluate( () => {
			document.querySelector( '.mizzey-cart__summary' ).classList.add( 'is-too-tall' );
			scrollTo( 0, 300 );
		} );
		await track( tab, [ '.mizzey-cart__summary' ] );
		await tab.locator( '[data-key="k14"] .mizzey-cart__save' ).click();
		await tab.locator( '[data-saved="3"]' ).waitFor();
		await tab.waitForTimeout( 1200 );
		const at = ( await tab.evaluate( () => window.frames_ ) ).map( ( [ y ] ) => y );
		assert.ok( Math.max( ...at ) - Math.min( ...at ) < 1.5, `The summary stood still (${ Math.round( Math.min( ...at ) ) } to ${ Math.round( Math.max( ...at ) ) })` );
		await made.close();
	} );

	await check( 'hold, Save for later as the notices drop: the lines above the saved one do not move on any frame, and the flight is not thrown', async () => {
		for ( const viewport of [ DESK, HAND ] ) {
			const { made, tab } = await openMoves( chromium, EN, [ 'k11', 'k12', 'k13', 'k14', 'k15', 'k16', 'k17', 'k18' ], 2, { above: 5, delay: 500, context: { viewport } } );
			await tab.evaluate( () => scrollTo( 0, 500 ) );
			await track( tab, [ '[data-key="k13"]' ] );
			await tab.locator( '[data-key="k14"] .mizzey-cart__save' ).click();
			// Asked after the flight's own frame loop, so each frame is read as it is drawn.
			await tab.locator( '.mizzey-cart--flight' ).waitFor( { state: 'attached' } );
			await tab.waitForTimeout( 60 );
			await watch( tab, '[data-key="k14"]', '[data-saved="3"]' );
			await tab.waitForTimeout( 2700 );
			const still = ( await tab.evaluate( () => window.frames_ ) ).map( ( [ y ] ) => y );
			assert.ok( Math.max( ...still ) - Math.min( ...still ) < 1.5, `${ viewport.width }: line k13 stood still (${ Math.round( Math.min( ...still ) ) } to ${ Math.round( Math.max( ...still ) ) })` );
			const flight = ( await tab.evaluate( () => window.watched_.pictures ) ).map( ( [ , best ] ) => best.find( ( one ) => one.name === 'flight' )?.y ).filter( ( y ) => y !== undefined );
			// A long way is fast in its middle; a throw is a step unlike the one before it (the notices are 320 high).
			const steps = flight.slice( 1 ).map( ( y, i ) => y - flight[ i ] );
			const thrown = Math.max( ...steps.slice( 1 ).map( ( step, i ) => Math.abs( step - steps[ i ] ) ) );
			// Its box is out of view: it leaves toward it and is gone by the edge.
			assert.ok( flight.length > 3 && thrown < 90, `${ viewport.width }: the picture is never thrown (largest change of step ${ Math.round( thrown ) })` );
			await made.close();
		}
	} );

	await check( 'land, the first save: the page does not scroll to its new box, the lines round the saved one keep their place', async () => {
		for ( const viewport of [ DESK, HAND ] ) for ( const notices of [ 0, 5 ] ) for ( const reducedMotion of [ 'no-preference', 'reduce' ] ) for ( const deep of [ 0, 1 ] ) {
			const label = `${ viewport.width }, ${ notices } notices, ${ reducedMotion }, ${ deep ? 'deep' : 'top' }`;
			const { made, tab } = await openMoves( chromium, EN, [ 'k11', 'k12', 'k13', 'k14', 'k15', 'k16', 'k17', 'k18' ], 0, { above: notices, delay: 400, foot: '<div style="block-size:1200px"></div>', context: { viewport, reducedMotion } } );
			const [ key, by ] = deep ? [ 'k18', 'k17' ] : [ 'k13', 'k14' ];
			await tab.evaluate( ( key ) => scrollTo( 0, document.querySelector( `[data-key="${ key }"]` ).getBoundingClientRect().y + scrollY - 290 ), key );
			// The line over it stays; the one under it takes its place. (With less scrolled than the notices are high, the page is at its top and cannot.)
			const was = ( await box4( tab, `[data-key="${ deep ? by : key }"]` ) ).y;
			await tab.locator( `[data-key="${ key }"] .mizzey-cart__save` ).click();
			await tab.waitForTimeout( 2400 );
			const now = ( await box4( tab, `[data-key="${ by }"]` ) ).y;
			assert.ok( Math.abs( now - was ) < 2, `${ label }: ${ by } at ${ now }, by ${ was }` );
			await made.close();
		}
	} );

	await check( 'flight, the last line saved and the first moved back: what leaves fades, what arrives fades, the page holds its place', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1' ], 2, { delay: 400 } );
		await watch( tab, '[data-key="k1"]', '[data-saved="3"]' );
		await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
		await tab.waitForTimeout( 2700 );
		const left = await flown( tab, 'To an empty cart' );
		assert.deepEqual( left.gone, [], 'No frame without the picture' );
		assert.ok( left.veil >= 5, `The old page fades (${ left.veil } frames)` );
		assert.ok( left.empty.filter( ( light ) => light > 0.02 && light < 0.98 ).length >= 5, 'The empty cart fades in' );
		assert.equal( await tab.locator( '.mizzey-cart--veil' ).count(), 0, 'The old page is gone' );
		await watch( tab, '[data-saved="3"]', '[data-key="k3"]' );
		await tab.locator( '[data-saved="3"] .mizzey-saved__cart' ).click();
		await tab.waitForTimeout( 2700 );
		const back = await flown( tab, 'From an empty cart' );
		assert.deepEqual( back.gone, [], 'No frame without the picture on the way back' );
		assert.ok( back.veil >= 5, `The empty cart fades (${ back.veil } frames)` );
		assert.equal( await tab.locator( '.mizzey-cart--veil, .mizzey-cart--flight' ).count(), 0, 'Clean at the end' );
		await made.close();
	} );

	await check( 'flight, an Undo at once and a move that fails after a save: both end on a clean page', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k11', 'k12' ], 1, { delay: 300, refuse: '1' } );
		await tab.locator( '[data-key="k11"] .mizzey-cart__save' ).click();
		await tab.locator( '.mizzey-notice__action' ).first().click( { timeout: 4000 } );
		await tab.waitForTimeout( 2000 );
		assert.equal( await tab.locator( '.mizzey-cart--flight, .mizzey-cart--veil, .is-landing, .is-saving, [data-saved="0"]' ).count(), 0, 'Clean after the Undo' );
		assert.equal( await tab.locator( '[data-key]:visible' ).count(), 2, 'Both lines are back' );
		await tab.locator( '[data-key="k12"] .mizzey-cart__save' ).click();
		await tab.locator( '[data-saved="1"] .mizzey-saved__cart' ).click();
		await tab.waitForTimeout( 2500 );
		assert.equal( await tab.locator( '.mizzey-cart--flight, .mizzey-cart--veil, .is-landing, .is-saving, [data-saved="0"]' ).count(), 0, 'Clean after the refusal' );
		await made.close();
	} );

	await check( 'mini cart: the answer is a notice as the board draws it, clear of what is round it, and it moves nothing in one frame', async () => {
		const { made, tab } = await openMini( chromium, EN, 1440, { slow: 400, delivery: true } );
		await tab.evaluate( () => {
			window.rows = [];
			const lines = document.querySelectorAll( '.mizzey-minicart__line' ).length;
			const shown = ( el ) => {
				let light = el.checkVisibility( { visibilityProperty: true } ) ? 1 : 0;
				for ( let up = el; up; up = up.parentElement ) light *= getComputedStyle( up ).opacity;
				return light;
			};
			const loop = () => {
				const box = document.querySelector( '.mizzey-minicart__note-saved' ).getBoundingClientRect();
				const card = document.querySelector( '.mizzey-minicart__card' );
				const going = document.querySelector( '.mizzey-minicart__card.is-going' ), flying = document.querySelector( 'img.mizzey-minicart__old' );
				const delivery = document.querySelector( '.mizzey-minicart__delivery' ), words = delivery.querySelector( '.mizzey-minicart__delivery-text' );
				window.rows.push( [ box.height, card && card.offsetParent ? Number( getComputedStyle( going ? going.closest( '.mizzey-minicart__old' ) : card ).opacity ) : null,
					// The product: its busy card, the card on its way, its photo flying to its line, or the line.
					Math.max( 0, ...[ document.querySelector( '.mizzey-minicart__card.is-busy' ), going, flying, document.querySelectorAll( '.mizzey-minicart__line' )[ lines ] ].filter( Boolean ).map( shown ) ), Boolean( document.querySelector( '.mizzey-minicart__card.is-busy' ) ),
					going ? going.getBoundingClientRect().y : null, performance.now(), delivery.offsetParent ? shown( delivery ) : 0, shown( words ),
					going ? Number( getComputedStyle( going.firstElementChild ).opacity ) : null, document.querySelectorAll( '.mizzey-minicart__line' ).length > lines ] );
				if ( window.rows.length < 700 ) requestAnimationFrame( loop );
			};
			loop();
		} );
		await tab.locator( '.mizzey-minicart__card-cart' ).first().click();
		await tab.locator( '.mizzey-minicart__note-box' ).waitFor( { state: 'visible', timeout: 5000 } );
		await tab.mouse.move( 5, 5 );
		await tab.waitForTimeout( 500 );
		const said = await tab.locator( '.mizzey-minicart__note-box' ).evaluate( ( el ) => {
			const style = getComputedStyle( el ), box = el.getBoundingClientRect();
			const above = [ ...document.querySelectorAll( '.mizzey-minicart__line' ) ].at( -1 ).getBoundingClientRect().bottom;
			return { pad: [ style.paddingTop, style.paddingRight, style.paddingBottom, style.paddingLeft ], high: box.height, gap: box.y - above };
		} );
		assert.deepEqual( said.pad, [ '12px', '16px', '12px', '16px' ], '12 above and below, 16 at the ends' );
		assert.ok( said.high >= 56, `At least 56 high (${ said.high })` );
		assert.ok( said.gap >= 12, `Clear of the hairline (${ said.gap })` );
		await tab.waitForTimeout( 5400 );
		const rows = await tab.evaluate( () => window.rows );
		const steps = rows.slice( 1 ).map( ( row, i ) => Math.abs( row[ 0 ] - rows[ i ][ 0 ] ) );
		assert.ok( Math.max( ...steps ) < 40, `It opens and closes over several frames (largest step ${ Math.round( Math.max( ...steps ) ) })` );
		const away = rows.slice( rows.findIndex( ( row ) => row[ 3 ] ) ).filter( ( row ) => row[ 2 ] < 0.1 ).length;
		assert.ok( away <= 6, `The product is on screen while the cart is read (${ away } frames without it)` );
		assert.ok( rows.filter( ( row ) => row[ 1 ] !== null && row[ 1 ] > 0.02 && row[ 1 ] < 0.98 ).length >= 3, 'The box fades round the card as it leaves' );
		// From the answer to the line: on its way at once, no longer grey, and never at rest.
		const way = rows.filter( ( row ) => row[ 4 ] !== null );
		assert.ok( way.length > 5, `The card goes on its way while the cart is read (${ way.length } frames)` );
		assert.ok( way.filter( ( row ) => row[ 5 ] > way[ 0 ][ 5 ] + 230 ).every( ( row ) => row[ 8 ] === 1 ), 'Its grey goes as the answer arrives' );
		let still = 0, rest = way[ 0 ];
		for ( const row of way.filter( ( one ) => ! one[ 9 ] ) ) {
			if ( Math.abs( row[ 4 ] - rest[ 4 ] ) > 0.5 ) rest = row;
			still = Math.max( still, row[ 5 ] - rest[ 5 ] );
		}
		assert.ok( still < 120, `It does not stand still (${ Math.round( still ) } ms at rest)` );
		assert.ok( way[ 0 ][ 4 ] - way.at( -1 )[ 4 ] > 40, 'It goes up, to its line' );
		// The free delivery box: with its words, or not yet.
		const box = rows.filter( ( row ) => row[ 6 ] > 0 );
		assert.ok( box.length > 5 && box.every( ( row ) => row[ 7 ] >= 0.9 * row[ 6 ] ), 'The free delivery box never shows without its words' );
		assert.equal( await tab.locator( '.mizzey-minicart__note-box' ).isVisible(), false, 'Gone at the end' );
		await made.close();
	} );

	for ( const w of [ EN, AR ] ) for ( const kind of [ 'cart', 'remove', 'wishlist' ] ) await check( `${ w.lang }: a refused ${ kind } leaves its card at rest, no button pressed (header.js's own press)`, async () => {
		const { made, tab } = await openMoves( chromium, w, [ 'k1' ], 2, { delay: 40, refuse: '1', press: true } );
		await tab.evaluate( () => addEventListener( 'click', () => ( window.pressed_ = document.querySelectorAll( '.is-pressed' ).length ), true ) );
		await tab.locator( `[data-saved="1"] [value="${ kind }"]` ).click();
		await tab.waitForTimeout( 1200 );
		assert.equal( await tab.evaluate( () => window.pressed_ ), 1, 'It was pressed' );
		assert.equal( await tab.locator( '[data-saved="1"] .mizzey-cart__error' ).count(), 1, 'The refusal is said' );
		assert.equal( await tab.locator( '.is-pressed' ).count(), 0, 'Nothing stays pressed' );
		await made.close();
	} );
	await check( 'a refused Save for later: the line reopens in place (no sweep from afar) and its own ghost goes', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1', 'k2' ], 2, { refuse: 'save' } );
		const line = await tab.locator( '[data-key="k1"]' ).boundingBox();
		await trackBox( tab, '[data-key="k1"]' );
		await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
		await tab.waitForTimeout( 1250 );
		const boxes = ( await tab.evaluate( () => window.boxes_ ) ).filter( ( box ) => box && box[ 2 ] );
		for ( const [ x, y ] of boxes ) assert.ok( Math.abs( x - line.x ) < 1 && Math.abs( y - line.y ) < 1, `Every frame in its place (${ Math.round( x ) }, ${ Math.round( y ) } by ${ line.x }, ${ line.y })` );
		assert.equal( await tab.locator( '[data-key="k1"]' ).isVisible(), true, 'The line is back' );
		assert.equal( await tab.locator( '[data-key="k1"] .mizzey-cart__error' ).textContent(), REFUSED, 'With the server\'s sentence' );
		assert.equal( await tab.locator( '.mizzey-cart--flight' ).count(), 0, 'Its ghost is gone' );
		await made.close();
	} );

	const PARTS = '.mizzey-cart--flight, .mizzey-cart--veil, .is-landing, .is-saving, [data-saved="0"]';
	const PAYS = '<aside class="mizzey-cart__summary"><a class="mizzey-cart__checkout" href="/checkout/">Checkout</a> <a class="mizzey-cart__away" href="/shop/">Shop</a></aside>';
	for ( const [ way, selector ] of [ [ 'Checkout', '.mizzey-cart__checkout' ], [ 'another link', '.mizzey-cart__away' ] ] ) {
		await check( `hold, the motion is still downloading (1.5 s), then ${ way } at 300 ms: the save has gone to the server`, async () => {
			const { made, tab, state } = await openMoves( chromium, { ...EN, summary: PAYS }, [ 'k1', 'k2' ], 2, { slow: 1500, delay: 500 } );
			await tab.evaluate( () => {
				const own = window.fetch;
				window.fetch = ( url, init ) => own( url, init, sessionStorage.setItem( 'kept', Boolean( init?.keepalive ) ) );
			} );
			await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
			assert.equal( await tab.locator( 'main' ).getAttribute( 'aria-busy' ), 'true', 'The cart is held from the press' );
			await tab.waitForTimeout( 300 );
			await tab.locator( selector ).click( { noWaitAfter: true } );
			await tab.waitForURL( /\/(checkout|shop)\/$/, { timeout: 4000 } );
			assert.deepEqual( state.sent, [ '/wp-json/mizzey/v1/saved/save' ], 'Sent once' );
			// The browser finishes a kept request after the page has gone.
			assert.equal( await tab.evaluate( () => sessionStorage.getItem( 'kept' ) ), 'true', 'And kept alive past the page' );
			if ( way === 'Checkout' ) assert.deepEqual( state.keys, [ 'k2' ], 'Checkout opens without the item' );
			await made.close();
		} );
	}
	await check( 'hold, Move to cart with the motion still downloading, then Checkout: the item is in the order', async () => {
		const { made, tab, state } = await openMoves( chromium, { ...EN, summary: PAYS }, [ 'k1' ], 2, { slow: 900 } );
		await tab.locator( '[data-saved="2"] .mizzey-saved__cart' ).click();
		await tab.waitForTimeout( 300 );
		await tab.locator( '.mizzey-cart__checkout' ).click( { noWaitAfter: true } );
		await tab.waitForURL( /\/checkout\/$/, { timeout: 5000 } );
		assert.deepEqual( state.keys, [ 'k1', 'k2' ] );
		await made.close();
	} );
	await check( 'the motion is there before the press: both modules come once the page is idle, the cart is held no longer than its answer', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1', 'k2' ], 2 );
		await tab.waitForFunction( () => [ '/saved-moves.js', '/saved-flight.js' ].every( ( name ) => performance.getEntriesByType( 'resource' ).some( ( e ) => e.name.endsWith( name ) ) ), null, { timeout: 5000 } );
		await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
		await tab.waitForFunction( () => ! document.querySelector( 'main' ).hasAttribute( 'aria-busy' ), null, { timeout: 2000 } );
		await made.close();
	} );
	for ( const late of [ false, true ] ) await check( `the motion throws ${ late ? 'as the answer lands' : 'at the press' }: the save and the move go through, and nothing of the flight stays`, async () => {
		const { made, tab, state } = await openMoves( chromium, EN, [ 'k1', 'k2' ], 2, { delay: 400 } );
		// (As the answer lands: the page breaks it itself, on its own event, so a busy machine never breaks it too late.)
		const broken = ( when ) => tab.evaluate( ( when ) => {
			const stop = () => { window.whole ||= Element.prototype.animate; Element.prototype.animate = () => { throw new Error( 'No motion here' ); }; };
			when ? document.addEventListener( when, stop, { once: true, capture: true } ) : stop();
		}, when );
		await broken( late && 'mizzey-cart-changed' );
		await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
		await tab.waitForTimeout( 200 );
		if ( ! late ) assert.equal( await tab.locator( 'main [data-key="k1"]' ).isVisible(), false, 'The line is out of sight at once' );
		await tab.locator( '.mizzey-cart-toasts .mizzey-notice' ).first().waitFor( { timeout: 4000 } );
		await tab.waitForTimeout( 300 );
		assert.deepEqual( state.keys, [ 'k2' ], 'Saved' );
		assert.deepEqual( await tab.locator( PARTS ).evaluateAll( ( all ) => all.map( ( el ) => `${ el.className } ${ el.getAnimations().map( ( one ) => one.playState + one.currentTime ) }` ) ), [], 'Nothing of the flight stays' );
		assert.equal( await tab.locator( 'main' ).getAttribute( 'aria-busy' ), null, 'The cart is free again' );
		if ( late ) {
			await tab.evaluate( () => { Element.prototype.animate = window.whole; } );
			await broken( 'mizzey-cart-changed' );
		}
		await tab.locator( '[data-saved="2"] .mizzey-saved__cart' ).click();
		await tab.waitForTimeout( 900 );
		assert.deepEqual( state.keys, [ 'k2', 'k2' ], 'Moved back' );
		assert.equal( await tab.locator( PARTS ).count(), 0, 'Nothing of the move stays' );
		await made.close();
	} );

	for ( const [ width, count ] of [ [ 1440, 4 ], [ 390, 2 ] ] ) await check( `gap, ${ width }: Remove of a saved card and its Undo glide, nothing jumps`, async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1' ], count, { context: { viewport: { width, height: 1400 } } } );
		if ( width < 768 ) await tab.locator( '.mizzey-saved__summary' ).click();
		await tab.waitForTimeout( 400 );
		await watch( tab, '[data-saved="1"]', '[data-saved="1"]', 1200 );
		await tab.locator( '[data-saved="1"] .mizzey-saved__remove' ).click();
		await tab.waitForTimeout( 1300 );
		await flown( tab, 'Remove' );
		await watch( tab, '[data-saved="1"]', '[data-saved="1"]', 1200 );
		await track( tab, [ '.mizzey-saved__kept' ] );
		await tab.locator( '.mizzey-notice__action' ).last().click();
		await tab.waitForTimeout( 1300 );
		await flown( tab, 'Undo' );
		smooth( await tab.evaluate( () => window.frames_ ), 0, 'What stands under the cards' );
		await made.close();
	} );
	for ( const w of [ EN, AR ] ) await check( `gap, ${ w.lang }: Remove of a cart line and its Undo close and open it gently, with a quick and a slow server`, async () => {
		for ( const delay of [ 60, 500 ] ) {
			const { made, tab, state } = await openMoves( chromium, { ...w, takes: 1 }, [ 'k1', 'k2', 'k3' ], 2, { delay } );
			await tab.waitForTimeout( 400 );
			for ( const [ name, selector, left ] of [ [ 'Remove', '[data-key="k1"] a.mizzey-cart__link', 2 ], [ 'Undo', '.mizzey-notice__action', 3 ] ] ) {
				await watch( tab, '[data-key="k1"]', '[data-key="k1"]', 1200 );
				await track( tab, [ '.mizzey-cart__continue' ] );
				await tab.locator( selector ).last().click();
				await tab.waitForTimeout( 1300 );
				await flown( tab, `${ name }, ${ delay } ms` );
				smooth( await tab.evaluate( () => window.frames_ ), 0, `${ name }, ${ delay } ms: Continue shopping` );
				assert.equal( await tab.locator( '[data-key]:visible' ).count(), left );
			}
			assert.deepEqual( state.keys, [ 'k1', 'k2', 'k3' ] );
			await made.close();
		}
	} );
	await check( 'gap: a refused Remove opens the gap again gently, the line is back with the sentence', async () => {
		const { made, tab, state } = await openMoves( chromium, { ...EN, takes: 1 }, [ 'k1', 'k2', 'k3' ], 2, { refuseRemove: true, delay: 500 } );
		await tab.waitForTimeout( 400 );
		await tab.locator( '[data-key="k1"] a.mizzey-cart__link' ).click();
		await tab.waitForTimeout( 450 );
		await watch( tab, '[data-key="k1"]', '[data-key="k1"]', 1000 );
		await track( tab, [ '.mizzey-cart__continue' ] );
		await tab.waitForTimeout( 1200 );
		await flown( tab, 'Refused' );
		smooth( await tab.evaluate( () => window.frames_ ), 0, 'Continue shopping' );
		assert.equal( await tab.locator( '[data-key="k1"] .mizzey-cart__error' ).count(), 1, 'The sentence is on the line' );
		assert.deepEqual( state.keys, [ 'k1', 'k2', 'k3' ] );
		await made.close();
	} );
	await check( 'gap, reduced motion: Remove of a cart line and its Undo move nothing, what changed place fades in', async () => {
		const { made, tab } = await openMoves( chromium, { ...EN, takes: 1 }, [ 'k1', 'k2', 'k3' ], 2, { context: { reducedMotion: 'reduce' } } );
		await tab.waitForTimeout( 400 );
		await tab.evaluate( () => {
			window.kinds_ = [];
			const own = Element.prototype.animate;
			Element.prototype.animate = function ( frames, ...rest ) {
				window.kinds_.push( ...Object.keys( frames ) );
				return own.call( this, frames, ...rest );
			};
		} );
		await tab.locator( '[data-key="k1"] a.mizzey-cart__link' ).click();
		await tab.waitForTimeout( 500 );
		await tab.locator( '.mizzey-notice__action' ).click();
		await tab.waitForTimeout( 500 );
		assert.deepEqual( [ ...new Set( await tab.evaluate( () => window.kinds_ ) ) ], [ 'opacity' ] );
		await made.close();
	} );

	/* ---- Round 3 of the look and feel (specs/076): what the plain case did not show ---- */

	/**
	 * Every frame for `ms`: where each selector stands (x, y), its opacity up the tree, the scroll and the heading's words.
	 * `ride()` reads one column: the most it went in a frame beyond what an eased move of that length can (2 px allowed).
	 */
	const film = ( tab, selectors, ms = 1500 ) => tab.evaluate( ( [ list, ms ] ) => {
		const start = performance.now();
		window.film_ = [];
		const light = ( el ) => {
			let all = 1;
			for ( let at = el; at?.nodeType === 1; at = at.parentElement ) all *= getComputedStyle( at ).visibility === 'hidden' ? 0 : getComputedStyle( at ).opacity;
			return all;
		};
		const loop = ( now ) => {
			window.film_.push( { at: now - start, scroll: scrollY, high: innerHeight, seen: list.map( ( one ) => {
				const el = [ ...document.querySelectorAll( one ) ].find( ( each ) => each.getClientRects().length );
				const box = el?.getBoundingClientRect();
				return box ? { x: box.x, y: box.y, w: box.width, h: box.height, light: light( el ), text: el.textContent } : null;
			} ) } );
			if ( now - start < ms ) requestAnimationFrame( loop );
		};
		requestAnimationFrame( loop );
	}, [ selectors, ms ] );
	const filmed = async ( tab, ms = 1500 ) => {
		await tab.waitForTimeout( ms + 200 );
		return tab.evaluate( () => window.film_ );
	};
	const ride = ( frames, column, label, axis = 'y' ) => {
		const rows = frames.filter( ( one ) => one.seen[ column ] );
		assert.ok( rows.length > 5, `${ label }: seen` );
		const at = ( one ) => one.seen[ column ][ axis ];
		const all = rows.map( at );
		// As the window shows it: under its edge nothing is seen, and the way there takes no time (way(), saved-room.js).
		const shown = axis === 'y' ? all.map( ( y, i ) => Math.min( y, rows[ i ].high ?? Infinity ) ) : all;
		const reach = Math.max( ...shown ) - Math.min( ...shown );
		for ( let i = 1; i < rows.length; i++ ) {
			const step = Math.abs( shown[ i ] - shown[ i - 1 ] );
			const most = 2 + reach * 0.2 * Math.max( 1, ( rows[ i ].at - rows[ i - 1 ].at ) / 16.7 );
			assert.ok( step <= most, `${ label }: ${ Math.round( step ) } px in one frame at ${ Math.round( rows[ i ].at ) } ms (of ${ Math.round( reach ) })` );
		}
		return all;
	};
	const foot = '<footer class="foot" style="block-size:900px">Foot</footer>';
	const press = ( id, kind ) => `[data-saved="${ id }"] [value="${ kind }"]`;

	const sumRow = ( kind, words ) => `<div class="mizzey-cart__sum${ kind }">${ words }</div>`;
	// A summary with a saving row while the cart has two lines or more, on a phone (over Continue shopping's foot).
	const sums = ( keys ) => `<aside class="mizzey-cart__summary"><div class="mizzey-cart__sums">${ sumRow( ' mizzey-cart__sum--items', 'Items' ) }${ keys.length > 1 ? sumRow( ' mizzey-cart__sum--saving', 'You save' ) : '' }${ sumRow( ' mizzey-cart__sum--total', 'Total' ) }</div><p class="after">Delivery</p></aside>`;
	await check( 'round 3, polish: the totals come back in a fade, and a row of the summary that leaves closes', async () => {
		const { made, tab } = await openMoves( chromium, { ...EN, takes: 1, summary: sums }, [ 'k1', 'k2' ], 2, { delay: 400 } );
		await tab.waitForTimeout( 400 );
		await film( tab, [ '.mizzey-cart__sums', '.mizzey-cart__sum--total', '.after' ] );
		await tab.locator( '[data-key="k1"] a.mizzey-cart__link' ).click();
		const frames = await filmed( tab );
		const light = frames.map( ( one ) => one.seen[ 0 ].light );
		assert.ok( Math.min( ...light ) < 0.65 && light.at( -1 ) === 1, 'They wait at 60% and come back' );
		assert.ok( new Set( light.slice( light.lastIndexOf( Math.min( ...light ) ) ) ).size > 3, 'The way back is a fade' );
		assert.equal( await tab.locator( '.mizzey-cart__sum--saving' ).count(), 0, 'The row has gone' );
		// Against its own summary: the summary itself may be on its way too.
		const inner = ride( frames.map( ( { at, seen } ) => ( { at, seen: [ { y: seen[ 1 ].y - seen[ 0 ].y } ] } ) ), 0, 'The total' );
		assert.ok( inner[ 0 ] - inner.at( -1 ) > 20, 'It took the row\'s place' );
		await made.close();
	} );
	for ( const viewport of [ { width: 1280, height: 1200 }, { width: 390, height: 844 } ] ) await check( `round 3, polish, ${ viewport.width }: the sentence of a refused move makes its room, nothing under it jumps`, async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k7' ], 2, { delay: 300, refuse: '2', context: { viewport }, foot } );
		if ( viewport.width < 768 ) await tab.locator( '.mizzey-saved__summary' ).click();
		await tab.waitForTimeout( 400 );
		await film( tab, [ '.foot' ] );
		await tab.locator( press( 2, 'cart' ) ).click();
		const all = ride( await filmed( tab ), 0, 'The foot' );
		assert.ok( all.at( -1 ) - all[ 0 ] > 20, 'The sentence took room' );
		assert.equal( await tab.locator( '[data-saved="2"] .mizzey-cart__error, [data-saved="2"] [role="alert"]' ).count(), 1, 'The sentence is on the card' );
		await made.close();
	} );
	await check( 'round 3, polish: a picture not loaded yet travels with its tile, both ways, never a blank square', async () => {
		for ( const [ selector, target ] of [ [ press( 2, 'cart' ), '[data-key="k2"]' ], [ '[data-key="k7"] .mizzey-cart__save', '[data-saved="4"]' ] ] ) {
			const { made, tab } = await openMoves( chromium, EN, [ 'k7', 'k8' ], 3, { delay: 200, late: 2000 } );
			await tab.waitForTimeout( 400 );
			await tab.evaluate( ( target ) => {
				window.blank_ = [];
				const loop = () => {
					const img = document.querySelector( target + ' [class$="__tile"] img' );
					if ( img ) window.blank_.push( img.complete && img.naturalWidth > 0 );
					if ( window.blank_.length < 60 ) requestAnimationFrame( loop );
				};
				requestAnimationFrame( loop );
			}, target );
			await tab.locator( selector ).click();
			await tab.waitForTimeout( 1600 );
			const blank = await tab.evaluate( () => window.blank_ );
			assert.ok( blank.length > 30 && blank.every( Boolean ), `${ target }: ${ blank.filter( ( one ) => ! one ).length } of ${ blank.length } frames blank` );
			await tab.waitForTimeout( 1200 );
			assert.match( await tab.locator( target + ' [class$="__tile"] img' ).evaluate( ( el ) => el.currentSrc ), /late/, 'Then its own picture' );
			await made.close();
		}
	} );
	/* ---- Round 5 (the design check of 22 December): the end of the page, and two saves at once ---- */

	/** The case in a browser of its own, closed whatever happens (none on this machine: nothing to run). */
	const inWebkit = async ( body ) => {
		const own = await loaded.pw.webkit.launch().catch( () => null );
		if ( ! own ) return console.log( 'SKIP: WebKit is not installed.' );
		try {
			await body( own );
		} finally {
			await own.close();
		}
	};
	/** The most a thing went in one frame of 16.7 ms while it was seen. */
	const most = ( frames, at ) => Math.max( ...frames.slice( 1 ).map( ( one, i ) => {
		const [ a, b ] = [ at( frames[ i ] ), at( one ) ];
		return a === undefined || b === undefined ? 0 : Math.abs( b - a ) / Math.max( 1, ( one.at - frames[ i ].at ) / 16.7 );
	} ) );
	const inChromium = ( body ) => body( chromium );
	// (`onto`: its line was in the cart already, so no picture travels.)
	for ( const [ name, run ] of [ [ 'chromium', inChromium ], [ 'webkit', inWebkit ] ] ) for ( const width of [ 390, 1440 ] ) for ( const kind of [ 'remove', 'wishlist', 'cart', 'onto' ] ) await check( `design check, ${ name } ${ width }, ${ kind }: the last saved item's picture ${ kind === 'cart' ? 'is on its line, never drawn twice' : 'fades with its card, never before it' }`, () => run( async ( own ) => {
		const { made, tab } = await openMoves( own, EN, [ 'k1', 'k2' ].slice( kind === 'onto' ? 0 : 1 ), 1, { delay: 300, foot, context: { viewport: { width, height: 1000 } } } );
		if ( kind === 'onto' ) await made.route( '**/v1/saved/1/cart', async ( route ) => {
			await new Promise( ( done ) => setTimeout( done, 300 ) );
			await route.fulfill( { contentType: 'application/json', body: JSON.stringify( { key: 'k1', message: 'Moved to cart', mizzey_page: { html: inside( EN, [ 'k1', 'k2' ], 0, [] ), count: 2, saved: 0, nonce: 'n', items: [] } } ) } );
		} );
		await tab.evaluate( () => ( document.querySelector( '.mizzey-saved' ).open = true ) );
		await tab.waitForTimeout( 500 );
		await film( tab, [ '[data-saved="1"] [class$="__tile"]', '[data-saved="1"] .mizzey-saved__cart', '.mizzey-cart--veil .mizzey-saved', '[data-key="k1"] [class$="__tile"]' ] );
		await tab.locator( press( 1, kind === 'onto' ? 'cart' : kind ) ).evaluate( ( el ) => el.click() );
		const closing = ( await filmed( tab ) ).filter( ( one ) => one.seen[ 2 ] ).map( ( one ) => one.seen.map( ( el ) => el?.light ) );
		assert.ok( closing.length > 5, `The box closes (${ closing.length } frames)` );
		if ( kind === 'cart' ) {
			assert.deepEqual( closing.filter( ( [ pic, , , line ] ) => pic > 0 || ! ( line > 0 ) ), [], 'Its line has the picture, its card none' );
		} else {
			assert.deepEqual( closing.filter( ( [ pic, words ] ) => ! ( Math.abs( pic - words ) < 0.02 ) ), [], 'The picture is as clear as the words beside it' );
		}
		await made.close();
	} ) );
	// (At the end of the page the scroll comes back with the foot; with more page under the cart only the foot rises.)
	for ( const [ name, run, viewport, w, end ] of [ [ 'chromium', inChromium, DESK, EN, 1 ], [ 'chromium', inChromium, DESK, AR, 1 ], [ 'chromium', inChromium, HAND, EN, 1 ], [ 'chromium', inChromium, HAND, EN, 0 ], [ 'webkit', inWebkit, DESK, EN, 1 ] ] ) for ( const kind of [ 'remove', 'cart' ] ) await check( `round 5, ${ name } ${ viewport.width } ${ w.lang }: ${ end ? 'at the end of the page' : 'over a long footer' }, the last saved item leaves (${ kind }) and nothing steps or passes its place`, () => run( async ( own ) => {
		const { made, tab } = await openMoves( own, { ...w, summary: ( keys ) => sums( keys ).replace( '<aside ', '<aside style="block-size:360px" ' ) }, [ 'k11', 'k12', 'k13' ], 1, { delay: 300, foot: `<footer class="foot" style="block-size:${ end ? 260 : 1500 }px">Foot</footer>`, context: { viewport } } );
		if ( viewport === HAND ) await tab.locator( '.mizzey-saved__summary' ).click();
		await tab.waitForTimeout( 500 );
		await tab.evaluate( ( end ) => scrollTo( 0, end ? document.documentElement.scrollHeight : document.querySelector( '.foot' ).getBoundingClientRect().y + scrollY - innerHeight + 100 ), end );
		await tab.waitForTimeout( 400 );
		const was = await tab.evaluate( () => scrollY );
		const seen = { 'The lines': '.mizzey-cart__lines', 'The last line': '[data-key="k13"]', 'The foot': '.foot', 'The summary': '.mizzey-cart__summary', 'Continue shopping': '.mizzey-cart__continue' };
		await film( tab, Object.values( seen ), 2200 );
		await tab.locator( press( 1, kind ) ).evaluate( ( el ) => el.click() );
		const frames = await filmed( tab, 2200 );
		const now = frames.at( -1 ).scroll;
		assert.ok( end ? was - now > 40 : was === now, `The page ${ end ? 'got shorter' : 'stays' } (${ was } to ${ now })` );
		for ( const [ i, what ] of Object.keys( seen ).entries() ) {
			const own = frames.filter( ( one ) => one.seen[ i ] );
			// (Continue shopping is not drawn on a phone.)
			if ( ! own[ 0 ] && viewport === HAND ) continue;
			const step = most( own, ( one ) => one.seen[ i ].y );
			assert.ok( step <= 24, `${ what }: ${ Math.round( step ) } px in one frame` );
			const ys = own.map( ( one ) => one.seen[ i ].y );
			const [ low, high ] = [ ys[ 0 ], ys.at( -1 ) ].sort( ( a, b ) => a - b );
			assert.ok( Math.min( ...ys ) >= low - 4 && Math.max( ...ys ) <= high + 4, `${ what } never passes its place (${ [ Math.min( ...ys ), low, high, Math.max( ...ys ) ].map( Math.round ) })` );
		}
		assert.ok( most( frames, ( one ) => one.scroll ) <= 24, 'The scroll goes with them' );
		await level( tab );
		await made.close();
	} ) );
	/** Watches the places kept, the ghosts and the cards for 3 s, and where a picture's square has no picture of its own. */
	const watchPlaces = ( tab, time = 3000 ) => tab.evaluate( ( time ) => {
		const start = performance.now();
		window.places_ = [];
		const box = ( el ) => {
			const at = el.getBoundingClientRect();
			return { x: at.x, y: at.y, light: +getComputedStyle( el ).opacity, id: el.dataset.place || el.dataset.saved };
		};
		// Drawn: loaded, not hidden, and itself, its link and its frame inside the card as lit as the card is.
		const drawn = ( card ) => {
			const img = card.querySelector( '.mizzey-saved__tile img' );
			let light = 1;
			for ( let at = img; at && at !== card; at = at.parentElement ) light *= getComputedStyle( at ).opacity;
			return !! img && img.complete && img.naturalWidth > 0 && getComputedStyle( img ).visibility === 'visible' && light > 0.95;
		};
		const loop = ( now ) => {
			const all = [ ...document.querySelectorAll( '.mizzey-cart:not(.mizzey-cart--flight) .mizzey-saved [data-saved]' ) ];
			window.places_.push( { at: now - start, places: all.filter( ( el ) => el.dataset.saved === '0' ).map( box ), cards: all.filter( ( el ) => el.dataset.saved !== '0' ).map( box ), flights: [ ...document.querySelectorAll( '.mizzey-cart--flight' ) ].reverse().map( box ), blank: all.filter( ( el ) => ! drawn( el ) ).map( ( el ) => box( el ).id ) } );
			if ( now - start < time ) requestAnimationFrame( loop );
		};
		requestAnimationFrame( loop );
	}, time );
	const noBlank = ( frames, old = 1 ) => {
		// (The first `old` cards are not the ones that travel; where the answer's files are slow, theirs are too.)
		const all = frames.map( ( { at, blank } ) => ( { at, blank: blank.filter( ( id ) => id[ 0 ] === '0' || id > old ) } ) );
		const bad = all.filter( ( { blank } ) => blank.length );
		assert.equal( bad.length, 0, `${ bad.length } of ${ all.length } frames show a square with no picture (first at ${ Math.round( bad[ 0 ]?.at ) } ms: ${ bad[ 0 ]?.blank })` );
	};
	for ( const w of [ EN, AR ] ) for ( const viewport of [ DESK, HAND ] ) await check( `round 5, ${ w.lang } ${ viewport.width }: two saves at once: a waiting place neither hops nor blinks, its picture there on every frame`, async () => {
		const { made, tab } = await openMoves( chromium, w, [ 'k11', 'k12', 'k13', 'k14' ], 1, { delay: 900, context: { viewport } } );
		if ( viewport === HAND ) await tab.locator( '.mizzey-saved__summary' ).click();
		await tab.waitForTimeout( 500 );
		await watchPlaces( tab );
		await tab.locator( '[data-key="k11"] .mizzey-cart__save' ).evaluate( ( el ) => el.click() );
		await tab.waitForTimeout( 150 );
		await tab.locator( '[data-key="k12"] .mizzey-cart__save' ).evaluate( ( el ) => el.click() );
		await tab.waitForTimeout( 3000 );
		const all = await tab.evaluate( () => window.places_ );
		const two = all.filter( ( one ) => one.places.length === 2 ), one = all.filter( ( { places, cards } ) => places.length === 1 && cards.length === 2 );
		assert.ok( two.length > 20 && one.length > 20, `Both waited, then one (${ two.length }, ${ one.length } frames)` );
		// The first picture goes to its own place: it moves over with it, never in one step.
		const early = all.filter( ( { flights } ) => flights.length === 2 );
		assert.ok( early.length > 5, `Both were in the air at once (${ early.length } frames)` );
		for ( const axis of [ 'x', 'y' ] ) {
			const step = most( early, ( { flights } ) => flights[ 0 ][ axis ] );
			assert.ok( step <= 40, `The first picture: ${ Math.round( step ) } px along ${ axis } in one frame` );
			const own = most( two, ( { places } ) => places[ 1 ][ axis ] );
			assert.ok( own <= 40, `The first place: ${ Math.round( own ) } px along ${ axis } in one frame` );
		}
		// The first answer (the cart sends one change at a time): the second place, still waiting, goes on from where it stood, as lit as it was.
		const left = two.at( -1 ).places[ 0 ];
		assert.ok( Math.hypot( one[ 0 ].places[ 0 ].x - left.x, one[ 0 ].places[ 0 ].y - left.y ) <= 24, `It goes on from its place (${ JSON.stringify( [ left, one[ 0 ].places[ 0 ] ] ) })` );
		assert.ok( Math.min( ...one.map( ( { places } ) => places[ 0 ].light ) ) > 0.95, `It never blinks (${ Math.min( ...one.map( ( { places } ) => places[ 0 ].light ) ) })` );
		noBlank( all );
		assert.equal( await tab.locator( '.mizzey-cart--flight, .is-saving, [data-saved="0"]' ).count(), 0, 'Nothing of the flights stays' );
		await made.close();
	} );
	// The places below the window as they are kept: their pictures leave by its edge, and each place comes into view later.
	for ( const w of [ EN, AR ] ) await check( `round 5, ${ w.lang } 1440: two saves with the box under the window: no square without its picture`, async () => {
		const { made, tab } = await openMoves( chromium, w, [ 'k11', 'k12', 'k13', 'k14', 'k15' ], 3, { delay: 900, late: 700, context: { viewport: { width: 1440, height: 620 } }, foot } );
		await tab.waitForTimeout( 500 );
		await watchPlaces( tab, 3400 );
		await tab.locator( '[data-key="k11"] .mizzey-cart__save' ).evaluate( ( el ) => el.click() );
		await tab.waitForTimeout( 150 );
		await tab.locator( '[data-key="k12"] .mizzey-cart__save' ).evaluate( ( el ) => el.click() );
		await tab.waitForTimeout( 3500 );
		const all = await tab.evaluate( () => window.places_ );
		assert.ok( all.filter( ( { places } ) => places.length === 2 ).length > 20 && all.at( -1 ).cards.length === 5, 'Both waited and landed' );
		noBlank( all, 3 );
		await made.close();
	} );
	for ( const w of [ EN, AR ] ) await check( `round 5, ${ w.lang } 1440: three saves at once: each card starts from the place its own line kept`, async () => {
		const { made, tab } = await openMoves( chromium, w, [ 'k11', 'k12', 'k13', 'k14' ], 1, { delay: 300 } );
		await tab.waitForTimeout( 500 );
		await watchPlaces( tab, 4000 );
		const keys = [ 'k11', 'k12', 'k13' ];
		for ( const key of keys ) {
			await tab.locator( `[data-key="${ key }"] .mizzey-cart__save` ).evaluate( ( el ) => el.click() );
			await tab.waitForTimeout( 30 );
		}
		await tab.waitForTimeout( 3800 );
		const all = await tab.evaluate( () => window.places_ );
		const starts = keys.map( ( key, i ) => {
			const card = ( one ) => one.cards.find( ( { id } ) => id === String( i + 2 ) );
			const at = all.findIndex( card );
			const [ from, to ] = [ all[ at - 1 ]?.places.find( ( { id } ) => id === '0' + key ), card( all[ at ] || { cards: [] } ) ];
			assert.ok( from && to, `${ key } had its place, then its card` );
			return { from: [ from.x, from.y ].map( Math.round ), to: [ to.x, to.y ].map( Math.round ), off: Math.hypot( to.x - from.x, to.y - from.y ) };
		} );
		assert.ok( new Set( starts.map( ( { from } ) => String( from ) ) ).size > 1, 'Not all from one place' );
		assert.ok( starts.every( ( { off } ) => off <= 24 ), `Each from its own place (${ JSON.stringify( starts ) })` );
		await made.close();
	} );
	for ( const w of [ EN, AR ] ) await check( `round 5, webkit ${ w.lang } reduced motion: a repaint never leaves a line's picture unloaded for a frame, and wakes no picture out of sight`, () => inWebkit( async ( own ) => {
		const { made, tab } = await openMoves( own, { ...w, rail: '<section class="mizzey-products" data-cart-rail="popular" hidden><img class="rail" alt="" width="80" height="80" loading="lazy" src="/coming-soon.webp"></section>' }, [ 'k11', 'k12', 'k13', 'k14' ], 13, { delay: 300, context: { viewport: HAND, reducedMotion: 'reduce' } } );
		await tab.waitForTimeout( 500 );
		await tab.evaluate( () => {
			window.blank_ = [];
			window.drawn_ = 0;
			document.addEventListener( 'mizzey-cart-changed', () => ( window.drawn_ = 1 ) );
			const loop = () => {
				if ( window.drawn_ ) window.drawn_++;
				for ( const img of document.querySelectorAll( '.mizzey-cart__line:not([hidden]) .mizzey-cart__tile img' ) ) if ( ! img.complete || ! img.naturalWidth ) window.blank_.push( [ window.drawn_, img.closest( '[data-key]' ).dataset.key ] );
				requestAnimationFrame( loop );
			};
			requestAnimationFrame( loop );
		} );
		await tab.locator( '[data-key="k11"] .mizzey-cart__save' ).evaluate( ( el ) => el.click() );
		await tab.waitForTimeout( 1200 );
		assert.ok( await tab.evaluate( () => window.drawn_ ) > 10, 'The answer was drawn' );
		assert.deepEqual( await tab.evaluate( () => window.blank_ ), [], 'No picture was missing on any frame' );
		// (A browser that has the file at hand can show a lazy picture in time: what is asked for is read too.)
		const asked = await tab.evaluate( () => [ '.mizzey-cart__line:not([hidden]) .mizzey-cart__tile img', '.rail', '.mizzey-saved__row img' ].map( ( one ) => [ ...document.querySelectorAll( one ) ].map( ( el ) => ( el.getBoundingClientRect().width ? 'seen ' : 'unseen ' ) + el.loading ) ) );
		assert.deepEqual( asked[ 0 ], Array( 3 ).fill( 'seen eager' ), 'Every line asks for its picture at once' );
		assert.ok( asked[ 1 ].length && asked[ 1 ].every( ( one ) => one === 'unseen lazy' ), `The hidden rail does not (${ asked[ 1 ] })` );
		assert.ok( asked[ 2 ].length === 14 && ! asked[ 2 ].includes( 'unseen eager' ) && asked[ 2 ].includes( 'unseen lazy' ), `Nor a folded saved card (${ asked[ 2 ] })` );
		await made.close();
	} ) );
	/* ---- Round 6 (the design check of 23 December): the footer under the window, a long cart emptied ---- */

	/** Where a thing stands as the window shows it: past an edge nothing of it is seen (way(), saved-room.js). */
	const shownAt = ( i ) => ( one ) => one.seen[ i ] && Math.max( Math.min( one.seen[ i ].y, one.high ), -one.seen[ i ].h );
	const stays = ( frames, names ) => {
		const over = names.map( ( name, i ) => [ name, Math.round( most( frames, shownAt( i ) ) * 10 ) / 10 ] ).filter( ( [ , step ] ) => step > 24 );
		assert.deepEqual( over, [], `Nothing steps over 24 px in a frame (${ over })` );
	};
	const lines = ( count ) => Array.from( { length: count }, ( _, i ) => 'k' + ( i + 11 ) );
	const TALL = { summary: ( keys ) => sums( keys ).replace( '<aside ', '<aside style="block-size:360px" ' ) };
	const SIX = [ [ 'chromium', inChromium, DESK, EN ], [ 'chromium', inChromium, DESK, AR ], [ 'webkit', inWebkit, DESK, EN ], [ 'webkit', inWebkit, HAND, EN ] ];
	for ( const [ name, run, viewport, w ] of SIX ) for ( const count of [ 1, 2, 3 ] ) for ( const delay of [ 300, 1000 ] ) await check( `round 6, ${ name } ${ viewport.width } ${ w.lang }: ${ count } quick Saves over a footer under the window (${ delay } ms answers): it is never seen over the cart, and nothing steps`, () => run( async ( own ) => {
		const { made, tab } = await openMoves( own, { ...w, ...TALL }, lines( 7 ), 1, { delay, foot, context: { viewport, hasTouch: viewport === HAND } } );
		await tab.waitForTimeout( 500 );
		const seen = { 'The foot': '.foot', 'The line under them': '[data-key="k14"]', 'The last line': '[data-key="k17"]', 'Continue shopping': '.mizzey-cart__continue', 'The saved box': '.mizzey-saved', 'The summary': '.mizzey-cart__summary' };
		await film( tab, [ ...Object.values( seen ), '.mizzey-cart' ], 4500 );
		for ( const key of lines( count ) ) {
			await tab.locator( `[data-key="${ key }"] .mizzey-cart__save` ).evaluate( ( el ) => el.click() );
			await tab.waitForTimeout( 120 );
		}
		const frames = await filmed( tab, 4500 );
		const ys = frames.map( ( one ) => one.seen[ 0 ].y );
		assert.ok( Math.min( ys[ 0 ], ys.at( -1 ) ) > viewport.height, `Its real place is under the window (${ [ ys[ 0 ], ys.at( -1 ) ] })` );
		assert.ok( Math.min( ...ys ) > viewport.height, `The footer is never seen (${ Math.round( Math.min( ...ys ) ) })` );
		// (Its place in a frame is under the cart as it stands in that frame, however many lines are closing.)
		const under = frames.map( ( one ) => one.seen[ 0 ].y - one.seen[ 6 ].y - one.seen[ 6 ].h );
		assert.ok( Math.min( ...under ) >= under.at( -1 ) - 2, `The footer never rises over its place (${ Math.round( Math.min( ...under ) ) } px under the cart, at rest ${ Math.round( under.at( -1 ) ) })` );
		stays( frames, Object.keys( seen ) );
		await level( tab );
		await made.close();
	} ) );
	const clear = ( w ) => ( { ...w, ...TALL, clear: '<div class="mizzey-cart__head"><form class="mizzey-cart__form" method="post"><button class="mizzey-cart__link mizzey-cart__clear" name="mizzey_clear" value="1">Remove all</button></form></div>' } );
	for ( const w of [ EN, AR ] ) for ( const count of [ 0, 3 ] ) await check( `round 6, ${ w.lang }: Remove all with 14 lines ${ count ? 'and saved items' : 'and nothing saved' }: the empty cart's words are there within 400 ms of the answer`, async () => {
		const { made, tab } = await openMoves( chromium, clear( w ), lines( 14 ), count, { delay: 300, foot, context: { viewport: { width: 1280, height: 1300 } } } );
		await tab.waitForTimeout( 500 );
		await tab.evaluate( () => document.addEventListener( 'mizzey-cart-changed', () => ( window.drawn_ = performance.now() ) ) );
		await tab.evaluate( () => {
			const loop = () => {
				let light = 1;
				const words = document.querySelector( '.mizzey-empty__title' );
				for ( let at = words; at?.nodeType === 1; at = at.parentElement ) light *= getComputedStyle( at ).opacity;
				if ( words && light > 0.95 ) return window.read_ = performance.now();
				requestAnimationFrame( loop );
			};
			requestAnimationFrame( loop );
		} );
		await tab.locator( '.mizzey-cart__clear' ).evaluate( ( el ) => el.click() );
		await tab.waitForFunction( () => window.read_ );
		const late = await tab.evaluate( () => window.read_ - window.drawn_ );
		assert.ok( late <= 400, `They came ${ Math.round( late ) } ms after it` );
		await made.close();
	} );
	for ( const w of [ EN, AR ] ) for ( const count of [ 8, 14 ] ) await check( `round 6, ${ w.lang }: Remove all with ${ count } lines at 1280x900, then Undo: the saved box crosses the window's edge at its own pace`, async () => {
		const { made, tab } = await openMoves( chromium, clear( w ), lines( count ), 3, { delay: 300, foot, context: { viewport: { width: 1280, height: 900 } } } );
		await tab.waitForTimeout( 500 );
		for ( const press of [ '.mizzey-cart__clear', '.mizzey-notice__action' ] ) {
			await film( tab, [ '.mizzey-saved', '.foot' ], 2000 );
			await tab.locator( press ).evaluate( ( el ) => el.click() );
			const frames = await filmed( tab, 2000 );
			assert.ok( ( frames[ 0 ].seen[ 0 ].y > 900 ) !== ( frames.at( -1 ).seen[ 0 ].y > 900 ), 'It came in, or went out' );
			stays( frames, [ 'The saved box', 'The foot' ] );
			await level( tab );
		}
		await made.close();
	} );
	for ( const w of [ EN, AR ] ) for ( const count of [ 1, 3 ] ) for ( const high of [ 260, 900 ] ) await check( `round 6, ${ w.lang } 1440: the last saved item leaves a cart of ${ count } at the end of the page (footer ${ high }): the scroll keeps under 24 px a frame`, async () => {
		const { made, tab } = await openMoves( chromium, { ...w, ...TALL }, lines( count ), 1, { delay: 300, foot: `<footer class="foot" style="block-size:${ high }px">Foot</footer>`, context: { viewport: DESK } } );
		await tab.waitForTimeout( 500 );
		await tab.evaluate( () => scrollTo( 0, document.documentElement.scrollHeight ) );
		await tab.waitForTimeout( 300 );
		await film( tab, [ '.mizzey-cart__lines', '.foot', '.mizzey-cart__summary' ], 2600 );
		await tab.locator( press( 1, 'remove' ) ).evaluate( ( el ) => el.click() );
		const frames = await filmed( tab, 2600 );
		const step = most( frames, ( one ) => one.scroll );
		assert.ok( frames[ 0 ].scroll - frames.at( -1 ).scroll > 100, `The page got shorter (${ frames[ 0 ].scroll } to ${ frames.at( -1 ).scroll })` );
		assert.ok( step <= 24, `The scroll: ${ Math.round( step ) } px in one frame` );
		stays( frames, [ 'The lines', 'The foot', 'The summary' ] );
		await level( tab );
		await made.close();
	} );
	/* ---- Round 7: a tap that shows, and a footer that never stands over what the cart still shows ---- */

	for ( const w of [ EN, AR ] ) await check( `round 7, ${ w.lang } 390: a quick tap on Save for later shows its press for 120 ms on the copy that leaves, then the words go`, async () => {
		const { made, tab } = await openMoves( chromium, w, [ 'k11', 'k12' ], 1, { delay: 600, press: true, context: { viewport: HAND, hasTouch: true } } );
		await tab.waitForTimeout( 600 );
		await tab.evaluate( () => {
			window.tap_ = [];
			let from = 0;
			document.addEventListener( 'pointerdown', () => ( from ||= performance.now() ), true );
			const loop = ( now ) => {
				const copy = document.querySelector( '.is-flying' );
				const button = copy?.querySelector( '.mizzey-cart__save' );
				if ( button ) {
					const [ a, b ] = [ copy, button ].map( ( el ) => el.getBoundingClientRect() );
					const cut = ( getComputedStyle( copy ).clipPath.match( /inset\(([^r)]*)/ )?.[ 1 ].trim().split( /\s+/ ) || [ '0' ] ).map( parseFloat );
					const [ up, right = up, down = up, left = right ] = cut;
					let light = 1;
					for ( let at = button; at !== copy.parentElement; at = at.parentElement ) light *= getComputedStyle( at ).opacity;
					window.tap_.push( { at: now - from, light, pressed: button.matches( '.is-pressed' ), scale: getComputedStyle( button ).scale, tint: getComputedStyle( button ).backgroundColor,
						cut: Math.round( Math.max( a.top + up - b.top, b.bottom - a.bottom + down, a.left + left - b.left, b.right - a.right + right ) ) } );
				}
				requestAnimationFrame( loop );
			};
			requestAnimationFrame( loop );
		} );
		await tab.locator( '[data-key="k11"] .mizzey-cart__save' ).tap();
		await tab.waitForTimeout( 600 );
		const all = await tab.evaluate( () => window.tap_ );
		const held = all.filter( ( one ) => one.at <= 120 );
		assert.ok( held.length > 2, `Seen from the press on (${ held.length } frames)` );
		const say = JSON.stringify( held.map( ( one ) => [ Math.round( one.at ), +one.light.toFixed( 2 ), one.cut ] ) );
		assert.ok( held.every( ( one ) => one.pressed && one.scale !== 'none' && one.tint !== 'rgba(0, 0, 0, 0)' ), 'Its press is painted' );
		assert.ok( held.every( ( one ) => one.light > 0.99 ), `At full opacity (ms, opacity, px cut off: ${ say })` );
		assert.ok( held.every( ( one ) => one.cut <= 0 ), `Nothing of it cut off (ms, opacity, px cut off: ${ say })` );
		const gone = all.find( ( one ) => one.light < 0.1 );
		assert.ok( gone && gone.at < 420, `Then it goes as before (${ Math.round( gone?.at ) } ms)` );
		await made.close();
	} );
	/** How far the footer's top stands over the lowest thing the cart shows in the window, in the worst frame. */
	const crossed = ( frames, at ) => Math.max( ...frames.map( ( one ) => one.seen[ at ] && one.seen[ at ].y < one.high
		? Math.max( ...one.seen.map( ( el, i ) => i !== at && el && el.h && el.y < one.high && el.light > 0.05 ? Math.min( el.y + el.h, one.high ) - one.seen[ at ].y : -Infinity ) ) : -Infinity ) );
	for ( const w of [ EN, AR ] ) for ( const count of [ 9, 14 ] ) for ( const saved of [ 0, 3 ] ) await check( `round 7, ${ w.lang } 1280x1300: Remove all with ${ count } lines and ${ saved } saved, then Undo: the footer never stands over the cart`, async () => {
		const { made, tab } = await openMoves( chromium, clear( w ), lines( count ), saved, { delay: 700, foot, context: { viewport: { width: 1280, height: 1300 } } } );
		await tab.waitForTimeout( 500 );
		for ( const one of [ '.mizzey-cart__clear', '.mizzey-notice__action' ] ) {
			// (Once an empty cart takes over, the old Continue shopping only fades, in the page that leaves.)
			await film( tab, [ '.foot', '.mizzey-saved', '.mizzey-cart:not(.mizzey-cart--veil) .mizzey-cart__continue', '.mizzey-cart--veil .mizzey-cart__continue' ], 2400 );
			await tab.locator( one ).evaluate( ( el ) => el.click() );
			const frames = await filmed( tab, 2400 );
			assert.ok( frames.some( ( each ) => each.seen[ 0 ].y < 1300 ), 'The footer was in the window' );
			const over = crossed( frames, 0 );
			assert.ok( over <= 1, `${ one }: the footer ${ over.toFixed( 2 ) } px over it` );
			stays( frames, [ 'The foot', 'The saved box' ] );
			stays( frames.filter( ( each ) => each.seen[ 2 ] ), [ 'The foot', 'The saved box', 'Continue shopping' ] );
			await level( tab );
		}
		await made.close();
	} );
	for ( const [ name, run, w ] of [ [ 'chromium', inChromium, EN ], [ 'chromium', inChromium, AR ], [ 'webkit', inWebkit, EN ] ] ) for ( const count of [ 0, 2 ] ) for ( const kind of [ 'remove', 'cart' ] ) await check( `round 7, ${ name } 390 ${ w.lang }: the last saved item leaves a cart of ${ count } (${ kind }): the footer never stands over the box as it closes`, () => run( async ( own ) => {
		const { made, tab } = await openMoves( own, w, lines( count ), 1, { delay: 300, foot, context: { viewport: HAND, hasTouch: true } } );
		if ( count ) await tab.locator( '.mizzey-saved__summary' ).click();
		await tab.waitForTimeout( 600 );
		await tab.evaluate( () => {
			window.over_ = [];
			const loop = () => {
				const foot = document.querySelector( '.foot' ).getBoundingClientRect().y;
				const box = document.querySelector( '.mizzey-cart--veil > .mizzey-saved' );
				if ( box && getComputedStyle( box ).opacity > 0.05 && foot < innerHeight ) {
					const [ up, right = up, down = up ] = ( getComputedStyle( box ).clipPath.match( /inset\(([^r)]*)/ )?.[ 1 ].trim().split( /\s+/ ) || [ '0' ] );
					const { bottom, height } = box.getBoundingClientRect();
					window.over_.push( Math.round( bottom - ( down.endsWith( '%' ) ? parseFloat( down ) / 100 * height : parseFloat( down ) ) - foot ) );
				}
				requestAnimationFrame( loop );
			};
			requestAnimationFrame( loop );
		} );
		await film( tab, [ '.foot' ], 1800 );
		await tab.locator( press( 1, kind ) ).evaluate( ( el ) => el.click() );
		const frames = await filmed( tab, 1800 );
		const over = await tab.evaluate( () => window.over_ );
		assert.ok( over.length > 2, `The box closes with the footer in the window (${ over.length } frames)` );
		assert.ok( Math.max( ...over ) <= 1, `The footer over it, px a frame: ${ over }` );
		stays( frames, [ 'The foot' ] );
		await level( tab );
		await made.close();
	} ) );
	for ( const [ name, run, w ] of [ [ 'chromium', inChromium, EN ], [ 'chromium', inChromium, AR ], [ 'webkit', inWebkit, EN ] ] ) for ( const width of [ 390, 1440 ] ) for ( const saved of [ 0, 2 ] ) await check( `cart cards, ${ name } ${ width } ${ w.lang }, ${ saved } saved: the empty cart fades where it stood, and what is under the cart never jumps`, () => run( async ( own ) => {
		const { made, tab } = await openMoves( own, clear( w ), lines( 2 ), saved, { delay: 300, foot, context: { viewport: { width, height: 1300 } } } );
		await tab.waitForTimeout( 500 );
		for ( const one of [ '.mizzey-cart__clear', '.mizzey-notice__action' ] ) {
			const stood = await tab.evaluate( () => document.querySelector( '.mizzey-cart__empty' )?.getBoundingClientRect().y );
			await film( tab, [ '.foot', '.mizzey-cart--veil .mizzey-cart__empty' ], 1800 );
			await tab.locator( one ).evaluate( ( el ) => el.click() );
			const frames = await filmed( tab, 1800 );
			stays( frames, [ 'The foot' ] );
			const veiled = frames.filter( ( each ) => each.seen[ 1 ] ).map( ( each ) => Math.round( each.seen[ 1 ].y - stood ) );
			assert.equal( veiled.length > 2, stood !== undefined, 'The empty cart fades as the lines come back' );
			assert.deepEqual( veiled.filter( Boolean ), [], 'Never out of its place' );
			await level( tab );
		}
		await made.close();
	} ) );
	for ( const [ name, run, w ] of [ [ 'chromium', inChromium, EN ], [ 'chromium', inChromium, AR ], [ 'webkit', inWebkit, EN ] ] ) for ( const width of [ 390, 700, 768 ] ) await check( `cart cards, ${ name } ${ width } ${ w.lang }: Remove all, the old cart fades where it stood, as wide as it was`, () => run( async ( own ) => {
		const { made, tab } = await openMoves( own, clear( w ), lines( 2 ), 0, { delay: 300, foot, context: { viewport: { width, height: 1300 } } } );
		await tab.waitForTimeout( 500 );
		const parts = [ '.mizzey-cart__grid', '.mizzey-cart__lines' ];
		const stood = await tab.evaluate( ( all ) => all.map( ( one ) => ( ( { x, width: w } ) => [ x, w ].map( Math.round ).join() )( document.querySelector( one ).getBoundingClientRect() ) ), parts );
		await film( tab, parts.map( ( one ) => '.mizzey-cart--veil ' + one ), 1800 );
		await tab.locator( '.mizzey-cart__clear' ).evaluate( ( el ) => el.click() );
		const frames = await filmed( tab, 1800 );
		parts.forEach( ( one, n ) => {
			const seen = frames.filter( ( each ) => each.seen[ n ] ).map( ( { seen: { [ n ]: r } } ) => [ r.x, r.w ].map( Math.round ).join() );
			assert.ok( seen.length > 2, `${ one } fades` );
			assert.deepEqual( [ ...new Set( seen ) ], [ stood[ n ] ], `${ one }: its x and width` );
		} );
		await made.close();
	} ) );
	// (t160's step at 390: a line taken off and put back, then the last line moved to the wishlist, on a slow server.)
	for ( const [ name, run ] of [ [ 'chromium', inChromium ], [ 'webkit', inWebkit ] ] ) for ( const w of [ EN, AR ] ) for ( const reducedMotion of [ 'reduce', 'no-preference' ] ) await check( `round 7, ${ name } 390 ${ w.lang }, ${ reducedMotion }: a tap on Move to wishlist right after a Remove and its Undo goes out at once, and only once`, () => run( async ( own ) => {
		const { made, tab, state } = await openMoves( own, { ...w, takes: 1, moves: 1 }, lines( 3 ), 1, { delay: 1500, press: true, context: { viewport: HAND, hasTouch: true, reducedMotion } } );
		await tab.waitForTimeout( 500 );
		await tab.locator( '[data-key="k11"] a.mizzey-cart__link' ).tap();
		await tab.locator( '.mizzey-notice__action' ).tap();
		await tab.waitForFunction( () => document.querySelectorAll( 'main [data-key]:not([hidden])' ).length === 3 && ! document.querySelector( 'main' ).hasAttribute( 'aria-busy' ) );
		state.sent.length = 0;
		const gone = tab.waitForRequest( /from-cart/, { timeout: 1000 } );
		await tab.locator( '[data-key="k13"] .mizzey-cart__move' ).tap();
		await gone;
		await tab.waitForTimeout( 400 );
		assert.equal( await tab.locator( 'main [data-key="k13"]' ).isVisible(), false, 'The line goes at the press, before the answer' );
		await tab.waitForFunction( () => document.querySelectorAll( 'main [data-key]' ).length === 2, null, { timeout: 4000 } );
		assert.deepEqual( state.sent, [ '/wp-json/mizzey/v1/wishlist/from-cart' ] );
		assert.deepEqual( state.keys, [ 'k11', 'k12' ] );
		await made.close();
	} ) );
	await check( 'round 6, reduced motion: a saved line goes at once, with none of the closing\'s own time or delay', async () => {
		const { made, tab } = await openMoves( chromium, EN, lines( 3 ), 1, { delay: 900, context: { reducedMotion: 'reduce' } } );
		await tab.waitForTimeout( 500 );
		await tab.locator( '[data-key="k11"] .mizzey-cart__save' ).evaluate( ( el ) => el.click() );
		await tab.waitForSelector( '.is-saving', { state: 'attached' } );
		const fade = await tab.locator( '[data-key="k11"]' ).evaluate( ( el ) => ( ( { animationName, animationDuration, animationDelay } ) => [ animationName, animationDuration, animationDelay ] )( getComputedStyle( el ) ) );
		// (The tokens' durations are 0 there.)
		assert.deepEqual( fade, [ 'mizzey-saved-fade', '0s', '0s' ] );
		await made.close();
	} );
	for ( const kind of [ 'gone', 'sold' ] ) await check( `round 6: the place kept for a line is no unavailable card, whatever the first saved one is (${ kind })`, async () => {
		const { made, tab } = await openMoves( chromium, { ...EN, kinds: [ kind, '' ] }, lines( 3 ), 2, { delay: 900 } );
		await tab.waitForTimeout( 500 );
		assert.equal( await tab.locator( '[data-saved="1"] .mizzey-saved__image' ).evaluate( ( el ) => getComputedStyle( el ).opacity ), '0.4', 'The first card is greyed' );
		await tab.locator( '[data-key="k11"] .mizzey-cart__save' ).evaluate( ( el ) => el.click() );
		await tab.waitForTimeout( 600 );
		assert.equal( await tab.locator( '[data-saved="0"] .mizzey-saved__image' ).evaluate( ( el ) => getComputedStyle( el ).opacity ), '1', 'The place shows the line\'s picture in full' );
		await made.close();
	} );
	for ( const viewport of [ { width: 1280, height: 900 }, { width: 390, height: 844 } ] ) await check( `round 3, ${ viewport.width }: the mini cart's "See all" lands the box 16 to 60 px under the header`, async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k11', 'k12', 'k13', 'k14', 'k15', 'k16', 'k17' ], 3, { context: { viewport }, foot } );
		const high = viewport.width < 768 ? 104 : 170;
		// As assets/js/header.js: the page keeps the sticky header's height and 16.
		await tab.evaluate( ( high ) => ( document.documentElement.style.scrollPaddingBlockStart = high + 16 + 'px', location.hash = '#saved' ), high );
		await tab.waitForTimeout( 600 );
		const under = await tab.locator( '#saved' ).evaluate( ( el ) => el.getBoundingClientRect().y ) - high;
		assert.ok( under >= 15.5 && under <= 60, `${ under } px under the header` );
		await made.close();
	} );

	for ( const width of [ 1280, 390 ] ) await check( `round 3 B1 and S4, ${ width }: two Move to cart close together, the second keeps its waiting look and travels like a single`, async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'a', 'b' ], 4, { context: { viewport: { width, height: 1800 } }, delay: 500 } );
		await tab.evaluate( () => ( document.querySelector( '.mizzey-saved' ).open = true ) );
		await tab.locator( press( 1, 'cart' ) ).click();
		await tab.locator( press( 2, 'cart' ) ).click();
		await film( tab, [ '[data-saved="2"] .mizzey-saved__main', '[data-saved="3"]', '.mizzey-cart__continue', '[data-key="k2"] .mizzey-cart__tile', '[data-saved="2"] .mizzey-saved__cart', '[data-saved="2"]' ], 2600 );
		const frames = await filmed( tab, 2600 );
		const waits = frames.filter( ( one ) => one.seen[ 0 ] );
		assert.ok( waits.every( ( one ) => one.seen[ 0 ].light < 0.65 && one.seen[ 4 ].text === '' ), 'The second waits, greyed with its loader, on every frame until it goes' );
		ride( frames, 1, 'The card after' );
		ride( frames, 1, 'The card after, across', 'x' );
		// Hidden on a phone.
		if ( width > 1000 ) ride( frames, 2, 'Continue shopping' );
		const line = frames.filter( ( one ) => one.seen[ 3 ] );
		const from = waits.at( -1 ).seen[ 5 ], went = line[ 0 ].seen[ 3 ], ends = line.at( -1 ).seen[ 3 ];
		assert.ok( Math.abs( went.y - from.y ) < 60, `It leaves from its card (${ Math.round( from.y ) }, ${ Math.round( went.y ) })` );
		const time = line.find( ( one ) => Math.abs( one.seen[ 3 ].y - ends.y ) < 1 && Math.abs( one.seen[ 3 ].x - ends.x ) < 1 ).at - line[ 0 ].at;
		assert.ok( time > 200 && time < 760, `It travels like a single (${ Math.round( time ) } ms)` );
		await made.close();
	} );

	for ( const [ width, reduced ] of [ [ 1280, 0 ], [ 390, 0 ], [ 1280, 1 ] ] ) await check( `round 3 B2, ${ width }${ reduced ? ' reduced' : '' }: to an empty cart and back, the page does not jump and the two headings are never both read`, async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'a' ], 2, { context: { viewport: { width, height: 1400 }, ...( reduced ? { reducedMotion: 'reduce' } : {} ) } } );
		await tab.evaluate( () => ( document.querySelector( '.mizzey-saved' ).open = true ) );
		for ( const way of [ 'save', 'move' ] ) {
			await tab.locator( way === 'save' ? '[data-key="a"] .mizzey-cart__save' : press( 1, 'cart' ) ).click();
			await film( tab, [ 'main:not([hidden])', '.mizzey-empty__title', 'h1:not(.mizzey-empty__title)' ] );
			const frames = await filmed( tab );
			const tops = frames.map( ( one ) => one.seen[ 0 ].y );
			assert.ok( tops.filter( ( y, i ) => i && Math.abs( y - tops[ i - 1 ] ) > 2 ).length <= 1, `${ way }: the page changes place with the answer only, never after it (${ [ ...new Set( tops.map( Math.round ) ) ] })` );
			for ( const one of frames ) assert.ok( Math.min( one.seen[ 1 ]?.light || 0, one.seen[ 2 ]?.light || 0 ) < 0.2, `${ way }: one heading at a time (${ one.seen[ 1 ]?.light }, ${ one.seen[ 2 ]?.light } at ${ Math.round( one.at ) })` );
		}
		await made.close();
	} );

	await check( 'round 3 B3, ar: the box keeps its logo when only the English footer is stored', async () => {
		assert.match( execFileSync( 'php', [ '-r', LOGO, '--', THEME ], { encoding: 'utf8' } ), /data-id="77"/ );
	} );
	for ( const width of [ 1280, 390 ] ) await check( `round 3 B4, ${ width }: Undo of a removed saved item, the rows make room`, async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'a' ], 4, { context: { viewport: { width, height: 1800 } } } );
		await tab.evaluate( () => ( document.querySelector( '.mizzey-saved' ).open = true ) );
		await tab.locator( press( 1, 'remove' ) ).click();
		await tab.waitForTimeout( 900 );
		await tab.locator( '.mizzey-cart-toasts a' ).last().click();
		await film( tab, [ '[data-saved="2"]', '[data-saved="4"]', '.mizzey-saved__kept', '[data-saved="1"]' ] );
		const frames = await filmed( tab );
		for ( const [ i, name ] of [ 'The next card', 'The last card', 'The line under the box' ].entries() ) for ( const axis of [ 'x', 'y' ] ) ride( frames, i, name, axis );
		assert.ok( frames.find( ( one ) => one.seen[ 3 ] ).seen[ 3 ].light < 0.3, 'The card comes in, it is not there at once' );
		await made.close();
	} );

	for ( const [ name, keys, count ] of [ [ 'no box yet', [ 'a', 'b', 'c' ], 0 ], [ 'the only line, no box yet', [ 'a' ], 0 ], [ 'the only line, a box', [ 'a' ], 2 ] ] ) for ( const w of [ EN, AR ] ) await check( `round 3 S1, ${ w.lang }, ${ name }: the picture goes one way, never over a title, and hands over within 1 px`, async () => {
		const { made, tab } = await openMoves( chromium, w, keys, count, { foot, context: { viewport: { width: 1280, height: 1600 } } } );
		await tab.locator( '[data-key="a"] .mizzey-cart__save' ).click();
		const card = `[data-saved="${ count + 1 }"]`;
		await film( tab, [ '.mizzey-cart--flight .mizzey-cart__tile', card + ' .mizzey-saved__tile', '.foot', card + ' .mizzey-saved__name', '.mizzey-saved' ], 1900 );
		const frames = await filmed( tab, 1900 );
		const goes = frames.filter( ( one ) => one.seen[ 0 ]?.light > 0.1 );
		const ys = goes.map( ( one ) => one.seen[ 0 ].y );
		const low = ys.indexOf( Math.min( ...ys ) );
		assert.ok( ys[ 0 ] - ys[ low ] < 8, `It lifts 6, no more (${ Math.round( ys[ 0 ] - ys[ low ] ) })` );
		assert.ok( ys.slice( low + 1 ).every( ( y, i ) => y >= ys[ low + i ] - 1 ), 'It never turns back' );
		const both = goes.at( -1 ).seen;
		assert.ok( Math.hypot( both[ 0 ].x - both[ 1 ].x, both[ 0 ].y - both[ 1 ].y ) <= 1, `One picture at the handover (${ [ both[ 0 ].x, both[ 0 ].y, both[ 1 ].x, both[ 1 ].y ].map( Math.round ) })` );
		ride( frames, 2, 'What stands under the cart' );
		assert.ok( frames.find( ( one ) => one.seen[ 3 ] ).seen[ 3 ].light < 0.3, 'The card\'s words come in with it' );
		assert.ok( frames.every( ( one ) => one.scroll === 0 ), 'The page stays' );
		await made.close();
	} );

	for ( const [ width, reduced ] of [ [ 1280, 0 ], [ 390, 0 ], [ 390, 1 ] ] ) await check( `round 3 S2, ${ width }${ reduced ? ' reduced' : '' }: the page never scrolls by itself, what is looked at keeps its place`, async () => {
		const keys = [ 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j' ];
		const { made, tab } = await openMoves( chromium, EN, keys, 5, { foot, context: { viewport: { width, height: 700 }, ...( reduced ? { reducedMotion: 'reduce' } : {} ) } } );
		await tab.evaluate( () => ( document.querySelector( '.mizzey-saved' ).open = true ) );
		// A save at the top: its place is far under the window.
		await tab.locator( '[data-key="b"] .mizzey-cart__save' ).click();
		await film( tab, [ '[data-key="a"]', '.mizzey-cart--flight .mizzey-cart__tile' ] );
		let frames = await filmed( tab );
		assert.ok( frames.every( ( one ) => Math.abs( one.scroll - frames[ 0 ].scroll ) <= 1 ), 'A save: the page stays' );
		assert.ok( frames.every( ( one ) => one.seen[ 1 ] === null || one.seen[ 1 ].light < 0.1 || one.seen[ 1 ].y < 700 ), 'The picture has faded by the edge' );
		// A move from deep in the box: the new line is over the window.
		await tab.locator( '[data-saved="5"]' ).evaluate( ( el ) => scrollTo( 0, el.getBoundingClientRect().y + scrollY - 200 ) );
		await tab.locator( press( 5, 'cart' ) ).click();
		await film( tab, [ '.mizzey-saved__title', '[data-saved="4"]' ] );
		frames = await filmed( tab );
		for ( const [ i, name ] of [ 'The heading', 'The card before it' ].entries() ) {
			const ys = frames.map( ( one ) => one.seen[ i ].y );
			assert.ok( Math.max( ...ys ) - Math.min( ...ys ) <= 2, `A move: ${ name } keeps its place (${ Math.round( Math.min( ...ys ) ) } to ${ Math.round( Math.max( ...ys ) ) })` );
		}
		await level( tab );
		await made.close();
	} );

	for ( const kind of [ 'cart', 'remove' ] ) for ( const width of [ 1280, 390 ] ) await check( `round 3 S3, ${ width }, ${ kind }: the last saved item goes, its section closes and the page never drops in one frame`, async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'a', 'b' ], 1, { foot, context: { viewport: { width, height: 1000 } } } );
		await tab.evaluate( () => ( document.querySelector( '.mizzey-saved' ).open = true ) );
		await tab.locator( press( 1, kind ) ).click();
		await film( tab, [ '.foot', '.mizzey-saved' ] );
		const frames = await filmed( tab );
		ride( frames, 0, 'What stands under the cart' );
		const left = frames.filter( ( one ) => one.seen[ 1 ] && one.seen[ 1 ].light < 0.95 );
		assert.ok( left.length >= 5, `The section fades as it closes (${ left.length } frames)` );
		assert.equal( await tab.locator( '.mizzey-saved, .mizzey-cart--veil' ).count(), 0, 'Nothing of it stays' );
		await made.close();
	} );

	await check( 'round 3 S5: the count rolls from the old number to the new one, never blank', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'a', 'b' ], 2 );
		await tab.locator( '[data-key="a"] .mizzey-cart__save' ).click();
		await tab.evaluate( () => {
			window.counts_ = [];
			const loop = ( now ) => {
				window.counts_.push( [ ...document.querySelectorAll( 'main .mizzey-saved__count' ) ].map( ( el ) => [ el.textContent, +getComputedStyle( el ).opacity ] ) );
				if ( window.counts_.length < 110 ) requestAnimationFrame( loop );
			};
			requestAnimationFrame( loop );
		} );
		await tab.waitForTimeout( 2200 );
		const seen = await tab.evaluate( () => window.counts_ );
		assert.ok( seen.every( ( all ) => all.reduce( ( sum, [ , light ] ) => sum + light, 0 ) > 0.8 ), 'A number on every frame' );
		assert.ok( seen.some( ( all ) => all.length === 2 && all[ 0 ][ 0 ] !== all[ 1 ][ 0 ] ), 'The old one rolls out as the new one rolls in' );
		assert.deepEqual( seen.at( -1 ), [ [ '(3)', 1 ] ], 'It ends as the new one alone' );
		await made.close();
	} );

	for ( const [ how, w, lines, reducedMotion ] of [ [ 'reduced motion, into an empty cart', EN, [], 'reduce' ], [ 'reduced motion, Arabic', AR, [ 'a' ], 'reduce' ], [ 'with the motion', EN, [ 'a' ], 'no-preference' ], [ 'with the motion, Arabic', AR, [ 'a' ], 'no-preference' ] ] ) {
		await check( `FR-010: the old number goes from the new one's own place, never over the title (${ how })`, async () => {
			const { made, tab } = await openMoves( chromium, w, lines, 2, { context: { viewport: { width: 1440, height: 1400 }, reducedMotion } } );
			await tab.evaluate( () => {
				window.pairs = [];
				const loop = () => {
					const [ old, now ] = [ ...document.querySelectorAll( 'main:not(.mizzey-cart--veil) .mizzey-saved__count' ) ].map( ( el ) => el.getBoundingClientRect() );
					if ( now ) window.pairs.push( [ Math.abs( old.x - now.x ), Math.abs( old.y - now.y ), now.height ] );
					requestAnimationFrame( loop );
				};
				loop();
			} );
			await tab.locator( '.mizzey-saved__cart' ).first().click();
			await tab.waitForTimeout( 2200 );
			const pairs = await tab.evaluate( () => window.pairs );
			assert.ok( pairs.length > 3, 'Both numbers are there for a while' );
			assert.ok( pairs.every( ( [ x, y, high ] ) => x < 2 && y < high ), `In one place (${ JSON.stringify( pairs[ 0 ] ) })` );
			await made.close();
		} );
	}

	/** The card settled after a failure: its own words, links on, the sentence under it, and no frame loop left running. */
	const settledWith = async ( tab, id, sentence ) => {
		await tab.waitForFunction( ( one ) => document.querySelector( `[data-saved="${ one }"] .mizzey-cart__error` ), id, { timeout: 5000 } );
		const card = tab.locator( `[data-saved="${ id }"]` );
		assert.equal( await card.evaluate( ( el ) => el.classList.contains( 'is-moving' ) ), false, 'Not busy' );
		assert.equal( await card.locator( '.mizzey-saved__cart' ).getAttribute( 'aria-busy' ), null );
		assert.equal( await card.locator( '.mizzey-saved__cart' ).textContent(), EN.cart, 'Move to cart says its own words again' );
		assert.equal( await card.locator( '[aria-disabled="true"]' ).count(), 0, 'Its links work again' );
		assert.equal( await card.locator( '.mizzey-cart__error' ).textContent(), sentence );
		const frames = await tab.evaluate( () => new Promise( ( done ) => {
			let calls = 0;
			const own = window.requestAnimationFrame;
			window.requestAnimationFrame = ( fn ) => own( fn, calls++ );
			setTimeout( () => done( calls ), 300 );
		} ) );
		assert.ok( frames < 3, `The move's frame loop stopped (${ frames } frames asked for in 300 ms)` );
	};

	/** A move refused for its quantity, twice: the sentence, and a stepper that lowers what the next press asks for. */
	const stepped = async ( tab, state ) => {
		for ( const sent of [ 1, 2 ] ) {
			await tab.locator( press( 1, 'cart' ) ).click( { timeout: 3000 } );
			for ( let i = 0; i < 60 && state.sent.length < sent; i++ ) await tab.waitForTimeout( 50 );
			assert.equal( state.sent.length, sent, 'Every press is sent' );
			await tab.waitForTimeout( 200 );
			await tab.locator( '[data-saved="1"] .mizzey-saved__cart:not([aria-busy])' ).waitFor( { timeout: 4000 } );
			await settledWith( tab, '1', REFUSED );
			const qty = tab.locator( '[data-saved="1"] .mizzey-cart__qty' );
			if ( sent === 2 ) await tab.locator( '[data-saved="1"] .mizzey-cart__more' ).dispatchEvent( 'click' );
			assert.equal( await qty.textContent(), '2' );
			await tab.locator( '[data-saved="1"] .mizzey-cart__less' ).click();
			assert.equal( await qty.textContent(), '1', 'One less' );
		}
	};

	for ( const kind of [ 'save', 'cart', 'remove' ] ) await check( `round 3 S6, ${ kind }: with the motion never there, the press shows and the request leaves at once, and the change is made`, async () => {
		const { made, tab, state } = await openMoves( chromium, EN, [ 'a', 'b' ], 2, { slow: 60000 } );
		const at = kind === 'save' ? '[data-key="a"]' : '[data-saved="1"]';
		await tab.locator( `${ at } [value="${ kind }"]` ).click();
		await tab.waitForTimeout( 100 );
		assert.equal( state.sent.length, 1, 'The request has left' );
		assert.ok( await tab.locator( at ).evaluate( ( el ) => el.matches( '.is-moving' ) && +getComputedStyle( el.firstElementChild ).opacity < 1 ), 'The press shows' );
		await tab.waitForTimeout( 1500 );
		assert.equal( await tab.locator( at ).count(), 0, 'The change is made without the motion' );
		assert.equal( await tab.locator( 'main' ).getAttribute( 'aria-busy' ), null, 'And Checkout is free again' );
		if ( kind === 'remove' ) {
			// FR-006, AC-7: the notice and its Undo need no motion.
			assert.equal( await tab.locator( '.mizzey-notice__text' ).textContent(), 'Removed' );
			await tab.locator( '.mizzey-notice__action' ).click();
			await tab.locator( at ).waitFor( { timeout: 4000 } );
			assert.equal( state.sent[ 1 ], '/wp-json/mizzey/v1/saved/1/undo' );
		}
		await made.close();
	} );

	// The motion's module late, never there, or lost: the answer's words, Undo and focus come all the same.
	for ( const [ name, how ] of [ [ 'late', { slow: 1500 } ], [ 'never there', { slow: 60000 } ], [ 'lost', { noMoves: true } ] ] ) {
		await check( `answer, the motion ${ name }: a refusal says the server's own sentence, and one for its quantity has the stepper (FR-005)`, async () => {
			const { made, tab, state } = await openMoves( chromium, EN, [ 'a', 'b' ], 2, { ...how, refuse: '1', code: 'quantity' } );
			await stepped( tab, state );
			await made.close();
		} );
		await check( `answer, the motion ${ name }, from the keyboard: Remove focuses its Undo, a move the next card and then the lid`, async () => {
			const { made, tab } = await openMoves( chromium, EN, [ 'a', 'b' ], 3, how );
			const on = ( selector ) => tab.waitForFunction( ( one ) => document.activeElement?.matches( one ), selector, { timeout: 5000 } );
			await tab.locator( press( 1, 'remove' ) ).focus();
			await tab.keyboard.press( 'Enter' );
			await on( '.mizzey-notice__action' );
			await tab.locator( press( 2, 'cart' ) ).focus();
			await tab.keyboard.press( 'Enter' );
			await on( press( 3, 'cart' ) );
			await tab.keyboard.press( 'Enter' );
			await tab.waitForFunction( () => ! document.querySelector( '[data-saved]' ), null, { timeout: 5000 } );
			assert.notEqual( await tab.evaluate( () => document.activeElement.tagName ), 'BODY', 'Never lost on the page' );
			await made.close();
		} );
		await check( `answer, the motion ${ name }: Move to Wishlist says so, and the 50 most recent are said (AC-4)`, async () => {
			const { made, tab } = await openMoves( chromium, EN, [ 'a', 'b' ], 3, { ...how, undoNote: NEWEST.en } );
			await tab.locator( press( 1, 'wishlist' ) ).click();
			await tab.locator( '.mizzey-notice__text', { hasText: /wishlist/i } ).waitFor( { timeout: 4000 } );
			await tab.waitForTimeout( 300 );
			await tab.locator( press( 2, 'remove' ) ).click();
			await tab.waitForFunction( () => ! document.querySelector( '[data-saved="2"]' ), null, { timeout: 4000 } );
			await tab.waitForTimeout( 400 );
			await tab.locator( '.mizzey-notice__action' ).last().click();
			await tab.locator( '.mizzey-notice__text', { hasText: NEWEST.en } ).waitFor( { timeout: 4000 } );
			await made.close();
		} );
	}

	// The file that moves the focus late or lost: the words come at once, and the focus is never taken from the shopper.
	for ( const [ name, wait ] of [ [ 'lost', 0 ], [ 'late', 2500 ] ] ) for ( const kind of [ 'cart', 'wishlist' ] ) await check( `answer, the focus file ${ name }, ${ kind }: the words are said at once, nothing is thrown, the focus stays the shopper's`, async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'a', 'b' ], 3 );
		await made.route( '**/saved-room.js', async ( route ) => {
			if ( ! wait ) return route.abort();
			await new Promise( ( done ) => setTimeout( done, wait ) );
			return route.fallback();
		} );
		await tab.reload();
		const thrown = [];
		tab.on( 'pageerror', ( error ) => thrown.push( error.message ) );
		await tab.locator( press( 1, kind ) ).focus();
		await tab.keyboard.press( 'Enter' );
		await tab.waitForFunction( ( where ) => /moved|wishlist/i.test( document.querySelector( where )?.textContent ), 'cart' === kind ? '[data-cart-status]' : '.mizzey-notice__text', { timeout: 2200 } );
		if ( wait ) {
			await tab.locator( '[data-key="b"] .mizzey-cart__save' ).focus();
			await tab.waitForTimeout( wait );
			assert.ok( await tab.locator( '[data-key="b"] .mizzey-cart__save' ).evaluate( ( el ) => el === document.activeElement ), 'The focus stays where the shopper has gone' );
		} else {
			await tab.waitForFunction( () => document.activeElement.matches( 'h1' ), null, { timeout: 3000 } );
		}
		assert.deepEqual( thrown, [] );
		await made.close();
	} );

	await check( 'answer, the motion lost: no press waits for it, nothing is thrown, and only a press asks for it again', async () => {
		const { made, tab, state } = await openMoves( chromium, EN, [ 'a', 'b' ], 2, { noMoves: true, delay: 1 } );
		const thrown = [];
		tab.on( 'pageerror', ( error ) => thrown.push( error.message ) );
		await tab.waitForTimeout( 500 );
		const asked = state.asked;
		for ( let i = 0; i < 12; i++ ) await tab.mouse.move( 300 + i * 9, i % 2 ? 700 : 20 );
		await tab.waitForTimeout( 200 );
		assert.equal( state.asked, asked, 'The pointer asks no more' );
		const start = Date.now();
		await tab.locator( press( 1, 'cart' ) ).click();
		await tab.locator( '[data-key="k1"]' ).waitFor( { timeout: 4000 } );
		assert.ok( Date.now() - start < 700, `At once (${ Date.now() - start } ms)` );
		assert.deepEqual( thrown, [] );
		await made.close();
	} );

	for ( const kind of [ 'cart', 'remove', 'wishlist' ] ) await check( `answer, a refused ${ kind }: the card has its words and buttons back, takes a second press, and no frame loop runs`, async () => {
		const { made, tab, state } = await openMoves( chromium, EN, [ 'a', 'b' ], 2, { refuse: '1' } );
		await tab.waitForTimeout( 400 );
		for ( const sent of [ 1, 2 ] ) {
			await tab.locator( press( 1, kind ) ).click( { timeout: 3000 } );
			await tab.waitForTimeout( 900 );
			await settledWith( tab, '1', REFUSED );
			assert.equal( state.sent.length, sent, 'Every press is sent' );
			assert.equal( await tab.locator( press( 1, kind ) ).textContent(), { cart: EN.cart, remove: EN.remove, wishlist: EN.wish }[ kind ] );
		}
		await made.close();
	} );

	for ( const lost of [ false, true ] ) await check( `answer, a new card's Move to cart and then its notice's Undo, ${ lost ? 'lost' : 'refused' }: one request goes, the card is back at rest and takes a second press`, async () => {
		const { made, tab, state } = await openMoves( chromium, EN, [ 'a', 'b' ], 2, { refuse: '3', delay: 600 } );
		await tab.locator( '[data-key="a"] .mizzey-cart__save' ).click();
		await tab.locator( '[data-saved="3"]' ).waitFor( { timeout: 5000 } );
		await tab.waitForTimeout( 900 ); // The card has landed.
		if ( lost ) await made.route( '**/v1/saved/3/cart', async ( route ) => {
			state.sent.push( new URL( route.request().url() ).pathname );
			await new Promise( ( done ) => setTimeout( done, 600 ) );
			await route.abort();
		} );
		const moves = () => state.sent.filter( ( one ) => one.endsWith( '/saved/3/cart' ) ).length;
		await tab.locator( press( 3, 'cart' ) ).click();
		await tab.locator( '.mizzey-cart-toasts .mizzey-notice__action' ).click();
		assert.equal( await tab.locator( '[data-saved="3"].is-moving' ).count(), 1, 'The Undo is pressed while the card waits' );
		await tab.waitForTimeout( 2200 );
		await settledWith( tab, '3', lost ? FAILED : REFUSED );
		assert.equal( moves(), 1, 'One request for the two presses' );
		assert.equal( await tab.locator( '[data-saved="3"][aria-busy="true"], [data-saved="3"] [aria-busy="true"], [data-saved="3"] .mizzey-loader' ).count(), 0, 'Nothing of it waits' );
		await tab.locator( press( 3, 'cart' ) ).click();
		await tab.waitForTimeout( 100 );
		assert.equal( moves(), 2, 'A second press is sent' );
		await made.close();
	} );

	await check( 'answer, a move refused for its quantity: its stepper lowers it, after a second refusal too (FR-005)', async () => {
		const { made, tab, state } = await openMoves( chromium, EN, [ 'a', 'b' ], 2, { refuse: '1', code: 'quantity' } );
		await tab.waitForTimeout( 400 );
		await stepped( tab, state );
		await made.close();
	} );

	await check( 'answer, a line removed while a card waits, then that card refused: the card is back as it was', async () => {
		const { made, tab, state } = await openMoves( chromium, { ...EN, takes: 1 }, [ 'a', 'b' ], 2, { refuse: '1', delay: 500 } );
		await tab.waitForTimeout( 400 );
		await tab.locator( '[data-key="a"] a.mizzey-cart__link' ).click();
		await tab.locator( press( 1, 'cart' ) ).click();
		await tab.waitForFunction( () => ! document.querySelector( '[data-key="a"]' ), null, { timeout: 4000 } );
		assert.equal( await tab.locator( '[data-saved="1"].is-moving' ).count(), 1, 'It waits through the other answer' );
		await settledWith( tab, '1', REFUSED );
		await tab.locator( press( 1, 'cart' ) ).click();
		await tab.waitForTimeout( 1200 );
		assert.equal( state.sent.length, 3 );
		await made.close();
	} );

	for ( const [ name, context, lost ] of [ [ 'reduced motion', { reducedMotion: 'reduce' }, 0 ], [ 'the flight never came', {}, 1 ] ] ) await check( `answer, ${ name }, a move near the foot of the page: no blank screen under the cart, and the page stands at its end`, async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'a', 'b', 'c', 'd', 'e', 'f' ], 5, { context: { ...context, viewport: { width: 1280, height: 500 } } } );
		if ( lost ) {
			await made.route( '**/saved-flight.js', ( route ) => route.abort() );
			await tab.reload();
		}
		await tab.waitForTimeout( 400 );
		await tab.evaluate( () => scrollTo( 0, 1e6 ) );
		await tab.locator( press( 5, 'cart' ) ).click();
		await tab.locator( '[data-key="k5"]' ).waitFor( { state: 'attached', timeout: 4000 } );
		await tab.waitForTimeout( 1000 );
		await level( tab );
		const under = await tab.evaluate( () => innerHeight - document.querySelector( '.mizzey-saved' ).getBoundingClientRect().bottom );
		assert.ok( under < 200, `The saved items are still in view, no blank screen (${ Math.round( under ) } px under them)` );
		await made.close();
	} );

	await check( 'review 1: a save refused as the motion fails to come: the line is not lost', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'a', 'b' ], 2, { noMoves: true, refuse: 'save', delay: 1 } );
		// The module fails only after the refusal is in.
		await made.route( '**/saved-moves.js', async ( route ) => {
			await new Promise( ( done ) => setTimeout( done, 1600 ) );
			return route.abort();
		} );
		await tab.locator( '[data-key="a"] .mizzey-cart__save' ).click();
		await tab.waitForTimeout( 2300 );
		assert.ok( await tab.locator( '[data-key="a"]' ).isVisible(), 'The line stands' );
		await made.close();
	} );

	await check( 'round 3 S9, reduced motion: only the changed row and the count fade, the others take their place', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'a', 'b', 'c' ], 3, { context: { reducedMotion: 'reduce' } } );
		await tab.locator( '[data-key="a"] .mizzey-cart__save' ).click();
		await film( tab, [ '[data-key="b"]', '.mizzey-cart__continue', '[data-saved="1"]', '.mizzey-saved__title', '[data-saved="4"]' ] );
		const frames = await filmed( tab );
		for ( const i of [ 0, 1, 2, 3 ] ) assert.ok( frames.every( ( one ) => one.seen[ i ].light === 1 ), `Row ${ i } never fades` );
		assert.ok( frames.some( ( one ) => one.seen[ 4 ] && one.seen[ 4 ].light < 0.9 ), 'The new card does' );
		await made.close();
	} );

	await check( 'two quick saves: each line lands in the box, no ghost stays, Continue shopping never jumps', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1', 'k2', 'k3' ], 2 );
		await track( tab, [ '.mizzey-cart__continue' ] );
		await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
		await tab.waitForTimeout( 60 );
		await tab.locator( '[data-key="k2"] .mizzey-cart__save' ).click();
		await tab.waitForTimeout( 1250 );
		const ys = ( await tab.evaluate( () => window.frames_ ) ).map( ( row ) => row[ 0 ] );
		const steps = ys.slice( 1 ).map( ( y, i ) => Math.abs( y - ys[ i ] ) );
		assert.ok( Math.max( ...steps ) < Math.abs( ys[ ys.length - 1 ] - ys[ 0 ] ) / 3, `No one-frame jump (largest step ${ Math.round( Math.max( ...steps ) ) })` );
		assert.equal( await tab.locator( '.mizzey-cart--flight' ).count(), 0, 'No ghost stays' );
		assert.equal( await tab.locator( '.mizzey-saved__row' ).count(), 4, 'The box holds both' );
		assert.equal( await tab.locator( '[data-key]:visible' ).count(), 1, 'One line left in the cart' );
		await made.close();
	} );

	// What a visitor is sent before any script: the way is always there (FR-011) and leads to the account's page. Nothing
	// saved, it says no number; one or more, it shows it, and the menu says it in words, in the right Arabic form.
	for ( const [ lang, title, spoken ] of [ [ 'en', 'Saved for later', { 1: '1 saved item', 2: '2 saved items' } ], [ 'ar', 'محفوظ لوقت لاحق', { 1: 'منتج واحد محفوظ', 2: 'منتجان محفوظان' } ] ] ) {
		await check( `FR-010, ${ lang }: the way back as PHP prints it in the menu and the pills, with none, one and two saved`, async () => {
			const tab = await chromium.newPage();
			for ( const count of [ 0, 1, 2 ] ) {
				const parts = wayParts( lang, count );
				for ( const place of [ 'menu', 'pills' ] ) {
					await tab.setContent( parts[ place ] );
					const said = await tab.evaluate( () => [ ...document.querySelectorAll( '[data-saved-way]' ) ].map( ( li ) => ( { hidden: li.hidden, bound: li.dataset.wpInteractive,
						live: li.querySelector( 'bdi' ).dataset.wpText, number: li.querySelector( 'bdi' ).textContent, unheard: li.querySelector( 'bdi' ).ariaHidden, words: li.querySelector( '.mizzey-visually-hidden' )?.textContent ?? null,
						title: li.querySelector( '.mizzey-header__account-label' )?.textContent ?? li.querySelector( 'a > span' ).firstChild.textContent.trim(), after: li.previousElementSibling.querySelector( 'a' ).getAttribute( 'href' ), to: li.querySelector( 'a' ).getAttribute( 'href' ) } ) ) );
					const menu = place === 'menu';
					assert.deepEqual( said, [ { hidden: false, bound: 'mizzey/mini-cart', live: 'state.savedCount', number: count ? String( count ) : '', unheard: menu ? 'true' : null,
						words: menu ? ( count ? ', ' + spoken[ count ] : '' ) : null, title, after: '/account/wishlist/', to: '/account/saved/' } ], `${ place }, ${ count } saved` );
				}
			}
			await tab.close();
		} );
	}

	// The number and the press need no motion: the same with saved-moves.js, without it, and with a flight that never comes.
	for ( const [ how, options ] of [ [ 'with the motion', {} ], [ 'saved-moves.js not loaded', { noMoves: true } ], [ 'the motion still on its way', { slow: 60000 } ] ] ) {
		await check( `FR-010 and FR-011: the ways to the saved list keep their number and lead to the account's page, ${ how }`, async () => {
			const { tab, made } = await openMoves( chromium, EN, [ 'a', 'b' ], 1, { ...options, ways: ways( EN, 1 ), context: { viewport: { width: 390, height: 844 } } } );
			await tab.waitForSelector( '[data-lazy]', { state: 'attached' } );
			await waysSay( tab, allWays( 1 ) );
			const now = () => tab.evaluate( () => [ document.querySelector( '.mizzey-saved' ).open, document.querySelector( '#mizzey-header-account-menu' ).matches( ':popover-open' ) ] );
			assert.deepEqual( await now(), [ false, false ], 'folded on a phone' );
			await tab.locator( '#menu-button' ).click();
			// Every press is the browser's, on the cart page too: the box here neither opens nor closes the menu.
			for ( const press of [ {}, { ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { button: 1 } ] ) {
				await tab.locator( '#mizzey-header-account-menu [data-saved-way] a' ).evaluate( ( a, init ) => {
					a.addEventListener( 'click', ( event ) => event.preventDefault(), { once: true } );
					a.dispatchEvent( new MouseEvent( 'click', { bubbles: true, cancelable: true, ...init } ) );
				}, press );
				assert.deepEqual( await now(), [ false, true ], 'left to the browser: ' + JSON.stringify( press ) );
			}
			await tab.keyboard.press( 'Escape' );
			await tab.locator( '.mizzey-saved > summary' ).click();
			await tab.locator( '.mizzey-cart__save' ).first().click();
			await waysSay( tab, allWays( 2 ), 'a second save' );
			for ( const want of [ 1, 0 ] ) {
				await tab.locator( '.mizzey-saved__cart' ).first().click();
				await waysSay( tab, allWays( want ), 'moved to the cart' );
			}
			await tab.locator( '.mizzey-cart__save' ).first().click();
			await waysSay( tab, allWays( 1 ), 'the first save from none shows the link' );
			await made.close();
		} );
	}
	if ( INTERACTIVITY && fs.existsSync( INTERACTIVITY ) ) {
		await check( 'FR-010: Move to cart in the mini cart changes both ways back, a copy put in after the load too', async () => {
			const { tab, made } = await openMini( chromium, EN, 1440, { count: undefined, ways: ways( EN, 3 ), waysCount: 3 } );
			await tab.waitForSelector( '[data-lazy]', { state: 'attached' } );
			await waysSay( tab, allWays( 3 ) );
			// An in-place answer replaces the pills (account.js): the runtime does not bind what comes in.
			await tab.evaluate( ( html ) => { document.querySelector( '#pills' ).innerHTML = html; }, wayParts( 'en', 3 ).pills );
			await tab.locator( '.mizzey-minicart__card-cart' ).first().click();
			await waysSay( tab, allWays( 2 ) );
			await made.close();
		} );
		await check( 'FR-010: in Arabic the hidden words take the number\'s own form', async () => {
			const { tab, made } = await openMini( chromium, AR, 1440, { ways: ways( AR, 3 ), waysCount: 3 } );
			await tab.waitForSelector( '[data-lazy]', { state: 'attached' } );
			await waysSay( tab, [ '3', '3, 3 منتجات محفوظة' ] );
			await tab.locator( '.mizzey-minicart__card-cart' ).first().click();
			await waysSay( tab, [ '2', '2, منتجان محفوظان' ] );
			await made.close();
		} );
	}
	await check( 'FR-010: signed in without leaving the page, the menu that comes in gives the count its number', async () => {
		const { tab, made } = await openMoves( chromium, EN, [ 'a' ], 0, { ways: ways( EN, 0 ) } );
		await tab.waitForSelector( '[data-lazy]', { state: 'attached' } );
		await waysSay( tab, allWays( 0 ) );
		await tab.evaluate( ( html ) => {
			const old = document.querySelector( '#mizzey-header-account-menu' );
			const holder = document.createElement( 'template' );
			holder.innerHTML = html;
			const next = holder.content.firstElementChild;
			old.replaceWith( next );
			next.dispatchEvent( new Event( 'mizzey-saved-printed', { bubbles: true } ) );
		}, wayParts( 'en', 2 ).menu );
		await waysSay( tab, allWays( 2 ), 'the pills follow it' );
		// The wishlist page tells the cart's count alone: the saved number stands.
		await tab.evaluate( () => document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { source: 'wishlist', count: 1, cart: { items_count: 1 } } } ) ) );
		await tab.waitForTimeout( 100 );
		await waysSay( tab, allWays( 2 ) );
		await made.close();
	} );
	// The browser jumps to #saved once, as soon as it can, and header.js names its height only later: the cart's own
	// style must keep the header's room by then. No header.js here, so the jump is all there is.
	for ( const w of [ EN, AR ] ) {
		for ( const [ width, header ] of [ [ 390, 88 ], [ 1440, 168 ] ] ) {
			await check( `FR-010: arriving at /cart/#saved lands on the box 16 px under the header before header.js has come, ${ w.lang } at ${ width }`, async () => {
				const bar = `<div style="position:sticky;top:0;z-index:9;block-size:${ header }px;background:#fff"></div>`;
				const { tab, made } = await openMoves( chromium, w, [ 'a', 'b', 'c', 'd', 'e' ], 3, { hash: '#saved', noMoves: true, ways: bar, foot: '<div style="block-size:2000px"></div>', context: { viewport: { width, height: 844 } } } );
				await tab.waitForTimeout( 400 );
				assert.ok( await tab.evaluate( () => scrollY > 100 ), 'The page went to the part' );
				assert.equal( Math.round( await tab.evaluate( () => document.querySelector( '.mizzey-saved' ).getBoundingClientRect().top ) ), header + 16 );
				await made.close();
			} );
		}
	}
	await check( 'FR-010: the account menu opens at the first press when the page has just scrolled, and closes when it scrolls after', async () => {
		const { tab, made } = await openMoves( chromium, EN, [ 'a' ], 1, { ways: ways( EN, 1 ), foot: '<div style="block-size:3000px"></div>' } );
		await tab.waitForSelector( '[data-lazy]', { state: 'attached' } );
		const isOpen = () => tab.evaluate( () => document.querySelector( '#mizzey-header-account-menu' ).matches( ':popover-open' ) );
		await tab.evaluate( () => document.querySelector( '#menu-button' ).click() ); // wired, as any earlier opening leaves it
		await tab.evaluate( () => document.querySelector( '#mizzey-header-account-menu' ).hidePopover() );
		await tab.evaluate( () => scrollTo( 0, 300 ) );
		await tab.waitForTimeout( 200 );
		// The scroll's own event comes a frame later, after the press.
		await tab.evaluate( () => {
			scrollTo( 0, 0 );
			document.querySelector( '#menu-button' ).click();
		} );
		await tab.waitForTimeout( 200 );
		assert.equal( await isOpen(), true, 'open at the first press' );
		await tab.evaluate( () => scrollTo( 0, 120 ) );
		await tab.waitForTimeout( 200 );
		assert.equal( await isOpen(), false, 'closed as the page moves under it' );
		await made.close();
	} );
	await check( 'FR-010: back from the back-forward cache, the saved number is asked for again', async () => {
		const { tab, made } = await openMoves( chromium, EN, [ 'a' ], 3, { ways: ways( EN, 3 ) } );
		await tab.waitForSelector( '[data-lazy]', { state: 'attached' } );
		await made.route( '**/wp-json/mizzey/v1/header', ( route ) => route.fulfill( { contentType: 'application/json', body: '{"cart":{"count":1},"saved":{"count":1}}' } ) );
		await tab.evaluate( () => window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) );
		await waysSay( tab, allWays( 1 ) );
		await made.close();
	} );
	await check( 'saved-moves.js failed to load: the move and the save are made without motion, each with its plain words', async () => {
		const { made, tab, state } = await openMoves( chromium, EN, [ 'k1', 'k2' ], 3, { noMoves: true } );
		await tab.locator( '[data-saved="2"] .mizzey-saved__cart' ).click();
		await tab.waitForFunction( () => document.querySelector( '[data-cart-status]' ).textContent === 'Moved to cart', null, { timeout: 5000 } );
		assert.deepEqual( state.keys, [ 'k1', 'k2', 'k2' ], 'The move is made' );
		assert.equal( await tab.locator( '[data-saved="2"], .mizzey-cart__error' ).count(), 0, 'Its card has gone, nothing failed' );
		await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
		await tab.waitForFunction( () => document.querySelector( '.mizzey-cart-toasts .mizzey-notice' ), null, { timeout: 5000 } );
		assert.equal( await tab.locator( '[data-key="k1"]' ).count(), 0, 'The saved line is out of the cart' );
		assert.equal( await tab.locator( '.mizzey-cart-toasts .mizzey-notice__text' ).textContent(), 'Saved for later', 'With the plain notice' );
		await made.close();
	} );

	await check( 'E3 #1: the refusal module fails to download after a failed move: the card is back with the failure sentence and takes a second press', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1' ], 3 );
		await made.route( '**/saved-refusal.js', ( route ) => route.abort() );
		await made.route( '**/wp-json/**', ( route ) => route.abort() );
		await tab.locator( '[data-saved="2"] .mizzey-saved__cart' ).click();
		await settledWith( tab, '2', FAILED );
		await made.unroute( '**/wp-json/**' );
		await tab.locator( '[data-saved="2"] .mizzey-saved__cart' ).click();
		await tab.waitForFunction( () => ! document.querySelector( '[data-saved="2"]' ) && document.querySelector( '[data-key="k2"]' ), null, { timeout: 5000 } );
		await made.close();
	} );

	await check( 'E3 #1: the refusal module fails to download after a 409: the card is back with the server\'s own sentence', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1' ], 3, { refuse: '2' } );
		await made.route( '**/saved-refusal.js', ( route ) => route.abort() );
		await tab.locator( '[data-saved="2"] .mizzey-saved__cart' ).click();
		await settledWith( tab, '2', REFUSED );
		await made.close();
	} );

	await check( 'E3 #2: a partial Move to cart glides as a whole one, and keyboard focus stays on the card acted on', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1' ], 3 );
		await made.route( '**/wp-json/mizzey/v1/saved/2/cart', async ( route ) => {
			await new Promise( ( done ) => setTimeout( done, 150 ) );
			route.fulfill( { contentType: 'application/json', body: JSON.stringify( { key: 'k2', message: 'Moved to cart', remaining: 1, mizzey_page: { html: '<h1 tabindex="-1">Cart</h1>' + grid( EN, [ 'k1', 'k2' ], 3, [ 1, 2, 3 ] ), count: 2, nonce: 'n', items: [] } } ) } );
		} );
		await tab.locator( '[data-saved="2"] .mizzey-saved__cart' ).focus();
		await track( tab, [ '.mizzey-cart__continue', '.mizzey-saved' ] );
		await tab.keyboard.press( 'Enter' );
		await tab.waitForTimeout( 1400 );
		const frames = await tab.evaluate( () => window.frames_ );
		smooth( frames, 0, 'Continue shopping' );
		smooth( frames, 1, 'The saved box' );
		assert.equal( await tab.evaluate( () => document.activeElement?.matches( '[data-saved="2"] .mizzey-saved__cart' ) ), true, 'Focus on the card acted on (its Move to cart)' );
		await made.close();
	} );

	await check( 'E3 #3: with script on a ?mizzey_fewer page, Move to cart posts the typed quantity of the no-script field', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1' ], 3 );
		const bodies = [];
		await made.route( '**/wp-json/mizzey/v1/saved/2/cart', ( route ) => {
			bodies.push( JSON.parse( route.request().postData() ) );
			return route.fallback();
		} );
		await tab.locator( '[data-saved="2"] .mizzey-saved__cart' ).evaluate( ( el ) => {
			el.outerHTML = '<div class="mizzey-saved__amount-row"><input class="mizzey-saved__amount" type="number" name="quantity" min="1" max="2" value="2">' + el.outerHTML + '</div>';
		} );
		await tab.locator( '[data-saved="2"] .mizzey-saved__amount' ).fill( '1' );
		await tab.locator( '[data-saved="2"] .mizzey-saved__cart' ).click();
		await tab.waitForFunction( () => document.querySelector( '[data-key="k2"]' ), null, { timeout: 5000 } );
		assert.equal( bodies[ 0 ]?.quantity, 1, 'The typed quantity is posted' );
		await made.close();
	} );

	await check( '16b keyboard after a mouse action: Undo pressed from the keyboard puts focus on the line that came back', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1', 'k2' ], 2 );
		await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
		await tab.waitForFunction( () => document.querySelector( '.mizzey-cart-toasts .mizzey-notice__action' ), null, { timeout: 5000 } );
		await tab.locator( '.mizzey-cart-toasts .mizzey-notice__action' ).focus();
		await tab.keyboard.press( 'Enter' );
		await tab.waitForFunction( () => document.activeElement?.closest( '[data-key]' )?.dataset.key === 'k3', null, { timeout: 5000 } );
		await made.close();
	} );

	await check( 'keyboard Move to cart: focus goes to the next card, the one before when it was the last, then the heading (no box is left)', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1' ], 3 );
		const moveFrom = async ( id, to ) => {
			await tab.locator( `[data-saved="${ id }"] .mizzey-saved__cart` ).focus();
			await tab.keyboard.press( 'Enter' );
			await tab.waitForFunction( ( want ) => want ? document.activeElement?.closest( '[data-saved]' )?.dataset.saved === want : document.activeElement?.matches( 'h1' ), to, { timeout: 5000 } );
		};
		await moveFrom( 2, '3' );
		await moveFrom( 3, '1' );
		await moveFrom( 1, '' );
		await made.close();
	} );

	await check( '7a reduced motion: no ghost, the line fades in place', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1', 'k2' ], 2, { context: { reducedMotion: 'reduce' } } );
		// Noted by the page itself, frame by frame: a busy machine may look only after the line has gone.
		await tab.evaluate( () => {
			const seen = window.fades_ = { names: [], ghosts: 0 };
			const loop = () => {
				const line = document.querySelector( '[data-key="k1"]' );
				if ( line ) seen.names.push( getComputedStyle( line ).animationName );
				seen.ghosts += document.querySelectorAll( '.mizzey-cart--flight' ).length;
				requestAnimationFrame( loop );
			};
			loop();
		} );
		await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
		await tab.waitForTimeout( 900 );
		const { names, ghosts } = await tab.evaluate( () => window.fades_ );
		assert.equal( ghosts, 0, 'Nothing travels' );
		assert.deepEqual( [ ...new Set( names ) ].filter( ( name ) => name !== 'none' ), [ 'mizzey-saved-fade' ] );
		await made.close();
	} );

	await check( '16b keyboard: Save for later puts focus on its Undo, Undo on the line that came back', async () => {
		const { made, tab, state } = await openMoves( chromium, EN, [ 'k1', 'k2' ], 2 );
		await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).focus();
		await tab.keyboard.press( 'Enter' );
		await tab.waitForFunction( () => document.activeElement?.matches( '.mizzey-cart-toasts .mizzey-notice__action' ), null, { timeout: 5000 } );
		await tab.keyboard.press( 'Enter' );
		await tab.waitForFunction( () => document.activeElement?.closest( '[data-key]' )?.dataset.key === 'k3', null, { timeout: 5000 } );
		assert.equal( state.sent[ 1 ], '/wp-json/mizzey/v1/saved/3/cart', 'Undo moves the saved line back' );
		assert.deepEqual( state.keys, [ 'k3', 'k2' ], 'ui fix 2: asked as an Undo, so back in its old place' );
		assert.equal( await tab.evaluate( () => getComputedStyle( document.activeElement ).outlineStyle ), 'solid', 'With the ring' );
		await made.close();
	} );

	await check( 'ui fix 2: Undo pressed with the pointer puts the line back in its old place', async () => {
		const { made, tab, state } = await openMoves( chromium, EN, [ 'k1', 'k2', 'k4' ], 2 );
		await tab.locator( '[data-key="k2"] .mizzey-cart__save' ).click();
		await tab.locator( '.mizzey-cart-toasts .mizzey-notice__action' ).click();
		await tab.locator( '[data-key="k3"]' ).waitFor( { timeout: 5000 } );
		assert.deepEqual( state.keys, [ 'k1', 'k3', 'k4' ] );
		await made.close();
	} );

	for ( const w of [ EN, AR ] ) for ( const width of [ 320, 360, 390, 1440 ] ) {
		const name = ( long ) => asked( 'say', w.lang, long );
		const said = { en: [ '%s saved for later.', '%s removed from your saved items.' ], ar: [ 'تم حفظ %s لوقت لاحق.', 'تمت إزالة %s من المحفوظات.' ] }[ w.lang ];
		const long = w === EN ? 'Colgate Optic White Advanced Teeth Whitening Toothpaste, Sparkling White, 3.2 oz, Pack of 3' : 'معجون أسنان كولجيت أوبتيك وايت المتقدم لتبييض الأسنان بنكهة النعناع عبوة من 3 قطع';
		await check( `${ w.lang } ${ width }: ui fix 3 and 12, a long title in a notice is shortened: two lines at most, the board's height, its own icon`, async () => {
			for ( const [ from, text, symbol ] of [ [ '[data-key="k1"] .mizzey-cart__save', said[ 0 ], 'bookmark' ], [ '[data-saved="1"] .mizzey-saved__remove', said[ 1 ], 'trash' ] ] ) {
				const { made, tab } = await openMoves( chromium, w, [ 'k1', 'k2' ], 2, { real: true, say: text.replace( '%s', name( long ) ), context: { viewport: { width, height: 900 } } } );
				if ( ! await tab.locator( '.mizzey-saved' ).evaluate( ( el ) => el.open ) ) await tab.locator( '.mizzey-saved__summary' ).click();
				await tab.locator( from ).click();
				const card = tab.locator( '.mizzey-cart-toasts .mizzey-notice' );
				await card.waitFor( { timeout: 5000 } );
				await tab.waitForTimeout( 700 );
				const box = await box4( tab, '.mizzey-cart-toasts .mizzey-notice' );
				const lines = await card.locator( '.mizzey-notice__text' ).evaluate( ( el ) => Math.round( el.getBoundingClientRect().height / parseFloat( getComputedStyle( el ).lineHeight ) ) );
				assert.ok( lines <= 2, `${ symbol }: two lines at most, got ${ lines } (${ box.h } high)` );
				assert.equal( box.h, lines === 1 ? 56 : w === EN ? 64 : 68, symbol + ' height' );
				if ( width === 1440 ) assert.equal( await card.locator( '.mizzey-notice__text' ).evaluate( ( el ) => el.scrollHeight - el.clientHeight ), 0, 'On a desktop the whole sentence shows' );
				assert.equal( await card.locator( '.mizzey-notice__icon .mizzey-icon--' + symbol ).count(), 1, symbol );
				assert.equal( await card.locator( '.mizzey-notice__action' ).evaluate( ( el ) => getComputedStyle( el ).fontWeight ), '500', 'Undo 500' );
				assert.equal( ( await box4( tab, '.mizzey-cart-toasts .mizzey-notice__text' ) ).font.replace( '20.02px', '20px' ), w === EN ? '13px/20px 500' : '14px/22px 500' );
				await made.close();
			}
		} );
		await check( `${ w.lang } ${ width }: ui fix 6, the 50 newest is a notice beside the save's own, and on arrival, with its close button and life line`, async () => {
			const { made, tab } = await openMoves( chromium, w, [ 'k1' ], 2, { real: true, note: NEWEST[ w.lang ], arrived: NEWEST[ w.lang ], context: { viewport: { width, height: 900 } } } );
			const card = tab.locator( '.mizzey-cart-toasts .mizzey-notice', { hasText: NEWEST[ w.lang ] } );
			await card.first().waitFor( { timeout: 5000 } );
			assert.equal( await tab.locator( '.mizzey-saved' ).evaluate( ( el ) => el.open ), width > 767, 'Seen while the box is folded on a phone' );
			for ( const part of [ '.mizzey-notice__close', '.mizzey-notice__life', '.mizzey-icon--info' ] ) assert.equal( await card.first().locator( part ).count(), 1, part );
			assert.equal( await card.first().locator( '.mizzey-notice__action' ).count(), 0 );
			// The arrival's own goes first, so the one after the save can only be the save's.
			await card.first().locator( '.mizzey-notice__close' ).click();
			await card.first().waitFor( { state: 'detached', timeout: 5000 } );
			await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
			await tab.locator( '.mizzey-cart-toasts .mizzey-icon--bookmark' ).waitFor( { timeout: 5000 } );
			assert.equal( await card.count(), 1, 'Said with the save too' );
			assert.equal( await tab.locator( '.mizzey-cart-toasts .mizzey-notice' ).last().locator( '.mizzey-icon--bookmark' ).count(), 1, 'The Undo stays the nearest' );
			await made.close();
		} );
	}

	await check( 'AC-4, page: an Undo that drops the oldest other save says so in the same notice, one that drops none does not', async () => {
		for ( const undoNote of [ NEWEST.en, '' ] ) {
			const { made, tab, state } = await openMoves( chromium, EN, [ 'k1' ], 2, { real: true, undoNote } );
			await tab.locator( '[data-saved] .mizzey-saved__remove' ).first().click();
			await tab.locator( '.mizzey-cart-toasts .mizzey-notice__action' ).click();
			await tab.waitForTimeout( 900 );
			assert.ok( state.sent.some( ( to ) => to.endsWith( '/undo' ) ), 'Undo sent' );
			assert.equal( await tab.locator( '.mizzey-cart-toasts .mizzey-notice:has( .mizzey-icon--info )', { hasText: NEWEST.en } ).count(), undoNote ? 1 : 0 );
			await made.close();
		}
	} );

	await check( 'ui fix 8, reduced motion: a saved card fades in over 200 ms, what changed place does not (round 3 S9)', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1', 'k2' ], 2, { context: { reducedMotion: 'reduce' } } );
		await tab.evaluate( () => {
			window.faded = [];
			const real = Element.prototype.animate;
			Element.prototype.animate = function ( frames, time ) {
				window.faded.push( [ this.dataset.key || this.dataset.saved || this.className, JSON.stringify( frames ), time?.duration ?? time ] );
				return real.call( this, frames, time );
			};
		} );
		await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).click();
		await tab.waitForTimeout( 900 );
		const faded = ( await tab.evaluate( () => window.faded ) ).filter( ( one ) => /opacity/.test( one[ 1 ] ) );
		assert.ok( ! faded.some( ( one ) => one[ 0 ] === 'k2' ), 'The line under it takes its place: ' + JSON.stringify( faded ) );
		assert.ok( faded.some( ( one ) => one[ 0 ] === '3' ), 'The card: ' + JSON.stringify( faded ) );
		assert.ok( faded.every( ( one ) => one[ 2 ] === 200 ), '200 ms' );
		assert.equal( await tab.evaluate( () => document.getAnimations().length ), 0, 'Over by then' );
		await made.close();
	} );

	await check( '16b keyboard: Remove of a saved card puts focus on its Undo, Undo on the card that came back', async () => {
		const { made, tab } = await openMoves( chromium, EN, [ 'k1' ], 3 );
		await tab.locator( '[data-saved="3"] .mizzey-saved__remove' ).focus();
		await tab.keyboard.press( 'Enter' );
		await tab.waitForFunction( () => document.activeElement?.matches( '.mizzey-cart-toasts .mizzey-notice__action' ), null, { timeout: 5000 } );
		await tab.keyboard.press( 'Enter' );
		await tab.waitForFunction( () => document.activeElement?.closest( '[data-saved]' )?.dataset.saved === '3', null, { timeout: 5000 } );
		await made.close();
	} );
	{
		const FEWER = 'Not that many are available. Choose a lower quantity.';
		// The saved route refuses the move as SavedForLater::toCart does; `hold` keeps the answer back until it is let go.
		const refusing = ( sent, hold, said = { message: FEWER, code: 'quantity' } ) => async ( route ) => {
			const request = route.request();
			if ( request.method() !== 'POST' ) return route.fulfill( { status: 404, contentType: 'application/json', body: '{}' } );
			sent.push( { path: new URL( request.url() ).pathname, body: JSON.parse( request.postData() || '{}' ) } );
			if ( hold ) await hold;
			return route.fulfill( { status: 409, contentType: 'application/json', body: JSON.stringify( { status: 409, ...said } ) } );
		};

		await check( 'fix 4, cart page: a refused move turns the quantity into the board\'s stepper and moves a lower one', async () => {
			const sent = [];
			const { made, tab } = await open( chromium, EN, 3, 1440, { api: refusing( sent ) } );
			const row = tab.locator( '[data-saved="1"]' );
			await row.locator( '.mizzey-saved__cart' ).click();
			const stepper = row.locator( '.mizzey-saved__stepper' );
			await stepper.waitFor( { state: 'visible', timeout: 5000 } );
			assert.equal( sent[ 0 ].path, '/wp-json/mizzey/v1/saved/1/cart' );
			const box = await box4( tab, '[data-saved="1"] .mizzey-saved__stepper' );
			assert.deepEqual( [ box.w, box.h, box.pad ], [ 140, 52, '4px' ], 'The board\'s 140 by 52 stepper' );
			assert.equal( await stepper.getAttribute( 'aria-label' ), 'Quantity of A long product title that runs over two lines on the card for sure' );
			assert.equal( await stepper.locator( '.mizzey-cart__qty' ).textContent(), '2', 'Starts at the saved quantity' );
			assert.equal( await row.locator( '.mizzey-cart__more' ).isDisabled(), true, 'Never more than is saved' );
			assert.equal( await row.locator( '.mizzey-saved__options' ).textContent(), '150 g', 'The options keep their words, the quantity is the stepper' );
			assert.equal( await row.locator( '.mizzey-cart__links + .mizzey-cart__error' ).textContent(), FEWER, 'The sentence under the links' );
			assert.equal( await tab.locator( '[data-saved="2"] .mizzey-saved__stepper' ).count(), 0, 'Only that card' );
			const said = await box4( tab, '[data-saved="1"] .mizzey-cart__error' );
			const whole = await box4( tab, '[data-saved="1"]' );
			assert.equal( whole.y + whole.h - said.y - said.h, 10, 'E2: the card ends 10 under the sentence' );
			assert.equal( await row.locator( '.mizzey-cart__more' ).evaluate( ( el ) => getComputedStyle( el ).backgroundColor ), 'rgb(38, 59, 115)', 'E2: the plus at the saved quantity drawn Indigo' );
			await row.locator( '.mizzey-cart__less' ).click();
			// The step is saved-refusal.js's, already there, answering in the next task at the latest.
			await tab.waitForFunction( () => document.querySelector( '[data-saved="1"] .mizzey-cart__qty' ).textContent === '1', null, { timeout: 2000 } );
			assert.equal( await row.locator( '.mizzey-cart__less' ).isDisabled(), true, 'Minus waits at one' );
			await row.locator( '.mizzey-saved__cart' ).click();
			await tab.waitForFunction( () => document.querySelectorAll( '[data-saved="1"] .mizzey-cart__error' ).length === 1 && document.querySelector( '[data-saved="1"] .mizzey-saved__cart:not([aria-busy])' ) );
			assert.equal( sent.length, 2 );
			assert.equal( sent[ 1 ].body.quantity, 1, 'The lower quantity is posted' );
			assert.equal( sent[ 0 ].body.quantity, undefined, 'The first move asks for what is saved' );
			await made.close();
		} );

		for ( const w of [ EN, AR ] ) for ( const width of [ 390, 768, 1440 ] ) await check( `fix 4, cart page ${ w.lang } ${ width }: a refused move's stepper stands at the start, over the links`, async () => {
			const { made, tab } = await open( chromium, w, 3, width, { api: refusing( [] ) } );
			// (Folded on a phone.)
			await tab.locator( '.mizzey-saved' ).evaluate( ( el ) => ( el.open = true ) );
			await tab.locator( '[data-saved="1"] .mizzey-saved__cart' ).click();
			await tab.locator( '[data-saved="1"] .mizzey-saved__stepper' ).waitFor( { state: 'visible', timeout: 5000 } );
			const [ start, end ] = await tab.locator( '[data-saved="1"] .mizzey-saved__stepper' ).evaluate( ( el ) => {
				const [ own, around ] = [ el, el.parentElement ].map( ( one ) => one.getBoundingClientRect() );
				const room = [ own.left - around.left, around.right - own.right ];
				return ( document.dir === 'rtl' ? room.reverse() : room ).map( Math.round );
			} );
			assert.equal( start, 0, `At the start of its block (${ start } from it, ${ end } from the end)` );
			await made.close();
		} );

		await check( 'fix 4, cart page keyboard: after a refused move focus goes to the stepper', async () => {
			const { made, tab } = await open( chromium, EN, 3, 1440, { api: refusing( [] ) } );
			await tab.locator( '[data-saved="1"] .mizzey-saved__cart' ).focus();
			await tab.keyboard.press( 'Enter' );
			await tab.waitForFunction( () => document.activeElement?.closest( '.mizzey-saved__stepper' ), null, { timeout: 5000 } );
			assert.equal( await tab.evaluate( () => document.activeElement.className ), 'mizzey-stepper__button mizzey-cart__less' );
			await made.close();
		} );

		await check( 'split: the refusal module loads only on a refusal, and the loader stays until it answers', async () => {
			let go;
			const late = new Promise( ( done ) => ( go = done ) );
			const { made, tab } = await open( chromium, EN, 3, 1440, { api: refusing( [] ), refusalLate: late } );
			const asked = () => tab.evaluate( () => performance.getEntriesByType( 'resource' ).some( ( e ) => e.name.endsWith( '/saved-refusal.js' ) ) );
			const button = tab.locator( '[data-saved="1"] .mizzey-saved__cart' );
			await button.focus();
			await tab.keyboard.press( 'Enter' );
			await tab.waitForFunction( () => performance.getEntriesByType( 'resource' ).some( ( e ) => e.name.endsWith( '/saved-moves.js' ) ), null, { timeout: 5000 } );
			await tab.waitForTimeout( 300 );
			assert.equal( await button.getAttribute( 'aria-busy' ), 'true', 'The loader stays while the refusal module is on its way' );
			assert.equal( await tab.locator( '[data-saved="1"] .mizzey-saved__stepper' ).count(), 0 );
			go();
			await tab.waitForFunction( () => document.activeElement?.closest( '.mizzey-saved__stepper' ), null, { timeout: 5000 } );
			assert.equal( await asked(), true );
			assert.equal( await button.getAttribute( 'aria-busy' ), null, 'Settled as the stepper takes the focus' );
			await made.close();
		} );

		await check( 'item 10, cart page: nothing more fits (full), so no stepper but the sentence, and keyboard focus stays on Move to cart', async () => {
			const FULL = 'Your cart already has as many of this item as it can take. It stays in your saved items.';
			const { made, tab } = await open( chromium, EN, 3, 1440, { api: refusing( [], null, { message: FULL, code: 'full' } ) } );
			const row = tab.locator( '[data-saved="1"]' );
			await row.locator( '.mizzey-saved__cart' ).focus();
			await tab.keyboard.press( 'Enter' );
			await tab.waitForFunction( () => document.querySelector( '[data-saved="1"] .mizzey-cart__error' ), null, { timeout: 5000 } );
			assert.equal( await row.locator( '.mizzey-saved__stepper' ).count(), 0, 'No stepper: there is nothing lower to choose' );
			assert.equal( await row.locator( '.mizzey-cart__error' ).textContent(), FULL );
			assert.equal( await tab.evaluate( () => document.activeElement?.matches( '[data-saved="1"] .mizzey-saved__cart' ) ), true, 'Focus on Move to cart, never the h1' );
			await made.close();
		} );

		await check( 'ui fix 10, cart page: a refusal that is not about quantity stands under the links', async () => {
			const { made, tab } = await open( chromium, EN, 3, 390, { api: refusing( [], null, { message: 'We could not confirm that Tea is in stock.', code: 'unconfirmed' } ) } );
			await tab.locator( '.mizzey-saved__summary' ).click();
			await tab.locator( '[data-saved="1"] .mizzey-saved__cart' ).click();
			await tab.locator( '[data-saved="1"] .mizzey-cart__error' ).waitFor( { timeout: 5000 } );
			assert.equal( await tab.locator( '[data-saved="1"] .mizzey-cart__links + .mizzey-cart__error' ).count(), 1 );
			await made.close();
		} );

		await check( 'fix 5, cart page: a move in flight shows the loader in that card\'s button and greys its links only', async () => {
			const sent = [];
			let go;
			const hold = new Promise( ( done ) => ( go = done ) );
			const { made, tab } = await open( chromium, EN, 3, 1440, { api: refusing( sent, hold ) } );
			const row = tab.locator( '[data-saved="1"]' );
			await row.locator( '.mizzey-saved__cart' ).click();
			await row.locator( '.mizzey-saved__cart .mizzey-loader' ).waitFor( { state: 'attached', timeout: 5000 } );
			assert.equal( await row.locator( '.mizzey-saved__cart' ).getAttribute( 'aria-busy' ), 'true' );
			const colour = ( selector ) => tab.locator( selector ).first().evaluate( ( el ) => getComputedStyle( el ).color );
			assert.equal( await colour( '[data-saved="1"] .mizzey-saved__remove' ), 'rgb(123, 132, 160)', 'Its links greyed' );
			assert.equal( await row.locator( '.mizzey-saved__remove' ).getAttribute( 'aria-disabled' ), 'true' );
			assert.notEqual( await colour( '[data-saved="2"] .mizzey-saved__remove' ), 'rgb(123, 132, 160)', 'Other cards stay as they are' );
			assert.equal( await tab.locator( '[data-saved="2"] .mizzey-saved__cart' ).getAttribute( 'aria-busy' ), null );
			await row.locator( '.mizzey-saved__remove' ).click( { force: true } );
			await tab.waitForTimeout( 200 );
			assert.equal( sent.length, 1, 'Its links do nothing while it moves' );
			go();
			await row.locator( '.mizzey-cart__error' ).waitFor( { timeout: 5000 } );
			assert.equal( await row.locator( '.mizzey-saved__cart .mizzey-loader' ).count(), 0, 'The loader goes with the answer' );
			assert.equal( await row.locator( '.mizzey-saved__cart' ).textContent(), 'Move to cart' );
			assert.equal( await row.locator( '.mizzey-saved__remove' ).getAttribute( 'aria-disabled' ), null );
			await made.close();
		} );
	}

	await check( 'keyboard: Tab shows the ring on the lid, the name and Move to cart', async () => {
		const { made, tab } = await open( chromium, EN, 3, 1440 );
		const ring = () => tab.evaluate( () => [ document.activeElement.className, getComputedStyle( document.activeElement ).outlineStyle ] );
		// Past the cart line's three actions (Remove, Save for later, Move to Wishlist), then the box.
		for ( let i = 0; i < 4; i++ ) {
			await tab.keyboard.press( 'Tab' );
		}
		{ const got = await ring(); assert.deepEqual( got, [ 'mizzey-saved__summary', 'solid' ], JSON.stringify( got ) ); }
		await tab.keyboard.press( 'Tab' );
		{ const got = await ring(); assert.deepEqual( got, [ 'mizzey-saved__name', 'solid' ], JSON.stringify( got ) ); }
		await tab.keyboard.press( 'Tab' );
		{ const got = await ring(); assert.deepEqual( got, [ 'mizzey-saved__cart', 'solid' ], JSON.stringify( got ) ); }
		await made.close();
	} );

	if ( INTERACTIVITY && fs.existsSync( INTERACTIVITY ) ) {
		for ( const w of [ EN, AR ] ) {
			for ( const width of [ 1440, 390 ] ) {
				await check( `fix 2, ${ w.lang } ${ width } mini cart with lines: the saved row pinned above the footer as the board draws it`, async () => {
					const { made, tab } = await openMini( chromium, w, width, { lines: true } );
					await tab.locator( '.mizzey-minicart__saved:not([hidden])' ).waitFor( { timeout: 5000 } );
					// Read after the summary (16a), drawn on it: the body and the footer stay next to each other, which Quick Look's cart panel lends.
					const place = await tab.locator( '.mizzey-minicart__saved' ).evaluate( ( el ) => [ !! el.closest( '.mizzey-minicart__body' ), el.previousElementSibling?.classList.contains( 'mizzey-minicart__foot' ), !! document.querySelector( '.mizzey-minicart__body + .mizzey-minicart__foot' ) ] );
					assert.deepEqual( place, [ false, true, true ], 'Outside the scroll area, after the footer in the reading order' );
					const row = await box4( tab, '.mizzey-minicart__saved' );
					const panel = await box4( tab, '#mizzey-mini-cart .mizzey-overlay__panel' );
					const foot = await box4( tab, '.mizzey-minicart__foot' );
					assert.deepEqual( [ row.w, row.h, row.x ], [ panel.w, 64, panel.x ], 'Full drawer width, 64 high' );
					assert.equal( row.y + row.h, foot.y, 'On the footer' );
					const look = await tab.locator( '.mizzey-minicart__saved' ).evaluate( ( el ) => { const s = getComputedStyle( el ); return [ s.paddingInlineStart, s.paddingInlineEnd, s.columnGap, s.boxShadow, s.textDecorationLine ]; } );
					assert.deepEqual( look, [ width > 767 ? '24px' : '16px', width > 767 ? '16px' : '8px', '12px', 'rgba(38, 59, 115, 0.08) 0px -1px 0px 0px', 'none' ], 'Padding, gap 12, the hairline above, no underline' );
					const mark = await box4( tab, '.mizzey-minicart__saved .mizzey-savedmark' );
					const ink = w.dir === 'rtl' ? panel.x + panel.w - mark.x - mark.w : mark.x - panel.x;
					assert.deepEqual( [ mark.w, ink ], [ 32, width > 767 ? 24 : 16 ], 'The box mark 32 at the start' );
					const line = await tab.locator( '.mizzey-minicart__saved .mizzey-savedmark__box' ).evaluate( ( el ) => [ getComputedStyle( el ).getPropertyValue( '--mizzey-savedmark-line' ).trim(), getComputedStyle( el ).borderTopColor ] );
					// The board draws 1.5 on a 24 grid, so 2 at 32.
					assert.deepEqual( line, [ '2px', 'rgb(38, 59, 115)' ], 'Its Indigo outline, 1.5 of 24' );
					const words = await box4( tab, '.mizzey-minicart__saved-words' );
					assert.equal( words.font, w.dir === 'rtl' ? '17px/28.05px 500' : '16px/24px 500', 'The words 16/24 500 (Arabic 17/28)' );
					assert.equal( await tab.locator( '.mizzey-minicart__saved-words' ).evaluate( ( el ) => getComputedStyle( el ).color ), 'rgb(30, 30, 30)', 'Ink' );
					assert.equal( ( await tab.locator( '.mizzey-minicart__saved-words' ).textContent() ).trim(), w.dir === 'rtl' ? 'محفوظ لوقت لاحق (2)' : 'Saved for later (2)' );
					const go = await box4( tab, '.mizzey-minicart__saved-go' );
					const end = w.dir === 'rtl' ? go.x - panel.x : panel.x + panel.w - go.x - go.w;
					assert.deepEqual( [ go.w, go.h, end ], [ 24, 24, width > 767 ? 16 : 8 ], 'A 24 chevron at the end' );
					assert.equal( await tab.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), true, 'No sideways scroll' );
					await made.close();
				} );
			}
			for ( const width of [ 1440, 390, 360, 320 ] ) {
				await check( `fix 13, ${ w.lang } ${ width } mini cart empty with saves: the box, the card and its links row as the board draws them`, async () => {
					const { made, tab } = await openMini( chromium, w, width, { context: { viewport: { width, height: 844 } } } );
					await tab.locator( '.mizzey-minicart__card' ).first().waitFor( { timeout: 5000 } );
					const rtl = w.dir === 'rtl';
					const panel = await box4( tab, '#mizzey-mini-cart .mizzey-overlay__panel' );
					const lid = await box4( tab, '.mizzey-minicart__saves-lid' );
					const box = await box4( tab, '.mizzey-minicart__saves-box' );
					assert.equal( box.x - lid.x, 6, 'The box 6 inside the lid\'s edges' );
					assert.equal( box.w, lid.w - 12, 'And as wide' );
					if ( width === 1440 ) assert.equal( box.w, 360, 'Box 360 on the desktop' );
					if ( width === 390 ) assert.equal( box.w, 346, 'Box 346 on the phone' );
					const inside = await box4( tab, '.mizzey-minicart__saves-inside' );
					assert.equal( ( await box4( tab, '.mizzey-minicart__saves-wave' ) ).h, 34, 'Wave 34' );
					const logo = await box4( tab, '.mizzey-minicart__saves-logo img' );
					assert.deepEqual( [ logo.h, logo.y - inside.y ], [ 24, 6 ], 'Logo 24 high, 6 under the inside top' );
					const card = await box4( tab, '.mizzey-minicart__card' );
					const parts = await tab.locator( '.mizzey-minicart__card' ).first().evaluate( ( el ) => [ '.mizzey-minicart__card-cart', '.mizzey-minicart__card-name', '.mizzey-minicart__card-options', '.mizzey-minicart__card-side', '.mizzey-minicart__card-main' ].map( ( s ) => Math.round( el.querySelector( s ).getBoundingClientRect().height ) ) );
					assert.equal( parts[ 0 ], 44, 'Move to cart on one line, got ' + parts );
					assert.deepEqual( [ card.y - inside.y, card.w, card.h ], [ 42, inside.w - 20, rtl ? 178 : 176 ], 'Card 42 under the inside top, 176 high (Arabic 178: board 8.1.5 draws 179 because its options line falls back to a 23 high face; ours is the 22 token line)' );
					if ( width === 1440 ) assert.equal( card.w, 324, 'Card 324 on the desktop' );
					const pad = await tab.locator( '.mizzey-minicart__card-cart' ).first().evaluate( ( el ) => [ getComputedStyle( el ).paddingInlineStart, getComputedStyle( el ).paddingInlineEnd ] );
					const ends = rtl && width < 360 ? '4px' : '12px';
					assert.deepEqual( pad, [ ends, ends ], 'Move to cart padding-inline 12 (Arabic 4 and 15 type below 360, so it stays on one line)' );
					const first = tab.locator( '.mizzey-minicart__card' ).first();
					const links = await first.locator( '.mizzey-minicart__card-link' ).evaluateAll( ( all ) => all.filter( ( el ) => el.offsetParent ).map( ( el ) => { const r = el.getBoundingClientRect(); return { x: Math.round( r.x ), r: Math.round( r.right ), y: Math.round( r.y ), h: Math.round( r.height ), lines: Math.round( el.getBoundingClientRect().height / 20 ) }; } ) );
					const start = rtl ? card.x + card.w - links[ 0 ].r : links[ 0 ].x - card.x;
					assert.deepEqual( [ start, links[ 0 ].y - card.y, links[ 0 ].h ], [ 10, rtl ? 132 : 130, 44 ], 'Remove on a row of its own at the card\'s edge, 130 under its top (Arabic 132, board 133 with its 23 options line)' );
					assert.ok( await first.locator( '.mizzey-minicart__card-links' ).evaluate( ( el ) => ! el.closest( '.mizzey-minicart__card-main' ) ), 'The links row is not in the words column' );
					const title = await box4( tab, '.mizzey-minicart__saves-title' );
					const count = await box4( tab, '.mizzey-minicart__saves-count' );
					assert.ok( count.y < title.y + 20, `The count stays on the title's first line (${ count.y } vs ${ title.y })` );
					// N4: the count on the title's baseline.
					const lines = await tab.locator( '.mizzey-minicart__saves-title' ).evaluate( ( el ) => {
						const words = [ ...el.childNodes ].find( ( n ) => n.nodeType === 3 && n.textContent.trim() );
						const span = document.createElement( 'span' );
						words.replaceWith( span );
						span.append( words );
						const mark = () => { const i = document.createElement( 'i' ); i.style.cssText = 'display:inline-block;inline-size:0;block-size:0'; return i; };
						const a = mark();
						const b = mark();
						span.prepend( a );
						el.querySelector( '.mizzey-minicart__saves-count' ).append( b );
						return [ a.getBoundingClientRect().y, b.getBoundingClientRect().y ];
					} );
					assert.ok( Math.abs( lines[ 0 ] - lines[ 1 ] ) < 0.6, 'The count on the title\'s baseline, got ' + lines );
					assert.equal( await tab.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), true, 'No sideways scroll' );
					if ( width < 768 ) {
						// When the saves run past the sheet (Arabic's larger type), its body scrolls: measured at the end of the scroll.
						const scrolled = await tab.locator( '.mizzey-minicart__shop' ).evaluate( ( el ) => {
							let up = el.parentElement;
							while ( up && up.scrollHeight <= up.clientHeight + 1 ) up = up.parentElement;
							if ( up && up !== document.documentElement && up !== document.body ) up.scrollTop = up.scrollHeight;
							return !! up;
						} );
						const shop = await box4( tab, '.mizzey-minicart__shop' );
						if ( ! rtl ) assert.equal( scrolled, false, 'English fits the sheet with no scroll' );
						assert.ok( shop.y + shop.h <= panel.y + panel.h - 16, `Start shopping in the sheet, 16 from its bottom (${ shop.y + shop.h } vs ${ panel.y + panel.h }; lid ${ lid.y }, box ${ box.y }+${ box.h }, card ${ card.y }, all ${ ( await box4( tab, '.mizzey-minicart__saves-all' ) ).y }, title ${ title.y }+${ title.h })` );
						assert.equal( await tab.evaluate( () => document.documentElement.scrollHeight <= innerHeight ), true, 'No body overflow' );
						const wrapped = await first.locator( '.mizzey-minicart__card-links' ).evaluate( ( el ) => [ ...el.children ].filter( ( c ) => c.offsetParent ).map( ( c ) => c.getBoundingClientRect().y ) );
						assert.equal( new Set( wrapped.map( Math.round ) ).size, 1, 'The links on one line' );
					}
					await made.close();
				} );
			}
			const all =w.dir === 'rtl' ? null : 'See all 3 saved items';
			await check( `${ w.lang } 1440 mini cart, empty with saves: the first two saves as cards, See all, Start shopping, measured against the board`, async () => {
				const { made, tab, seen } = await openMini( chromium, w, 1440 );
				const drawer = await box4( tab, '#mizzey-mini-cart .mizzey-overlay__panel' );
				assert.equal( drawer.w, 420, 'Drawer 420 wide' );
				const edge = await tab.locator( '#mizzey-mini-cart .mizzey-overlay__panel' ).evaluate( ( el, rtl ) => { const r = el.getBoundingClientRect(); return Math.abs( Math.round( rtl ? r.left : innerWidth - r.right ) ); }, w.dir === 'rtl' );
				assert.equal( edge, 0, w.dir === 'rtl' ? 'Arabic: out of the left edge' : 'Out of the right edge' );
				const read = seen.find( ( r ) => r.path === '/wp-json/mizzey/v1/saved' );
				assert.ok( read, 'The saves are read from mizzey/v1/saved' );
				assert.equal( read.headers[ 'x-wp-nonce' ], 'rest-nonce', 'Read as the signed-in shopper when there is one' );
				// The first read after the drawer opens is the view ('open'); both ask for the pictures (mini-cart.php).
				assert.equal( read.headers[ 'x-mizzey-mini' ], 'open', 'Asks for the pictures, as the view' );
				assert.equal( await tab.locator( 'link[href^="/assets/css/mini-cart-saves.css"]' ).count(), 1, 'The saves\' stylesheet, added once by mini-cart.js' );
				assert.equal( await tab.evaluate( () => [ ...document.styleSheets ].some( ( sheet ) => ( sheet.href || '' ).includes( 'mini-cart-saves.css' ) && sheet.cssRules.length ) ), true, 'And loaded' );
				assert.equal( await tab.locator( '.mizzey-minicart__card' ).count(), 2, 'The first two saves only' );
				const disc = await box4( tab, '.has-saves .mizzey-empty__disc' );
				assert.deepEqual( [ disc.w, disc.h ], [ 56, 56 ], 'Empty cart on one row: disc 56' );
				assert.equal( await tab.locator( '.mizzey-minicart__empty .mizzey-empty > .mizzey-button' ).isVisible(), false, 'Its own button moves to the foot' );
				const lid = await box4( tab, '.mizzey-minicart__saves-lid' );
				assert.deepEqual( [ lid.h, lid.radius ], [ 60, '20px' ], 'Lid 60 high, radius 20' );
				const pic = await box4( tab, '.mizzey-minicart__saves-picture' );
				assert.deepEqual( [ pic.w, pic.h, pic.radius ], [ 40, 40, '14px' ], 'Picture 40 at radius 14' );
				assert.equal( ( await tab.locator( '.mizzey-minicart__saves-count' ).textContent() ).trim(), '(3)' );
				const outer = await box4( tab, '.mizzey-minicart__saves-box' );
				assert.deepEqual( [ outer.pad, outer.radius ], [ '8px', '24px' ], 'White box: padding 8, radius 24' );
				assert.equal( outer.y - ( lid.y + lid.h ), 10, 'Box 10 under the lid' );
				const inside = await box4( tab, '.mizzey-minicart__saves-inside' );
				assert.deepEqual( [ inside.pad, inside.radius ], [ '6px 10px 10px', '18px' ], 'Indigo inside: padding 6 10 10, radius 18' );
				const card = await box4( tab, '.mizzey-minicart__card' );
				assert.deepEqual( [ card.radius, card.pad, card.bg ], [ '18px', w.dir === 'rtl' ? '10px 10px 2px 12px' : '10px 12px 2px 10px', 'rgb(255, 255, 255)' ], 'Card white, radius 18, padding 10 12 2 10' );
				const tile = await box4( tab, '.mizzey-minicart__card-tile' );
				assert.deepEqual( [ tile.w, tile.h ], [ 92, 92 ], 'Picture 92' );
				const ar = w.dir === 'rtl';
				const pick = ( en, arabic ) => ( ar ? arabic : en );
				assert.equal( ( await box4( tab, '.mizzey-minicart__card-price' ) ).font, pick( '15px/22px 700', '16px/22px 700' ), 'Price 15/22 700 (Arabic 16/22)' );
				// N4: Arabic steps up as board 8.1.5.
				for ( const [ sel, en, arabic ] of [ [ '.mizzey-minicart__saves-title', '16px/24px 900', '17px/28px 900' ], [ '.mizzey-minicart__saves-count', '13px/20px 500', '14px/22px 500' ], [ '.mizzey-minicart__card-name', '13px/20px 500', '14px/22px 500' ], [ '.mizzey-minicart__card-link', '13px/20px 500', '14px/22px 500' ], [ '.mizzey-minicart__saves-all', '13px/20px 500', '14px/22px 500' ] ] ) {
					assert.equal( ( await box4( tab, sel ) ).font, pick( en, arabic ), sel );
				}
				// N4: the board's ring shadow on the lid, the box and the 40 picture, as the cart page.
				const RING = /(rgba\(38, 59, 115, 0\.08\)|color\(srgb 0\.149\d* 0\.231\d* 0\.45\d* \/ 0\.08\)) 0px 0px 0px 1px/;
				for ( const sel of [ '.mizzey-minicart__saves-lid', '.mizzey-minicart__saves-box', '.mizzey-minicart__saves-picture' ] ) {
					assert.match( await tab.locator( sel ).first().evaluate( ( el ) => getComputedStyle( el ).boxShadow ), RING, sel + ' ring' );
				}
				// #4: the digits in Inter in both languages.
				for ( const sel of [ '.mizzey-minicart__card-price', '.mizzey-minicart__saves-count' ] ) {
					assert.match( await tab.locator( sel ).first().evaluate( ( el ) => getComputedStyle( el ).fontFamily ), /^"?Inter"?,/, sel + ' in Inter' );
				}
				assert.ok( ( await box4( tab, '.mizzey-minicart__card-name' ) ).h <= pick( 40, 44 ), 'Name clamps at two lines of 20 (Arabic 22)' );
				const move = await box4( tab, '.mizzey-minicart__card-cart' );
				assert.deepEqual( [ move.h, move.radius, move.bg, move.font ], [ 44, '999px', 'rgb(238, 241, 250)', pick( '15px/24px 500', '16px/24px 500' ) ], 'Move to cart: tinted pill, 44 high' );
				assert.equal( move.w, card.w - 22 - 12 - 92, 'Move to cart spans the words column' );
				assert.ok( ( await box4( tab, '.mizzey-minicart__card-link' ) ).h >= 44, 'Remove 44 high' );
				const second = tab.locator( '.mizzey-minicart__card' ).nth( 1 );
				assert.equal( await second.locator( '.mizzey-minicart__card-cart' ).isVisible(), false, 'Not available now: no Move to cart' );
				assert.equal( ( await second.locator( '.mizzey-minicart__card-note' ).textContent() ).trim(), 'Not available now', 'The server\'s word, no stock figure' );
				assert.equal( await tab.locator( '.mizzey-minicart__card-link:visible' ).count(), 2, 'A guest: Remove only, no Move to Wishlist' );
				const see = tab.locator( '.mizzey-minicart__saves-all' );
				if ( all ) assert.equal( ( await see.textContent() ).trim(), all );
				assert.match( await see.getAttribute( 'href' ), /\/cart\/#saved$/ );
				assert.equal( ( await box4( tab, '.mizzey-minicart__saves-all' ) ).h, 48, 'See all 48 high' );
				const shop = await box4( tab, '.mizzey-minicart__shop' );
				assert.equal( shop.h, 52, 'Start shopping 52 high' );
				assert.ok( shop.y > ( await box4( tab, '.mizzey-minicart__saves-all' ) ).y, 'Start shopping last' );
				assert.equal( await tab.locator( '.mizzey-minicart__foot' ).isVisible(), false, 'No subtotal footer' );
				assert.equal( await tab.locator( '.mizzey-minicart__saved' ).isVisible(), false, 'The lines\' one link is not shown here' );
				await made.close();
			} );
		}

		await check( 'mini cart: Move to cart sends the cart page\'s action, then the cart reads again and the header is told', async () => {
			const { made, tab, seen } = await openMini( chromium, EN, 1440 );
			await tab.locator( '.mizzey-minicart__card-cart' ).first().click();
			await tab.locator( '.mizzey-minicart__list:not([hidden]) .mizzey-minicart__line' ).first().waitFor( { timeout: 5000 } );
			const post = seen.find( ( r ) => r.method === 'POST' );
			assert.equal( post.path, '/wp-json/mizzey/v1/saved/1/cart', 'The cart page\'s route' );
			assert.equal( post.headers[ 'x-mizzey-nonce' ], 'cart-nonce', 'The cart nonce from the list' );
			assert.equal( post.headers[ 'x-wp-nonce' ], 'rest-nonce' );
			assert.match( JSON.parse( post.body ).request, /^[0-9a-f-]{36}$/, 'A request id for a safe retry' );
			assert.equal( await tab.locator( '.mizzey-minicart__body:not( .mizzey-minicart__old ) .mizzey-minicart__saves' ).isVisible(), false, 'With a line the box goes' );
			assert.equal( await tab.locator( '.mizzey-minicart__saved' ).isVisible(), true, 'The one link to the saves stays' );
			assert.deepEqual( await tab.evaluate( () => window.told.slice( -1 ) ), [ 1 ], 'mizzey-cart-changed with the server\'s count' );
			assert.equal( ( await tab.locator( '.mizzey-minicart__note-box > [data-wp-text]' ).textContent() ).trim(), 'Moved to your cart' );
			assert.equal( await tab.locator( '.mizzey-minicart__undo' ).isVisible(), false, 'No Undo after a move' );
			await made.close();
		} );

		await check( 'mini cart: Remove shows the server\'s word with Undo, Undo sends the token, both notes go after five seconds', async () => {
			const { made, tab, seen } = await openMini( chromium, EN, 1440 );
			await tab.locator( '.mizzey-minicart__card-link' ).first().click();
			const undo = tab.locator( '.mizzey-minicart__undo' );
			await undo.waitFor( { state: 'visible', timeout: 5000 } );
			await tab.mouse.move( 5, 5 );
			await tab.waitForTimeout( 4000 );
			assert.equal( await undo.isVisible(), true, 'Undo still stands after four seconds' );
			await undo.click();
			await tab.mouse.move( 5, 5 );
			await tab.waitForTimeout( 300 );
			const sent = seen.find( ( r ) => r.path.endsWith( '/undo' ) );
			assert.ok( sent, 'Undo posted' );
			assert.equal( JSON.parse( sent.body ).token, 'a'.repeat( 32 ) );
			await tab.waitForTimeout( 5100 );
			assert.equal( await tab.locator( '.mizzey-minicart__note-box' ).isVisible(), false, 'Gone after five seconds' );
			await tab.locator( '.mizzey-minicart__card-link' ).first().click();
			await undo.waitFor( { state: 'visible', timeout: 5000 } );
			await tab.mouse.move( 5, 5 );
			await tab.waitForTimeout( 5600 );
			assert.equal( await undo.isVisible(), false, 'A removal\'s Undo goes after five seconds too' );
			await made.close();
		} );

		for ( const at of [ 'the read', 'the landing', 'the way to its line' ] ) await check( `mini cart: the drawer is closed in mid-flight, during ${ at }: nothing of it stays, and it opens whole again`, async () => {
			const { made, tab } = await openMini( chromium, EN, 1440, { slow: 400 } );
			const wrong = [];
			tab.on( 'pageerror', ( error ) => wrong.push( error.message ) );
			await tab.evaluate( ( when ) => {
				const drawer = document.getElementById( 'mizzey-mini-cart' );
				window.scales_ = [];
				const own = Element.prototype.animate;
				Element.prototype.animate = function ( frames, ...rest ) {
					window.scales_.push( JSON.stringify( frames ) );
					return own.call( this, frames, ...rest );
				};
				new MutationObserver( ( _, me ) => {
					const copies = drawer.querySelectorAll( '.mizzey-minicart__old' ).length;
					const line = drawer.querySelector( 'li.mizzey-minicart__line' );
					if ( when === 'the read' ? copies : when === 'the landing' ? copies && line : copies > 1 ) {
						me.disconnect();
						window.closed_ = true;
						drawer.close();
					}
				} ).observe( drawer, { childList: true, subtree: true } );
			}, at );
			await tab.locator( '.mizzey-minicart__card-cart' ).first().click();
			await tab.waitForFunction( () => window.closed_, null, { timeout: 4000 } );
			await tab.waitForTimeout( 1200 );
			assert.deepEqual( wrong, [], 'No error' );
			assert.equal( await tab.locator( '.mizzey-minicart__old' ).count(), 0, 'No picture stays' );
			assert.deepEqual( ( await tab.evaluate( () => window.scales_ ) ).filter( ( one ) => /NaN|Infinity/.test( one ) ), [], 'Nothing is measured on a closed drawer' );
			await tab.evaluate( () => window.openMini() );
			await tab.waitForTimeout( 800 );
			assert.equal( await tab.locator( 'li.mizzey-minicart__line' ).first().isVisible(), true );
			assert.equal( await tab.locator( 'li.mizzey-minicart__line img' ).first().evaluate( ( el ) => getComputedStyle( el ).opacity ), '1', 'The line\'s picture shows' );
			await made.close();
		} );
		for ( const width of [ 1440, 390 ] ) await check( `round 3 S7, mini cart ${ width }: Move into an empty cart shows it is working, travels on the answer, and the foot and the words are never blank or doubled`, async () => {
			const { made, tab } = await openMini( chromium, EN, width, { slow: 700, held: 500 } );
			await tab.evaluate( () => {
				window.rows_ = [];
				const drawer = document.getElementById( 'mizzey-mini-cart' );
				const light = ( el ) => {
					let all = 1;
					for ( let up = el; up && up !== drawer; up = up.parentElement ) all *= getComputedStyle( up ).opacity;
					return all;
				};
				const loop = () => {
					const busy = drawer.querySelector( '.mizzey-minicart__card.is-busy .mizzey-minicart__card-tile' ), going = drawer.querySelector( '.is-going' );
					const old = drawer.querySelector( 'div.mizzey-minicart__old' ), foot = drawer.querySelector( '.mizzey-minicart__foot' );
					const line = drawer.querySelector( 'li.mizzey-minicart__line' );
					window.rows_.push( { t: performance.now(), works: Boolean( busy && getComputedStyle( busy, '::after' ).animationName !== 'none' ), busy: Boolean( busy ), going: going?.getBoundingClientRect().y,
						old: old ? Math.max( ...[ ...old.children ].map( light ) ) : 0, fresh: line?.offsetParent ? 1 - ( old ? light( old ) : 0 ) : 0,
						foot: foot.offsetParent ? Math.max( light( foot ), old ? light( old ) : 0 ) : null } );
					if ( window.rows_.length < 260 ) requestAnimationFrame( loop );
				};
				loop();
			} );
			await tab.locator( '.mizzey-minicart__card-cart' ).first().click();
			await tab.waitForTimeout( 3200 );
			const rows = await tab.evaluate( () => window.rows_ );
			const busy = rows.filter( ( row ) => row.busy );
			assert.ok( busy.length > 10 && busy.every( ( row ) => row.works ), 'The waiting card shows that it is working' );
			const way = rows.filter( ( row ) => row.going !== undefined );
			const off = way.find( ( row ) => Math.abs( row.going - way[ 0 ].going ) > 4 );
			assert.ok( off && off.t - way[ 0 ].t < 250, 'The product is on its way as the answer is in, not when the cart is read' );
			assert.ok( Math.max( ...rows.map( ( row ) => Math.min( row.old, row.fresh ) ) ) < 0.15, 'Old and new words are never read together' );
			const foot = rows.filter( ( row ) => row.foot !== null );
			assert.ok( foot.length > 10 && foot.every( ( row ) => row.foot > 0.9 ), `The foot is never blank (${ foot.map( ( row ) => row.foot.toFixed( 1 ) ).slice( 0, 12 ) })` );
			await made.close();
		} );
		for ( const width of [ 1440, 390 ] ) await check( `round 3 gap, mini cart ${ width }: Remove of a saved card and its Undo close and open it gently`, async () => {
			const { made, tab } = await openMini( chromium, EN, width );
			for ( const [ name, selector ] of [ [ 'Remove', '.mizzey-minicart__card-link' ], [ 'Undo', '.mizzey-minicart__undo' ] ] ) {
				await track( tab, [ '.mizzey-minicart__saves-all', '.mizzey-minicart__card:has( [href="#p2"] )' ] );
				await tab.locator( selector ).first().click();
				await tab.waitForTimeout( 1250 );
				const frames = await tab.evaluate( () => window.frames_ );
				// A busy machine drops frames: the step is what one frame of its time would be.
				const times = await tab.evaluate( () => window.times_ );
				const steps = frames.slice( 1 ).flatMap( ( row, i ) => row.map( ( y, k ) => y === null || frames[ i ][ k ] === null ? 0 : Math.abs( y - frames[ i ][ k ] ) / Math.max( 1, ( times[ i + 1 ] - times[ i ] ) / 16.7 ) ) );
				assert.ok( Math.max( ...steps ) < 40, `${ name }: no one-frame jump (${ Math.round( Math.max( ...steps ) ) } px)` );
			}
			await made.close();
		} );
		await check( 'mini cart: the motion throws, the move goes through and says so', async () => {
			const { made, tab } = await openMini( chromium, EN, 1440 );
			await tab.evaluate( () => { Element.prototype.animate = () => { throw new Error( 'No motion here' ); }; } );
			await tab.locator( '.mizzey-minicart__card-cart' ).first().click();
			await tab.locator( 'li.mizzey-minicart__line' ).waitFor( { timeout: 4000 } );
			await tab.waitForTimeout( 600 );
			assert.match( await tab.locator( '.mizzey-minicart__note-box' ).textContent(), /Moved to your cart/, 'The server\'s word, not ours for an error' );
			assert.equal( await tab.locator( '.mizzey-minicart__old' ).count(), 0, 'No picture stays over the cart' );
			await made.close();
		} );
		await check( 'AC-4, mini cart: an Undo that drops the oldest other save says so', async () => {
			const { made, tab } = await openMini( chromium, EN, 1440, { undoNote: NEWEST.en } );
			await tab.locator( '.mizzey-minicart__card-link' ).first().click();
			await tab.locator( '.mizzey-minicart__undo' ).click();
			await tab.waitForTimeout( 500 );
			assert.equal( ( await tab.locator( '.mizzey-minicart__note-box > span' ).last().textContent() ).trim(), NEWEST.en );
			await made.close();
		} );

		await check( 'mini cart: no link with the old count between a removal and the cart\'s answer', async () => {
			const { made, tab } = await openMini( chromium, EN, 1440, { slow: 900, one: true } );
			const link = tab.locator( '.mizzey-minicart__saved' );
			await tab.evaluate( () => {
				window.links = [];
				const loop = () => {
					const el = document.querySelector( '.mizzey-minicart__saved' );
					if ( el.offsetParent ) window.links.push( el.textContent );
					requestAnimationFrame( loop );
				};
				loop();
			} );
			await tab.locator( '.mizzey-minicart__card-link' ).first().click();
			await tab.waitForTimeout( 600 );
			assert.equal( await tab.locator( '.mizzey-minicart__card' ).count(), 0, 'The card has gone' );
			await tab.waitForTimeout( 1000 );
			assert.deepEqual( await tab.evaluate( () => window.links ), [], 'No old count at any frame' );
			assert.equal( await link.isVisible(), false );
			// The count is true again with the next answer: Undo brings the card back.
			await tab.locator( '.mizzey-minicart__undo' ).click();
			await tab.locator( '.mizzey-minicart__card' ).waitFor( { timeout: 5000 } );
			await made.close();
		} );

		await check( 'mini cart: a removal changes every saved count at once, before the cart answers; one save has no "See all"', async () => {
			const { made, tab } = await openMini( chromium, EN, 1440, { slow: 1500 } );
			const said = () => tab.evaluate( () => [ '.mizzey-minicart__saves-count', '.mizzey-minicart__saves-all' ].map( ( s ) => document.querySelector( s ).textContent.trim() ) );
			assert.deepEqual( await said(), [ '(3)', 'See all 3 saved items' ] );
			for ( const now of [ [ '(2)', 'See all 2 saved items' ], [ '(1)', 'Saved for later (1)' ] ] ) {
				await tab.locator( '.mizzey-minicart__card-link' ).first().click();
				await tab.waitForTimeout( 400 );
				assert.deepEqual( await said(), now );
				await tab.waitForTimeout( 200 );
			}
			await made.close();
		} );

		await check( 'mini cart: the connection drops during a move: our sentence, never the browser\'s, and the card stays', async () => {
			const { made, tab } = await openMini( chromium, EN, 1440, { dropped: true } );
			const cards = await tab.locator( '.mizzey-minicart__card' ).count();
			await tab.locator( '.mizzey-minicart__card-link' ).first().click();
			await tab.waitForTimeout( 500 );
			const words = await tab.evaluate( () => JSON.parse( document.getElementById( 'wp-script-module-data-@wordpress/interactivity' ).textContent ).state[ 'mizzey/mini-cart' ].words.error );
			assert.ok( words );
			assert.equal( ( await tab.locator( '.mizzey-minicart__note-box > span' ).last().textContent() ).trim(), words );
			assert.equal( await tab.locator( '.mizzey-minicart__card' ).count(), cards );
			await made.close();
		} );

		await check( 'mini cart: a signed-in shopper also gets Move to Wishlist', async () => {
			const { made, tab } = await openMini( chromium, EN, 1440, { signed: true } );
			assert.equal( await tab.locator( '.mizzey-minicart__card' ).first().locator( '.mizzey-minicart__card-link:visible' ).count(), 2 );
			await made.close();
		} );

		await check( 'fix 8, mini cart: a save no longer sold offers Remove only, as the board\'s item states', async () => {
			const { made, tab } = await openMini( chromium, EN, 1440, { signed: true, sold: true } );
			const cards = tab.locator( '.mizzey-minicart__card' );
			assert.equal( await cards.nth( 0 ).locator( '.mizzey-minicart__card-link:visible' ).count(), 2, 'A sold save keeps Move to Wishlist' );
			assert.deepEqual( await cards.nth( 1 ).locator( '.mizzey-minicart__card-link:visible' ).allTextContents(), [ 'Remove' ] );
			assert.equal( await cards.nth( 1 ).locator( '.mizzey-minicart__card-cart' ).isVisible(), false, 'Nothing to move' );
			await made.close();
		} );

		await check( 'fix 1, mini cart: Start shopping shows only under an empty cart with saves', async () => {
			const shown = async ( options ) => {
				const { made, tab } = await openMini( chromium, EN, 1440, options );
				await tab.waitForTimeout( 300 );
				const visible = await tab.locator( '.mizzey-minicart__shop' ).isVisible();
				await made.close();
				return visible;
			};
			assert.equal( await shown( { lines: true } ), false, 'With a line: not shown' );
			assert.equal( await shown( { count: 0 } ), false, 'Empty without saves: not shown' );
			assert.equal( await shown( {} ), true, 'Empty with saves: shown' );
		} );

		await check( 'fix 6, mini cart: an empty cart whose saved list cannot be read still links to the saves', async () => {
			const { made, tab } = await openMini( chromium, EN, 1440, { listFails: true } );
			const link = tab.locator( '.mizzey-minicart__saved' );
			await link.waitFor( { state: 'visible', timeout: 5000 } );
			assert.match( await link.getAttribute( 'href' ), /\/cart\/#saved$/ );
			assert.equal( await tab.locator( '.mizzey-minicart__saves' ).isVisible(), false, 'No cards without the list' );
			await made.close();
		} );

		await check( 'E3 #4, mini cart: a failed first read keeps the drawer open\'s view for the next read that succeeds', async () => {
			const options = { listFails: true };
			const { made, tab, seen } = await openMini( chromium, EN, 1440, options );
			options.listFails = false;
			await tab.evaluate( () => window.openMini() );
			await tab.locator( '.mizzey-minicart__saves:not([hidden])' ).waitFor( { state: 'attached', timeout: 5000 } );
			const reads = seen.filter( ( r ) => r.path === '/wp-json/mizzey/v1/saved' ).map( ( r ) => r.headers[ 'x-mizzey-mini' ] );
			assert.deepEqual( reads, [ 'open', 'open' ], 'The read that succeeds still counts the open' );
			await made.close();
		} );

		for ( const w of [ EN, AR ] ) await check( `ui fix 1, ${ w.lang }: the saves draw with the options the server really sends, each with its label`, async () => {
			const { made, tab } = await openMini( chromium, w, 390 );
			assert.equal( await tab.locator( '.mizzey-minicart__card' ).count(), 2 );
			const words = ( await tab.locator( '.mizzey-minicart__card-options' ).first().textContent() ).replace( /[\u2066-\u2069]/g, '' );
			assert.match( words, /^Colour: Black · Size: 72 strips · / );
			await made.close();
		} );

		for ( const keys of [ false, true ] ) await check( `ui fix 4, mini cart ${ keys ? 'keyboard' : 'pointer' }: after Remove only that card waits, Undo answers at once, focus never falls to the page`, async () => {
			const { made, tab, seen } = await openMini( chromium, EN, 390, { slow: 1500 } );
			await tab.evaluate( () => {
				window.states = [];
				const drawer = document.querySelector( '#mizzey-mini-cart' );
				new MutationObserver( () => window.states.push( drawer.dataset.state ) ).observe( drawer, { attributes: true, attributeFilter: [ 'data-state' ] } );
			} );
			const link = tab.locator( '.mizzey-minicart__card-link' ).first();
			const undo = tab.locator( '.mizzey-minicart__undo' );
			if ( keys ) {
				await link.focus();
				await tab.keyboard.press( 'Enter' );
				await tab.waitForFunction( () => document.activeElement?.classList.contains( 'mizzey-minicart__undo' ), null, { timeout: 1000 } );
			} else await link.click();
			await undo.waitFor( { state: 'visible', timeout: 1000 } );
			assert.deepEqual( await tab.evaluate( () => window.states.filter( ( one ) => one === 'loading' ) ), [], 'No skeletons' );
			assert.equal( await tab.locator( '.mizzey-minicart__card' ).first().isVisible(), true, 'The next save stays' );
			await tab.waitForTimeout( 100 );
			assert.equal( await tab.evaluate( () => !! document.activeElement.closest( '#mizzey-mini-cart' ) ), true, 'Focus in the drawer' );
			if ( keys ) await tab.keyboard.press( 'Enter' ); else await undo.click();
			await tab.waitForTimeout( 200 );
			assert.ok( seen.some( ( r ) => r.path.endsWith( '/undo' ) ), 'Undo went to the server while the cart was still read again' );
			await tab.waitForFunction( () => document.querySelectorAll( '.mizzey-minicart__card' ).length === 2 && /for sure 1/.test( document.querySelector( '.mizzey-minicart__card' ).textContent ), null, { timeout: 5000 } );
			await undo.waitFor( { state: 'hidden', timeout: 5000 } );
			await tab.waitForTimeout( 150 );
			assert.equal( await tab.evaluate( () => !! document.activeElement.closest( '#mizzey-mini-cart' ) ), true, 'Focus in the drawer after the Undo' );
			await made.close();
		} );

		for ( const w of [ EN, AR ] ) await check( `${ w.lang } 390: ui fix 16, the drawer's empty block as the board`, async () => {
			const { made, tab } = await openMini( chromium, w, 390 );
			const seen = await tab.evaluate( () => {
				const at = ( s ) => document.querySelector( s ).getBoundingClientRect();
				const empty = '.mizzey-minicart__empty .mizzey-empty__';
				const title = getComputedStyle( document.querySelector( empty + 'title' ) );
				return { icon: at( empty + 'disc svg' ).width, gap: at( empty + 'text' ).top - at( empty + 'title' ).bottom, title: [ title.fontSize, title.lineHeight ] };
			} );
			assert.equal( seen.icon, 28, 'Icon' );
			assert.ok( Math.abs( seen.gap ) < 0.5, 'No gap between title and sentence, got ' + seen.gap );
			if ( w === AR ) assert.deepEqual( seen.title, [ '17px', '28px' ] );
			await made.close();
		} );

		await check( 'ui fix 4, mini cart: Undo holds while it has the focus', async () => {
			const { made, tab } = await openMini( chromium, EN, 390 );
			await tab.locator( '.mizzey-minicart__card-link' ).first().focus();
			await tab.keyboard.press( 'Enter' );
			await tab.waitForFunction( () => document.activeElement?.classList.contains( 'mizzey-minicart__undo' ), null, { timeout: 2000 } );
			await tab.waitForTimeout( 6500 );
			assert.equal( await tab.locator( '.mizzey-minicart__undo' ).isVisible(), true );
			await made.close();
		} );

		await check( 'fix 7, mini cart keyboard: Undo from the keyboard keeps focus in the drawer', async () => {
			const { made, tab, seen } = await openMini( chromium, EN, 1440 );
			await tab.locator( '.mizzey-minicart__card-link' ).first().focus();
			await tab.keyboard.press( 'Enter' );
			await tab.waitForFunction( () => document.activeElement?.classList.contains( 'mizzey-minicart__undo' ), null, { timeout: 5000 } );
			await tab.keyboard.press( 'Enter' );
			await tab.waitForFunction( () => document.querySelector( '#mizzey-mini-cart' ).contains( document.activeElement ) && document.activeElement !== document.body
				&& ! document.activeElement.classList.contains( 'mizzey-minicart__undo' ), null, { timeout: 5000 } );
			assert.ok( seen.some( ( r ) => r.path.endsWith( '/undo' ) ), 'Undo posted' );
			await made.close();
		} );

		await check( 'mini cart keyboard: the ring on Move to cart, focus to Undo after a removal', async () => {
			const { made, tab } = await openMini( chromium, EN, 1440 );
			await tab.locator( '.mizzey-minicart__card-cart' ).first().focus();
			await tab.keyboard.press( 'Tab' );
			await tab.keyboard.press( 'Shift+Tab' );
			assert.equal( await tab.evaluate( () => getComputedStyle( document.activeElement ).outlineStyle ), 'solid', 'Ring from the keyboard' );
			await tab.keyboard.press( 'Tab' );
			await tab.keyboard.press( 'Enter' );
			await tab.waitForFunction( () => document.activeElement?.classList.contains( 'mizzey-minicart__undo' ), null, { timeout: 5000 } );
			await made.close();
		} );

		await check( 'mini cart, reduced motion: a busy card only fades', async () => {
			const { made, tab } = await openMini( chromium, EN, 1440, { context: { reducedMotion: 'reduce' } } );
			const card = await tab.locator( '.mizzey-minicart__card' ).first().evaluate( ( el ) => {
				el.classList.add( 'is-busy' );
				return [ getComputedStyle( el ).transform, getComputedStyle( el.firstElementChild ).opacity ];
			} );
			assert.deepEqual( card, [ 'none', '0.6' ], 'Its content at 60%, nothing moves' );
			await made.close();
		} );
	} else {
		console.log( 'SKIP: the Interactivity API module was not found (mini cart checks).' );
	}
	await touchNotes( chromium, 'Chromium', check );
	await chromium.close();

	const webkit = await loaded.pw.webkit.launch().catch( () => null );
	if ( webkit ) {
		await check( 'WebKit touch: no ring after a tap on the lid or Show all', async () => {
			const { made, tab } = await open( webkit, EN, 12, 390, { hasTouch: true, isMobile: true } );
			const tap = async ( selector ) => {
				const r = await tab.locator( selector ).first().boundingBox();
				await tab.touchscreen.tap( r.x + r.width / 2, r.y + r.height / 2 );
				await tab.waitForTimeout( 100 );
			};
			const ring = ( selector ) => tab.locator( selector ).first().evaluate( ( el ) => getComputedStyle( el ).outlineStyle );
			await tap( '.mizzey-saved__summary' );
			assert.equal( await ring( '.mizzey-saved__summary' ), 'none', 'No ring on the lid after a tap' );
			await tap( '.mizzey-saved__more' );
			assert.equal( await ring( '.mizzey-saved__more' ), 'none', 'No ring on Show all after a tap' );
			await made.close();
		} );
		// WebKit reads a lazy picture anew when its node is new: an empty frame on the way, both ways.
		await check( 'WebKit, flight: the picture on its way is never an empty frame, nor is the one it lands on', async () => {
			const { made, tab } = await openMoves( webkit, EN, [ 'k7' ], 3, { delay: 400 } );
			const empty = ( button, moving ) => tab.evaluate( async ( [ press, pictures ] ) => {
				const was = new Set( document.querySelectorAll( pictures ) );
				const ready = [];
				// Each new picture once the page's own script is done with it, before the browser can load a late one.
				new MutationObserver( async () => {
					const fresh = [ ...document.querySelectorAll( pictures ) ].filter( ( img ) => ! was.has( img ) );
					for ( const img of fresh ) was.add( img );
					for ( let i = 0; i < 50; i++ ) await null;
					for ( const img of fresh ) ready.push( img.complete && img.naturalWidth > 0 );
				} ).observe( document.body, { childList: true, subtree: true } );
				document.querySelector( press ).click();
				await new Promise( ( done ) => setTimeout( done, 2000 ) );
				return ready;
			}, [ button, moving ] );
			assert.deepEqual( await empty( '[data-key="k7"] .mizzey-cart__save', '.is-flying img, [data-saved="4"] img' ), [ true, true ], 'Save for later' );
			assert.deepEqual( await empty( '[data-saved="2"] .mizzey-saved__cart', '[data-key="k2"] img' ), [ true ], 'Move to cart' );
			await made.close();
		} );
		await check( 'WebKit touch, 16b: a tapped Save for later moves no focus and leaves no ring', async () => {
			const { made, tab, state } = await openMoves( webkit, EN, [ 'k1', 'k2' ], 2, { context: { hasTouch: true, isMobile: true, viewport: { width: 390, height: 1400 } } } );
			const r = await tab.locator( '[data-key="k1"] .mizzey-cart__save' ).boundingBox();
			await tab.touchscreen.tap( r.x + r.width / 2, r.y + r.height / 2 );
			await tab.locator( '.mizzey-cart-toasts .mizzey-notice' ).waitFor( { timeout: 5000 } );
			await tab.waitForTimeout( 100 );
			assert.equal( state.sent[ 0 ], '/wp-json/mizzey/v1/saved/save' );
			const where = await tab.evaluate( () => [ document.activeElement.matches( '.mizzey-notice__action, .mizzey-cart__more' ), getComputedStyle( document.activeElement ).outlineStyle ] );
			assert.deepEqual( where, [ false, 'none' ], 'Focus not moved, no ring' );
			await made.close();
		} );
			if ( INTERACTIVITY && fs.existsSync( INTERACTIVITY ) ) {
				await check( 'WebKit touch: no ring after a tap on the mini cart\'s Remove or Undo', async () => {
					const { made, tab, seen } = await openMini( webkit, EN, 390, { context: { hasTouch: true, isMobile: true } } );
					const tap = async ( selector ) => {
						const r = await tab.locator( selector ).first().boundingBox();
						await tab.touchscreen.tap( r.x + r.width / 2, r.y + r.height / 2 );
						await tab.waitForTimeout( 300 );
					};
					await tab.locator( '.mizzey-minicart__card-link' ).first().scrollIntoViewIfNeeded();
					await tap( '.mizzey-minicart__card-link' );
					await tab.locator( '.mizzey-minicart__undo' ).waitFor( { state: 'visible', timeout: 5000 }  );
					assert.ok( seen.some( ( r ) => r.path.endsWith( '/remove' ) ), 'The tap sent Remove' );
					assert.equal( await tab.evaluate( () => getComputedStyle( document.activeElement ).outlineStyle ), 'none', 'No ring after the tap on Remove, and focus not moved to Undo' );
					await tap( '.mizzey-minicart__undo' );
					assert.equal( await tab.evaluate( () => getComputedStyle( document.activeElement ).outlineStyle ), 'none', 'No ring after the tap on Undo' );
					await made.close();
				} );
			}
		await touchNotes( webkit, 'WebKit', check );
		await webkit.close();
	} else {
		console.log( 'SKIP: WebKit was not found.' );
	}

	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	}
} )();
