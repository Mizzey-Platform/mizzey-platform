/**
 * Database-free checks of the tile for a picture that fails to load. The page boards C1-Product-Desktop,
 * C1-Product-Phone and C1-Cart-Desktop (19 December) give the rule: a failed picture takes the empty tile of
 * C1-Components "10. No picture" (the no-picture look a product with no photo already has, E7: the picture glyph on
 * the Tint), at the size and radius of the picture it stands for, and the same tile serves the product card, the
 * gallery and its thumbnails, the cart line, the mini cart and the order summary. C1-Photo-Reviews draws the review
 * photo and the viewer, which keeps the line "This photo could not be shown" under its tile. ui.js only marks the
 * failed picture and its frame (data-failed) and names it "Picture not available"; CSS draws the tile per place.
 * ui.js is loaded after the pictures have failed (the start sweep), then new content is put in place as in-place
 * navigation does (the capture listener). Served by Playwright's request routing on a made-up address.
 * Run: node mizzey-site/tests/browser/failed-picture-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, REPO, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const SITE = path.join( REPO, 'mizzey-site', 'src', 'Storefront' );
const UI = fs.readFileSync( path.join( THEME, 'assets', 'js', 'ui.js' ), 'utf8' );
const RUNTIME = ( () => {
	for ( let dir = REPO; dir !== path.dirname( dir ); dir = path.dirname( dir ) ) {
		const file = path.join( dir, 'app', 'wp', 'wp-includes', 'js', 'dist', 'script-modules', 'interactivity', 'index.min.js' );
		if ( fs.existsSync( file ) ) {
			return fs.readFileSync( file, 'utf8' );
		}
	}
	return null;
} )();
const CSS = [ 'tokens', 'base', 'components', 'cart-page', 'mini-cart', 'checkout-page' ].map( ( file ) => fs.readFileSync( path.join( THEME, 'assets', 'css', file + '.css' ), 'utf8' ) )
	.concat( [ [ 'blocks', 'product-card', 'style.css' ], [ 'product', 'buy', 'style.css' ], [ 'product', 'details', 'style.css' ] ].map( ( parts ) => fs.readFileSync( path.join( SITE, ...parts ), 'utf8' ) ) )
	.join( '\n' );
const GOOD = 'data:image/svg+xml,' + encodeURIComponent( '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="#263b73"/></svg>' );
const WORDS = {
	en: { pictureGone: 'Picture not available', photoGone: 'This photo could not be shown' },
	ar: { pictureGone: 'الصورة غير متاحة', photoGone: 'تعذّر عرض هذه الصورة' },
};
const STATE = ( lang ) => ( { pictureGone: WORDS[ lang ].pictureGone } );

const card = ( src ) => `<article class="mizzey-card" style="inline-size:240px"><div class="mizzey-card__well is-loaded"><span class="mizzey-card__loading" aria-hidden="true"></span>${ src ? `<img class="mizzey-card__image" src="${ src }" width="300" height="300" alt="Green powder">` : '<span class="mizzey-card__noimage"><svg width="32" height="32"></svg></span>' }</div><h3 class="mizzey-card__name"><a href="#">Green powder</a></h3></article>`;

const BODY = ( lang ) => `
<div id="cards" style="display:flex;gap:16px">${ card( '/broken/card.jpg' ) }${ card( GOOD ) }${ card( '' ) }</div>
<ul class="mizzey-cart__lines" style="inline-size:700px"><li class="mizzey-cart__line" data-key="a"><a class="mizzey-cart__tile" href="#" tabindex="-1" aria-hidden="true"><img class="mizzey-cart__image" src="/broken/cart.jpg" alt="" width="100" height="100"></a><div class="mizzey-cart__main"><a class="mizzey-cart__name" href="#">Green powder</a></div></li></ul>
<div class="mizzey-minicart__line"><a class="mizzey-minicart__tile" tabindex="-1" aria-hidden="true"><img id="mini" alt="" width="48" height="48" src="/broken/mini.jpg"><svg class="mizzey-icon" width="24" height="24"></svg></a></div>
<ul><li class="mizzey-checkout__line"><span class="mizzey-checkout__line-tile"><img class="mizzey-checkout__line-image" src="/broken/checkout.jpg" alt="" width="100" height="100"></span><span class="mizzey-checkout__line-text">Green powder</span></li></ul>
<div class="mizzey-gallery" style="inline-size:560px"><div class="mizzey-gallery__stage"><ul class="mizzey-gallery__slides">
<li class="mizzey-gallery__slide is-current is-loaded" data-index="0"><span class="mizzey-gallery__loading"></span><img class="mizzey-gallery__image" src="/broken/large.jpg" width="900" height="900" alt="Green powder"></li>
<li class="mizzey-gallery__slide" data-index="1"><span class="mizzey-gallery__loading"></span><img class="mizzey-gallery__image" data-src="/broken/later.jpg" width="900" height="900" alt="Green powder, back"></li>
</ul><button type="button" class="mizzey-gallery__zoom" aria-label="Zoom">Z</button></div>
<div class="mizzey-gallery__thumbs"><button type="button" class="mizzey-gallery__thumb" data-index="0" aria-label="Photo 1" aria-current="true"><img class="mizzey-gallery__thumb-image" src="/broken/thumb.jpg" alt="" width="100" height="100"></button></div></div>
<div class="mizzey-reviews__photos"><button type="button" class="mizzey-reviews__photo" data-index="0" aria-label="Photo 1 of 2, by Mona"><img src="/broken/review.jpg" alt="" width="100" height="100" loading="lazy"></button></div>
<dialog class="mizzey-photo-viewer"><div class="mizzey-photo-viewer__panel"><img class="mizzey-photo-viewer__img" src="" alt=""><p class="mizzey-photo-viewer__gone" aria-hidden="true">${ WORDS[ lang ].photoGone }</p><p class="mizzey-photo-viewer__label">1 of 2</p><button type="button" class="mizzey-photo-viewer__close" aria-label="Close photo">x</button><button type="button" class="mizzey-photo-viewer__step" aria-label="Next">&gt;</button></div></dialog>
<a id="banner" href="#" style="display:block;position:relative;inline-size:200px"><img src="/broken/banner.jpg" alt="Winter sale" width="200" height="80"></a>
<img id="loose" src="/broken/loose.jpg" alt="A loose picture" width="20" height="20">
<figure id="content" class="wp-block-image"><img src="/broken/content.jpg" alt="A content picture" width="20" height="20"></figure>
<div id="message" data-failed="That did not work. Please try again."></div>
<div id="later"></div>`;

const page = ( lang ) => `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><meta name="viewport" content="width=device-width"><style>${ CSS }</style>
<script type="importmap">{"imports":{"@wordpress/interactivity":"/wp-interactivity.js","mizzey-theme/overlay-motion":"/empty.js","mizzey-theme/stepper":"/empty.js","mizzey-theme/haptics":"/empty.js","mizzey-theme/toast":"/empty.js"}}</script>
<script type="application/json" id="wp-script-module-data-@wordpress/interactivity">${ JSON.stringify( { state: { 'mizzey/ui': STATE( lang ) } } ) }</script>
</head><body>${ BODY( lang ) }<script>addEventListener( 'load', () => { const s = document.createElement( 'script' ); s.type = 'module'; s.src = '/ui.js'; document.body.append( s ); } );</script></body></html>`;

const route = ( lang ) => ( request ) => {
	const asked = request.request();
	const url = new URL( asked.url() );
	if ( url.pathname === '/ui.js' || url.pathname === '/wp-interactivity.js' || url.pathname === '/empty.js' ) {
		return request.fulfill( { status: 200, contentType: 'text/javascript', body: url.pathname === '/ui.js' ? UI : ( url.pathname === '/empty.js' ? 'export default {};' : RUNTIME ) } );
	}
	if ( url.pathname.startsWith( '/broken/' ) ) {
		return request.fulfill( { status: 404, contentType: 'text/plain', body: 'gone' } );
	}
	return request.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: page( lang ) } );
};

/**
 * The tile a failed picture's frame paints (its ::before, the Tint, and its ::after, the glyph): their box, radius,
 * colours and the glyph's shape, the picture's name, and whether the broken picture itself is still painted.
 */
