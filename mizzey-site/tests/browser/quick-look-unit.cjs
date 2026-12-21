/**
 * Database-free checks of Quick Look as a side panel (specs/075-quick-look-side-panel, slice 1; the C1-Quick-Look-Options
 * board, sf-quick-look): open.js and look.js with the theme's and the panel's real stylesheets, served by Playwright's
 * request routing on a made-up address. The product's answer mirrors ProductQuickLook::html() for a simple product on
 * sale with five photos, and is held until a check lets it go, so the loading frame can be measured. The product page's
 * script is stood in for (it is product/buy/view.js's own checks that prove the buying); the theme's overlay script
 * (ui.js, with overlay-motion.js) is the real one, so the ways out (Escape, the scrim, Back) and the focus given back
 * are the theme's. Each number is the board's, at 1440 x 900 and 390 x 844, within one pixel.
 * The Interactivity API runtime is WordPress's own, read from MIZZEY_WP_PATH or from app/wp in a folder above the
 * repository (the developer's layout), as _theme-preview.cjs finds it.
 * Run: node mizzey-site/tests/browser/quick-look-unit.cjs [chromium|webkit]
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, REPO } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const MODULE = path.join( 'wp-includes', 'js', 'dist', 'script-modules', 'interactivity', 'index.js' );
const above = ( dir ) => ( dir === path.dirname( dir ) ? [] : [ path.join( dir, 'app', 'wp', MODULE ), ...above( path.dirname( dir ) ) ] );
const RUNTIME = [ process.env.MIZZEY_WP_PATH && path.join( process.env.MIZZEY_WP_PATH, MODULE ), ...above( REPO ) ].find( ( file ) => file && fs.existsSync( file ) );
const LOOK = path.join( REPO, 'mizzey-site', 'src', 'Storefront', 'quick-look' );
const CSS = [ 'mizzey-theme/assets/css/fonts.css', 'mizzey-theme/assets/css/tokens.css', 'mizzey-theme/assets/css/base.css', 'mizzey-theme/assets/css/components.css', 'mizzey-site/src/Storefront/product/buy/style.css' ];
const STUBS = {
	// The product page's script: its input mode (no ring after a press, rings from the keyboard) and its actions.
	'/buy-view.js': "import { store } from '@wordpress/interactivity'; if ( ! document.documentElement.dataset.mizzeyInput ) { const root = document.documentElement; root.dataset.mizzeyInput = 'pointer'; window.addEventListener( 'pointerdown', () => ( root.dataset.mizzeyInput = 'pointer' ), true ); window.addEventListener( 'keydown', ( e ) => ( root.dataset.mizzeyInput = 'keyboard' ), true ); } store( 'mizzey/buy', { state: {}, actions: { submit( e ) { e.preventDefault(); }, qty() {}, step() {}, clear() {}, arrows() {}, choose( e ) { const b = e.currentTarget; const g = b.closest( '.mizzey-buy__group' ); g.querySelectorAll( '.mizzey-buy__option' ).forEach( ( o ) => o.setAttribute( 'aria-checked', String( o === b ) ) ); g.querySelector( 'input' ).value = b.dataset.value; window.chosen = ( window.chosen || 0 ) + 1; } } } ); export function start( el ) { el.dataset.started = '1'; }",
	'/nothing.js': 'export const show = () => {}; export default {};',
};
const svg = ( size ) => `<svg class="mizzey-icon" viewBox="0 0 24 24" width="${ size }" height="${ size }" aria-hidden="true"><circle cx="12" cy="12" r="9"/></svg>`;
const PHOTO = 'data:image/svg+xml,' + encodeURIComponent( '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="800"><rect width="800" height="800" fill="#ddd"/></svg>' );
const slide = ( n ) => `<li class="mizzey-gallery__slide${ n ? '' : ' is-current' }"><span class="mizzey-gallery__loading"></span><img class="mizzey-gallery__image" src="${ PHOTO }" width="800" height="800" alt=""></li>`;
// ProductQuickLook::html() for a simple product on sale: the body that scrolls and the footer that stays.
const PRODUCT = `<div class="mizzey-buy mizzey-look__product" data-product-id="7" data-wp-context="{&quot;quick&quot;:true}">
<form class="mizzey-buy__form" method="post" action="${ ORIGIN }/product/paste/" data-wp-on--submit="actions.submit">
<div class="mizzey-overlay__body mizzey-look__body">
<div class="mizzey-gallery"><div class="mizzey-gallery__stage"><ul class="mizzey-gallery__slides">${ [ 0, 1, 2, 3, 4 ].map( slide ).join( '' ) }</ul><span class="mizzey-gallery__showing" hidden></span><span class="mizzey-gallery-counter"><span><bdi dir="ltr">1 / 5</bdi></span></span><button type="button" class="mizzey-gallery__arrow mizzey-gallery__arrow--prev" aria-label="Previous photo">${ svg( 24 ) }</button><button type="button" class="mizzey-gallery__arrow mizzey-gallery__arrow--next" aria-label="Next photo">${ svg( 24 ) }</button></div>
<div class="mizzey-gallery__thumbs"><button type="button" class="mizzey-gallery__thumb is-current"><img src="${ PHOTO }" alt=""></button><button type="button" class="mizzey-gallery__thumb"><img src="${ PHOTO }" alt=""></button></div></div>
<h3 class="mizzey-buy__name mizzey-look__name" dir="ltr">MySweetSmile Toothpaste with Strawberry Flavour</h3>
<a class="mizzey-look__link mizzey-look__details" href="${ ORIGIN }/product/paste/">View full details</a>
<div class="mizzey-look__prices"><div class="mizzey-buy__prices"><span class="mizzey-buy__price"><span class="woocommerce-Price-amount amount"><bdi>EGP 1,750</bdi></span></span><s class="mizzey-buy__old"><span class="woocommerce-Price-amount amount"><bdi>EGP 2,035</bdi></span></s><span class="mizzey-buy__save">-14%</span></div><p class="mizzey-buy__saving" hidden>You save <strong class="mizzey-buy__saving-amount"></strong></p></div>
<input type="hidden" name="add-to-cart" value="7"><p class="mizzey-buy__message" hidden aria-live="polite">${ svg( 20 ) }<span class="mizzey-buy__message-text"></span></p><p class="mizzey-limit" role="status"><span class="mizzey-limit__line">${ svg( 16 ) }<span class="mizzey-limit__text"></span></span></p>
<div class="mizzey-buy__qty"><span class="mizzey-buy__qty-label" aria-hidden="true">Quantity</span><span class="mizzey-buy__stepper" role="group" aria-label="Quantity" data-limit-word="You have reached the limit for this item"><button type="button" class="mizzey-buy__step" aria-label="Decrease quantity" data-step="-1" disabled data-wp-on--click="actions.qty">${ svg( 22 ) }</button><output class="mizzey-buy__count" aria-live="polite">1</output><button type="button" class="mizzey-buy__step" aria-label="Increase quantity" data-step="1" data-wp-on--click="actions.qty">${ svg( 22 ) }</button></span><input type="hidden" name="quantity" value="1" class="mizzey-buy__quantity"></div>
<ul class="mizzey-look__trust" role="list"><li>${ svg( 18 ) }<span>Free delivery on orders over EGP 1,000</span></li><li>${ svg( 18 ) }<span>Every product is original.</span></li><li>${ svg( 18 ) }<span>Returns within 14 days</span></li></ul>
<div class="mizzey-look__said" role="status"></div><template class="mizzey-look__added"><span>Added to your cart.</span> <a class="mizzey-look__link" href="/cart/">View cart</a></template>
</div>
<div class="mizzey-overlay__footer mizzey-look__foot"><button type="submit" class="mizzey-button mizzey-button--primary mizzey-buy__add"><span class="mizzey-buy__label">Add to cart</span><span class="mizzey-buy__done">Added</span></button><button type="button" class="mizzey-look__heart" aria-pressed="false">${ svg( 24 ) }${ svg( 24 ) }</button></div>
</form></div>`;
// ProductBuy::group() for one option of the product's own: its legend, its chips and the value it sends.
const group = ( key, label, chosen, options ) => `<div class="mizzey-buy__group" role="radiogroup" aria-labelledby="mizzey-look-group-${ key }" data-key="${ key }" data-label="${ label }"><div class="mizzey-buy__legend-row"><p class="mizzey-buy__legend" id="mizzey-look-group-${ key }"><span class="mizzey-buy__legend-name">${ label }:</span><span class="mizzey-buy__legend-value" data-key="${ key }"> ${ options.find( ( o ) => o[ 0 ] === chosen )[ 1 ] }</span></p><button type="button" class="mizzey-buy__clear" aria-label="Clear ${ label }" hidden data-wp-on--click="actions.clear">Clear</button></div>
<div class="mizzey-buy__options">${ options.map( ( [ value, text, out ] ) => `<button type="button" role="radio" class="mizzey-buy__option${ out ? ' is-out' : '' }" aria-checked="${ value === chosen }" tabindex="${ value === chosen ? 0 : -1 }" data-key="${ key }" data-value="${ value }" data-wp-on--click="actions.choose" data-wp-on--keydown="actions.arrows"><span class="mizzey-buy__option-label">${ text }</span><span class="mizzey-buy__option-note">Sold out</span></button>` ).join( '' ) }</div><input type="hidden" name="${ key }" value="${ chosen }"></div>`;
// ProductQuickLook::html() for another product: the same parts, with what this one has in place of the simple one's.
const another = ( { name, few = false, out = false, groups = '' } ) => PRODUCT
	.replace( 'class="mizzey-buy mizzey-look__product"', `class="mizzey-buy mizzey-look__product${ out ? ' is-out' : '' }${ groups ? ' is-variable' : '' }"` )
	.replace( 'MySweetSmile Toothpaste with Strawberry Flavour', name )
	.replace( /<s class="mizzey-buy__old">.*?<span class="mizzey-buy__save">-14%<\/span>/, '' )
	.replace( '</p></div>\n<input type="hidden" name="add-to-cart" value="7">', `</p><p class="mizzey-look__few">Only a few left</p><p class="mizzey-buy__stock" data-state="${ out ? 'out' : few ? 'low' : 'in' }" aria-live="polite">${ svg( 16 ) }<span class="mizzey-buy__stock-text">${ few ? 'Only a few left in 300 g, Peach' : '' }</span></p></div>\n${ out ? `<div class="mizzey-look__out" role="status"><span class="mizzey-look__out-icon" aria-hidden="true">${ svg( 20 ) }</span><span>This product is out of stock right now. Save it to your wishlist and we will keep it there for you.</span></div>` : '' }<input type="hidden" name="add-to-cart" value="7">${ groups ? '<input type="hidden" name="product_id" value="7"><input type="hidden" name="variation_id" value="71" class="mizzey-buy__variation">' + groups : '' }` )
	.replace( /<p class="mizzey-limit"[\s\S]*?<\/div>\n<ul/, out ? '<ul' : ( m ) => m )
	.replace( '<button type="submit" class="mizzey-button mizzey-button--primary mizzey-buy__add"><span class="mizzey-buy__label">Add to cart</span>', `<button type="submit" class="mizzey-button mizzey-button--primary mizzey-buy__add"${ out ? ' disabled' : '' }><span class="mizzey-buy__label">${ out ? 'Out of stock' : 'Add to cart' }</span>` );
const SIZES = group( 'attribute_pa_size', 'Size', '300-g', [ [ '150-g', '150 g' ], [ '300-g', '300 g' ], [ '450-g', '450 g' ], [ '900-g', '900 g', true ] ] );
const FLAVOURS = group( 'attribute_flavour', 'Flavour', 'peach', [ [ 'peach', 'Peach' ], [ 'mango', 'Mango' ], [ 'unflavoured', 'Unflavoured' ] ] );
const OPTIONS = another( { name: 'Peach Perfect Creatine Monohydrate Powder with Collagen and BCAAs', few: true, groups: SIZES + FLAVOURS } );
const OUT = another( { name: 'PRO SPIN Carbon Fibre Table Tennis Racket', out: true } );
const LONG_NAME = 'Peach Perfect Creatine Monohydrate Powder with Collagen and BCAAs, Peach Flavour, Micronised for Easy Mixing, No Added Sugar, Suitable for Daily Training and Recovery, 60 Servings in a Resealable Tub, 450 g';
const LONG = another( { name: LONG_NAME, groups: SIZES + FLAVOURS } );
const DATA = {
	url: ORIGIN + '/wp-json/mizzey/v1/quick-look/', css: ORIGIN + '/mizzey-site/src/Storefront/quick-look/look.css', buy: ORIGIN + '/mizzey-site/src/Storefront/product/buy/style.css',
	eye: svg( 20 ), close: svg( 24 ), zz: '', dots: '',
	words: { open: 'Quick look', openOf: 'Quick look: %s', close: 'Close quick look', loading: 'Loading the product', failed: 'This product could not be loaded.', again: 'Try again', details: 'View full details' },
};
const MAP = { imports: {
	'@wordpress/interactivity': '/interactivity.js', 'mizzey-site/quick-look': '/mizzey-site/src/Storefront/quick-look/look.js',
	'mizzey-product-buy-view-script-module': '/buy-view.js', 'mizzey-theme/stepper': '/nothing.js', 'mizzey-theme/toast': '/nothing.js',
	'mizzey-theme/overlay-motion': '/mizzey-theme/assets/js/overlay-motion.js',
} };
const PAGE = ( rtl ) => `<!doctype html><html lang="${ rtl ? 'ar' : 'en' }" dir="${ rtl ? 'rtl' : 'ltr' }"><head><meta name="viewport" content="width=device-width, initial-scale=1">${ CSS.map( ( f ) => `<link rel="stylesheet" href="/${ f }">` ).join( '' ) }
<script type="importmap">${ JSON.stringify( MAP ) }</script>
<script type="application/json" id="wp-script-module-data-mizzey-site/quick-look-open">${ JSON.stringify( DATA ) }</script></head>
<body style="margin:0"><ul style="display:grid;grid-template-columns:repeat(2,minmax(0,180px));gap:16px;list-style:none;margin:0;padding:16px">${ [ 7, 8 ].map( ( id ) => `<li><article class="mizzey-card" data-product-id="${ id }">
<div class="mizzey-card__well" style="position:relative;block-size:168px"></div><button type="button" class="mizzey-card__heart" aria-pressed="false" aria-label="Save to wishlist">h</button>
<h3 class="mizzey-card__name"><a href="${ ORIGIN }/product/${ id }/">Paste ${ id }</a></h3></article></li>` ).join( '' ) }</ul>
<script type="module">import { store } from '@wordpress/interactivity';
import '/mizzey-theme/assets/js/ui.js';
store( 'mizzey/card', { state: { storeNonce: 'n', words: { wishFailed: 'x' } } } );
document.documentElement.dataset.mizzeyReady = '';
document.dispatchEvent( new Event( 'mizzey:ready' ) );
import( '/mizzey-site/src/Storefront/quick-look/open.js' );</script></body></html>`;

// The board's numbers (b-*.txt dumps of C1-Quick-Look-Options), relative to the panel.
// home: the phone board draws 34 under the footer's buttons for the home indicator. The panel gives max(24, the
// safe area): 34 on such a phone, 24 in a browser that has none, as here; the panel is that much shorter and lower.
const BOARD = {
	desktop: { viewport: { width: 1440, height: 900 }, panel: { x: 1020, y: 0, w: 420, h: 900, radius: '28px 0px 0px 28px' }, close: { x: 344, y: 10, w: 44, h: 44 },
		wait: { well: { w: 372, h: 260 }, foot: { h: 56 } },
		well: { x: 24, y: 88, w: 372, h: 240 }, photo: 208, counter: { h: 22, end: 12, bottom: 8 }, name: { y: 344 }, link: { y: 408, h: 44 }, prices: { y: 460 },
		qty: { y: 509 }, stepper: { w: 140, h: 52 }, trust: { y: 605, w: 372, h: 108 }, foot: { y: 804, h: 96 }, add: { w: 304, h: 56 }, heart: { w: 56, h: 56 } },
	phone: { viewport: { width: 390, height: 844 }, panel: { x: 0, y: 96, w: 390, h: 748, radius: '28px 28px 0px 0px' }, home: 10, waitTop: 56, close: { x: 334, y: 10, w: 44, h: 44 },
		handle: { x: 177, y: 8, w: 36, h: 4 }, wait: { well: { w: 358, h: 200 }, foot: { h: 56 } },
		well: { x: 16, y: 80, w: 358, h: 168 }, photo: 144, counter: { h: 22, end: 12, bottom: 8 }, name: { y: 264 }, link: { y: 328, h: 44 }, prices: { y: 380 },
		qty: { y: 429 }, stepper: { w: 140, h: 52 }, trust: { y: 525, w: 358, h: 108 }, foot: { y: 642, h: 106 }, add: { w: 290, h: 56 }, heart: { w: 56, h: 56 } },
};

const near = ( got, want, what ) => {
	if ( Math.abs( got - want ) > 1 ) {
		throw new Error( `${ what }: ${ got } where the board has ${ want }` );
	}
};
const equal = ( got, want, what ) => {
	if ( JSON.stringify( got ) !== JSON.stringify( want ) ) {
		throw new Error( `${ what }: ${ JSON.stringify( got ) } where ${ JSON.stringify( want ) } was wanted` );
	}
};

( async () => {
	const engine = process.argv[ 2 ] || 'chromium';
	const loaded = loadPlaywright();
	if ( ! RUNTIME ) {
		console.log( 'SKIP: the Interactivity API runtime was not found. Set MIZZEY_WP_PATH to a WordPress install.' );
		return;
	}
	if ( ! loaded || ! fs.existsSync( loaded.pw[ engine ].executablePath() ) ) {
		console.log( 'SKIP: Playwright or ' + engine + ' was not found.' );
		return;
	}
	const browser = await loaded.pw[ engine ].launch( loaded.launch );
	const failures = [];
	const check = async ( name, body ) => {
		try {
			await body();
			console.log( 'ok - ' + engine + ' ' + name );
		} catch ( error ) {
			failures.push( name );
			console.log( 'not ok - ' + engine + ' ' + name + '\n  ' + error.message.split( '\n' )[ 0 ] );
		}
	};
	// A page whose product answer waits for page.answer( status ).
	const open = async ( form, options = {} ) => {
		const { rtl, product = PRODUCT, ...given } = options;
		const context = await browser.newContext( { viewport: BOARD[ form ].viewport, ...given } );
		const page = await context.newPage();
		page.asked = [];
		page.on( 'request', ( r ) => page.asked.push( new URL( r.url() ).pathname ) );
		let release;
		const held = new Promise( ( done ) => ( release = done ) );
		page.answer = ( status = 200 ) => release( status );
		await page.route( ORIGIN + '/**', async ( route ) => {
			const url = new URL( route.request().url() );
			if ( url.pathname.startsWith( '/wp-json/' ) ) {
				const status = await held;
				return route.fulfill( { status, contentType: 'application/json', headers: 429 === status ? { 'Retry-After': '42' } : {}, body: JSON.stringify( 200 === status ? { html: product, state: {} } : { code: 'mizzey_quick_look_limit', message: 'Too many' } ) } );
			}
			if ( url.pathname === '/interactivity.js' ) {
				return route.fulfill( { contentType: 'text/javascript', body: fs.readFileSync( RUNTIME ) } );
			}
			if ( STUBS[ url.pathname ] ) {
				return route.fulfill( { contentType: 'text/javascript', body: STUBS[ url.pathname ] } );
			}
			const file = path.join( REPO, decodeURIComponent( url.pathname ) );
			if ( url.pathname !== '/' && fs.existsSync( file ) ) {
				const type = { '.css': 'text/css', '.js': 'text/javascript', '.woff2': 'font/woff2' }[ path.extname( file ) ] || 'application/octet-stream';
				return route.fulfill( { contentType: type, body: fs.readFileSync( file ) } );
			}
			return route.fulfill( { contentType: 'text/html; charset=utf-8', body: PAGE( rtl ) } );
		} );
		await page.goto( ORIGIN + '/shop/' );
		await page.waitForFunction( () => 'mizzeyReady' in document.documentElement.dataset );
		return page;
	};
	// The control on the first card, by the mouse (or by a tap where the screen has no hover), and the panel at rest.
	const press = async ( page, how = 'mouse' ) => {
		if ( 'mouse' === how ) {
			await page.hover( '.mizzey-card .mizzey-card__well' );
		}
		const control = page.locator( '.mizzey-card' ).first().locator( '.mizzey-look-open.is-shown' );
		await control.waitFor( { timeout: 3000 } );
		await ( 'tap' === how ? control.tap() : control.click() );
		await page.waitForSelector( 'dialog.mizzey-look[open] .mizzey-overlay__panel' );
	};
	const settle = ( page ) => page.evaluate( () => Promise.all( document.getAnimations().map( ( a ) => a.finished.catch( () => {} ) ) ) );
	const box = ( page, selector ) => page.evaluate( ( s ) => {
		const panel = document.querySelector( 'dialog.mizzey-look .mizzey-overlay__panel' ).getBoundingClientRect();
		const el = document.querySelector( 'dialog.mizzey-look ' + s );
		if ( ! el ) {
			return null;
		}
		const r = el.getBoundingClientRect();
		const css = getComputedStyle( el );
		return { x: r.x - panel.x, y: r.y - panel.y, w: r.width, h: r.height, right: panel.right - r.right, bottom: r.bottom - panel.y, css: { radius: css.borderRadius, font: css.fontSize + '/' + ( Math.round( parseFloat( css.lineHeight ) ) || css.lineHeight ) + ( 'normal' === css.lineHeight ? '' : 'px' ) + ' ' + css.fontWeight, bg: css.backgroundColor, padding: css.padding, gap: css.gap } };
	}, selector );
	const have = async ( page, selector, want, what ) => {
		const got = await box( page, selector );
		if ( ! got ) {
			throw new Error( `${ what }: ${ selector } is not in the panel` );
		}
		// LOOK_MEASURE=1 prints what was measured, for the report against the board.
		if ( process.env.LOOK_MEASURE ) {
			console.log( `  measured ${ what }: ${ JSON.stringify( { x: got.x, y: got.y, w: got.w, h: got.h, right: got.right } ) } ${ got.css.font } r ${ got.css.radius } p ${ got.css.padding }` );
		}
		Object.entries( want ).forEach( ( [ k, v ] ) => near( got[ k ], v, `${ what } ${ k }` ) );
		return got;
	};

	for ( const form of [ 'desktop', 'phone' ] ) {
		const b = BOARD[ form ];
		const page = await open( form, 'phone' === form ? { hasTouch: true, isMobile: 'chromium' === engine } : {} );
		const opened = await press( page, 'phone' === form ? 'tap' : 'mouse' ).then( () => null, ( e ) => e );
		if ( opened ) {
			await check( `${ form } AC-1 the panel opens`, () => {
				throw opened;
			} );
			await page.context().close();
			continue;
		}
		await check( `${ form } AC-1 the loading frame: the panel at once, its title, its close control and the skeleton`, async () => {
			const panel = await page.evaluate( () => {
				const p = document.querySelector( 'dialog.mizzey-look .mizzey-overlay__panel' );
				const css = getComputedStyle( p );
				return { name: css.animationName, duration: css.animationDuration, easing: css.animationTimingFunction, status: !! p.querySelector( '[role="status"]' )?.textContent.includes( 'Loading the product' ) };
			} );
			equal( panel.duration, '0.32s', 'the panel comes in over' );
			equal( panel.easing, 'cubic-bezier(0.22, 1, 0.36, 1)', 'its easing' );
			equal( panel.status, true, 'the loading words are read out' );
			await settle( page );
			if ( b.waitTop ) {
				await have( page, '.mizzey-look__bone--well', { w: b.wait.well.w, h: b.wait.well.h }, 'the photo bone' );
				near( await page.evaluate( () => document.querySelector( 'dialog.mizzey-look .mizzey-overlay__panel' ).getBoundingClientRect().y ), b.waitTop, 'the loading sheet top' );
			} else {
				await have( page, '.mizzey-look__bone--well', { w: b.wait.well.w, h: b.wait.well.h }, 'the photo bone' );
			}
			await have( page, '.mizzey-look__bone--add', { h: b.wait.foot.h }, 'the button bone' );
			const title = await have( page, '.mizzey-overlay__title', { x: 24, y: 18 }, 'the title' );
			equal( title.css.font, '20px/28px 700', 'the title type' );
			const close = await have( page, '.mizzey-look__close', b.close, 'the close control' );
			equal( close.css.radius, '999px', 'the close control radius' );
			equal( await page.getAttribute( 'dialog.mizzey-look .mizzey-look__close', 'aria-label' ), 'Close quick look', 'its name' );
		} );
		page.answer( 200 );
		await page.waitForSelector( 'dialog.mizzey-look .mizzey-look__product', { state: 'attached', timeout: 5000 } ).catch( () => {} );
		await page.waitForTimeout( 100 );
		await settle( page );
		await check( `${ form } AC-1 the panel: ${ 'desktop' === form ? 'a drawer at the inline end' : 'a sheet from the bottom, with its handle' }`, async () => {
			const p = await page.evaluate( () => {
				const el = document.querySelector( 'dialog.mizzey-look .mizzey-overlay__panel' );
				const r = el.getBoundingClientRect();
				return { x: r.x, y: r.y, w: r.width, h: r.height, radius: getComputedStyle( el ).borderRadius };
			} );
			const home = { y: b.home || 0, h: -( b.home || 0 ) };
			[ 'x', 'y', 'w', 'h' ].forEach( ( k ) => near( p[ k ], b.panel[ k ] + ( home[ k ] || 0 ), 'the panel ' + k ) );
			equal( p.radius, b.panel.radius, 'the panel radius' );
			if ( b.handle ) {
				await have( page, '.mizzey-look__handle', b.handle, 'the handle' );
			} else {
				equal( await page.isVisible( 'dialog.mizzey-look .mizzey-look__handle' ), false, 'the handle shows on the drawer' );
			}
		} );
		await check( `${ form } AC-2 the simple product: the photo, the name, the way to its page, the price, the quantity and the store's facts`, async () => {
			await have( page, '.mizzey-gallery__stage', b.well, 'the photo well' );
			const photo = await box( page, '.mizzey-gallery__slide.is-current img' );
			near( Math.max( photo.w, photo.h ), b.photo, 'the photo' );
			const counter = await have( page, '.mizzey-gallery-counter', { h: b.counter.h, right: b.well.x + b.counter.end, bottom: b.well.y + b.well.h - b.counter.bottom }, 'the photo counter' );
			equal( counter.css.font, '12px/18px 500', 'the counter type' );
			equal( await page.isVisible( 'dialog.mizzey-look .mizzey-gallery__thumbs' ), false, 'the thumbnails show' );
			equal( await page.isVisible( 'dialog.mizzey-look .mizzey-gallery__arrow' ), false, 'the arrows show' );
			const name = await have( page, '.mizzey-look__name', { x: b.well.x, y: b.name.y }, 'the name' );
			equal( name.css.font, '20px/28px 700', 'the name type' );
			const link = await have( page, '.mizzey-look__details', { y: b.link.y, h: b.link.h }, 'the details link' );
			equal( link.css.font, '14px/24px 500', 'the link type' );
			await have( page, '.mizzey-look__prices', { y: b.prices.y }, 'the price row' );
			equal( ( await box( page, '.mizzey-buy__price' ) ).css.font, '25px/33px 700', 'the price type' );
			const save = await box( page, '.mizzey-buy__save' );
			near( save.h, 22, 'the sale pill height' );
			equal( save.css.bg, 'rgb(255, 106, 74)', 'the sale pill colour' );
			await have( page, '.mizzey-buy__qty', { y: b.qty.y, h: 80 }, 'the quantity' );
			await have( page, '.mizzey-buy__stepper', b.stepper, 'the stepper' );
			const trust = await have( page, '.mizzey-look__trust', b.trust, 'the trust lines' );
			equal( [ trust.css.radius, trust.css.bg, trust.css.padding ], [ '16px', 'rgb(238, 241, 250)', '16px' ], 'the trust box' );
			equal( ( await box( page, '.mizzey-look__trust li' ) ).css.font, '14px/20px 400', 'a trust line type' );
		} );
		await check( `${ form } AC-2 the footer stays: Add to cart and the heart`, async () => {
			await have( page, '.mizzey-look__foot', { y: b.foot.y, h: b.foot.h - ( b.home || 0 ) }, 'the footer' );
			const add = await have( page, '.mizzey-buy__add', b.add, 'Add to cart' );
			equal( [ add.css.radius, add.css.bg ], [ '999px', 'rgb(38, 59, 115)' ], 'Add to cart look' );
			const heart = await have( page, '.mizzey-look__heart', b.heart, 'the heart' );
			near( heart.x, b.add.w + 12 + ( 'desktop' === form ? 24 : 16 ), 'the gap before the heart' );
			const scrolls = await page.evaluate( () => getComputedStyle( document.querySelector( 'dialog.mizzey-look .mizzey-look__body' ) ).overflowY );
			equal( scrolls, 'auto', 'the body scrolls' );
		} );
		await check( `${ form } AC-4 no stock figure in any word or attribute`, async () => {
			const found = await page.evaluate( () => {
				const panel = document.querySelector( 'dialog.mizzey-look' );
				return [ ...panel.querySelectorAll( '[max], [data-stock], [data-max]' ) ].length + ( /\b\d+\s+(left|in stock|available)\b/i.test( panel.textContent ) ? 1 : 0 );
			} );
			equal( found, 0, 'stock figures' );
		} );
		await check( `${ form } AC-8 a ${ 'desktop' === form ? 'click' : 'tap' } leaves no focus ring`, async () => {
			const ring = await page.evaluate( () => [ document.querySelector( 'dialog.mizzey-look' ), ...document.querySelectorAll( 'dialog.mizzey-look *' ) ].filter( ( el ) => el.matches( ':focus-visible' ) && 'none' !== getComputedStyle( el ).outlineStyle && '0px' !== getComputedStyle( el ).outlineWidth ).map( ( el ) => el.tagName + '.' + el.className ) );
			equal( ring, [], 'a ring shows on' );
		} );
		await page.context().close();
	}

	// Slice 2: the frames with options, out of stock and the 200-character name (C1-Quick-Look-Options), relative to
	// the panel. The phone sheet for these starts at 56 and runs to the foot; its footer is 96 here (no home indicator).
	const FRAMES = {
		options: { product: OPTIONS,
			desktop: { prices: 460, few: 497, groups: [ { legend: 533, chips: 561, x: [ 24, 104, 183 ], w: [ 72, 72, 72 ], out: { x: 24, y: 613, w: 137 } }, { legend: 673, chips: 701, x: [ 24, 106, 192 ], w: [ 74, 78, 112 ] } ], qty: 761, trust: 857 },
			phone: { prices: 380, few: 417, groups: [ { legend: 453, chips: 481, x: [ 16, 96, 175 ], w: [ 72, 72, 72 ], out: { x: 16, y: 533, w: 137 } }, { legend: 593, chips: 621, x: [ 16, 98, 184 ], w: [ 74, 78, 112 ] } ], qty: 681 } },
		out: { product: OUT,
			desktop: { prices: 460, notice: { x: 24, y: 509, w: 372, h: 64 }, icon: { x: 40, y: 525, w: 32, h: 32 }, text: { x: 84, y: 521, w: 296, h: 40 }, trust: 589 },
			phone: { prices: 380, notice: { x: 16, y: 429, w: 358, h: 84 }, icon: { x: 32, y: 455, w: 32, h: 32 }, text: { x: 76, y: 441, w: 282, h: 60 } } },
		long: { product: LONG,
			desktop: { prices: 460, groups: [ { legend: 509, chips: 537, x: [ 24, 104, 183 ], w: [ 72, 72, 72 ], out: { x: 24, y: 589, w: 137 } }, { legend: 649, chips: 677, x: [ 24, 106, 192 ], w: [ 74, 78, 112 ] } ], qty: 737, trust: 833 },
			phone: { prices: 380, groups: [ { legend: 429, chips: 457, x: [ 16, 96, 175 ], w: [ 72, 72, 72 ], out: { x: 16, y: 509, w: 137 } }, { legend: 569, chips: 597, x: [ 16, 98, 184 ], w: [ 74, 78, 112 ] } ], qty: 657 } },
	};
	const shown = ( page, selector ) => page.isVisible( 'dialog.mizzey-look ' + selector );
	for ( const [ frame, f ] of Object.entries( FRAMES ) ) {
		for ( const form of [ 'desktop', 'phone' ] ) {
			const b = BOARD[ form ];
			const want = f[ form ];
			const touch = 'phone' === form ? { hasTouch: true, isMobile: 'chromium' === engine } : {};
			const page = await open( form, { product: f.product, ...touch } );
			const opened = await press( page, 'phone' === form ? 'tap' : 'mouse' ).then( () => null, ( e ) => e );
			page.answer( 200 );
			await page.waitForSelector( 'dialog.mizzey-look .mizzey-look__product', { state: 'attached', timeout: 5000 } ).catch( () => {} );
			await page.waitForTimeout( 100 );
			await settle( page );
			const name = { options: 'AC-3 the product with options', out: 'AC-4 the product out of stock', long: 'AC-5 the 200-character name' }[ frame ];
			await check( `${ form } ${ name }: the panel, the price and the parts under it as drawn`, async () => {
				if ( opened ) {
					throw opened;
				}
				const p = await page.evaluate( () => {
					const r = document.querySelector( 'dialog.mizzey-look .mizzey-overlay__panel' ).getBoundingClientRect();
					return { x: r.x, y: r.y, w: r.width, h: r.height };
				} );
				const panel = 'phone' === form ? { x: 0, y: 56, w: 390, h: 788 } : b.panel;
				[ 'x', 'y', 'w', 'h' ].forEach( ( k ) => near( p[ k ], panel[ k ], 'the panel ' + k ) );
				await have( page, '.mizzey-look__name', { x: b.well.x, y: b.name.y, ...( 'long' === frame ? { h: 56 } : {} ) }, 'the name' );
				await have( page, '.mizzey-look__prices .mizzey-buy__price', { y: want.prices, h: 33 }, 'the price' );
				equal( await shown( page, '.mizzey-buy__stock' ), false, 'the product page stock line shows' );
				if ( want.few ) {
					const few = await have( page, '.mizzey-look__few', { x: b.well.x, y: want.few, h: 20 }, 'the few-left line' );
					equal( [ few.css.font, await page.textContent( 'dialog.mizzey-look .mizzey-look__few' ) ], [ '13px/20px 500', 'Only a few left' ], 'its type and words' );
				} else {
					equal( await shown( page, '.mizzey-look__few' ), false, 'the few-left line shows' );
				}
				for ( const [ i, g ] of ( want.groups || [] ).entries() ) {
					const name = await page.evaluate( ( n ) => {
						const el = document.querySelectorAll( 'dialog.mizzey-look .mizzey-buy__group' )[ n ];
						const panel = document.querySelector( 'dialog.mizzey-look .mizzey-overlay__panel' ).getBoundingClientRect();
						const l = el.querySelector( '.mizzey-buy__legend' ).getBoundingClientRect();
						const chips = [ ...el.querySelectorAll( '.mizzey-buy__option' ) ].map( ( o ) => {
							const r = o.getBoundingClientRect();
							const css = getComputedStyle( o );
							return { x: r.x - panel.x, y: r.y - panel.y, w: r.width, h: r.height, bg: css.backgroundColor, color: css.color, ring: css.boxShadow, font: css.fontSize + ' ' + css.fontWeight, out: o.classList.contains( 'is-out' ), disabled: o.getAttribute( 'aria-disabled' ), text: ( o.querySelector( '.mizzey-buy__option-label' ).innerText + ( o.classList.contains( 'is-out' ) ? getComputedStyle( o.querySelector( '.mizzey-buy__option-note' ), '::before' ).content.replace( /"/g, '' ) + o.querySelector( '.mizzey-buy__option-note' ).innerText : '' ) ).replace( /\s+/g, ' ' ).trim() };
						} );
						const css = getComputedStyle( el.querySelector( '.mizzey-buy__legend' ) );
						return { legend: { x: l.x - panel.x, y: l.y - panel.y, h: l.height, font: css.fontSize + '/' + Math.round( parseFloat( css.lineHeight ) ) + 'px ' + getComputedStyle( el.querySelector( '.mizzey-buy__legend-name' ) ).fontWeight + ' ' + getComputedStyle( el.querySelector( '.mizzey-buy__legend-value' ) ).fontWeight }, chips };
					}, i );
					if ( process.env.LOOK_MEASURE ) {
						console.log( `  measured group ${ i + 1 }: ${ JSON.stringify( name ) }` );
					}
					near( name.legend.y, g.legend, `group ${ i + 1 } legend y` );
					near( name.legend.h, 20, `group ${ i + 1 } legend height` );
					equal( name.legend.font, '14px/20px 700 400', `group ${ i + 1 } legend type (name, value)` );
					const open = name.chips.filter( ( c ) => ! c.out );
					open.forEach( ( c, n ) => {
						near( c.y, g.chips, `group ${ i + 1 } chip ${ n + 1 } y` );
						near( c.x, g.x[ n ], `group ${ i + 1 } chip ${ n + 1 } x` );
						near( c.w, g.w[ n ], `group ${ i + 1 } chip ${ n + 1 } width` );
						near( c.h, 44, `group ${ i + 1 } chip ${ n + 1 } height` );
						equal( c.font, '14px 500', `group ${ i + 1 } chip ${ n + 1 } type` );
					} );
					const chosen = name.chips.find( ( c ) => 'rgb(38, 59, 115)' === c.bg );
					equal( !! chosen && chosen.color, 'rgb(255, 255, 255)', `group ${ i + 1 } the chosen chip is royal indigo with white words` );
					name.chips.filter( ( c ) => ! c.out && c !== chosen ).forEach( ( c ) => {
						equal( [ c.bg, c.color, c.ring.includes( 'rgb(123, 132, 160)' ) ], [ 'rgb(255, 255, 255)', 'rgb(30, 30, 30)', true ], `group ${ i + 1 } ${ c.text } outlined` );
					} );
					if ( g.out ) {
						const out = name.chips.find( ( c ) => c.out );
						[ 'x', 'y', 'w' ].forEach( ( k ) => near( out[ k ], g.out[ k ], `the sold-out chip ${ k }` ) );
						equal( [ out.bg, out.color, out.disabled, out.text ], [ 'rgb(238, 241, 250)', 'rgb(91, 100, 128)', 'true', '900 g · sold out' ], 'the sold-out chip: muted, unavailable, its words' );
					}
				}
				if ( want.qty ) {
					await have( page, '.mizzey-buy__qty', { y: want.qty, h: 80 }, 'the quantity' );
				} else {
					equal( await shown( page, '.mizzey-buy__qty' ), false, 'the quantity shows' );
				}
				if ( want.trust ) {
					await have( page, '.mizzey-look__trust', { y: want.trust }, 'the trust lines' );
				} else {
					equal( await shown( page, '.mizzey-look__trust' ), false, 'the trust lines show on the phone' );
				}
				const foot = 'phone' === form ? { y: 692, h: 96 } : b.foot;
				await have( page, '.mizzey-look__foot', foot, 'the footer' );
				await have( page, '.mizzey-look__heart', b.heart, 'the heart' );
			} );
			if ( 'long' === frame ) {
				await check( `${ form } AC-5 the 200-character name stops at two lines with an ellipsis, and the whole name is still there`, async () => {
					const n = await page.evaluate( () => {
						const el = document.querySelector( 'dialog.mizzey-look .mizzey-look__name' );
						return { clipped: el.scrollHeight > el.clientHeight + 1, clamp: getComputedStyle( el ).webkitLineClamp, text: el.textContent.length };
					} );
					equal( [ n.clipped, n.clamp, n.text > 199 ], [ true, '2', true ], 'the name (clipped, clamp, whole text)' );
					const scrolls = await page.evaluate( () => { const b = document.querySelector( 'dialog.mizzey-look .mizzey-look__body' ); return b.scrollWidth <= b.clientWidth; } );
					equal( scrolls, true, 'the body has no sideways scroll' );
				} );
			}
			if ( 'out' === frame ) {
				await check( `${ form } AC-4 out of stock: the notice card as drawn, no saving, the price muted, no quantity, the button disabled and the heart kept`, async () => {
					const notice = await have( page, '.mizzey-look__out', want.notice, 'the notice' );
					equal( [ notice.css.radius, notice.css.bg, notice.css.padding, notice.css.font ], [ '16px', 'rgb(255, 255, 255)', '12px 16px', '13px/20px 500' ], 'the notice card' );
					equal( await page.getAttribute( 'dialog.mizzey-look .mizzey-look__out', 'role' ), 'status', 'the notice is read out' );
					const icon = await have( page, '.mizzey-look__out-icon', want.icon, 'the notice icon box' );
					equal( [ icon.css.radius, icon.css.bg ], [ '12px', 'rgb(238, 241, 250)' ], 'the icon box' );
					await have( page, '.mizzey-look__out > span:last-child', want.text, 'the notice words' );
					equal( await page.textContent( 'dialog.mizzey-look .mizzey-look__out' ), 'This product is out of stock right now. Save it to your wishlist and we will keep it there for you.', 'the notice words' );
					equal( ( await box( page, '.mizzey-buy__price' ) ).css.font, '25px/33px 700', 'the price type' );
					equal( await page.evaluate( () => getComputedStyle( document.querySelector( 'dialog.mizzey-look .mizzey-buy__price' ) ).color ), 'rgb(91, 100, 128)', 'the price colour' );
					equal( await shown( page, '.mizzey-buy__saving' ), false, 'the saving shows' );
					const add = await have( page, '.mizzey-buy__add', b.add, 'the button' );
					equal( [ add.css.bg, await page.evaluate( () => { const a = document.querySelector( 'dialog.mizzey-look .mizzey-buy__add' ); return [ a.disabled, getComputedStyle( a ).color, getComputedStyle( a ).boxShadow, a.textContent.trim().startsWith( 'Out of stock' ) ]; } ) ], [ 'rgb(238, 241, 250)', [ true, 'rgb(91, 100, 128)', 'none', true ] ], 'the disabled button' );
					equal( /restock|back in stock|notify/i.test( await page.textContent( 'dialog.mizzey-look' ) ), false, 'a restock promise' );
				} );
			}
			if ( 'options' === frame ) {
				await check( `${ form } AC-3 a sold-out choice cannot be chosen, another choice goes to the full details link, and a ${ 'phone' === form ? 'tap' : 'click' } leaves no ring`, async () => {
					const how = ( s ) => ( 'phone' === form ? page.tap( s ) : page.click( s ) );
					await how( 'dialog.mizzey-look .mizzey-buy__option.is-out' ).catch( () => {} );
					equal( await page.evaluate( () => window.chosen || 0 ), 0, 'choices made by the sold-out chip' );
					await how( 'dialog.mizzey-look .mizzey-buy__option[data-value="mango"]' );
					equal( await page.evaluate( () => window.chosen || 0 ), 1, 'choices made by Mango' );
					const href = await page.getAttribute( 'dialog.mizzey-look .mizzey-look__details', 'href' );
					equal( [ href.includes( 'attribute_flavour=mango' ), href.includes( 'attribute_pa_size=300-g' ) ], [ true, true ], 'the details link carries the choices (' + href + ')' );
					const ring = await page.evaluate( () => [ ...document.querySelectorAll( 'dialog.mizzey-look *' ) ].filter( ( el ) => el.matches( ':focus-visible' ) && 'none' !== getComputedStyle( el ).outlineStyle && '0px' !== getComputedStyle( el ).outlineWidth ).length );
					equal( ring, 0, 'rings after the press' );
					const found = await page.evaluate( () => document.querySelectorAll( 'dialog.mizzey-look [max], dialog.mizzey-look [data-stock], dialog.mizzey-look [data-max]' ).length + ( /\b\d+\s+(left|in stock|available)\b/i.test( document.querySelector( 'dialog.mizzey-look' ).textContent ) ? 1 : 0 ) );
					equal( found, 0, 'stock figures' );
				} );
			}
			await page.context().close();
		}
	}
	await check( 'AC-3 from the keyboard a chip shows its ring', async () => {
		const page = await open( 'desktop', { product: OPTIONS } );
		await press( page, 'mouse' );
		page.answer( 200 );
		await page.waitForSelector( 'dialog.mizzey-look .mizzey-look__product', { state: 'attached', timeout: 5000 } );
		await page.focus( 'dialog.mizzey-look .mizzey-buy__option[aria-checked="true"]' );
		await page.keyboard.press( 'Tab' );
		await page.keyboard.press( 'Shift+Tab' );
		const ring = await page.evaluate( () => { const el = document.activeElement; return el.matches( '.mizzey-buy__option' ) && el.matches( ':focus-visible' ) && 'none' !== getComputedStyle( el ).outlineStyle || [ el.className, el.matches( ':focus-visible' ), getComputedStyle( el ).outlineStyle ].join( ' ' ); } );
		equal( ring, true, 'the chip ring from the keyboard' );
		await page.context().close();
	} );
	await check( 'AC-3 in Arabic the chips start at the inline start and nothing runs off the phone sheet', async () => {
		const page = await open( 'phone', { rtl: true, product: OPTIONS, hasTouch: true, isMobile: 'chromium' === engine } );
		await press( page, 'tap' );
		page.answer( 200 );
		await page.waitForSelector( 'dialog.mizzey-look .mizzey-look__product', { state: 'attached', timeout: 5000 } );
		await settle( page );
		const got = await page.evaluate( () => {
			const panel = document.querySelector( 'dialog.mizzey-look .mizzey-overlay__panel' ).getBoundingClientRect();
			const chips = [ ...document.querySelectorAll( 'dialog.mizzey-look .mizzey-buy__option' ) ].map( ( o ) => o.getBoundingClientRect() );
			return { first: panel.right - chips[ 0 ].right, inside: chips.every( ( r ) => r.left >= panel.left + 15 && r.right <= panel.right - 15 ) };
		} );
		near( got.first, 16, 'the first chip from the inline start' );
		equal( got.inside, true, 'every chip inside the sheet' );
		await page.context().close();
	} );

	await check( 'AC-1 a screen with no hover shows the control on every card once the browser is idle, and a tap opens the panel; the panel script comes with the tap (K-6)', async () => {
		const page = await open( 'phone', { hasTouch: true, isMobile: 'chromium' === engine } );
		await page.waitForFunction( () => 2 === document.querySelectorAll( '.mizzey-look-open.is-shown' ).length, null, { timeout: 3000 } );
		const script = '/mizzey-site/src/Storefront/quick-look/look.js';
		equal( [ page.asked.includes( '/mizzey-site/src/Storefront/quick-look/look.css' ), page.asked.includes( script ) ], [ true, false ], 'the stylesheet and the script before the tap' );
		await press( page, 'tap' );
		equal( page.asked.includes( script ), true, 'the script after the tap' );
		await page.context().close();
	} );
	await check( 'AC-8 from the keyboard the close control holds the focus, with its ring', async () => {
		const page = await open( 'desktop' );
		await page.keyboard.press( 'Tab' );
		await page.waitForSelector( '.mizzey-look-open.is-shown' );
		await page.keyboard.press( 'Tab' );
		if ( ! await page.evaluate( () => document.activeElement.matches( '.mizzey-look-open' ) ) ) {
			await page.focus( '.mizzey-look-open.is-shown' );
		}
		await page.keyboard.press( 'Enter' );
		await page.waitForSelector( 'dialog.mizzey-look[open]' );
		const ring = await page.evaluate( () => ( { on: document.activeElement.matches( '.mizzey-look__close' ), width: getComputedStyle( document.activeElement ).outlineWidth } ) );
		equal( ring, { on: true, width: '2px' }, 'the focus' );
		await page.context().close();
	} );
	await check( 'AC-8 with reduced motion the panel and the skeleton stand still', async () => {
		const page = await open( 'desktop', { reducedMotion: 'reduce' } );
		await press( page );
		// The completed state without travel, scale or spring: at most the theme's short fade, and no pulse.
		const moving = await page.evaluate( () => document.getAnimations().filter( ( a ) => a.effect && a.effect.getKeyframes().some( ( k ) => k.transform && 'none' !== k.transform || k.opacity && /pulse/.test( a.animationName ) ) ).map( ( a ) => a.animationName ) );
		equal( moving, [], 'animations that travel, scale or pulse' );
		await page.context().close();
	} );
	await check( 'AC-10 an answer of 429 says the product could not be loaded, with another try', async () => {
		const page = await open( 'desktop' );
		await press( page );
		page.answer( 429 );
		await page.waitForSelector( 'dialog.mizzey-look [role="alert"]' );
		equal( await page.textContent( 'dialog.mizzey-look [role="alert"]' ), 'This product could not be loaded.', 'the words' );
		equal( await page.isVisible( 'dialog.mizzey-look .mizzey-look__close' ), true, 'the close control stays' );
		await page.context().close();
	} );

	// The panel open on the first card, with its product, at rest.
	const ready = async ( form = 'desktop', options = {} ) => {
		const page = await open( form, options );
		await press( page, options.hasTouch ? 'tap' : 'mouse' );
		page.answer( 200 );
		await page.waitForSelector( 'dialog.mizzey-look .mizzey-look__product' );
		await settle( page );
		return page;
	};
	const shut = ( page ) => page.waitForFunction( () => ! document.querySelector( 'dialog.mizzey-look' ).open, null, { timeout: 3000 } );
	await check( `AC-8 Escape closes it on the theme's way out (0.24 s, ease in), and the focus goes back to the control`, async () => {
		const page = await ready();
		await page.keyboard.press( 'Escape' );
		const out = await page.evaluate( () => {
			const d = document.querySelector( 'dialog.mizzey-look' );
			const css = getComputedStyle( d.querySelector( '.mizzey-overlay__panel' ) );
			return { closing: d.classList.contains( 'is-closing' ), duration: css.animationDuration, easing: css.animationTimingFunction };
		} );
		equal( out, { closing: true, duration: '0.24s', easing: 'cubic-bezier(0.3, 0, 1, 1)' }, 'the way out' );
		await shut( page );
		// The dialog's close event comes a moment after it closes.
		await page.waitForFunction( () => document.activeElement.matches( '.mizzey-look-open' ), null, { timeout: 1000 } ).catch( () => {} );
		equal( await page.evaluate( () => document.activeElement.matches( '[data-product-id="7"] .mizzey-look-open' ) ), true, 'the focus is back on the control' );
		await page.context().close();
	} );
	await check( `AC-8 a press on the scrim closes it, and the scrim is the board's light one`, async () => {
		const page = await ready();
		equal( await page.evaluate( () => getComputedStyle( document.querySelector( 'dialog.mizzey-look' ), '::backdrop' ).backgroundColor ), 'rgba(16, 24, 48, 0.24)', 'the scrim' );
		await page.mouse.click( 400, 450 );
		await shut( page );
		await page.context().close();
	} );
	await check( `AC-8 the browser's Back closes it, and the page stays where it was`, async () => {
		const page = await ready();
		const at = page.url();
		await page.waitForFunction( () => history.length > 1, null, { timeout: 3000 } );
		await page.goBack();
		await shut( page );
		equal( page.url(), at, 'the address' );
		await page.context().close();
	} );
	for ( const form of [ 'desktop', 'phone' ] ) {
		await check( `${ form } AC-2 in Arabic the head mirrors: the title 24 from the start, the close control ${ 'phone' === form ? 12 : 32 } from the end`, async () => {
			const page = await ready( form, { rtl: true, ...( 'phone' === form ? { hasTouch: true, isMobile: 'chromium' === engine } : {} ) } );
			const head = await page.evaluate( () => {
				const panel = document.querySelector( 'dialog.mizzey-look .mizzey-overlay__panel' ).getBoundingClientRect();
				const title = document.querySelector( 'dialog.mizzey-look .mizzey-overlay__title' ).getBoundingClientRect();
				const close = document.querySelector( 'dialog.mizzey-look .mizzey-look__close' ).getBoundingClientRect();
				return { title: panel.right - title.right, close: close.left - panel.left };
			} );
			near( head.title, 24, 'the title from the inline start' );
			near( head.close, 'phone' === form ? 12 : 32, 'the close control from the inline end' );
			await page.context().close();
		} );
	}

	await browser.close();
	console.log( failures.length ? `FAIL: ${ failures.length } check(s)` : 'PASS' );
	process.exitCode = failures.length ? 1 : 0;
} )();
