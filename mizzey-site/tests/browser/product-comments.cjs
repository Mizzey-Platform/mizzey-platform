#!/usr/bin/env node
/**
 * The owner's comments of 28 November 2026 on the product page, in a real browser (spec 066, slices 9 and 10): the
 * jump bar under the header, the zoom's whole photo and finger swipe, the variation chosen when the page opens; and
 * the rulings of 29 November: the delivery box, "Clear", and the page's places and counters.
 * Chromium and WebKit, at 390 with touch and at 1440. Driven by t124, which makes the products and passes a JSON plan;
 * prints { checks, shots }.
 *
 * The strip and the chips of the header are content staff set; the checks put stand-ins of a known height in their
 * places, so the header tucks as on the store whatever the site's content is.
 */

const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const { answer } = require( './_answer.cjs' );

process.on( 'unhandledRejection', () => {} );

const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const checks = [];
const shots = [];
const check = ( ok, what ) => checks.push( { ok: !! ok, what } );
const near = ( a, b, by = 1 ) => Math.abs( a - b ) <= by;

async function open( ctx, url, header = false ) {
	const page = await ctx.newPage();
	page.errors = [];
	page.on( 'pageerror', ( e ) => page.errors.push( e.message ) );
	if ( header ) {
		// In place as the page is read, before any module runs.
		await page.addInitScript( () => new MutationObserver( ( seen, watcher ) => {
			const part = document.querySelector( '.wp-block-template-part:has(> .mizzey-header)' );
			if ( ! part || ! document.querySelector( '.mizzey-buy' ) ) {
				return;
			}
			watcher.disconnect();
			part.querySelectorAll( '.mizzey-announcement, .mizzey-header__chips' ).forEach( ( el ) => el.remove() );
			part.insertAdjacentHTML( 'afterbegin', '<div class="mizzey-announcement" style="height:40px"></div>' );
			part.querySelector( '.mizzey-header' ).insertAdjacentHTML( 'beforeend', '<nav class="mizzey-header__chips"><div style="height:60px"></div></nav>' );
		} ).observe( document, { childList: true, subtree: true } ) );
	}
	await page.goto( url, { waitUntil: 'load', timeout: 90000 } );
	await page.waitForFunction( () => document.querySelector( '.mizzey-buy__count, .mizzey-buy__out' ), null, { timeout: 30000 } ).catch( () => {} );
	await page.waitForTimeout( 1500 );
	return page;
}

async function shot( page, name ) {
	const file = path.join( plan.shots, `${ plan.tag }-${ name }.png` );
	await page.screenshot( { path: file } );
	shots.push( file );
}

/** After a tap: nothing matches :focus-visible with a ring. */
const ring = ( page ) => page.evaluate( () => [ ...document.querySelectorAll( ':focus-visible' ) ].filter( ( el ) => getComputedStyle( el ).outlineStyle !== 'none' && parseFloat( getComputedStyle( el ).outlineWidth ) > 0 ).map( ( el ) => el.className ).join() );

/** A finger's drag over the zoom's frame, as pointer events (both engines, one finger or two). */
const drag = ( page, dx, fingers = 1 ) => page.evaluate( async ( [ by, n ] ) => {
	const view = document.querySelector( '.mizzey-zoom__view' );
	const b = view.getBoundingClientRect();
	const at = ( id, type, x, y ) => view.dispatchEvent( new PointerEvent( type, { pointerId: id, pointerType: 'touch', isPrimary: id === 11, bubbles: true, cancelable: true, clientX: x, clientY: y } ) );
	const x = b.left + b.width / 2;
	const y = b.top + b.height / 2;
	for ( let f = 0; f < n; f++ ) {
		at( 11 + f, 'pointerdown', x + f * 60, y );
	}
	let seen = 0;
	for ( let i = 1; i <= 6; i++ ) {
		for ( let f = 0; f < n; f++ ) {
			at( 11 + f, 'pointermove', x + ( n === 2 ? ( f ? 60 + by * i / 6 : 0 ) : by * i / 6 ), y );
		}
		await new Promise( ( r ) => setTimeout( r, 20 ) );
		seen = new DOMMatrix( getComputedStyle( document.querySelector( '.mizzey-zoom__image' ) ).transform ).e;
	}
	for ( let f = 0; f < n; f++ ) {
		at( 11 + f, 'pointerup', x + ( n === 2 ? ( f ? 60 + by : 0 ) : by ), y );
	}
	return seen;
}, [ dx, fingers ] );