const tile = ( p, selector ) => p.evaluate( ( css ) => {
	const img = document.querySelector( css );
	const frame = img && img.parentElement;
	const before = frame && getComputedStyle( frame, '::before' );
	if ( ! frame || ! frame.hasAttribute( 'data-failed' ) || ! img.hasAttribute( 'data-failed' ) || 'none' === before.content ) {
		return null;
	}
	const after = getComputedStyle( frame, '::after' );
	const px = ( value ) => Math.round( parseFloat( value ) );
	const mask = 'none' !== after.maskImage && after.maskImage ? after.maskImage : after.webkitMaskImage;
	return {
		w: px( before.width ), h: px( before.height ), radius: before.borderStartStartRadius, bg: before.backgroundColor,
		color: after.backgroundColor, icon: px( after.width ), glyph: decodeURIComponent( mask || '' ).replace( /"/g, "'" ),
		label: img.getAttribute( 'aria-label' ), imgVisible: '0' !== getComputedStyle( img ).opacity,
		frameW: Math.round( frame.getBoundingClientRect().width ), frameH: Math.round( frame.getBoundingClientRect().height ),
		inside: 'absolute' !== before.position || [ before.marginTop, before.marginLeft ].every( ( m ) => parseFloat( m ) >= -0.5 ),
	};
}, selector );

/* The no-picture look already on the site (a product with no photo, a category with no picture): the image glyph of
   mizzey-theme/inc/icons.php, Indigo 300, on the Tint (Indigo 50). */
const ICONS = fs.readFileSync( path.join( THEME, 'inc', 'icons.php' ), 'utf8' );
const SHAPE = ( ( m ) => ( m[ 1 ] + m[ 2 ] ).replace( /"/g, "'" ) )( ICONS.match( /'image'\s*=>\s*'([^']*)'\s*\.\s*'([^']*)'/ ) );
const TINT = 'rgb(238, 241, 250)';
const GLYPH = 'rgb(123, 132, 160)';
const looks = ( t ) => {
	assert.ok( t, 'no tile' );
	assert.deepEqual( [ t.bg, t.color ], [ TINT, GLYPH ], 'the no-picture colours' );
	assert.ok( t.glyph.includes( SHAPE ) && t.glyph.includes( "stroke-width='2'" ), 'the no-picture glyph at its stroke: ' + t.glyph.slice( 0, 80 ) );
	assert.equal( t.imgVisible, false, 'the broken picture is still painted' );
	assert.ok( t.inside, 'the tile leaves its frame' );
};

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded || ! RUNTIME ) {
		console.log( 'SKIP: Playwright or the Interactivity runtime was not found.' );
		return;
	}
	const failures = [];
	let engine = '';
	const check = async ( name, body ) => {
		name = engine + ': ' + name;
		try {
			await body();
			console.log( 'ok - ' + name );
		} catch ( error ) {
			failures.push( name );
			console.log( 'not ok - ' + name + '\n' + error.message );
		}
	};
	// Every check runs in Chromium and in WebKit (Safari's engine).
	for ( engine of [ 'chromium', 'webkit' ] ) {
	let browser = null;
	try {
		browser = await loaded.pw[ engine ].launch( loaded.launch );
	} catch ( error ) {
		failures.push( engine );
		console.log( 'not ok - ' + engine + ' did not start (' + error.message.split( '\n' )[ 0 ] + ')' );
		continue;
	}
	const open = async ( lang, width ) => {
		const p = await browser.newPage( { viewport: { width, height: 900 } } );
		await p.route( ORIGIN + '/**', route( lang ) );
		await p.goto( ORIGIN + '/' );
		await p.waitForFunction( () => document.querySelector( '#cards img[data-failed]' ), null, { timeout: 5000 } ).catch( () => {} );
		return p;
	};

	const en = await open( 'en', 1440 );

	await check( 'Components 10 and the page boards: the failed product card picture takes the no-picture tile, the whole well, radius 12, the 32 glyph', async () => {
		const t = await tile( en, '#cards .mizzey-card__image[src^="/broken"]' );
		looks( t );
		assert.deepEqual( [ t.w, t.h, t.radius, t.icon ], [ t.frameW, t.frameH, '12px', 32 ] );
	} );

	await check( 'Product-Desktop: nothing else moves; the failed card is as tall as the card whose picture loaded', async () => {
		const heights = await en.$$eval( '#cards .mizzey-card__well', ( wells ) => wells.map( ( w ) => Math.round( w.getBoundingClientRect().height ) ) );
		assert.equal( new Set( heights ).size, 1, 'well heights ' + heights );
	} );

	await check( 'Product-Phone E7: a product with no photo keeps its own no-image look, and a loaded picture gets no tile', async () => {
		assert.equal( await en.locator( '#cards [data-failed]' ).count(), 2, 'only the failed picture and its well are marked' );
		assert.equal( await en.locator( '#cards .mizzey-card__noimage' ).count(), 1 );
	} );

	await check( 'Screen readers: the failed picture is one picture named "Picture not available", and its alt is never painted', async () => {
		const first = en.locator( '#cards .mizzey-card' ).first();
		assert.equal( await first.getByRole( 'img' ).count(), 1 );
		assert.equal( await first.getByRole( 'img', { name: 'Picture not available', exact: true } ).count(), 1 );
	} );

	await check( 'Cart-Desktop: the cart line tile is 80 in the 96 box, radius 12, the 24 glyph', async () => {
		const t = await tile( en, '.mizzey-cart__image' );
		looks( t );
		assert.deepEqual( [ t.frameW, t.w, t.h, t.radius, t.icon ], [ 96, 80, 80, '12px', 24 ] );
	} );

	await check( 'Cart-Desktop: the same tile serves the mini cart (48 in its 64) and the order summary (80 in its 96)', async () => {
		const mini = await tile( en, '#mini' );
		looks( mini );
		assert.deepEqual( [ mini.frameW, mini.w, mini.h, mini.radius, mini.icon ], [ 64, 48, 48, '12px', 20 ] );
		const sum = await tile( en, '.mizzey-checkout__line-image' );
		looks( sum );
		assert.deepEqual( [ sum.frameW, sum.w, sum.h, sum.radius, sum.icon ], [ 96, 80, 80, '12px', 24 ] );
	} );

	await check( 'Product-Desktop: the gallery tile is 440 in its 560 area, radius 24, the 32 glyph', async () => {
		const t = await tile( en, '.mizzey-gallery__image[src]' );
		looks( t );
		assert.deepEqual( [ t.frameW, t.w, t.h, t.radius, t.icon ], [ 560, 440, 440, '24px', 32 ] );
	} );

	await check( 'Product-Desktop: zoom and the viewer are not offered for a gallery tile', async () => {
		assert.equal( await en.locator( '.mizzey-gallery__zoom' ).isVisible(), false );
		assert.notEqual( await en.$eval( '.mizzey-gallery__slides', ( el ) => getComputedStyle( el ).cursor ), 'zoom-in' );
	} );

	await check( 'Product-Desktop: a thumbnail tile is 72 in the 88 thumbnail, radius 12, the 20 glyph, and the ring stays', async () => {
		const t = await tile( en, '.mizzey-gallery__thumb-image' );
		looks( t );
		assert.deepEqual( [ t.frameW, t.w, t.h, t.radius, t.icon ], [ 88, 72, 72, '12px', 20 ] );
		assert.match( await en.$eval( '.mizzey-gallery__thumb', ( b ) => getComputedStyle( b ).boxShadow ), /inset/ );
	} );

	await check( 'A picture not asked for yet (a later slide\'s data-src) gets no tile', async () => {
		assert.equal( await en.locator( '.mizzey-gallery__slide[data-index="1"][data-failed]' ).count(), 0 );
	} );

	await check( 'A picture outside the drawn places is not painted over, and a link keeps its own name', async () => {
		const banner = await en.$eval( '#banner img', ( img ) => [ getComputedStyle( img.parentElement, '::before' ).content, getComputedStyle( img ).opacity, img.getAttribute( 'aria-label' ) ] );
		assert.deepEqual( banner, [ 'none', '1', null ] );
	} );

	await check( 'Only the drawn frames are marked: a failed picture loose in the page or in written content marks neither itself nor its parent and keeps its own alt', async () => {
		const marks = await en.evaluate( () => [ document.body, document.querySelector( '#loose' ), document.querySelector( '#content' ), document.querySelector( '#content img' ), document.querySelector( '#banner' ), document.querySelector( '#banner img' ) ]
			.map( ( el ) => [ el.hasAttribute( 'data-failed' ), el.getAttribute( 'aria-label' ) ] ) );
		assert.deepEqual( marks, [ [ false, null ], [ false, null ], [ false, null ], [ false, null ], [ false, null ], [ false, null ] ] );
	} );

	await check( 'A picture that loads in a place that is not a drawn frame leaves that place\'s own data-failed (a message) alone', async () => {
		await en.evaluate( ( src ) => { const img = document.createElement( 'img' ); img.alt = ''; img.src = src; document.querySelector( '#message' ).append( img ); }, GOOD );
		await en.waitForFunction( () => document.querySelector( '#message img' ).complete, null, { timeout: 3000 } );
		await en.waitForTimeout( 50 );
		assert.equal( await en.$eval( '#message', ( el ) => el.getAttribute( 'data-failed' ) ), 'That did not work. Please try again.' );
	} );

	await check( 'Photo-Reviews: the review photo tile is 72 by 72, radius 12, the 24 glyph, and a press on it still reaches the photo button', async () => {
		const t = await tile( en, '.mizzey-reviews__photo img' );
		looks( t );
		assert.deepEqual( [ t.w, t.h, t.radius, t.icon ], [ 72, 72, '12px', 24 ] );
		const hit = await en.$eval( '.mizzey-reviews__photo', ( el ) => { el.scrollIntoView( { block: 'center' } ); const b = el.getBoundingClientRect(); return document.elementFromPoint( b.left + b.width / 2, b.top + b.height / 2 ).closest( 'button' )?.className; } );
		assert.equal( hit, 'mizzey-reviews__photo' );
	} );

	const viewer = async ( p ) => {
		await p.evaluate( () => {
			document.querySelector( '.mizzey-photo-viewer' ).showModal();
			document.querySelector( '.mizzey-photo-viewer__img' ).src = '/broken/full.jpg';
		} );
		await p.waitForFunction( () => document.querySelector( '.mizzey-photo-viewer__panel[data-failed]' ), null, { timeout: 3000 } );
		return p.evaluate( () => {
			const panel = document.querySelector( '.mizzey-photo-viewer__panel' );
			const line = document.querySelector( '.mizzey-photo-viewer__gone' );
			const s = getComputedStyle( line );
			const top = line.getBoundingClientRect().top - panel.getBoundingClientRect().top - parseFloat( getComputedStyle( panel ).paddingTop );
			const after = getComputedStyle( panel, '::after' );
			return { text: line.textContent, size: s.fontSize, height: s.lineHeight, color: s.color, pad: s.paddingInlineStart, shown: line.getBoundingClientRect().height > 0, hidden: line.getAttribute( 'aria-hidden' ), below: Math.round( top ), glyphTop: Math.round( parseFloat( after.top ) - parseFloat( getComputedStyle( panel ).paddingTop ) ), close: !! document.querySelector( '.mizzey-photo-viewer__close' ).getBoundingClientRect().width, count: !! document.querySelector( '.mizzey-photo-viewer__label' ).getBoundingClientRect().width };
		} );
	};

	await check( 'Photo-Reviews: the viewer tile is 300 by 300, radius 20, the 40 glyph centred on it, with "This photo could not be shown" under it at 13/20 in #5B6480, padding 12; close and count stay', async () => {
		const v = await viewer( en );
		const t = await tile( en, '.mizzey-photo-viewer__img' );
		looks( t );
		assert.deepEqual( [ t.w, t.h, t.radius, t.icon, t.label, v.glyphTop ], [ 300, 300, '20px', 40, 'Picture not available', 130 ] );
		assert.deepEqual( [ v.text, v.size, v.height, v.color, v.pad, v.shown, v.hidden, v.close, v.count ], [ 'This photo could not be shown', '13px', '20px', 'rgb(91, 100, 128)', '12px', true, 'true', true, true ] );
		assert.ok( v.below >= 300, 'the line is under the tile: ' + v.below );
	} );

	await check( 'Photo-Reviews: the line is shown only while the viewer\'s photo has failed', async () => {
		assert.equal( await en.$eval( '.mizzey-photo-viewer__gone', ( l ) => getComputedStyle( l ).display ), 'block' );
		await en.evaluate( ( src ) => { document.querySelector( '.mizzey-photo-viewer__img' ).src = src; }, GOOD );
		await en.waitForFunction( () => ! document.querySelector( '.mizzey-photo-viewer__panel[data-failed]' ), null, { timeout: 3000 } );
		assert.equal( await en.$eval( '.mizzey-photo-viewer__gone', ( l ) => getComputedStyle( l ).display ), 'none' );
	} );

	await check( 'The arrows still move: a picture that then loads in the viewer takes the tile and the name away', async () => {
		const state = await en.$eval( '.mizzey-photo-viewer__img', ( i ) => [ i.hasAttribute( 'data-failed' ), i.getAttribute( 'aria-label' ), getComputedStyle( i.parentElement, '::before' ).content, getComputedStyle( i ).opacity ] );
		assert.deepEqual( state, [ false, null, 'none', '1' ] );
	} );

	await check( 'A new picture put into a marked frame (the viewer\'s next photo as a new element) that loads takes the frame\'s mark away', async () => {
		await en.evaluate( () => { document.querySelector( '.mizzey-photo-viewer__img' ).src = '/broken/again.jpg'; } );
		await en.waitForFunction( () => document.querySelector( '.mizzey-photo-viewer__panel[data-failed]' ), null, { timeout: 3000 } );
		await en.evaluate( ( src ) => {
			const old = document.querySelector( '.mizzey-photo-viewer__img' );
			const img = document.createElement( 'img' );
			img.className = 'mizzey-photo-viewer__img';
			img.alt = '';
			img.src = src;
			old.replaceWith( img );
		}, GOOD );
		await en.waitForFunction( () => ! document.querySelector( '.mizzey-photo-viewer__panel[data-failed]' ), null, { timeout: 3000 } ).catch( () => {} );
		const state = await en.$eval( '.mizzey-photo-viewer__panel', ( panel ) => [ panel.hasAttribute( 'data-failed' ), getComputedStyle( panel, '::before' ).content ] );
		assert.deepEqual( state, [ false, 'none' ] );
	} );

	await check( 'In-place navigation: a picture in content put in place later, which then fails, gets the tile', async () => {
		await en.evaluate( ( html ) => { document.querySelector( '#later' ).innerHTML = html; }, card( '/broken/swapped.jpg' ) );
		await en.waitForFunction( () => document.querySelector( '#later [data-failed]' ), null, { timeout: 3000 } );
		const t = await tile( en, '#later .mizzey-card__image' );
		looks( t );
		assert.equal( t.label, 'Picture not available' );
	} );
	await en.close();

	const ar = await open( 'ar', 1440 );
	await check( 'Arabic: the picture is named "الصورة غير متاحة" and the viewer line "تعذّر عرض هذه الصورة" at 14/22', async () => {
		const t = await tile( ar, '#cards .mizzey-card__image[src^="/broken"]' );
		assert.equal( t.label, 'الصورة غير متاحة' );
		const v = await viewer( ar );
		assert.deepEqual( [ v.text, v.size, v.height ], [ 'تعذّر عرض هذه الصورة', '14px', '22px' ] );
	} );
	await ar.close();

	const phone = await open( 'en', 390 );
	await check( 'Product-Phone: the gallery tile is 326 in the 358 stage, radius 20; a thumbnail tile 48 in the 64 thumbnail, radius 10, the 20 glyph', async () => {
		await phone.$eval( '.mizzey-gallery', ( g ) => { g.style.inlineSize = '358px'; } );
		const g = await tile( phone, '.mizzey-gallery__image[src]' );
		looks( g );
		assert.deepEqual( [ g.frameW, g.w, g.h, g.radius, g.icon ], [ 358, 326, 326, '20px', 32 ] );
		const t = await tile( phone, '.mizzey-gallery__thumb-image' );
		looks( t );
		assert.deepEqual( [ t.frameW, t.w, t.h, t.radius, t.icon ], [ 64, 48, 48, '10px', 20 ] );
	} );
	await check( 'Product-Phone: the card tile stays the whole well on the phone', async () => {
		await phone.$eval( '#cards .mizzey-card', ( c ) => { c.style.inlineSize = '171px'; } );
		const c = await tile( phone, '#cards .mizzey-card__image[src^="/broken"]' );
		looks( c );
		assert.deepEqual( [ c.w, c.h ], [ c.frameW, c.frameH ] );
	} );
	await phone.close();
	await browser.close();
	}
	engine = 'webkit';

	if ( loaded.pw.webkit ) {
		let webkit = null;
		try {
			webkit = await loaded.pw.webkit.launch( { headless: true } );
		} catch ( error ) {
			console.log( 'SKIP: WebKit is not installed (' + error.message.split( '\n' )[ 0 ] + ')' );
		}
		if ( webkit ) {
			await check( 'WebKit with touch: a tap on a review photo tile leaves no ring, and a photo that then loads loses its tile and its name', async () => {
				const context = await webkit.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } );
				const p = await context.newPage();
				await p.route( ORIGIN + '/**', route( 'en' ) );
				await p.goto( ORIGIN + '/' );
				await p.waitForFunction( () => document.querySelector( '.mizzey-reviews__photo[data-failed]' ), null, { timeout: 5000 } );
				await p.tap( '.mizzey-reviews__photo' );
				const after = await p.$eval( '.mizzey-reviews__photo', ( b ) => [ getComputedStyle( b ).outlineStyle, b.matches( ':focus-visible' ) ] );
				assert.equal( after[ 1 ], false, 'focus-visible after a tap' );
				assert.equal( after[ 0 ], 'none', 'a ring after a tap' );
				assert.equal( await p.$eval( '.mizzey-reviews__photo img', ( i ) => i.getAttribute( 'aria-label' ) ), 'Picture not available' );
				await p.$eval( '.mizzey-reviews__photo img', ( i, src ) => { i.src = src; }, GOOD );
				await p.waitForFunction( () => ! document.querySelector( '.mizzey-reviews__photo[data-failed]' ), null, { timeout: 3000 } );
				assert.equal( await p.$eval( '.mizzey-reviews__photo img', ( i ) => i.hasAttribute( 'aria-label' ) ), false, 'the name stays after the photo loaded' );
				await context.close();
			} );
			await webkit.close();
		}
	}

	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	} else {
		console.log( '\nall passed' );
	}
} )();
