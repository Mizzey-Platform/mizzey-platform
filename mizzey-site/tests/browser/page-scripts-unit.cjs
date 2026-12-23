/**
 * Database-free checks of spec 071 slice 2 (FR-005, check K-4): every script that acts on a storefront page's content
 * starts on content that arrives in place and stops cleanly on the content it leaves. For each page type a page is
 * loaded with the content of another page, then changed ten times, back and forth, to the page type and away; after
 * every change the page must show no console error, and the window, the document and the media queries must hold the
 * same listeners, no observer may still watch an element that left, and no long timer may be left behind, as after
 * the first visit. After the tenth change the script must still work on the page shown.
 *
 * The page is served by Playwright's request routing on a made-up address, so no site and no database are touched.
 * The registry is the real one (mizzey-theme/assets/js/navigation/lifecycle.js); a change replaces the content region
 * as navigation/swap.js does: the scripts unmounted, the region replaced, the scripts mounted on the new one. A script
 * module runs once a document, as it does when pages change in place.
 *
 * Chromium and WebKit, both as a phone with touch (390 by 844), in English and in Arabic (right to left).
 * Run: node mizzey-site/tests/browser/page-scripts-unit.cjs (MIZZEY_ENGINES=chromium to run one engine).
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME, REPO } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const FILES = {
	'/lifecycle.js': path.join( THEME, 'assets', 'js', 'navigation', 'lifecycle.js' ),
	'/term-pages.js': path.join( THEME, 'assets', 'js', 'term-pages.js' ),
	'/brands.js': path.join( THEME, 'assets', 'js', 'brands.js' ),
	'/hero.js': path.join( REPO, 'mizzey-site', 'src', 'Blocks', 'hero', 'view.js' ),
	'/signup.js': path.join( REPO, 'mizzey-site', 'src', 'Blocks', 'signup', 'view.js' ),
	'/buy.js': path.join( REPO, 'mizzey-site', 'src', 'Storefront', 'product', 'buy', 'view.js' ),
	'/motion.js': path.join( REPO, 'mizzey-site', 'src', 'Storefront', 'product', 'buy', 'motion.js' ),
	'/card.js': path.join( REPO, 'mizzey-site', 'src', 'Storefront', 'blocks', 'product-card', 'view.js' ),
	'/card-extras.js': path.join( REPO, 'mizzey-site', 'src', 'Storefront', 'blocks', 'product-card', 'card-extras.js' ),
	'/ui.js': path.join( THEME, 'assets', 'js', 'ui.js' ),
};
// The steppers' and the toasts' scripts as ui.js imports them: each says it has loaded.
const STUBS = { '/stub-stepper.js': 'stepper', '/stub-toast.js': 'toast' };
// MIZZEY_SCRIPTS_FROM=<folder> serves a script from that folder when it holds one of the same name (buy.js, hero.js):
// the way to see a check fail on an earlier version of a script.
const source = ( name ) => {
	const other = process.env.MIZZEY_SCRIPTS_FROM && path.join( process.env.MIZZEY_SCRIPTS_FROM, name.slice( 1 ) );
	return fs.readFileSync( other && fs.existsSync( other ) ? other : FILES[ name ], 'utf8' );
};

// The Interactivity API as far as these scripts use it. An element with data-test-init="namespace::callback" stands for
// a data-wp-init: its callback runs when the element arrives, and what it returns runs when the element leaves, as
// the API's own effect cleanup does when navigation/swap.js unmounts an island.
const API = `const stores = window.stores = {};
export const store = ( name, def = {} ) => {
	const s = stores[ name ] = stores[ name ] || { state: {}, actions: {}, callbacks: {} };
	[ 'state', 'actions', 'callbacks' ].forEach( ( k ) => Object.assign( s[ k ], def[ k ] || {} ) );
	return s;
};
export const getElement = () => ( { ref: window.current } );
export const getContext = () => window.context;
export const withSyncEvent = ( fn ) => fn;
export const withScope = ( fn ) => fn;`;

// What every page carries before its scripts: a count of the listeners on the window, the document and the media
// queries, of the elements observers still watch once they have left the page, and of the long timers waiting.
const TRACK = `( () => {
	const listeners = new Set();
	const tracked = ( t ) => t === window || t === document || ( window.MediaQueryList && t instanceof MediaQueryList );
	const add = EventTarget.prototype.addEventListener;
	const remove = EventTarget.prototype.removeEventListener;
	const capture = ( o ) => ( typeof o === 'boolean' ? o : !! ( o && o.capture ) );
	const find = ( t, type, fn, c ) => [ ...listeners ].find( ( e ) => e.t === t && e.type === type && e.fn === fn && e.c === c );
	EventTarget.prototype.addEventListener = function ( type, fn, o ) {
		if ( fn && tracked( this ) && ! ( o && o.once ) && ! ( o && o.signal && o.signal.aborted ) && ! find( this, type, fn, capture( o ) ) ) {
			const entry = { t: this, type, fn, c: capture( o ) };
			listeners.add( entry );
			o && o.signal && add.call( o.signal, 'abort', () => listeners.delete( entry ) );
		}
		return add.call( this, type, fn, o );
	};
	EventTarget.prototype.removeEventListener = function ( type, fn, o ) {
		listeners.delete( find( this, type, fn, capture( o ) ) );
		return remove.call( this, type, fn, o );
	};
	const watched = new Set();
	for ( const name of [ 'IntersectionObserver', 'ResizeObserver', 'MutationObserver' ] ) {
		const Base = window[ name ];
		if ( ! Base ) continue;
		window[ name ] = class extends Base {
			constructor( ...args ) { super( ...args ); this.targets = new Set(); watched.add( this ); }
			observe( el, ...rest ) { this.targets.add( el ); return super.observe( el, ...rest ); }
			unobserve( el ) { this.targets.delete( el ); return super.unobserve( el ); }
			disconnect() { this.targets.clear(); return super.disconnect(); }
		};
	}
	const timers = new Set();
	const later = window.setTimeout;
	const clear = window.clearTimeout;
	window.setTimeout = ( fn, ms, ...rest ) => {
		const id = later( ( ...a ) => { timers.delete( id ); typeof fn === 'function' && fn( ...a ); }, ms, ...rest );
		ms >= 1000 && timers.add( id );
		return id;
	};
	window.clearTimeout = ( id ) => { timers.delete( id ); clear( id ); };
	const every = window.setInterval;
	window.setInterval = ( ...a ) => { const id = every( ...a ); timers.add( id ); return id; };
	const stop = window.clearInterval;
	window.clearInterval = ( id ) => { timers.delete( id ); stop( id ); };
	window.leftover = () => ( {
		listeners: listeners.size,
		watching: [ ...watched ].reduce( ( n, o ) => n + [ ...o.targets ].filter( ( el ) => ! el.isConnected ).length, 0 ),
		timers: timers.size,
	} );
} )();`;

// The registry as the navigation's entry offers it, and a change as swap.js makes it.
const NAV = `<script type="module">
import { register, mountAll, unmountAll } from '/lifecycle.js';
let cleanups = [];
const islands = ( root ) => root.querySelectorAll( '[data-test-init]' ).forEach( ( el ) => {
	const [ name, callback ] = el.dataset.testInit.split( '::' );
	window.current = el;
	window.context = el.dataset.wpContext ? JSON.parse( el.dataset.wpContext ) : {};
	( window.contexts ||= [] ).push( window.context );
	const off = window.stores[ name ].callbacks[ callback ]();
	typeof off === 'function' && cleanups.push( off );
} );
const queued = window.inPlaceNavigation || [];
const navigation = { register, push: ( fn ) => fn( navigation ) };
window.inPlaceNavigation = navigation;
mountAll( document.body, { url: location.href, first: true } );
queued.forEach( ( fn ) => fn( navigation ) );
window.change = ( html ) => {
	cleanups.forEach( ( off ) => off() );
	cleanups = [];
	unmountAll();
	const template = document.createElement( 'template' );
	template.innerHTML = html;
	const fresh = template.content.firstElementChild;
	document.querySelector( 'main' ).replaceWith( fresh );
	islands( fresh );
	mountAll( fresh, { url: location.href, first: false } );
};
window.ready = true;
</script>`;

// The header's cart with an empty cart, so a card reads no cart from the Store API.
const HEADER = '<a class="mizzey-header__cart" href="/cart/"><span class="mizzey-count" hidden>0</span></a>';
const AWAY = '<main><h1>Another page</h1><p>Nothing here runs a script.</p></main>';
const long = ( ar ) => ( ar ? 'نص طويل عن هذه المجموعة يمتد على أكثر من سطرين في الصفحة. ' : 'A long text about this collection that runs over more than two lines on the page. ' ).repeat( 6 );

/** The page types, each with its content (en or ar), its script and what it must still do after ten changes. */
const CASES = [
	{
		type: 'collection or brand page: Read more',
		firstLoad: true,
		script: '/term-pages.js',
		main: ( ar ) => `<main><div class="mizzey-term"><p class="mizzey-term__text" tabindex="-1">${ long( ar ) }</p><button type="button" class="mizzey-term__more" aria-expanded="false" hidden>${ ar ? 'اقرأ المزيد' : 'Read more' }</button></div></main>`,
		async works( page ) {
			assert.equal( await page.locator( '.mizzey-term__more' ).isVisible(), true, 'Read more shows on the text that runs over' );
			await page.locator( '.mizzey-term__more' ).tap();
			assert.equal( await page.locator( '.mizzey-term__text' ).evaluate( ( el ) => el.classList.contains( 'is-clamped' ) ), false, 'the whole text shows' );
		},
	},
	{
		type: 'brands index: find a brand',
		firstLoad: true,
		script: '/brands.js',
		main: ( ar ) => `<main><div class="mizzey-brands-index"><input class="mizzey-brands-index__find" type="search" aria-label="${ ar ? 'ابحث' : 'Find a brand' }">
<nav><a class="mizzey-brands-index__letter" href="#brands-a">A</a><a class="mizzey-brands-index__letter" href="#brands-b">B</a></nav>
<p class="mizzey-brands-index__none" role="status"></p><div class="mizzey-brands-index__list" data-none="${ ar ? 'لا توجد علامة' : 'No brand by that name' }">
<section class="mizzey-brands-index__group" id="brands-a"><ul><li data-name="apex">Apex</li></ul></section>
<section class="mizzey-brands-index__group" id="brands-b"><ul><li data-name="bloom">Bloom</li></ul></section></div></div></main>`,
		async works( page, ar ) {
			await page.locator( '.mizzey-brands-index__find' ).fill( 'blo' );
			assert.equal( await page.locator( '#brands-a' ).isHidden(), true, 'the letter without a match is hidden' );
			assert.equal( await page.locator( 'a.mizzey-brands-index__letter[href="#brands-a"]' ).count(), 0, 'its letter is no longer a link' );
			await page.locator( '.mizzey-brands-index__find' ).fill( 'zz' );
			assert.equal( await page.locator( '.mizzey-brands-index__none' ).textContent(), ar ? 'لا توجد علامة' : 'No brand by that name' );
		},
	},
	{
		type: 'home: the hero slider',
		firstLoad: true,
		script: '/hero.js',
		main: ( ar ) => `<main><section class="mizzey-hero mizzey-hero--slider" data-interval="6"><div class="mizzey-hero__viewport"><div class="mizzey-hero__track" style="display:flex;overflow-x:auto">
${ [ 1, 2, 3 ].map( ( n ) => `<div class="mizzey-hero__slide" style="flex:0 0 100%;height:200px">${ ar ? 'شريحة' : 'Slide' } ${ n }</div>` ).join( '' ) }</div></div>
<button type="button" class="mizzey-hero__arrow" data-step="-1">&lt;</button><button type="button" class="mizzey-hero__arrow" data-step="1">&gt;</button>
<div class="mizzey-hero__dots" data-label="%1$d of %2$d"><span class="mizzey-hero__dot"></span><span class="mizzey-hero__dot"></span><span class="mizzey-hero__dot"></span></div>
<button type="button" class="mizzey-hero__pause" data-label-play="Play" data-label-pause="Pause">||</button></section></main>`,
		async works( page ) {
			assert.equal( await page.locator( '.mizzey-hero__slide' ).nth( 0 ).getAttribute( 'aria-hidden' ), 'false', 'the first slide is the one shown' );
			await page.locator( '.mizzey-hero__arrow[data-step="1"]' ).tap();
			assert.equal( await page.locator( '.mizzey-hero__slide' ).nth( 1 ).getAttribute( 'aria-hidden' ), 'false', 'Next shows the second slide' );
			assert.equal( await page.locator( '.mizzey-hero__dots' ).getAttribute( 'aria-label' ), '2 of 3' );
		},
	},
	{
		type: 'home: the sign-up',
		firstLoad: true,
		script: '/signup.js',
		main: ( ar ) => `<main><section class="mizzey-signup"><form class="mizzey-signup__form" action="/posted" method="post" novalidate data-endpoint="/wp-json/mizzey/v1/signup" data-token="/token" data-invalid="${ ar ? 'أدخل بريدا صحيحا' : 'Enter a valid email' }" data-failed="Failed">
<input class="mizzey-signup__input" name="email" type="email"><p class="mizzey-signup__error" hidden><span class="mizzey-signup__error-text"></span></p>
<button class="mizzey-signup__button" type="submit">${ ar ? 'اشترك' : 'Sign up' }</button></form><div class="mizzey-signup__done" hidden tabindex="-1"><p class="mizzey-signup__done-text"></p></div></section></main>`,
		async works( page, ar, posted ) {
			await page.locator( '.mizzey-signup__input' ).fill( 'not an email' );
			await page.locator( '.mizzey-signup__button' ).tap();
			await page.waitForTimeout( 100 );
			assert.equal( posted.length, 0, 'the form is answered in place, never posted with a page load' );
			assert.equal( await page.locator( '.mizzey-signup__error-text' ).textContent(), ar ? 'أدخل بريدا صحيحا' : 'Enter a valid email' );
		},
	},
	{
		type: 'product page: the buy box',
		script: '/buy.js',
		before: `<script type="module">import { store } from '@wordpress/interactivity'; store( 'mizzey/buy', { state: { wishlistApi: '/wish', motionModule: '/motion.js', restNonce: 'n', wishNonce: 'before-the-session', words: { more: 'More', less: 'Less', wish: 'Save', wished: 'Saved' } } } );</script>`,
		main: ( ar ) => `<main><div class="mizzey-buy" data-test-init="mizzey/buy::init" data-wp-context='${ JSON.stringify( { id: 7, variable: false, qty: 1, max: 5, set: '', sets: { '': [] }, chosen: {}, attributes: [], variations: [] } ) }'>
<h1 class="mizzey-buy__name">${ ar ? 'منتج' : 'A product' }</h1><button type="button" class="mizzey-buy__wish" aria-pressed="false"><span class="mizzey-buy__wish-label">Save</span></button><button type="button" class="mizzey-buy__more">${ ar ? 'المزيد' : 'More' }</button>
<div class="mizzey-gallery__slides" style="display:flex;overflow-x:auto"><div class="mizzey-gallery__slide" data-index="0" style="flex:0 0 100%">1</div><div class="mizzey-gallery__slide" data-index="1" style="flex:0 0 100%">2</div></div>
<p><span class="mizzey-buy__price"></span><s class="mizzey-buy__old"></s><span class="mizzey-buy__save"></span><span class="mizzey-buy__saving"><span class="mizzey-buy__saving-amount"></span></span></p>
<form class="mizzey-buy__form"><p class="mizzey-buy__message" hidden><span class="mizzey-buy__message-text"></span></p><button type="submit" class="mizzey-buy__add"><span class="mizzey-buy__label">${ ar ? 'أضف إلى السلة' : 'Add to cart' }</span></button></form>
<div class="mizzey-buy-bar" aria-hidden="true" inert><span class="mizzey-buy-bar__note"></span><button type="button" class="mizzey-buy-bar__add"><span class="mizzey-buy__label">+</span></button></div></div><div style="block-size:3000px"></div></main>`,
		async works( page ) {
			assert.equal( await page.locator( '.mizzey-buy__more' ).isHidden(), true, 'a short name hides its More' );
			// The buy box's heart tells the page the wishlist changed, so a kept page is dropped.
			assert.equal( await page.evaluate( async () => {
				let heard = 0;
				document.addEventListener( 'mizzey-wishlist-changed', () => heard++ );
				window.current = document.querySelector( '.mizzey-buy__wish' );
				window.stores[ 'mizzey/buy' ].actions.wish();
				await new Promise( ( done ) => setTimeout( done, 300 ) );
				return heard;
			} ), 1, 'a saved heart says the wishlist changed' );
			// specs/070, FR-011: a nonce made before the session began is refused once; the write goes again with the fresh one.
			assert.deepEqual( await page.evaluate( () => window.stores[ 'mizzey/buy' ].state.wishNonce ), 'fresh', 'the refusal\'s nonce is kept for the next save' );
			assert.equal( await page.locator( '.mizzey-buy__wish' ).getAttribute( 'aria-pressed' ), 'true', 'and the heart stays filled' );
			await page.evaluate( () => window.scrollTo( 0, 2000 ) );
			await page.waitForFunction( () => document.querySelector( '.mizzey-buy-bar' ).classList.contains( 'is-shown' ) );
			await page.evaluate( () => window.change( '<main><h1>Another page</h1></main>' ) );
			assert.equal( await page.evaluate( () => document.body.classList.contains( 'has-buy-bar' ) ), false, 'the bar leaves no mark on the next page' );
		},
	},
	{
		type: 'home or listing: product cards and their rail',
		script: '/card.js',
		before: `<script type="module">import { store } from '@wordpress/interactivity'; store( 'mizzey/card', { state: { extras: '/card-extras.js', cartRead: '/cart-read', storeNonce: 'n', wishlistApi: '/wish', restNonce: 'n', words: { inCart: {} } } } );</script>`,
		main: ( ar ) => `<main><section class="mizzey-products" data-test-init="mizzey/card::rail"><div class="mizzey-products__list" style="display:flex;overflow-x:auto;inline-size:300px">${ [ 1, 2, 3 ].map( ( n ) => `<article class="mizzey-card" data-test-init="mizzey/card::quantity" data-wp-context='{"cartIds":[${ n }],"qty":0,"labels":{"add":"+","added":"1"}}' style="flex:0 0 200px"><a>${ ar ? 'منتج' : 'Product' } ${ n }</a><div class="mizzey-card__foot"><span class="mizzey-card__price">EGP 100</span><button type="button" class="mizzey-card__action">+</button></div></article>` ).join( '' ) }</div>
<button type="button" class="mizzey-products__arrow">&lt;</button><button type="button" class="mizzey-products__arrow">&gt;</button></section></main>`,
		async works( page, ar, posted, reads ) {
			assert.equal( await page.locator( '.mizzey-products__arrow' ).first().isDisabled(), true, 'the rail at its start has no way back' );
			assert.equal( await page.locator( '.mizzey-products__arrow' ).last().isDisabled(), false, 'and a way on' );
			const html = this.main( ar );
			const go = ( events, cards = html ) => page.evaluate( async ( [ main, away, list ] ) => {
				list.forEach( ( detail ) => ( detail ? document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail } ) ) : document.dispatchEvent( new Event( 'visibilitychange' ) ) ) );
				window.change( away );
				window.change( main );
				await new Promise( ( done ) => setTimeout( done, 60 ) );
				return window.contexts.slice( -3 ).map( ( c ) => c.qty );
			}, [ cards, AWAY, events ] );
			// The cart's answer brings the wishlist's nonce for the session it began.
			await page.evaluate( () => document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { cart: { items: [], extensions: { mizzey: { wishlist_nonce: 'begun' } } } } } ) ) );
			const keys = () => page.evaluate( () => [ 'mizzey/card', 'mizzey/buy' ].map( ( name ) => window.stores[ name ].state.wishNonce ) );
			assert.deepEqual( await keys(), [ 'begun', 'begun' ], 'the cart\'s nonce is taken, by the buying area too' );
			await page.evaluate( () => document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { cart: { items: [] } } } ) ) );
			assert.deepEqual( await keys(), [ 'begun', 'begun' ], 'and kept when a cart brings none' );
			// Cards that left are no longer told of the cart.
			const cart = { count: 6, cart: { items_count: 6, items: [ 1, 2, 3 ].map( ( id ) => ( { id, quantity: id } ) ) } };
			const left = await page.evaluate( ( [ away, detail ] ) => {
				const old = window.contexts.slice( -3 );
				window.change( away );
				// WooCommerce's cookie, with the header still saying the cart is empty: a page kept from before the first add.
				document.cookie = 'woocommerce_items_in_cart=1';
				document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail } ) );
				return old.map( ( c ) => c.qty );
			}, [ AWAY, cart ] );
			assert.deepEqual( left, [ 0, 0, 0 ], 'a card that left is not changed by a later cart' );
			// The next cards start from the cart the page last heard of, with no read.
			assert.deepEqual( await go( [] ), [ 1, 2, 3 ], 'cards reached in place show the kept cart' );
			assert.equal( reads.length, 0, 'and read nothing' );
			assert.deepEqual( await go( [ { count: 2 } ] ), [ 2, 0, 0 ], 'a change with only a count: the cart is read again' );
			assert.equal( reads.length, 1, 'once' );
			await go( [] );
			assert.equal( reads.length, 1, 'then kept' );
			await go( [ null ] );
			assert.equal( reads.length, 2, 'the tab shown again: the cart is read again (another tab may have changed it)' );
			await go( [ null ] );
			assert.equal( reads.length, 3, 'a read that fails' );
			await go( [] );
			assert.equal( reads.length, 4, 'keeps nothing: the next cards read again' );
			await go( [ null ] );
			assert.equal( reads.length, 5, 'a read that never reaches the site' );
			await go( [] );
			assert.equal( reads.length, 6, 'keeps nothing either: the next cards read again' );
			// A number carried from the page left (header-lazy.js), and the cart emptied since: the cookie's answer takes it away.
			await page.evaluate( () => ( document.cookie = 'woocommerce_items_in_cart=; max-age=0' ) );
			assert.deepEqual( await go( [ { count: 0 } ], html.replaceAll( '"qty":0', '"qty":1' ) ), [ 0, 0, 0 ], 'an emptied cart leaves no number on a card' );
			assert.equal( reads.length, 6, 'and is not read' );
			// The heart tells the page the wishlist changed, so a kept page is dropped.
			const told = await page.evaluate( async () => {
				let heard = 0;
				document.addEventListener( 'mizzey-wishlist-changed', () => heard++ );
				window.context = Object.assign( window.contexts.at( -1 ), { id: 1, wished: true, labels: { wish: 'Save', wished: 'Saved' } } );
				const run = window.stores[ 'mizzey/card' ].actions.wish();
				for ( let step = run.next(); ! step.done; step = run.next( await step.value ) );
				return heard;
			} );
			assert.equal( told, 1, 'a saved heart says the wishlist changed' );
		},
	},
	{
		type: 'product page: the quantity stepper',
		script: '/ui.js',
		firstLoad: true,
		// Loaded in full, the steppers' scripts wait for the page's after-load (D-21), never the page script.
		async atFull( page ) {
			await page.waitForTimeout( 100 );
			assert.deepEqual( await page.evaluate( () => window.loaded || [] ), [], 'nothing loaded by the page script on a page loaded in full' );
		},
		main: ( ar ) => `<main><div class="mizzey-buy__stepper"><button type="button">-</button><input value="1" aria-label="${ ar ? 'الكمية' : 'Quantity' }"><button type="button">+</button></div></main>`,
		async works( page ) {
			await page.waitForFunction( () => ( window.loaded || [] ).length >= 2 );
			assert.deepEqual( await page.evaluate( () => [ ...new Set( window.loaded ) ].sort() ), [ 'stepper', 'toast' ], 'a stepper reached in place has its script' );
		},
	},
];

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const failures = [];
	for ( const engine of ( process.env.MIZZEY_ENGINES || 'chromium,webkit' ).split( ',' ) ) {
		const browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : { headless: true } );
		for ( const [ item, full ] of CASES.flatMap( ( c ) => [ [ c, false ], ...( c.firstLoad ? [ [ c, true ] ] : [] ) ] ) ) {
			for ( const ar of [ false, true ] ) {
				const name = full
					? `${ engine }, ${ ar ? 'ar' : 'en' }: ${ item.type } starts on a page loaded in full, once, and again after a change`
					: `${ engine }, ${ ar ? 'ar' : 'en' }: ${ item.type } starts on content that arrives in place and stops cleanly, ten changes`;
				const context = await browser.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: engine === 'webkit' } );
				context.setDefaultTimeout( 5000 );
				const page = await context.newPage();
				const errors = [];
				const posted = [];
				const reads = [];
				page.on( 'pageerror', ( error ) => errors.push( error.message ) );
				// The browser may report the cart reads taken away on purpose, and one refusal from the wishlist: the first save,
				// sent with its old nonce. A second one is a fault: the script did not keep the nonce the refusal gave it.
				let refused = 0;
				page.on( 'console', ( message ) => {
					const from = message.location().url || '';
					if ( message.type() !== 'error' || /\/cart-read$/.test( from ) || ( /\/wish(\/\d+)?$/.test( from ) && 1 === ++refused ) ) {
						return;
					}
					errors.push( message.text() );
				} );
				await page.addInitScript( TRACK );
				await page.route( ORIGIN + '/**', ( route ) => {
					const url = new URL( route.request().url() );
					if ( FILES[ url.pathname ] ) {
						return route.fulfill( { status: 200, contentType: 'text/javascript', body: source( url.pathname ) } );
					}
					if ( STUBS[ url.pathname ] ) {
						return route.fulfill( { status: 200, contentType: 'text/javascript', body: `( window.loaded ||= [] ).push( '${ STUBS[ url.pathname ] }' );` } );
					}
					if ( url.pathname === '/cart-read' ) {
						reads.push( url.pathname );
						// The third read fails (an empty answer).
						// The fifth never reaches the site.
						if ( 5 === reads.length ) {
							return route.abort();
						}
						return route.fulfill( { status: 200, contentType: 'application/json', body: 3 === reads.length ? 'null' : JSON.stringify( { items_count: 2, items: [ { id: 1, quantity: 2 } ] } ) } );
					}
					if ( url.pathname.startsWith( '/wish' ) ) {
						const good = 'fresh' === route.request().headers()[ 'x-mizzey-nonce' ];
						return route.fulfill( { status: good ? 200 : 403, contentType: 'application/json', headers: good ? {} : { 'X-Mizzey-Nonce': 'fresh' }, body: '{}' } );
					}
					if ( url.pathname === '/api.js' ) {
						return route.fulfill( { status: 200, contentType: 'text/javascript', body: API } );
					}
					if ( url.pathname === '/token' ) {
						return route.fulfill( { status: 200, contentType: 'application/json', body: '{"token":"t"}' } );
					}
					if ( url.pathname === '/favicon.ico' ) {
						return route.fulfill( { status: 204, body: '' } );
					}
					if ( url.pathname === '/posted' ) {
						posted.push( url.pathname );
					}
					if ( url.pathname === '/' ) {
						return route.fulfill( { status: 200, contentType: 'text/html', body: `<!doctype html><html lang="${ ar ? 'ar' : 'en' }" dir="${ ar ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>.is-clamped{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}</style><script type="importmap">{"imports":{"@wordpress/interactivity":"/api.js","mizzey-theme/stepper":"/stub-stepper.js","mizzey-theme/toast":"/stub-toast.js"}}</script></head><body><header>Store${ HEADER }</header>${ full ? item.main( ar ) : AWAY }${ NAV }${ item.before || '' }<script type="module" src="${ item.script }"></script></body></html>` } );
					}
					return route.fulfill( { status: 404, contentType: 'text/plain', body: '' } );
				} );
				try {
					await page.goto( ORIGIN + '/' );
					await page.waitForFunction( () => window.ready );
					await page.waitForTimeout( 50 );
					if ( full ) {
						// Started once by the full load (no second start from the entry), and again on content that arrives.
						const at = await page.evaluate( () => window.leftover() );
						await ( item.atFull || item.works ).call( item, page, ar, posted, reads );
						await page.evaluate( ( [ main, away ] ) => ( window.change( away ), window.change( main ) ), [ item.main( ar ), AWAY ] );
						await page.waitForTimeout( 50 );
						assert.deepEqual( await page.evaluate( () => window.leftover() ), at, 'the same listeners, observers and timers as after the full load' );
						await item.works( page, ar, posted, reads );
						assert.deepEqual( errors, [], 'no console error' );
						console.log( 'ok - ' + name );
						await context.close();
						continue;
					}
					const base = await page.evaluate( () => window.leftover() );
					let first = null;
					for ( let n = 1; n <= 10; n++ ) {
						const there = n % 2 === 1;
						await page.evaluate( ( html ) => window.change( html ), there ? item.main( ar ) : AWAY );
						await page.waitForTimeout( 30 );
						const now = await page.evaluate( () => window.leftover() );
						if ( there ) {
							first = first || now;
							assert.deepEqual( now, first, `change ${ n }: the same listeners, observers and timers as on the first visit` );
						} else {
							assert.deepEqual( now, base, `change ${ n }: nothing left from the page it left` );
						}
					}
					await page.evaluate( ( html ) => window.change( html ), item.main( ar ) );
					await page.waitForTimeout( 50 );
					await item.works( page, ar, posted, reads );
					assert.deepEqual( errors, [], 'no console error' );
					console.log( 'ok - ' + name );
				} catch ( error ) {
					failures.push( name );
					console.log( 'not ok - ' + name + '\n  ' + error.message.split( '\n' ).slice( 0, 14 ).join( '\n  ' ) );
				}
				await context.close();
			}
		}
		await browser.close();
	}
	console.log( failures.length ? `${ failures.length } failed` : 'all passed' );
	process.exitCode = failures.length ? 1 : 0;
} )();
