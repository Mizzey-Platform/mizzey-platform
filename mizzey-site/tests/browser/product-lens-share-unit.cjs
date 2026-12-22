/**
 * Database-free checks of the magnifier over the product page's photo (PDP-01; specs/055 FR-004) and of what sharing a
 * product sends (PDP-21; specs/055 AC-5), 22 December 2026. The gallery, the zoom window and the share list are
 * ProductBuy's and ProductPage's own markup, made by the PHP command line with the site's compiled Arabic; view.js,
 * lens.js, zoom.js and the stylesheets are the real ones, served by Playwright's request routing on a made-up address.
 * Quick Look's lens is the same file, checked in its two looks by quick-look-unit.cjs.
 * The Interactivity API runtime is WordPress's own, from MIZZEY_WP_PATH or app/wp in a folder above the repository.
 * Run: node mizzey-site/tests/browser/product-lens-share-unit.cjs [chromium|webkit]
 * LENS_ONLY=<words> runs the checks whose name holds them. LENS_SHOTS=<folder> also saves the lens at 1280, with the
 * small cursor drawn beside the page (a cursor is not in a screenshot).
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, REPO } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const MODULE = path.join( 'wp-includes', 'js', 'dist', 'script-modules', 'interactivity', 'index.js' );
const above = ( dir ) => ( dir === path.dirname( dir ) ? [] : [ path.join( dir, 'app', 'wp', MODULE ), ...above( path.dirname( dir ) ) ] );
const RUNTIME = [ process.env.MIZZEY_WP_PATH && path.join( process.env.MIZZEY_WP_PATH, MODULE ), ...above( REPO ) ].find( ( file ) => file && fs.existsSync( file ) );
const CSS = [ 'mizzey-theme/assets/css/fonts.css', 'mizzey-theme/assets/css/tokens.css', 'mizzey-theme/assets/css/base.css', 'mizzey-theme/assets/css/components.css', 'mizzey-site/src/Storefront/product/buy/style.css' ];
const NAME = 'Oat & Honey "Classic" Soap';
const LINK = ORIGIN + '/product/soap/';

// Three photos and a video; photo 3 fails (its file is missing).
const PHP = `<?php
namespace {
$GLOBALS['mizzey_preview_locale'] = $argv[2];
require $argv[1] . '/mizzey-theme/tests/wp-shim.php';
class WC_Product { public function get_id() { return 7; } public function get_name() { return $GLOBALS['argv'][3]; } public function get_image_id() { return 1; } }
function esc_html__($t, $d = '') { return esc_html(__($t, $d)); }
function _x($t, $c, $d = '') { return __($t, $d); }
function is_rtl() { return 'ar' === $GLOBALS['argv'][2]; }
function wp_strip_all_tags($t) { return strip_tags($t); }
function get_permalink($i) { return '${ LINK }'; }
function get_post_meta(...$a) { return ''; }
function esc_url_raw($u) { return $u; }
function rest_url($p) { return '${ ORIGIN }/wp-json/' . $p; }
function plugins_url($p, $f) { return '${ ORIGIN }/mizzey-site/src/Storefront/' . $p; }
function add_query_arg($k, $v, $u) { return $u . '?' . $k . '=' . $v; }
function wp_get_attachment_image_url($i, $s) { return '${ ORIGIN }/full-' . $i . '.svg'; }
function wp_get_attachment_image($i, $s, $icon = false, $attr = []) { $o = ''; foreach ($attr as $k => $v) { $o .= ' ' . $k . '="' . esc_attr($v) . '"'; } return '<img width="800" height="800" src="/photo-' . $i . '.svg"' . $o . '>'; }
require $argv[1] . '/mizzey-theme/inc/icons.php';
require $argv[1] . '/mizzey-theme/inc/components.php';
spl_autoload_register(static function ($c) { $f = $GLOBALS['argv'][1] . '/mizzey-site/src/' . str_replace('\\\\', '/', substr($c, 11)) . '.php'; if (is_file($f)) { require $f; } });
$buy = 'MizzeySite\\\\Storefront\\\\ProductBuy';
$own = static fn ($m, ...$a) => (new ReflectionMethod($buy, $m))->invoke(null, ...$a);
$p = new WC_Product();
$share = MizzeySite\\Storefront\\ProductPage::share($p);
echo json_encode(['gallery' => $buy::gallery($p, [1, 2, 3], [0, 1, 2], ['kind' => 'file', 'src' => '${ ORIGIN }/film.mp4']), 'zoom' => $own('zoom', [1, 2, 3]), 'dialog' => $own('share', $p, ['share' => $share]), 'share' => $share, 'buy' => $buy::actions(['variable' => false, 'out' => false, 'stock' => ['state' => 'in', 'max' => 99]]), 'state' => $buy::script()]);
}
`;
const file = path.join( fs.mkdtempSync( path.join( require( 'node:os' ).tmpdir(), 'mizzey-lens-' ) ), 'product.php' );
fs.writeFileSync( file, PHP );
const made = {};
const product = ( locale, name = NAME ) => ( made[ locale + name ] = made[ locale + name ] || JSON.parse( execFileSync( 'php', [ file, REPO, locale, name ], { encoding: 'utf8' } ) ) );

const picture = ( hue, size ) => `<svg xmlns="http://www.w3.org/2000/svg" width="${ size }" height="${ size }" viewBox="0 0 80 80"><rect width="80" height="80" fill="hsl(${ hue } 60% 92%)"/><rect x="22" y="14" width="36" height="54" rx="6" fill="hsl(${ hue } 45% 60%)"/><rect x="26" y="30" width="28" height="22" rx="2" fill="#fff"/>${ [ 34, 38, 42, 46 ].map( ( y ) => `<text x="28" y="${ y }" font-size="3">Oat and honey ${ y }</text>` ).join( '' ) }</svg>`;
const CONTEXT = { variable: false, attributes: [], variations: [], chosen: {}, sets: { '': [ 0, 1, 2 ] }, set: '', index: 0, qty: 1, max: 99, busy: false, simple: { price: 'EGP 120', old: '', save: '', saving: '', state: 'in', max: 99 }, from: '', zoom: 100 };
const escaped = ( value ) => JSON.stringify( value ).replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' );
const PAGE = ( rtl ) => {
	const p = product( rtl ? 'ar' : 'en' );
	return `<!doctype html><html lang="${ rtl ? 'ar' : 'en' }" dir="${ rtl ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><link rel="icon" href="data:,"><meta name="viewport" content="width=device-width, initial-scale=1">${ CSS.map( ( f ) => `<link rel="stylesheet" href="/${ f }">` ).join( '' ) }
<script type="importmap">{"imports":{"@wordpress/interactivity":"/interactivity.js","mizzey-theme/stepper":"/nothing.js","mizzey-theme/toast":"/nothing.js"}}</script>
<script type="application/json" id="wp-script-module-data-@wordpress/interactivity">${ JSON.stringify( { state: { 'mizzey/buy': p.state } } ) }</script></head>
<body style="margin:0"><main style="max-inline-size:1200px;margin-inline:auto;padding:24px"><div class="mizzey-buy" data-product-id="7" data-wp-interactive="mizzey/buy" data-wp-context="${ escaped( CONTEXT ) }" data-wp-init="callbacks.init">
${ p.gallery }<div class="mizzey-buy__summary"><h1 class="mizzey-buy__name" dir="ltr">${ NAME.replace( '&', '&amp;' ) }</h1><button type="button" class="mizzey-buy__more" hidden></button><div class="mizzey-buy__prices"><span class="mizzey-buy__price">EGP 120</span><s class="mizzey-buy__old" hidden></s><span class="mizzey-buy__save" hidden></span></div>
<p class="mizzey-buy__saving" hidden><strong class="mizzey-buy__saving-amount"></strong></p><form class="mizzey-buy__form">${ p.buy }</form>
<button type="button" class="mizzey-buy__share" aria-haspopup="dialog" data-wp-on--click="actions.share">Share</button></div>${ p.zoom }${ p.dialog }</div><div style="block-size:1200px"></div></main>
<script type="module">import '/mizzey-theme/assets/js/ui.js'; import '/mizzey-site/src/Storefront/product/buy/view.js';</script></body></html>`;
};

// LENS_MUTATE=<file.cjs>: a module of { '/served/path': ( text ) => changed text }, to prove that a check fails when the
// code it guards is broken.
const MUTATE = process.env.LENS_MUTATE ? require( path.resolve( process.env.LENS_MUTATE ) ) : {};

const equal = ( got, want, what ) => {
	if ( JSON.stringify( got ) !== JSON.stringify( want ) ) {
		throw new Error( `${ what }: ${ JSON.stringify( got ) } instead of ${ JSON.stringify( want ) }` );
	}
};

( async () => {
	const engine = process.argv[ 2 ] || 'chromium';
	const loaded = loadPlaywright();
	if ( ! RUNTIME || ! loaded || ! fs.existsSync( loaded.pw[ engine ].executablePath() ) ) {
		console.log( `SKIP: ${ RUNTIME ? 'Playwright or ' + engine : 'the Interactivity API runtime (set MIZZEY_WP_PATH)' } was not found.` );
		return;
	}
	const browser = await loaded.pw[ engine ].launch( loaded.launch );
	const failures = [];
	const check = async ( name, body ) => {
		if ( process.env.LENS_ONLY && ! name.includes( process.env.LENS_ONLY ) ) {
			return;
		}
		const pages = [];
		try {
			await body( async ( given ) => {
				const page = await open( given );
				pages.push( page );
				return page;
			} );
			// Every check also asks for a clean console.
			equal( pages.flatMap( ( p ) => p.errors ), [], 'errors in the console' );
			console.log( `ok - ${ engine } ${ name }` );
		} catch ( error ) {
			failures.push( name );
			console.log( `not ok - ${ engine } ${ name }\n  ${ error.message.split( '\n' ).slice( 0, 3 ).join( '\n  ' ) }` );
		}
		await Promise.all( pages.map( ( p ) => p.context().close() ) );
	};
	const open = async ( { rtl = false, before, hold = {}, ...given } = {} ) => {
		const context = await browser.newContext( { viewport: { width: 1280, height: 900 }, ...given } );
		const page = await context.newPage();
		page.setDefaultTimeout( 8000 );
		page.errors = [];
		page.asked = [];
		page.on( 'request', ( r ) => page.asked.push( new URL( r.url() ).pathname ) );
		page.on( 'pageerror', ( e ) => page.errors.push( e.message ) );
		// The photo that fails on purpose is the browser's own line, not the page's.
		page.on( 'console', ( m ) => 'error' === m.type() && ! /photo-3|404|Failed to load resource/.test( m.text() + m.location().url ) && page.errors.push( m.text() ) );
		if ( before ) {
			await page.addInitScript( before );
		}
		await page.route( ORIGIN + '/**', async ( route ) => {
			const at = new URL( route.request().url() ).pathname;
			await hold[ at ];
			const photo = at.match( /^\/(photo|full)-([12])\.svg$/ );
			if ( photo ) {
				return route.fulfill( { contentType: 'image/svg+xml', body: picture( '1' === photo[ 2 ] ? 35 : 200, 'full' === photo[ 1 ] ? 1600 : 800 ) } );
			}
			if ( '/interactivity.js' === at ) {
				return route.fulfill( { contentType: 'text/javascript', body: fs.readFileSync( RUNTIME ) } );
			}
			if ( '/nothing.js' === at ) {
				return route.fulfill( { contentType: 'text/javascript', body: 'export const show = () => {}; export default {};' } );
			}
			if ( '/product/soap/' === at ) {
				return route.fulfill( { contentType: 'text/html; charset=utf-8', body: PAGE( rtl ) } );
			}
			const served = path.join( REPO, at );
			if ( MUTATE[ at ] ) {
				const text = fs.readFileSync( served, 'utf8' );
				const now = MUTATE[ at ]( text );
				if ( now === text ) {
					throw new Error( 'the change did not apply to ' + at );
				}
				return route.fulfill( { contentType: '.css' === path.extname( at ) ? 'text/css' : 'text/javascript', body: now } );
			}
			const type = { '.css': 'text/css', '.js': 'text/javascript', '.woff2': 'font/woff2' }[ path.extname( served ) ];
			return type && fs.existsSync( served ) ? route.fulfill( { contentType: type, body: fs.readFileSync( served ) } ) : route.fulfill( { status: 404, body: '' } );
		} );
		await page.goto( LINK );
		await page.waitForSelector( '.mizzey-gallery__slide.is-current.is-loaded' );
		await page.evaluate( () => document.fonts.ready );
		return page;
	};
	const settle = ( page ) => page.evaluate( () => Promise.all( document.getAnimations().filter( ( a ) => a.effect.getTiming().iterations !== Infinity ).map( ( a ) => a.finished.then( () => {}, () => {} ) ) ).then( () => {} ) );
	const spot = ( page, s = '.mizzey-gallery__slide.is-current .mizzey-gallery__image' ) => page.evaluate( ( q ) => {
		const r = document.querySelector( q ).getBoundingClientRect();
		return { x: Math.round( r.x + r.width / 2 ), y: Math.round( r.y + r.height / 2 ), left: r.x, top: r.y, w: r.width, h: r.height };
	}, s );
	/** What a customer sees over the photo: the glass or not, and the cursor the photo gives. */
	const seen = ( page ) => page.evaluate( () => {
		const box = document.querySelector( '.mizzey-lens' );
		const cursor = getComputedStyle( document.querySelector( '.mizzey-gallery__slides' ) ).cursor;
		return { on: !! box && box.checkVisibility( { opacityProperty: true } ), cursor: 'none' === cursor ? 'none' : cursor.startsWith( 'url(' ) ? 'small' : cursor };
	} );
	const shows = ( page, on, what ) => page.waitForFunction( ( want ) => want === !! document.querySelector( '.mizzey-lens.is-on' ), on, { timeout: 3000 } ).catch( () => {
		throw new Error( what );
	} );
	const over = async ( page ) => {
		const at = await spot( page );
		await page.mouse.move( at.x - 60, at.y - 40 );
		await page.mouse.move( at.x, at.y );
		await shows( page, true, 'no lens under the mouse' );
		await settle( page );
		return at;
	};
	const ON = { on: true, cursor: 'none' };
	const OFF = { on: false, cursor: 'small' };

	for ( const rtl of [ false, true ] ) {
		const lang = rtl ? 'ar' : 'en';
		await check( `PDP-01 ${ lang } a mouse over the photo: a round glass of 160 at twice the photo's size, the part under the mouse in its middle, in place of the cursor`, async ( open ) => {
			const page = await open( { rtl } );
			equal( ( await seen( page ) ).on, false, 'a lens before the mouse comes' );
			equal( page.asked.some( ( u ) => u.includes( 'lens' ) ), false, 'the magnifier asked for before a mouse comes' );
			const at = await over( page );
			const read = () => page.evaluate( () => {
				const box = document.querySelector( '.mizzey-lens' );
				const glass = box.querySelector( '.mizzey-lens__glass' );
				const css = getComputedStyle( glass );
				const r = glass.getBoundingClientRect();
				const tail = getComputedStyle( box.querySelector( '.mizzey-lens__handle' ) );
				return { box: [ r.x + r.width / 2, r.y + r.height / 2, r.width, r.height ].map( Math.round ), size: css.backgroundSize.split( ' ' ).map( ( v ) => Math.round( parseFloat( v ) ) ), part: css.backgroundPosition.split( ' ' ).map( ( v ) => Math.round( parseFloat( v ) ) ), full: css.backgroundImage.includes( '/full-1.svg' ), round: parseFloat( css.borderRadius ) >= 80, turned: tail.rotate, hidden: box.getAttribute( 'aria-hidden' ), takes: getComputedStyle( box ).pointerEvents };
			} );
			const want = ( x, y ) => ( { box: [ x, y, 160, 160 ].map( Math.round ), size: [ at.w * 2, at.h * 2 ].map( Math.round ), part: [ 80 - ( x - at.left ) * 2, 80 - ( y - at.top ) * 2 ].map( Math.round ), full: true, round: true, turned: rtl ? '45deg' : '-45deg', hidden: 'true', takes: 'none' } );
			equal( await read(), want( at.x, at.y ), 'the lens' );
			equal( await seen( page ), ON, 'the glass and no cursor' );
			await page.mouse.move( Math.round( at.x + 90 ), Math.round( at.y + 70 ) );
			equal( await read(), want( Math.round( at.x + 90 ), Math.round( at.y + 70 ) ), 'the lens follows' );
			// The stage's empty edge beside the photo, then off the stage.
			await page.mouse.move( at.left - 12, at.y );
			await settle( page );
			equal( await seen( page ), OFF, 'beside the photo' );
			await page.mouse.move( 2, 2 );
			await settle( page );
			equal( await seen( page ), OFF, 'off the photo' );
		} );
		await check( `PDP-01 ${ lang } the small cursor is the same glass, 32 with a plus, its hot spot in the glass, zoom-in behind it`, async ( open ) => {
			const page = await open( { rtl } );
			const at = await spot( page );
			await page.mouse.move( at.left - 12, at.y );
			await page.waitForFunction( () => getComputedStyle( document.querySelector( '.mizzey-gallery__slides' ) ).cursor.startsWith( 'url(' ), null, { timeout: 3000 } );
			const got = await page.evaluate( () => {
				const cursor = getComputedStyle( document.querySelector( '.mizzey-gallery__slides' ) ).cursor;
				const css = getComputedStyle( document.documentElement );
				const svg = decodeURIComponent( cursor.match( /svg\+xml,(.*?)"\)/ )[ 1 ] );
				return { rest: cursor.slice( cursor.indexOf( '")' ) + 2 ).trim(), 32: svg.includes( 'width="32" height="32"' ), plus: svg.includes( 'M13 9v8M9 13h8' ), mirrored: svg.includes( 'matrix(-1' ), colours: [ 'primary', 'accent', 'surface' ].every( ( role ) => svg.includes( css.getPropertyValue( '--mizzey-color-role-' + role ).trim() ) ) };
			} );
			equal( got, { rest: `${ rtl ? 19 : 13 } 13, zoom-in`, 32: true, plus: true, mirrored: rtl, colours: true }, 'the small cursor' );
		} );
	}

	await check( 'PDP-01 a press on the photo under the glass opens the zoom window as before; the glass is gone while it is open and comes back after', async ( open ) => {
		const page = await open();
		const at = await over( page );
		await page.mouse.click( at.x, at.y );
		await page.waitForSelector( 'dialog.mizzey-zoom[open]' );
		await shows( page, false, 'the lens stays under the zoom window' );
		await page.waitForFunction( () => document.querySelector( '.mizzey-zoom__image' ).getAttribute( 'src' ).includes( 'full-1' ), null, { timeout: 3000 } );
		await page.mouse.move( at.x + 5, at.y + 5 );
		await settle( page );
		equal( ( await seen( page ) ).on, false, 'the lens while the zoom window is open' );
		await page.keyboard.press( 'Escape' );
		await page.waitForSelector( 'dialog.mizzey-zoom', { state: 'hidden' } );
		await page.mouse.move( at.x, at.y );
		await shows( page, true, 'no lens once the zoom window closed' );
	} );

	await check( 'PDP-01 no glass over the arrows, the zoom button, the counter, or the photo while Share is open', async ( open ) => {
		const page = await open();
		const at = await over( page );
		for ( const s of [ '.mizzey-gallery__stage .mizzey-gallery__arrow--next', '.mizzey-gallery__zoom', '.mizzey-gallery-counter' ] ) {
			await page.mouse.move( at.x, at.y );
			await shows( page, true, 'no lens before ' + s );
			// Moved onto the photo itself: beside it the glass has no photo to show anyway.
			await page.evaluate( ( [ q, x, y ] ) => {
				const control = document.querySelector( q );
				const r = control.getBoundingClientRect();
				control.style.translate = `${ x - r.x - r.width / 2 }px ${ y - r.y - r.height / 2 }px`;
			}, [ s, at.x + 70, at.y ] );
			await settle( page );
			await page.mouse.move( at.x + 70, at.y );
			await settle( page );
			equal( ( await seen( page ) ).on, false, 'the lens over ' + s );
		}
		await page.click( '.mizzey-buy__share' );
		await page.waitForSelector( 'dialog.mizzey-share[open]' );
		await page.mouse.move( at.x, at.y );
		await page.waitForTimeout( 200 );
		equal( ( await seen( page ) ).on, false, 'the lens while Share is open' );
	} );

	await check( 'PDP-01 another photo shown under a resting mouse is the one in the glass; a failed photo and the video show none', async ( open ) => {
		const page = await open();
		await over( page );
		const go = ( n ) => page.evaluate( ( i ) => document.querySelectorAll( '.mizzey-gallery__thumb' )[ i ].click(), n );
		await go( 1 );
		await page.waitForFunction( () => document.querySelector( '.mizzey-lens.is-on .mizzey-lens__glass' )?.style.backgroundImage.includes( 'full-2' ), null, { timeout: 3000 } ).catch( () => {
			throw new Error( 'the second photo is not in the lens' );
		} );
		await go( 2 );
		await page.waitForSelector( '.mizzey-gallery__slide.is-current[data-failed]', { state: 'attached', timeout: 3000 } );
		await shows( page, false, 'a lens on a failed photo' );
		await go( 0 );
		await shows( page, true, 'no lens back on the first photo' );
		await go( 3 );
		await shows( page, false, 'a lens on the video' );
		equal( ( await seen( page ) ).cursor === 'small', false, 'the small glass on the video' );
	} );

	await check( 'PDP-01 no glass before the full picture has come: the small cursor, then the glass under the resting mouse', async ( open ) => {
		let come;
		const page = await open( { hold: { '/full-1.svg': new Promise( ( done ) => ( come = done ) ) } } );
		const at = await spot( page );
		await page.mouse.move( at.x, at.y );
		await page.mouse.move( at.x + 1, at.y );
		await page.waitForSelector( '.mizzey-lens', { state: 'attached' } );
		await page.waitForTimeout( 200 );
		equal( await seen( page ), OFF, 'before the picture came' );
		come();
		await shows( page, true, 'no lens once the picture came' );
		equal( ( await seen( page ) ).cursor, 'none', 'the cursor under the glass' );
	} );

	await check( 'PDP-01 a mouse gone before the magnifier came leaves no glass behind', async ( open ) => {
		let come;
		const page = await open( { hold: { '/mizzey-site/src/Storefront/product/buy/lens.js': new Promise( ( done ) => ( come = done ) ) } } );
		const at = await spot( page );
		await page.mouse.move( at.x, at.y );
		await page.mouse.move( 2, 2 );
		come();
		await page.waitForSelector( '.mizzey-lens', { state: 'attached' } );
		await page.waitForTimeout( 300 );
		equal( ( await seen( page ) ).on, false, 'the lens' );
	} );

	await check( 'PDP-01 under reduced motion the glass is simply there', async ( open ) => {
		for ( const reducedMotion of [ 'reduce', 'no-preference' ] ) {
			const page = await open( { reducedMotion } );
			await over( page );
			const moves = await page.evaluate( () => getComputedStyle( document.querySelector( '.mizzey-lens' ) ).transitionDuration.split( ',' ).some( ( t ) => parseFloat( t ) > 0 ) );
			equal( moves, 'reduce' !== reducedMotion, `easing with ${ reducedMotion }` );
		}
	} );

	await check( 'PDP-01 on touch nothing: no glass, and its files are never asked for', async ( open ) => {
		const page = await open( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: 'chromium' === engine } );
		const at = await spot( page );
		// A finger drawn over the photo, and the mouse a phone's browser makes up for it.
		await page.evaluate( ( { x, y } ) => [ 'touch', 'mouse' ].forEach( ( pointerType ) => document.elementFromPoint( x, y ).dispatchEvent( new PointerEvent( 'pointermove', { pointerType, clientX: x, clientY: y, bubbles: true } ) ) ), at );
		await page.touchscreen.tap( at.x, at.y );
		await page.waitForSelector( 'dialog.mizzey-zoom[open]' );
		await page.waitForTimeout( 200 );
		equal( [ await page.locator( '.mizzey-lens' ).count(), page.asked.filter( ( u ) => u.includes( 'lens' ) ) ], [ 0, [] ], 'the magnifier on touch' );
	} );

	// Share. The sentences as they are sent; the marks around the name keep a Latin name whole in the Arabic sentence.
	const SAID = { en: `Found this on Mizzey: ${ NAME }`, ar: `وجدت هذا على ميزي: \u200E${ NAME }\u200E` };
	const clipboard = `Object.defineProperty( navigator, 'clipboard', { configurable: true, value: { writeText: ( t ) => { window.copied = t; return window.refuse ? Promise.reject( new Error( 'no' ) ) : Promise.resolve(); } } } );`;
	for ( const lang of [ 'en', 'ar' ] ) {
		await check( `PDP-21 AC-5 ${ lang } the sentence goes before the link on WhatsApp, X and email; Facebook takes the link only`, async ( open ) => {
			const page = await open( { rtl: 'ar' === lang } );
			const links = await page.$$eval( 'dialog.mizzey-share a.mizzey-share__item', ( all ) => all.map( ( a ) => a.href ) );
			equal( links.length, 4, 'the ways to share' );
			const [ whatsapp, facebook, x ] = links.map( ( l ) => Object.fromEntries( new URL( l ).searchParams ) );
			equal( whatsapp, { text: `${ SAID[ lang ] }\n${ LINK }` }, 'WhatsApp' );
			equal( facebook, { u: LINK }, 'Facebook' );
			equal( x, { url: LINK, text: SAID[ lang ] }, 'X' );
			const mail = Object.fromEntries( links[ 3 ].slice( 'mailto:?'.length ).split( '&' ).map( ( part ) => part.split( '=' ).map( decodeURIComponent ) ) );
			equal( mail, { subject: SAID[ lang ], body: `${ SAID[ lang ] }\r\n\r\n${ LINK }` }, 'the email' );
			equal( await page.getAttribute( 'dialog.mizzey-share a[href^="mailto:"]', 'target' ), null, 'the email opens no window' );
		} );
		await check( `PDP-21 AC-5 ${ lang } Copy link copies the sentence, a new line and the link, and says so only when it was copied`, async ( open ) => {
			const words = product( lang ).state.words;
			for ( const how of [ 'copied', 'refused', 'missing' ] ) {
				const page = await open( { rtl: 'ar' === lang, before: 'missing' === how ? "Object.defineProperty( navigator, 'clipboard', { value: undefined } );" : clipboard + ( 'refused' === how ? 'window.refuse = true;' : '' ) } );
				await page.click( '.mizzey-buy__share' );
				await page.click( '.mizzey-share__copy' );
				await page.waitForFunction( ( w ) => w !== document.querySelector( '.mizzey-share__copy-label' ).textContent, words.copy, { timeout: 1500 } );
				equal( await page.textContent( '.mizzey-share__copy-label' ), 'copied' === how ? words.copied : words.uncopied, how );
				if ( 'copied' === how ) {
					equal( await page.evaluate( () => window.copied ), `${ SAID[ lang ] }\n${ LINK }`, 'what was copied' );
				}
				await page.waitForFunction( ( w ) => w === document.querySelector( '.mizzey-share__copy-label' ).textContent, words.copy, { timeout: 4000 } );
			}
		} );
	}
	await check( 'PDP-21 AC-5 an Arabic name in the English sentence, and in the Arabic one, keeps its order', async () => {
		equal( product( 'en', 'صابون' ).share.text, 'Found this on Mizzey: \u200Fصابون\u200F', 'in English' );
		equal( product( 'ar', 'صابون' ).share.text, 'وجدت هذا على ميزي: صابون', 'in Arabic' );
	} );
	await check( 'PDP-21 AC-5 a very long Arabic name keeps the email link short enough for Windows, whole in the letter', async () => {
		const name = 'كريم مرطب للبشرة الجافة '.repeat( 9 ).slice( 0, 200 ).trim();
		const mail = product( 'ar', name ).share.links.email;
		// 2,048 is the limit; a real Arabic address takes up to 400 of it, this made-up one 40.
		equal( mail.length < 1690, true, `the email link is ${ mail.length } long, its length` );
		equal( decodeURIComponent( mail.split( '&body=' )[ 1 ] ).includes( name ), true, 'the whole name in the letter' );
	} );
	await check( 'PDP-21 AC-5 a phone\'s share sheet gets the name, the sentence and the link, the link once', async ( open ) => {
		const page = await open( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: 'chromium' === engine, before: "Object.defineProperty( navigator, 'share', { configurable: true, value: ( d ) => { window.shared = d; return Promise.resolve(); } } );" } );
		await page.click( '.mizzey-buy__share' );
		equal( await page.evaluate( () => window.shared ), { title: NAME, text: SAID.en, url: LINK }, 'the share sheet' );
	} );

	if ( process.env.LENS_SHOTS ) {
		for ( const rtl of [ false, true ] ) {
			const page = await open( { rtl } );
			const at = await over( page );
			await page.mouse.move( at.x + 20, at.y + 20 );
			await settle( page );
			await page.screenshot( { path: path.join( process.env.LENS_SHOTS, `lens-${ rtl ? 'rtl' : 'ltr' }.png` ) } );
			await page.mouse.move( at.left - 12, at.y );
			await page.evaluate( () => {
				const src = getComputedStyle( document.querySelector( '.mizzey-gallery__slides' ) ).cursor.match( /url\("(.*?)"\)/ )[ 1 ];
				const card = document.createElement( 'p' );
				card.style.cssText = 'display:flex;gap:24px;align-items:center;margin-block:24px';
				card.innerHTML = '<img width="32" height="32"><img width="160" height="160">';
				card.querySelectorAll( 'img' ).forEach( ( i ) => ( i.src = src ) );
				document.querySelector( '.mizzey-buy__summary' ).append( card );
			} );
			await page.waitForTimeout( 300 );
			await page.screenshot( { path: path.join( process.env.LENS_SHOTS, `cursor-${ rtl ? 'rtl' : 'ltr' }.png` ) } );
			await page.context().close();
		}
	}
	await browser.close();
	console.log( failures.length ? `FAIL: ${ failures.length } check(s)` : 'PASS' );
	process.exitCode = failures.length ? 1 : 0;
} )();