const zoomState = ( page ) => page.evaluate( () => {
	const img = document.querySelector( '.mizzey-zoom__image' );
	const v = document.querySelector( '.mizzey-zoom__view' ).getBoundingClientRect();
	const r = img.getBoundingClientRect();
	return { view: [ v.left, v.top, v.right, v.bottom ], box: [ r.left, r.top, r.right, r.bottom ], fit: getComputedStyle( img ).objectFit, natural: [ img.naturalWidth, img.naturalHeight ], counter: document.querySelector( '.mizzey-zoom__counter' ).textContent.trim(), value: document.querySelector( '.mizzey-zoom__value' ).textContent.trim(), src: img.src };
} );

/** The zoom's photo, loaded and still. */
const zoomReady = async ( page ) => {
	await page.waitForFunction( () => {
		const i = document.querySelector( '.mizzey-zoom__image' );
		return i.complete && i.naturalWidth > 0 && ! i.getAnimations().length;
	}, null, { timeout: 60000 } ).catch( () => {} );
	await page.waitForTimeout( 400 );
	return zoomState( page );
};

( async () => {
	const playwright = loadPlaywright();
	if ( ! playwright ) {
		answer( { error: 'Playwright was not found.' } );
		return;
	}
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await playwright.pw[ engine ].launch( engine === 'chromium' ? playwright.launch : { headless: true } );
		for ( const width of [ 390, 1440 ] ) {
			const touch = width === 390;
			const where = `${ engine } ${ width }`;
			try {
				const ctx = await browser.newContext( { viewport: { width, height: touch ? 844 : 900 }, hasTouch: touch, ...( engine === 'chromium' && touch ? { isMobile: true } : {} ) } );

				// ---- 14. The jump bar ----------------------------------------------------------------------------------
				let page = await open( ctx, plan.urls.simple, true );
				const rest = await page.evaluate( () => {
					const nav = document.querySelector( '.mizzey-details__jump' );
					const link = nav.querySelector( 'a' ).getBoundingClientRect();
					const r = nav.getBoundingClientRect();
					const s = getComputedStyle( nav );
					const above = Math.max( ...[ ...document.querySelector( '.mizzey-buy' ).children ].filter( ( e ) => e.getClientRects().length && getComputedStyle( e ).position !== 'fixed' ).map( ( e ) => e.getBoundingClientRect().bottom ) );
					return { gap: r.top - above, link: link.height, h: r.height, pad: s.paddingInlineStart, bg: s.backgroundColor, x: r.left, w: r.width };
				} );
				check( near( rest.gap, touch ? 32 : 72 ) && near( rest.link, touch ? 48 : 56 ), `[${ where }] the jump bar at rest: ${ touch ? '32 under the buying area, links 48' : '72 under, links 56' } (${ JSON.stringify( rest ) })` );
				if ( touch ) {
					check( rest.pad === '16px' && rest.bg === 'rgb(255, 255, 255)' && rest.x === 0 && rest.w === 390, `[${ where }] it is white, the whole phone wide, 16 inside (${ JSON.stringify( rest ) })` );
				}
				const stuck = async ( to ) => {
					await page.evaluate( ( by ) => window.scrollBy( { top: by, behavior: 'instant' } ), to );
					await page.waitForTimeout( 1000 );
					return page.evaluate( () => {
						const part = document.querySelector( '.wp-block-template-part:has(> .mizzey-header)' );
						const bar = document.querySelector( '.mizzey-header__row' );
						const nav = document.querySelector( '.mizzey-details__jump' ).getBoundingClientRect();
						const low = [ ...part.querySelectorAll( '.mizzey-header__bar, .mizzey-header__row, .mizzey-header__chips' ) ].filter( ( e ) => e.getClientRects().length && getComputedStyle( e ).visibility !== 'hidden' ).map( ( e ) => e.getBoundingClientRect().bottom );
						return { tucked: part.classList.contains( 'is-tucked' ), nav: nav.top, header: Math.max( ...low ), row: !! bar };
					} );
				};
				await page.evaluate( () => window.scrollTo( { top: 300, behavior: 'instant' } ) );
				await page.waitForTimeout( 1500 );
				const start = await page.evaluate( () => document.querySelector( '.mizzey-details__sentinel' ).getBoundingClientRect().top );
				const down = await stuck( start + 300 );
				check( down.tucked && near( down.nav, down.header ), `[${ where }] scrolled down, the strip and the chips tucked: the bar right under the header, no space above it (${ JSON.stringify( down ) })` );
				await shot( page, `${ engine }-${ width }-jump-down` );
				const up = await stuck( -80 );
				check( ! up.tucked && near( up.nav, up.header ), `[${ where }] scrolled up, the header whole: the bar still right under it (${ JSON.stringify( up ) })` );
				await shot( page, `${ engine }-${ width }-jump-up` );
				const link = page.locator( '.mizzey-details__jump-link[href="#reviews"]' );
				await ( touch ? link.tap() : link.click() );
				await page.waitForTimeout( 1600 );
				// The reviews are the page's last part: where the page ends first, it stops there.
				const end = await page.evaluate( () => scrollY + innerHeight >= document.documentElement.scrollHeight - 2 );
				const land = await page.evaluate( () => document.getElementById( 'reviews' ).getBoundingClientRect().top - document.querySelector( '.mizzey-details__jump' ).getBoundingClientRect().bottom );
				check( land >= -1 && ( land <= 60 || end ), `[${ where }] "Reviews" lands just under the bar, or the page is at its end (${ land }, ${ end })` );
				if ( touch ) {
					check( await ring( page ) === '', `[${ where }] no ring after tapping a jump link (${ await ring( page ) })` );
				}
				check( page.errors.length === 0, `[${ where }] no script error (${ page.errors.slice( 0, 2 ) })` );
				await page.close();

				// ---- 15. The zoom ----------------------------------------------------------------------------------------
				for ( const rtl of touch ? [ false, true ] : [ false ] ) {
					const tag = `${ where }${ rtl ? ' ar' : '' }`;
					page = await open( ctx, rtl ? plan.urls.simple_ar : plan.urls.simple );
					const zoom = page.locator( '.mizzey-gallery__zoom' );
					await ( touch ? zoom.tap() : zoom.click() );
					const seen = [];
					for ( let i = 0; i < 3; i++ ) {
						const z = await zoomReady( page );
						seen.push( z );
						const inside = z.box[ 0 ] >= z.view[ 0 ] - 1 && z.box[ 1 ] >= z.view[ 1 ] - 1 && z.box[ 2 ] <= z.view[ 2 ] + 1 && z.box[ 3 ] <= z.view[ 3 ] + 1;
						check( inside && z.fit === 'contain' && z.value === '100%' && z.natural[ 0 ] > 0 && near( z.box[ 3 ] - z.box[ 1 ], z.view[ 3 ] - z.view[ 1 ] ), `PDP-01 [${ tag }] photo ${ z.counter }, ${ z.natural.join( ' by ' ) }: whole at 100% (frame ${ z.view.map( Math.round ) }, photo ${ z.box.map( Math.round ) })` );
						await shot( page, `${ tag.replace( / /g, '-' ) }-zoom-${ i + 1 }` );
						if ( i < 2 ) {
							if ( touch ) {
								// The next photo is to the left in English, to the right in Arabic.
								const moved = await drag( page, rtl ? 160 : -160 );
								check( rtl ? moved > 60 : moved < -60, `PDP-01 [${ tag }] the photo follows the finger (${ moved })` );
							} else {
								await page.locator( '.mizzey-zoom__view .mizzey-gallery__arrow--next' ).click();
							}
						}
					}
					check( seen.map( ( z ) => z.counter ).join() === '1 / 3,2 / 3,3 / 3' && new Set( seen.map( ( z ) => z.src ) ).size === 3, `PDP-01 [${ tag }] ${ touch ? 'a swipe' : 'the arrow' } shows the next photo (${ seen.map( ( z ) => z.counter ) })` );
					if ( touch ) {
						await drag( page, rtl ? 160 : -160 );
						check( ( await zoomReady( page ) ).counter === '3 / 3', `PDP-01 [${ tag }] past the last photo the swipe springs back` );
						await drag( page, rtl ? -160 : 160 );
						check( ( await zoomReady( page ) ).counter === '2 / 3', `PDP-01 [${ tag }] the other way shows the one before` );
						await drag( page, rtl ? 12 : -12 );
						check( ( await zoomReady( page ) ).counter === '2 / 3', `PDP-01 [${ tag }] a small movement changes nothing` );
						// Two fingers pinch; zoomed in, a drag pans and never changes the photo.
						await drag( page, 60, 2 );
						let z = await zoomReady( page );
						check( parseInt( z.value, 10 ) > 150 && z.counter === '2 / 3', `PDP-01 [${ tag }] two fingers zoom in, the photo kept (${ z.value }, ${ z.counter })` );
						await drag( page, rtl ? 160 : -160 );
						z = await zoomReady( page );
						check( parseInt( z.value, 10 ) > 150 && z.counter === '2 / 3', `PDP-01 [${ tag }] zoomed in, a drag moves the photo and does not change it (${ z.value }, ${ z.counter })` );
						// A double tap goes back out, and in again.
						const twice = () => page.evaluate( () => {
							const v = document.querySelector( '.mizzey-zoom__view' );
							const b = v.getBoundingClientRect();
							for ( let i = 0; i < 2; i++ ) {
								for ( const type of [ 'pointerdown', 'pointerup' ] ) {
									v.dispatchEvent( new PointerEvent( type, { pointerId: 21, pointerType: 'touch', bubbles: true, clientX: b.left + 120, clientY: b.top + 200 } ) );
								}
							}
						} );
						await twice();
						const outAgain = ( await zoomReady( page ) ).value;
						await page.waitForTimeout( 400 );
						await twice();
						const inAgain = ( await zoomReady( page ) ).value;
						check( outAgain === '100%' && inAgain === '200%', `PDP-01 [${ tag }] a double tap zooms out and in (${ outAgain }, ${ inAgain })` );
						await page.locator( '.mizzey-zoom__view .mizzey-gallery__arrow--next' ).tap();
						z = await zoomReady( page );
						check( z.value === '100%' && z.counter === '3 / 3' && await ring( page ) === '', `PDP-01 [${ tag }] another photo opens whole, at 100%, no ring after the tap (${ z.value }, ${ await ring( page ) })` );
						await page.locator( '.mizzey-zoom__close' ).tap();
						await page.waitForTimeout( 300 );
						check( await ring( page ) === '', `[${ tag }] no ring after closing the zoom by touch (${ await ring( page ) })` );
					}
					check( page.errors.length === 0, `[${ tag } zoom] no script error (${ page.errors.slice( 0, 2 ) })` );
					await page.close();
				}

				// ---- 16. The variation chosen when the page opens -----------------------------------------------------------
				page = await open( ctx, plan.urls.var );
				const state = () => page.evaluate( () => ( {
					legends: [ ...document.querySelectorAll( '.mizzey-buy__legend-value' ) ].map( ( e ) => e.textContent.trim() ).join( '|' ),
					price: document.querySelector( '.mizzey-buy__price' ).textContent,
					from: ! document.querySelector( '.mizzey-buy__from' ).hidden,
					stock: document.querySelector( '.mizzey-buy__stock' ).hidden ? '' : document.querySelector( '.mizzey-buy__stock-text' ).textContent,
					add: document.querySelector( '.mizzey-buy__add .mizzey-buy__label' ).textContent,
					now: document.querySelector( '.mizzey-buy__now' ).hidden ? '' : document.querySelector( '.mizzey-buy__now' ).getAttribute( 'href' ),
					id: document.querySelector( '.mizzey-buy__variation' ).value,
					thumbs: [ ...document.querySelectorAll( '.mizzey-gallery__thumb:not([hidden])' ) ].length,
					src: ( document.querySelector( '.mizzey-gallery__slide.is-current img' ) || {} ).src || '',
					url: decodeURIComponent( location.search.replace( /\+/g, ' ' ) ),
				} ) );
				const choose = async ( label ) => {
					const o = page.locator( '.mizzey-buy__option', { has: page.locator( '.mizzey-buy__option-label', { hasText: new RegExp( `^${ label }$` ) } ) } ).first();
					await ( touch ? o.tap() : o.click() );
					await page.waitForTimeout( 700 );
					return state();
				};
				let v = await state();
				check( v.legends === '10 oz|Chocolate' && /3,800/.test( v.price ) && ! v.from && /10 oz, Chocolate/.test( v.stock ) && v.id === String( plan.ids.v10c ) && v.add === 'Add to cart' && v.now.includes( `variation_id=${ plan.ids.v10c }` ) && v.url === '', `PDP-05 [${ where }] the page opens with the first variation in stock: its price, stock, Buy Now, the address untouched (${ JSON.stringify( v ) })` );
				check( v.thumbs === 3 && /-square/.test( v.src ), `PDP-01 [${ where }] a variation with no photo of its own shows the product's (${ v.thumbs }, ${ v.src })` );
				await shot( page, `${ engine }-${ width }-opening` );
				await choose( '20 oz' );
				v = await choose( 'Vanilla' );
				check( v.legends === '20 oz|Vanilla' && /3,900/.test( v.price ) && v.id === String( plan.ids.v20v ) && v.now.includes( `variation_id=${ plan.ids.v20v }` ), `PDP-05 [${ where }] changed: the price, the form and Buy Now follow (${ JSON.stringify( v ) })` );
				check( /attribute_size=20 oz/.test( v.url ) && /attribute_flavour=Vanilla/.test( v.url ), `PDP-05 [${ where }] the address follows the choice (${ v.url })` );
				check( v.thumbs === 3 && /-own\.|-own-/.test( v.src ), `PDP-01 [${ where }] its own photos, and only they, in the gallery (${ v.thumbs }, ${ v.src })` );
				if ( touch ) {
					check( await ring( page ) === '', `[${ where }] no ring after tapping an option (${ await ring( page ) })` );
				}
				await shot( page, `${ engine }-${ width }-variation-photos` );
				v = await choose( 'Chocolate' );
				check( v.thumbs === 3 && /-own2/.test( v.src ), `PDP-01 [${ where }] a variation with one photo: it leads, the product's others follow (${ v.thumbs }, ${ v.src })` );
				await page.reload( { waitUntil: 'load' } );
				await page.waitForTimeout( 1200 );
				// A reloaded page is asked for again, quietly: a slow server's answer must not fall between the checks.
				await page.waitForFunction( () => document.documentElement.dataset.navigationState === 'ready', null, { timeout: 60000 } );
				v = await state();
				check( v.legends === '20 oz|Chocolate' && v.id === String( plan.ids.v20c ), `PDP-05 [${ where }] a page opened with attributes in its address keeps them (${ v.legends })` );
				// Pressed again, the chosen option stays; "Clear" beside its label clears it: the board's E4.
				v = await choose( 'Chocolate' );
				check( v.legends === '20 oz|Chocolate' && v.id === String( plan.ids.v20c ), `PDP-05 [${ where }] the chosen option pressed again stays chosen (${ v.legends })` );
				const clears = page.locator( '.mizzey-buy__clear' );
				const place = await page.evaluate( () => {
					const c = [ ...document.querySelectorAll( '.mizzey-buy__clear' ) ].pop();
					const l = c.previousElementSibling.getBoundingClientRect();
					const b = c.getBoundingClientRect();
					const s = getComputedStyle( c );
					return { text: c.textContent, name: c.getAttribute( 'aria-label' ), gap: b.left - l.right, mid: ( b.top + b.bottom - l.top - l.bottom ) / 2, h: b.height, font: `${ s.fontSize }/${ Math.round( parseFloat( s.lineHeight ) ) } ${ s.fontWeight }`, row: c.parentElement.getBoundingClientRect().height, line: s.textDecorationLine };
				} );
				check( place.text === 'Clear' && /^Clear /.test( place.name ) && near( place.gap, 12 ) && near( place.mid, 0 ) && near( place.h, 44 ) && place.row === 24 && place.font === '13px/20 500' && place.line === 'underline', `PDP-05 [${ where }] "Clear" 12 beside the option's label, the store's link, its target 44, the label's line kept at 24 (${ JSON.stringify( place ) })` );
				await ( touch ? clears.last().tap() : clears.last().click() );
				await page.waitForTimeout( 700 );
				v = await state();
				check( v.legends === '20 oz|' && v.add === 'Choose options' && v.now === '' && v.from && v.stock === '' && v.id === '0' && ! /attribute/.test( v.url ) && ! await clears.last().isVisible() && await clears.first().isVisible(), `PDP-05 [${ where }] "Clear" clears its own option, as E4 draws, and goes (${ JSON.stringify( v ) })` );
				check( await ring( page ) === '', `[${ where }] no ring after pressing Clear (${ await ring( page ) })` );
				v = await choose( 'Vanilla' );
				check( v.id === String( plan.ids.v20v ) && v.add === 'Add to cart', `PDP-05 [${ where }] and another is chosen (${ v.legends })` );
				check( page.errors.length === 0, `[${ where } options] no script error (${ page.errors.slice( 0, 2 ) })` );
				await page.close();
				page = await open( ctx, plan.urls.var_ar );
				v = await state();
				check( v.id !== '0' && v.now !== '' && ! v.from && v.legends.startsWith( '10 oz|' ), `PDP-05 [${ where } ar] the Arabic page opens with the same variation chosen (${ JSON.stringify( v ) })` );
				// The counters read "1 / 3" in Arabic too, in the stage and in the zoom, whatever option they name.
				await page.evaluate( () => [ ...document.querySelectorAll( '.mizzey-buy__group' ) ].forEach( ( g, i ) => g.querySelectorAll( '.mizzey-buy__option' )[ i ? 0 : 1 ].click() ) );
				await page.waitForTimeout( 700 );
				const order = ( sel ) => page.evaluate( ( s ) => {
					const el = document.querySelector( s );
					const walk = document.createTreeWalker( el, NodeFilter.SHOW_TEXT );
					const at = [];
					for ( let n = walk.nextNode(); n; n = walk.nextNode() ) {
						for ( let i = 0; i < n.length; i++ ) {
							const r = document.createRange();
							r.setStart( n, i );
							r.setEnd( n, i + 1 );
							at.push( [ n.data[ i ], r.getBoundingClientRect().left ] );
						}
					}
					return { text: el.textContent, first: at.find( ( c ) => c[ 0 ] === '1' ), last: at.find( ( c ) => c[ 0 ] === '3' ) };
				}, sel );
				const stage = await order( '.mizzey-gallery-counter' );
				check( stage.text.startsWith( '1 / 3 · ' ) && stage.first[ 1 ] < stage.last[ 1 ], `PDP-01 [${ where } ar] the counter reads "1 / 3" from the left, then the option (${ JSON.stringify( stage ) })` );
				const opener = page.locator( '.mizzey-gallery__zoom' );
				await ( touch ? opener.tap() : opener.click() );
				await page.waitForTimeout( 900 );
				const inZoom = await order( '.mizzey-zoom__counter' );
				check( inZoom.text.startsWith( '1 / 3 · ' ) && inZoom.first[ 1 ] < inZoom.last[ 1 ], `PDP-01 [${ where } ar] and in the zoom (${ JSON.stringify( inZoom ) })` );
				await page.close();

				// ---- 29 November: the delivery box, as the concept draws it, and the page's place -----------------------------
				for ( const rtl of [ false, true ] ) {
					const tag = `${ where }${ rtl ? ' ar' : '' }`;
					page = await open( ctx, rtl ? plan.urls.var_ar : plan.urls.var );
					const box = await page.evaluate( () => {
						const q = ( s ) => document.querySelector( `.mizzey-buy__delivery ${ s }` );
						const r = ( s ) => q( s ).getBoundingClientRect();
						const c = ( s ) => getComputedStyle( q( s ) );
						const el = document.querySelector( '.mizzey-buy__delivery' );
						const b = el.getBoundingClientRect();
						const s = getComputedStyle( el );
						const inline = ( from, to ) => ( document.dir === 'rtl' ? from.left - to.right : to.left - from.right );
						return {
							pad: s.padding, radius: s.borderRadius, bg: s.backgroundColor, shadow: s.boxShadow, top: b.top,
							van: [ r( 'img' ).width, r( 'img' ).height, inline( r( 'img' ), r( '.mizzey-buy__promise span' ) ) ],
							line: [ c( '.mizzey-buy__promise' ).fontSize, c( '.mizzey-buy__promise' ).fontWeight, c( '.mizzey-buy__promise' ).color ], promise: q( '.mizzey-buy__promise' ).textContent.trim(),
							free: q( '.mizzey-buy__free' ) ? [ c( '.mizzey-buy__free' ).fontWeight, q( '.mizzey-buy__free' ).textContent ] : null,
							when: [ r( '.mizzey-buy__when' ).top - r( '.mizzey-buy__promise' ).bottom, c( '.mizzey-buy__when' ).fontWeight, c( '.mizzey-buy__when' ).color, c( '.mizzey-buy__date' ).fontWeight ],
							rule: [ r( '.mizzey-buy__rule' ).top - r( '.mizzey-buy__when' ).bottom, r( '.mizzey-buy__rule' ).height, b.width - r( '.mizzey-buy__rule' ).width, r( '.mizzey-buy__returns' ).top - r( '.mizzey-buy__rule' ).bottom ],
							returns: q( '.mizzey-buy__policy > span' ).textContent, icon: r( '.mizzey-buy__returns svg' ).width, link: [ c( 'a' ).color, c( 'a' ).textDecorationLine, r( 'a' ).height, q( 'a' ).href ],
							main: document.querySelector( '.mizzey-product-page' ).getBoundingClientRect().top - document.querySelector( '.wp-block-template-part:has(> .mizzey-header)' ).getBoundingClientRect().bottom,
							bar: getComputedStyle( document.querySelector( '.mizzey-buy-bar' ) ).boxShadow, wide: document.documentElement.scrollWidth - innerWidth,
						};
					} );
					check( box.pad === '16px' && box.radius === '20px' && box.bg === 'rgb(255, 255, 255)' && /rgba\(38, 59, 115, 0\.08\) 0px 0px 0px 1px inset/.test( box.shadow ) && box.van[ 0 ] === 64 && near( box.van[ 1 ], 31 ) && near( box.van[ 2 ], 8 ), `PDP-14 [${ tag }] the delivery box: White, radius 20, the hairline inside, padding 16, the van 64 by 31, 8 from its line (${ JSON.stringify( box ) })` );
					check( box.line.join() === `${ rtl ? '14px' : '13px' },500,rgb(30, 30, 30)` && near( box.when[ 0 ], 8 ) && box.when[ 1 ] === '400' && box.when[ 2 ] === 'rgb(91, 100, 128)' && box.when[ 3 ] === '500', `PDP-14 [${ tag }] the line in Medium Ink, the estimate 8 under it in Regular, its dates Medium (${ [ box.line, box.when ] })` );
					check( near( box.rule[ 0 ], 12 ) && box.rule[ 1 ] === 1 && near( box.rule[ 2 ], 32 ) && near( box.rule[ 3 ], 12 ) && box.icon === 20, `PDP-15 [${ tag }] the line between, 12 either side, the whole inner width; the return icon 20 (${ [ box.rule, box.icon ] })` );
					const plain = ( t ) => t.replace( /\s+/g, ' ' ).trim();
					check( plain( box.promise ) === plain( rtl ? plan.delivery.ar : plan.delivery.en ) && ( ! plan.delivery.free || ( box.free[ 0 ] === '700' && /1,000/.test( box.free[ 1 ] ) ) ), `PDP-14, CART-07 [${ tag }] the words and the free-delivery amount of the store's own rule ("${ box.promise }")` );
					check( box.returns === ( rtl ? plan.delivery.returns_ar : plan.delivery.returns_en ) && box.link[ 0 ] === 'rgb(38, 59, 115)' && box.link[ 1 ] === 'underline' && near( box.link[ 2 ], 44 ) && box.link[ 3 ] === ( rtl ? plan.delivery.page_ar : plan.delivery.page_en ), `PDP-15 [${ tag }] the returns summary staff set, and the store's own policy page (${ box.returns }, ${ box.link })` );
					check( near( box.main, 0 ), `[${ tag }] the page starts right under the header (${ box.main })` );
					if ( touch ) {
						check( box.bar === 'rgba(38, 59, 115, 0.06) 0px -2px 6px 2px, rgba(38, 59, 115, 0.08) 0px -1px 2px 0px', `[${ tag }] the buy bar's two shadows, as drawn (${ box.bar })` );
						await page.setViewportSize( { width: 320, height: 700 } );
						await page.waitForTimeout( 500 );
						const at320 = await page.evaluate( () => [ document.documentElement.scrollWidth, document.querySelector( '.mizzey-buy-bar__add' ).getBoundingClientRect().right, document.querySelector( '.mizzey-buy-bar__add' ).getBoundingClientRect().left ] );
						check( at320[ 0 ] <= 320 && at320[ 1 ] <= 320 && at320[ 2 ] >= 0, `NFR-11 [${ tag }] at 320 wide nothing scrolls sideways (${ at320 })` );
					} else {
						await page.locator( '.mizzey-buy__delivery' ).screenshot( { path: path.join( plan.shots, `${ plan.tag }-${ engine }-${ rtl ? 'ar' : 'en' }-delivery.png` ) } );
						shots.push( path.join( plan.shots, `${ plan.tag }-${ engine }-${ rtl ? 'ar' : 'en' }-delivery.png` ) );
					}
					await page.close();
				}

				// The whole product out of stock (E2): the box 16 under the stock line, the price muted, no "Clear" for one value.
				page = await open( ctx, plan.urls.only );
				const only = await page.evaluate( () => {
					const r = ( s ) => document.querySelector( s ).getBoundingClientRect();
					return { gap: r( '.mizzey-buy__out' ).top - r( '.mizzey-buy__stock' ).bottom, before: r( '.mizzey-buy__out' ).bottom <= r( '.mizzey-buy__add' ).top, price: getComputedStyle( document.querySelector( '.mizzey-buy__price' ) ).color, pad: getComputedStyle( document.querySelector( '.mizzey-buy__out' ) ).padding, clear: document.querySelectorAll( '.mizzey-buy__clear' ).length, chosen: document.querySelector( '.mizzey-buy__legend-value' ).textContent.trim(), add: document.querySelector( '.mizzey-buy__add' ).disabled };
				} );
				check( near( only.gap, 16 ) && only.before && only.price === 'rgb(91, 100, 128)' && only.pad === '12px 16px' && only.clear === 0 && only.add, `PDP-22 [${ where }] its only variation out of stock: the box under the stock line, the price muted, nothing to clear (${ JSON.stringify( only ) })` );
				await ctx.close();
			} catch ( e ) {
				check( false, `[${ where }] the run stopped: ${ e.message.slice( 0, 300 ) }` );
			}
		}
		await browser.close();
	}
	answer( { checks, shots } );
} )().catch( ( error ) => answer( { checks: [ ...checks, { ok: false, what: `the script stopped: ${ String( error && error.stack || error ).slice( 0, 1500 ) }` } ], shots } ) );
