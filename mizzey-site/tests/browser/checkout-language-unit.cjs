/**
 * Database-free check of the language link at checkout (specs/074 FR-018): what the open step holds and the server does
 * not have yet is shown again, once, on the other language's page; what must never be kept is not; an old copy, another
 * step, another shopper, refused storage and a press for a new tab leave the page as it was.
 *
 * The page is a small server's, on a made-up address, with the parts of inc/checkout-page.php that checkout-page.js,
 * phone.js and address-picker.js read; those scripts are the theme's own. No site and no database are touched. That the
 * served checkout behaves so is checkout-address.cjs's check.
 * Run: node mizzey-site/tests/browser/checkout-language-unit.cjs [chromium|webkit]
 * MIZZEY_CHECKOUT_PAGE_JS=<file> serves another checkout-page.js, to see this file fail on the page before the fix.
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const KEY = 'mizzeyCheckoutLanguage';
// First in the head, as performance.php prints it: it also keeps Chromium's refusal of the page fade out of the console.
const EARLY = fs.readFileSync( path.join( THEME, 'assets/js/early-taps.js' ), 'utf8' );
const ICON = '<svg width="24" height="24" viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg>';
const PLACES = {
	en: { state: { EGC: 'Cairo', EGGZ: 'Giza' }, city: { EGC: { c1: 'Nasr City', c2: 'Maadi' }, EGGZ: { c3: 'Dokki' } }, district: { c1: { d1: 'First Zone', d2: 'Seventh Zone' }, c2: { d3: 'Degla' }, c3: { d4: 'Mesaha' } }, unlisted: 'My area is not listed' },
	ar: { state: { EGC: 'القاهرة', EGGZ: 'الجيزة' }, city: { EGC: { c1: 'مدينة نصر', c2: 'المعادي' }, EGGZ: { c3: 'الدقي' } }, district: { c1: { d1: 'المنطقة الأولى', d2: 'المنطقة السابعة' }, c2: { d3: 'دجلة' }, c3: { d4: 'المساحة' } }, unlisted: 'منطقتي غير موجودة' },
};
const MESSAGES = Object.fromEntries( [ 'full_name', 'state', 'city', 'district', 'address_1', 'building', 'villa', 'floor', 'apartment', 'office', 'phone', 'phoneNetwork', 'email', 'failed', 'wait' ].map( ( name ) => [ name, `Wrong: ${ name }` ] ).concat( [ [ 'officeLabel', 'Office' ], [ 'apartmentLabel', 'Apartment' ], [ 'cityHint', 'Choose a governorate first.' ] ] ) );

const id = ( name ) => `mizzey-checkout-${ name.replace( '_', '-' ) }`;
const line = ( name, more = '' ) => `<span class="mizzey-field__helper" id="${ id( name ) }-message"${ more }></span>`;
const text = ( name, value = '', more = '' ) => `<div class="mizzey-field"><label class="mizzey-field__label" for="${ id( name ) }">${ name }</label><span class="mizzey-field__box"><input type="text" class="mizzey-field__control" id="${ id( name ) }" name="${ name }" value="${ value }"${ more }></span>${ line( name ) }</div>`;
// The list address-picker.js opens, as components.php's address_picker_popup() prints it.
const popup = ( name, items = '' ) => `<dialog class="mizzey-picker__popup" id="${ id( name ) }-popup"><div class="mizzey-overlay__panel" tabindex="-1"><div class="mizzey-overlay__header"><button type="button">x</button></div><span class="mizzey-picker__search">${ ICON }<input type="text" role="combobox" aria-controls="${ id( name ) }-list"></span><ul class="mizzey-picker__options" id="${ id( name ) }-list" role="listbox">${ items }</ul><p class="mizzey-picker__none" role="status" data-none="None"></p></div></dialog>`;
const select = ( name, entries, chosen ) => `<div class="mizzey-field mizzey-picker mizzey-checkout__select"><label class="mizzey-field__label" for="${ id( name ) }">${ name }</label><span class="mizzey-field__box">
<select class="mizzey-field__control" id="${ id( name ) }" name="${ name }" data-picker=""${ Object.keys( entries ).length ? '' : ' disabled' }><option value="">Choose</option>${ Object.entries( entries ).map( ( [ code, label ] ) => `<option value="${ code }"${ code === chosen ? ' selected' : '' }>${ label }</option>` ).join( '' ) }</select>
<span class="mizzey-picker__chevron">${ ICON }</span>${ popup( name ) }</span>${ line( name ) }</div>`;
const radio = ( name, value, chosen, card = 'mizzey-checkout__method' ) => `<label class="${ card }" data-checkout-line="${ value }"><input type="radio" name="${ name }" value="${ value }"${ value === chosen ? ' checked' : '' }><span class="mizzey-checkout__method-name">${ value }</span></label>`;

/** The checkout as the server draws it: the step of the address, what the server holds, whose session it is. */
const page = ( url, server ) => {
	const lang = url.pathname.startsWith( '/ar/' ) ? 'ar' : 'en';
	const other = lang === 'ar' ? 'en' : 'ar';
	const step = url.searchParams.get( 'step' ) || 'address';
	const held = server.held;
	const names = PLACES[ lang ];
	const districts = names.district[ held.city ] || {};
	const link = ( kind ) => `<a class="${ kind }" lang="${ other }" hreflang="${ other }" href="${ ORIGIN }${ other === 'ar' ? '/ar/checkout/' : '/checkout/' }${ step === 'address' ? '' : '?step=' + step }">${ other }</a>`;
	const hidden = ( name ) => ( step === name ? '' : ' hidden' );
	return `<!doctype html><html lang="${ lang === 'ar' ? 'ar' : 'en-US' }" dir="${ lang === 'ar' ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" href="data:,"><script>${ EARLY }</script>
${ [ 'tokens', 'fonts', 'base', 'components', 'address-picker', 'checkout-page' ].map( ( name ) => `<link rel="stylesheet" href="/theme/assets/css/${ name }.css">` ).join( '' ) }
<script type="importmap">{"imports":{"mizzey-theme/phone":"/theme/assets/js/phone.js","mizzey-theme/checkout-language":"/theme/assets/js/checkout-language.js"}}</script>
<script src="/theme/assets/js/address-picker.js" defer></script><script type="module" src="/theme/assets/js/checkout-page.js"></script></head>
<body><div class="mizzey-checkout" data-checkout data-step="${ step }" data-shopper="${ server.shopper }" data-messages='${ JSON.stringify( MESSAGES ) }' data-cart="${ ORIGIN }/cart" data-store-nonce="nonce-of-store" data-placed="${ ORIGIN }/placed">
<header>${ link( 'mizzey-checkout__link' ) }</header><div class="mizzey-checkout__page"><div class="mizzey-checkout__main">
<form data-checkout-form action="${ url.pathname }" method="post" novalidate><input type="hidden" name="_mizzey_checkout" value="nonce-of-form">
<div data-checkout-alert tabindex="-1" hidden><span data-checkout-alert-text></span></div>
<section data-checkout-address class="${ step === 'address' ? '' : 'is-done' }"><h2 id="mizzey-checkout-address" tabindex="-1">Address</h2><div data-checkout-done${ step === 'address' ? ' hidden' : '' }><span data-checkout-done-line></span></div>
<div data-checkout-open${ hidden( 'address' ) }>
${ server.saved ? `<div role="radiogroup" id="mizzey-checkout-address-id">${ [ '7', '8', 'new' ].map( ( one ) => radio( 'address_id', one, '7', 'mizzey-checkout__saved' ) ).join( '' ) }</div>` : '' }
<div data-checkout-fields${ server.saved ? ' hidden' : '' }>
${ text( 'full_name', held.full_name ) }${ select( 'state', names.state, held.state ) }${ select( 'city', names.city[ held.state ] || {}, held.city ) }
<div class="mizzey-field mizzey-picker mizzey-checkout__district"><label class="mizzey-field__label" for="mizzey-checkout-district">District</label><span class="mizzey-field__box">
<input type="text" class="mizzey-field__control mizzey-picker__control" id="mizzey-checkout-district" name="district" data-picker=""${ Object.keys( districts ).length ? '' : ' disabled' }>
<button type="button" class="mizzey-picker__back" aria-haspopup="dialog" aria-expanded="false" aria-controls="mizzey-checkout-district-popup">Choose from the list</button>${ popup( 'district', `${ Object.entries( districts ).map( ( [ code, label ], at ) => `<li class="mizzey-picker__option" role="option" id="d-${ at }" aria-selected="false" data-value="${ code }" data-label="${ label }">${ label }</li>` ).join( '' ) }` ) }</span>
${ line( 'district', ` data-parent-hint="Choose a city first." data-unlisted-hint="Type your district." data-unlisted-label="${ names.unlisted }"` ) }
<div class="mizzey-checkout__unlisted"><label><input type="checkbox" name="district_unlisted" value="1">${ names.unlisted }</label></div><span role="status" data-checkout-district-status></span></div>
<div role="radiogroup" id="mizzey-checkout-place">${ [ 'apartment', 'villa', 'office' ].map( ( kind ) => radio( 'place', kind, 'apartment', 'kind' ) ).join( '' ) }</div>
${ text( 'address_1' ) }<div data-checkout-flat>${ text( 'building' ) }${ text( 'floor' ) }${ text( 'apartment' ) }</div><div data-checkout-villa hidden>${ text( 'villa' ) }</div>${ text( 'landmark' ) }
${ text( 'phone', held.phone, ' data-mizzey-phone inputmode="tel"' ) }${ text( 'email', held.email ) }
<input type="password" name="account_password"><input type="text" name="card_number" autocomplete="cc-number"><input type="text" name="otp" autocomplete="one-time-code"></div>
<button type="submit" data-checkout-continue data-mizzey-busy="Saving">Continue</button></div></section></form>
<section data-checkout-shipping${ hidden( 'shipping' ) }><h2 id="mizzey-checkout-shipping-title" tabindex="-1">Shipping</h2><form data-checkout-shipping-form><input type="hidden" name="_mizzey_shipping" value="nonce-of-shipping"><div role="radiogroup">${ [ 'flat:1', 'fast:2' ].map( ( rate ) => radio( 'rate', rate, server.rate ) ).join( '' ) }</div><button data-checkout-to-payment>Continue</button></form></section>
<section data-checkout-payment${ hidden( 'payment' ) }><h2 id="mizzey-checkout-payment-title" tabindex="-1">Payment</h2><form data-checkout-payment-form><input type="hidden" name="_mizzey_payment" value="nonce-of-payment"><div role="radiogroup">${ [ 'card', 'cod', 'wallet' ].map( ( method ) => radio( 'method', method, server.method ) ).join( '' ) }</div><button data-checkout-to-review>Continue</button></form></section>
<section data-checkout-review${ hidden( 'review' ) }><h2 id="mizzey-checkout-review-title" tabindex="-1">Review</h2><div data-checkout-note><textarea id="mizzey-checkout-note" name="note" rows="3" form="mizzey-checkout-place-form"></textarea></div>
<div data-checkout-terms><input type="checkbox" name="terms" value="1"></div><input type="text" name="coupon_code"><form id="mizzey-checkout-place-form" data-checkout-place-form><input type="hidden" name="_mizzey_place" value="nonce-of-place"></form><button type="button" data-checkout-place>Place order</button></section>
</div></div><footer>${ link( 'mizzey-footer__language' ) }</footer></div></body></html>`;
};

// Before the page's own scripts: what waits in the tab, and every focus the page moves.
const WATCH = `window.focused = []; addEventListener('focusin', (event) => focused.push(event.target.name || event.target.id || event.target.className), true);
try { window.waiting = sessionStorage.getItem('${ KEY }'); } catch { window.waiting = null; }`;
const TYPED = { full_name: 'Mona Adel', address_1: '12 Abbas El Akkad', building: '12', floor: '3', apartment: '7', landmark: 'Next to the bakery', email: 'shopper@example.test' };
const SECRETS = { account_password: 'secret-one', card_number: '4111111111111111', otp: '987654', coupon_code: 'CODE10' };

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const failures = [];
	const check = async ( name, body ) => {
		try {
			await body();
			console.log( 'ok - ' + name );
		} catch ( error ) {
			failures.push( name );
			console.log( 'not ok - ' + name + '\n' + String( error.message ).slice( 0, 900 ) );
		}
	};
	for ( const engine of [ 'chromium', 'webkit' ].filter( ( name ) => ! process.argv[ 2 ] || name === process.argv[ 2 ] ) ) {
		const browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : { headless: true } ).catch( () => null );
		if ( ! browser ) {
			failures.push( engine );
			console.log( `not ok - ${ engine } was not found` );
			continue;
		}
		for ( const from of [ 'en', 'ar' ] ) {
			for ( const [ width, height ] of [ [ 1440, 900 ], [ 390, 844 ] ] ) {
				const to = from === 'en' ? 'ar' : 'en';
				const touch = width < 1024;
				const at = `${ engine } ${ from } to ${ to } ${ width }`;
				const home = ( lang, step ) => ORIGIN + ( lang === 'ar' ? '/ar' : '' ) + '/checkout/' + ( step && step !== 'address' ? '?step=' + step : '' );
				/** A tab of its own with its own small server. */
				const start = async ( step, options = {}, init = '' ) => {
					const context = await browser.newContext( { viewport: { width, height }, ...( touch ? { hasTouch: true, isMobile: true } : {} ) } );
					const server = { held: {}, shopper: 'one', rate: 'flat:1', method: 'card', saved: false, helper: 'on', asked: [], posts: [], pages: [], ...options };
					const tab = await context.newPage();
					tab.setDefaultTimeout( 5000 );
					const errors = [];
					tab.on( 'pageerror', ( error ) => errors.push( error.message ) );
					tab.on( 'console', ( message ) => message.type() === 'error' && errors.push( message.text() ) );
					if ( init ) { await tab.addInitScript( init ); }
					await tab.addInitScript( WATCH );
					await tab.route( ORIGIN + '/**', async ( route ) => {
						const request = route.request();
						const url = new URL( request.url() );
						if ( url.pathname.startsWith( '/theme/' ) ) {
							if ( url.pathname.endsWith( 'checkout-language.js' ) ) {
								server.asked.push( 'helper' );
								if ( server.helper === 'gone' ) { return route.fulfill( { status: 404, body: '' } ); }
								if ( server.helper === 'once' ) { server.helper = 'on'; return route.abort(); }
								if ( server.helper === 'slow' ) { await new Promise( ( done ) => { setTimeout( done, 500 ); } ); }
								if ( server.helper === 'held' ) { await new Promise( ( done ) => { server.release = done; } ); }
							}
							const old = url.pathname.endsWith( 'checkout-page.js' ) && process.env.MIZZEY_CHECKOUT_PAGE_JS;
							const file = old || path.join( THEME, url.pathname.replace( '/theme/', '' ) );
							return fs.existsSync( file ) ? route.fulfill( { contentType: { '.css': 'text/css', '.js': 'text/javascript' }[ path.extname( file ) ] || 'application/octet-stream', body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
						}
						if ( url.pathname.startsWith( '/cart' ) ) {
							server.asked.push( 'rate ' + JSON.parse( request.postData() || '{}' ).rate_id );
							return route.fulfill( { contentType: 'application/json', headers: { Nonce: 'next' }, body: '{}' } );
						}
						if ( request.method() === 'POST' ) {
							const body = request.postData() || '';
							if ( server.lists === 'down' ) { return route.abort(); }
							const field = ( name ) => ( body.match( new RegExp( `name="${ name }"\\r\\n\\r\\n([^\\r]*)` ) ) || [] )[ 1 ] || '';
							if ( ! body.includes( 'name="mizzey_checkout_refresh"' ) ) {
								server.posts.push( `${ field( 'state' ) } ${ field( 'city' ) } ${ field( 'district' ) }`.trim() );
								return route.fulfill( { contentType: 'application/json', body: JSON.stringify( { ok: false, errors: server.refuse, message: server.message } ) } );
							}
							if ( server.lists === 'lost' ) { return route.abort(); }
							if ( server.lists === 'held' ) { await new Promise( ( done ) => { server.release = done; } ); }
							const names = PLACES[ url.pathname.startsWith( '/ar/' ) ? 'ar' : 'en' ];
							server.asked.push( `lists ${ field( 'state' ) } ${ field( 'city' ) }`.trim() );
							return route.fulfill( { contentType: 'application/json', body: JSON.stringify( { city: names.city[ field( 'state' ) ] || {}, district: names.district[ field( 'city' ) ] || {}, search: {} } ) } );
						}
						server.pages.push( url.pathname );
						if ( server.stall && url.pathname !== new URL( home( from ) ).pathname ) { await new Promise( ( done ) => { setTimeout( done, server.stall ); } ); }
						return route.fulfill( { contentType: 'text/html', body: page( url, server ) } ).catch( () => {} );
					} );
					await tab.goto( home( from, step ), { waitUntil: 'load' } );
					return { tab, server, errors, context };
				};
				const LINK = touch ? '.mizzey-footer__language' : '.mizzey-checkout__link';
				/** The language link, pressed as a shopper presses it, until the other page has settled. */
				const cross = async ( { tab, server }, lang = to, step = 'address', press = null ) => {
					server.asked.length = 0;
					const link = tab.locator( LINK );
					await Promise.all( [ tab.waitForURL( home( lang, step ), { waitUntil: 'load' } ), press ? press( link ) : ( touch ? link.tap() : link.click() ) ] );
					await tab.waitForTimeout( 250 );
					server.asked = server.asked.filter( ( one ) => one !== 'helper' );
				};
				const read = ( tab ) => tab.evaluate( ( key ) => {
					const all = ( name ) => [ ...document.querySelectorAll( `[name="${ name }"]` ) ];
					const out = {};
					for ( const name of [ 'full_name', 'state', 'city', 'district', 'address_1', 'building', 'floor', 'apartment', 'villa', 'landmark', 'phone', 'email', 'note', 'account_password', 'card_number', 'otp', 'coupon_code' ] ) { out[ name ] = all( name )[ 0 ].value; }
					for ( const name of [ 'address_id', 'place', 'rate', 'method' ] ) { out[ name ] = all( name ).find( ( one ) => one.checked )?.value; }
					for ( const name of [ 'state', 'city' ] ) { out[ name + '_shown' ] = document.getElementById( `mizzey-checkout-${ name }-search` ).value; }
					let left = null;
					try { left = sessionStorage.getItem( key ); } catch { /* refused */ }
					return { ...out, left, waiting: window.waiting, focused: window.focused, unlisted: all( 'district_unlisted' )[ 0 ].checked, terms: all( 'terms' )[ 0 ].checked,
						wrong: document.querySelectorAll( '.is-error, [aria-invalid]' ).length, said: document.querySelectorAll( '.mizzey-field__message-text, .mizzey-checkout__said, .mizzey-offline' ).length, active: document.activeElement.tagName, scroll: scrollY };
				}, KEY );
				const has = ( got, want ) => assert.deepEqual( Object.fromEntries( Object.keys( want ).map( ( name ) => [ name, got[ name ] ] ) ), want );
				const quiet = ( got, errors ) => {
					has( got, { wrong: 0, said: 0, focused: [], active: 'BODY', left: null, scroll: 0 } );
					assert.deepEqual( errors, [], 'no console error' );
				};
				const pick = async ( tab, name, label ) => {
					const box = name === 'district' ? '#mizzey-checkout-district' : `#mizzey-checkout-${ name }-search`;
					await tab.locator( `${ box }:not([disabled])` ).click();
					await tab.locator( `#mizzey-checkout-${ name }-list [role="option"]`, { hasText: label } ).click();
				};
				// A card is pressed, not its radio, as a shopper does.
				const choose = ( tab, name, value ) => tab.locator( 'label', { has: tab.locator( `[name="${ name }"][value="${ value }"]` ) } ).click();
				const fill = async ( tab, lang, listed = true ) => {
					for ( const [ name, value ] of Object.entries( TYPED ) ) { await tab.locator( `[name="${ name }"]` ).fill( value ); }
					await tab.locator( '[name="phone"]' ).pressSequentially( '1012345678' );
					await pick( tab, 'state', PLACES[ lang ].state.EGC );
					await pick( tab, 'city', PLACES[ lang ].city.EGC.c1 );
					if ( listed ) { await pick( tab, 'district', PLACES[ lang ].district.c1.d2 ); }
				};
				const shown = ( lang ) => ( { ...TYPED, state: 'EGC', state_shown: PLACES[ lang ].state.EGC, city: 'c1', city_shown: PLACES[ lang ].city.EGC.c1, district: PLACES[ lang ].district.c1.d2, unlisted: false } );

				await check( `${ at }: the typed address comes back in the other language's names, and back again; nothing secret is kept`, async () => {
					const one = await start( 'address' );
					const { tab, errors } = one;
					await fill( tab, from );
					await choose( tab, 'place', 'office' );
					const phone = ( await read( tab ) ).phone;
					await tab.evaluate( ( secrets ) => {
						for ( const [ name, value ] of Object.entries( secrets ) ) { document.querySelector( `[name="${ name }"]` ).value = value; }
						document.querySelector( '[name="terms"]' ).checked = true;
					}, SECRETS );
					await cross( one );
					const got = await read( tab );
					has( got, { ...shown( to ), phone, place: 'office' } );
					assert.match( phone, /^\d+ \d+ \d+$/, 'the number stays grouped as the field draws it' );
					has( got, { account_password: '', card_number: '', otp: '', coupon_code: '', terms: false } );
					quiet( got, errors );
					assert.deepEqual( one.server.asked, [ 'lists EGC c1' ], 'both lists come in one answer' );
					assert.equal( await tab.locator( 'label[for="mizzey-checkout-apartment"]' ).textContent(), 'Office', 'the page answers the kind of place' );
					for ( const secret of [ ...Object.values( SECRETS ), 'nonce', 'terms' ] ) { assert.ok( ! got.waiting.includes( secret ), `${ secret } was kept` ); }
					assert.ok( ! got.waiting.includes( PLACES[ from ].state.EGC ) && ! got.waiting.includes( PLACES[ from ].city.EGC.c1 ), 'places go by code' );
					await cross( one, from );
					const again = await read( tab );
					has( again, { ...shown( from ), phone, place: 'office' } );
					quiet( again, errors );
					await tab.goto( home( to ), { waitUntil: 'load' } );
					await tab.waitForTimeout( 100 );
					has( await read( tab ), { full_name: '', state: '', phone: '', left: null } );
					await one.context.close();
				} );
				await check( `${ at }: a villa and a district that is not listed come back as typed`, async () => {
					const one = await start( 'address' );
					const { tab, errors } = one;
					await fill( tab, from, false );
					await pick( tab, 'district', PLACES[ from ].unlisted );
					await tab.locator( '#mizzey-checkout-district' ).fill( 'New Quarter' );
					await choose( tab, 'place', 'villa' );
					await tab.locator( '[name="villa"]' ).fill( '44' );
					await cross( one );
					const got = await read( tab );
					has( got, { city: 'c1', district: 'New Quarter', unlisted: true, place: 'villa', villa: '44' } );
					quiet( got, errors );
					assert.equal( await tab.locator( '[data-checkout-villa]' ).isVisible(), true );
					await one.context.close();
				} );
				await check( `${ at }: a place the server already drew asks for no list; a field emptied stays empty`, async () => {
					const one = await start( 'address', { held: { state: 'EGC', city: 'c1', full_name: 'Old Name' } } );
					await pick( one.tab, 'district', PLACES[ from ].district.c1.d2 );
					await one.tab.locator( '[name="full_name"]' ).fill( '' );
					await cross( one );
					const got = await read( one.tab );
					has( got, { full_name: '', state: 'EGC', city: 'c1', district: PLACES[ to ].district.c1.d2 } );
					assert.deepEqual( one.server.asked, [] );
					quiet( got, one.errors );
					await one.context.close();
				} );
				await check( `${ at }: another governorate than the one the server drew comes back with its city and district`, async () => {
					const one = await start( 'address', { held: { state: 'EGC', city: 'c1' } } );
					await pick( one.tab, 'state', PLACES[ from ].state.EGGZ );
					await pick( one.tab, 'city', PLACES[ from ].city.EGGZ.c3 );
					await pick( one.tab, 'district', PLACES[ from ].district.c3.d4 );
					await cross( one );
					const got = await read( one.tab );
					has( got, { state: 'EGGZ', city: 'c3', city_shown: PLACES[ to ].city.EGGZ.c3, district: PLACES[ to ].district.c3.d4 } );
					assert.deepEqual( one.server.asked, [ 'lists EGGZ c3' ] );
					quiet( got, one.errors );
					await one.context.close();
				} );
				await check( `${ at }: Continue pressed while the kept places are on their way waits for them, and its refusal is said`, async () => {
					const one = await start( 'address', { refuse: { phone: 'Enter a mobile number.' } } );
					const { tab, server, errors } = one;
					await fill( tab, from );
					server.lists = 'held';
					await cross( one );
					has( await read( tab ), { state: 'EGC', district: '' } );
					const button = tab.locator( '[data-checkout-continue]' );
					// The second press meets a busy button: it is forced, or the test would wait for the button instead.
					for ( const force of [ false, true ] ) { await ( touch ? button.tap( { force } ) : button.click( { force } ) ); }
					await tab.waitForTimeout( 300 );
					assert.deepEqual( server.posts, [], 'nothing goes without the places' );
					assert.equal( await button.getAttribute( 'aria-busy' ), 'true', 'the button waits' );
					server.release();
					await tab.waitForFunction( () => ! document.querySelector( '[data-checkout-continue]' ).hasAttribute( 'aria-busy' ) );
					assert.deepEqual( server.posts, [ `EGC c1 ${ PLACES[ to ].district.c1.d2 }` ], 'one step, with the places' );
					const got = await read( tab );
					has( got, { ...shown( to ), wrong: 2, focused: got.focused } );
					assert.equal( await tab.locator( '#mizzey-checkout-phone-message' ).textContent(), 'Enter a mobile number.' );
					assert.equal( await tab.evaluate( () => document.activeElement.name ), 'phone' );
					assert.deepEqual( errors, [] );
					await one.context.close();
				} );
				// Real seconds, so one language pair at both widths.
				if ( from === 'en' ) await check( `${ at }: kept places whose list hangs hold Continue five seconds at most, and the late list still fills them`, async () => {
					const one = await start( 'address', { refuse: { city: 'Choose a city.', district: 'Choose a district.' } } );
					const { tab, server, errors } = one;
					await fill( tab, from );
					server.lists = 'held';
					await cross( one );
					const button = tab.locator( '[data-checkout-continue]' );
					const began = Date.now();
					const went = tab.waitForRequest( ( request ) => request.method() === 'POST', { timeout: 8000 } );
					await ( touch ? button.tap() : button.click() );
					await went;
					const took = Date.now() - began;
					assert.ok( took >= 4500 && took < 7000, `the step went after ${ took } ms` );
					await tab.waitForFunction( () => ! document.querySelector( '[data-checkout-continue]' ).hasAttribute( 'aria-busy' ) );
					assert.deepEqual( server.posts, [ 'EGC' ], 'the server decides' );
					assert.equal( await tab.locator( '#mizzey-checkout-city-message' ).textContent(), 'Choose a city.' );
					server.release();
					await tab.waitForFunction( () => document.querySelector( '[name="city"]' ).value === 'c1' && document.querySelector( '[name="district"]' ).value );
					has( await read( tab ), { ...shown( to ), wrong: 0 } );
					assert.deepEqual( errors, [] );
					await one.context.close();
				} );
				await check( `${ at }: places chosen by hand while the kept ones hang end the wait`, async () => {
					// Pressed after the choice, then before it: the shopper's own places go, never the kept ones.
					for ( const first of [ false, true ] ) {
						const one = await start( 'address', { refuse: { phone: 'Enter a mobile number.' } } );
						const { tab, server, errors } = one;
						await fill( tab, from );
						server.lists = 'held';
						await cross( one );
						server.lists = '';
						const button = tab.locator( '[data-checkout-continue]' );
						const went = tab.waitForRequest( ( request ) => request.method() === 'POST' && ! ( request.postData() || '' ).includes( 'mizzey_checkout_refresh' ), { timeout: 4000 } );
						const press = () => ( touch ? button.tap() : button.click() );
						if ( first ) { await press(); }
						await pick( tab, 'state', PLACES[ to ].state.EGGZ );
						const chosen = Date.now();
						if ( ! first ) {
							await pick( tab, 'city', PLACES[ to ].city.EGGZ.c3 );
							await pick( tab, 'district', PLACES[ to ].district.c3.d4 );
							await press();
						}
						await went;
						assert.ok( ! first || Date.now() - chosen < 1000, 'the choice ends the wait' );
						await tab.waitForFunction( () => ! document.querySelector( '[data-checkout-continue]' ).hasAttribute( 'aria-busy' ) );
						assert.deepEqual( server.posts, [ first ? 'EGGZ' : `EGGZ c3 ${ PLACES[ to ].district.c3.d4 }` ] );
						server.release();
						await tab.waitForTimeout( 200 );
						assert.equal( ( await read( tab ) ).state, 'EGGZ', 'the late answer changes nothing' );
						assert.deepEqual( errors, [] );
						await one.context.close();
					}
				} );
				await check( `${ at }: kept places whose list is lost never hold Continue, and a refusal with no field is said`, async () => {
					const one = await start( 'address' );
					const { tab, server } = one;
					await fill( tab, from );
					server.lists = 'lost';
					await cross( one );
					assert.equal( await tab.locator( '#mizzey-checkout-city-message' ).textContent(), MESSAGES.failed );
					server.lists = '';
					const press = async ( message ) => {
						server.message = message;
						await tab.locator( '[data-checkout-continue]' ).click();
						await tab.waitForFunction( () => ! document.querySelector( '[data-checkout-continue]' ).hasAttribute( 'aria-busy' ) );
					};
					await press( 'Your session has expired.' );
					assert.deepEqual( server.posts, [ 'EGC' ] );
					assert.equal( await tab.evaluate( () => document.activeElement.id ), 'mizzey-checkout-city-search', 'the first field in error' );
					// Its focus asks for the list again, and it is picked by hand; a refusal that names no field is said above.
					await tab.waitForFunction( () => document.querySelectorAll( '[name="city"] option' ).length > 1 );
					await tab.keyboard.press( 'Escape' );
					await pick( tab, 'city', PLACES[ to ].city.EGC.c1 );
					await pick( tab, 'district', PLACES[ to ].district.c1.d2 );
					for ( const [ message, said ] of [ [ 'Your session has expired.', 'Your session has expired.' ], [ undefined, MESSAGES.failed ] ] ) {
						await press( message );
						assert.equal( await tab.locator( '[data-checkout-alert]' ).isVisible(), true );
						assert.equal( await tab.locator( '[data-checkout-alert-text]' ).textContent(), said );
					}
					await one.context.close();
				} );
				await check( `${ at }: Continue's own sentence stays while a list that failed is asked for again`, async () => {
					const one = await start( 'address', { refuse: { city: 'Choose a city.' } } );
					const { tab, server } = one;
					const said = () => tab.locator( '#mizzey-checkout-city-message' ).textContent();
					server.lists = 'down';
					await pick( tab, 'state', PLACES[ from ].state.EGC );
					await tab.waitForFunction( ( words ) => document.querySelector( '#mizzey-checkout-city-message' ).textContent === words, MESSAGES.failed );
					server.lists = '';
					server.asked.length = 0;
					await tab.locator( '[data-checkout-continue]' ).click();
					await tab.waitForFunction( () => document.querySelectorAll( '[name="city"] option' ).length > 1 );
					assert.equal( await said(), 'Choose a city.' );
					assert.equal( await tab.locator( '[name="city"]' ).getAttribute( 'aria-invalid' ), 'true' );
					await one.context.close();
				} );
				await check( `${ at }: a district typed while its list is on its way survives Choose from the list`, async () => {
					const one = await start( 'address', { held: { state: 'EGC', city: 'c1' } } );
					const { tab, server } = one;
					server.lists = 'held';
					const asked = tab.waitForRequest( ( request ) => request.method() === 'POST' );
					await tab.evaluate( () => { const city = document.querySelector( '[name="city"]' ); city.value = 'c2'; city.dispatchEvent( new Event( 'change', { bubbles: true } ) ); } );
					await tab.evaluate( () => { const box = document.querySelector( '[name="district_unlisted"]' ); box.checked = true; box.dispatchEvent( new Event( 'change', { bubbles: true } ) ); document.querySelector( '#mizzey-checkout-district' ).value = 'New Quarter'; } );
					await tab.evaluate( () => { const box = document.querySelector( '[name="district_unlisted"]' ); box.checked = false; box.dispatchEvent( new Event( 'change', { bubbles: true } ) ); } );
					await asked;
					await tab.waitForTimeout( 100 );
					server.release();
					await tab.waitForFunction( ( label ) => document.querySelector( '#mizzey-checkout-district-list' ).textContent.includes( label ), PLACES[ from ].district.c2.d3 );
					await tab.keyboard.press( 'Escape' );
					await tab.waitForFunction( () => document.querySelector( '[name="district_unlisted"]' ).checked );
					has( await read( tab ), { district: 'New Quarter', unlisted: true } );
					await one.context.close();
				} );
				await check( `${ at }: a saved address picked for the order stays picked`, async () => {
					const one = await start( 'address', { saved: true } );
					await choose( one.tab, 'address_id', '8' );
					await cross( one );
					const got = await read( one.tab );
					has( got, { address_id: '8' } );
					assert.equal( await one.tab.locator( '.mizzey-checkout__saved.is-selected input' ).inputValue(), '8' );
					quiet( got, one.errors );
					await one.context.close();
				} );
				await check( `${ at }: a delivery option, a payment option and the order note come back on their steps`, async () => {
					const one = await start( 'shipping' );
					const { tab, server, errors } = one;
					await choose( tab, 'rate', 'fast:2' );
					await tab.waitForTimeout( 100 );
					await cross( one, to, 'shipping' );
					let got = await read( tab );
					has( got, { rate: 'fast:2' } );
					assert.deepEqual( server.asked, [ 'rate fast:2' ], 'the price is asked once, as for a press' );
					quiet( got, errors );
					server.rate = 'fast:2';
					await cross( one, from, 'shipping' );
					has( await read( tab ), { rate: 'fast:2' } );
					assert.deepEqual( server.asked, [], 'and not when the server has it' );
					await tab.goto( home( from, 'payment' ), { waitUntil: 'load' } );
					await choose( tab, 'method', 'cod' );
					await cross( one, to, 'payment' );
					got = await read( tab );
					has( got, { method: 'cod' } );
					quiet( got, errors );
					await tab.goto( home( from, 'review' ), { waitUntil: 'load' } );
					await tab.locator( '[name="note"]' ).fill( 'Ring twice.\nThen call.' );
					await tab.locator( '[name="terms"]' ).check();
					await cross( one, to, 'review' );
					got = await read( tab );
					has( got, { note: 'Ring twice.\nThen call.', terms: false } );
					quiet( got, errors );
					await one.context.close();
				} );
				await check( `${ at }: the keyboard's Enter keeps it too`, async () => {
					const one = await start( 'address' );
					await one.tab.locator( '[name="full_name"]' ).fill( 'Mona Adel' );
					await cross( one, to, 'address', async ( link ) => { await link.focus(); await one.tab.keyboard.press( 'Enter' ); } );
					has( await read( one.tab ), { full_name: 'Mona Adel' } );
					await one.context.close();
				} );
				await check( `${ at }: a press before the helper is here waits for it; one that never comes leaves a plain link`, async () => {
					const one = await start( 'address', { helper: 'slow' } );
					await one.tab.locator( '[name="full_name"]' ).fill( 'Mona Adel' );
					await cross( one );
					await one.tab.waitForFunction( () => document.querySelector( '[name="full_name"]' ).value === 'Mona Adel' );
					await one.context.close();
					const two = await start( 'address', { helper: 'gone' } );
					await two.tab.locator( '[name="full_name"]' ).fill( 'Mona Adel' );
					await cross( two );
					has( await read( two.tab ), { full_name: '', left: null } );
					await two.context.close();
				} );
				await check( `${ at }: a helper that stalls holds a press 1.5 seconds, then the plain link goes, once, and nothing goes later`, async () => {
					const one = await start( 'address', { helper: 'held', stall: 1500 } );
					const { tab, server } = one;
					server.pages.length = 0;
					const press = () => ( touch ? tab.locator( LINK ).tap( { noWaitAfter: true } ) : tab.locator( LINK ).click( { noWaitAfter: true } ) );
					const began = Date.now();
					const asked = tab.waitForRequest( ( request ) => request.isNavigationRequest(), { timeout: 4000 } );
					await press();
					await press();
					await asked;
					const took = Date.now() - began;
					assert.ok( took >= 1300 && took < 2600, `the plain link went after ${ took } ms` );
					// The file comes while the plain link's page is still on its way: it starts nothing.
					server.release();
					await tab.waitForURL( home( to ), { waitUntil: 'load' } );
					await tab.waitForTimeout( 400 );
					assert.equal( server.pages.length, 1, 'one page was asked for: ' + server.pages );
					has( await read( tab ), { full_name: '', left: null } );
					await one.context.close();
				} );
				await check( `${ at }: a press still waiting when Place order is pressed does not leave the order`, async () => {
					const one = await start( 'review', { helper: 'held' } );
					const { tab, server } = one;
					server.pages.length = 0;
					// The store's answer to the order is still on its way.
					await tab.route( ORIGIN + '/cart**', () => {} );
					await tab.locator( '[name="terms"]' ).check();
					await ( touch ? tab.locator( LINK ).tap( { noWaitAfter: true } ) : tab.locator( LINK ).click( { noWaitAfter: true } ) );
					await tab.locator( '[data-checkout-place]' ).click();
					await tab.waitForTimeout( 1900 );
					assert.deepEqual( [ tab.url(), server.pages ], [ home( from, 'review' ), [] ] );
					await one.context.close();
				} );
				await check( `${ at }: a link pressed after Place order, its file here, does not leave the order`, async () => {
					const one = await start( 'review' );
					const { tab, server } = one;
					await tab.locator( LINK ).focus();
					await tab.waitForTimeout( 300 );
					server.pages.length = 0;
					await tab.route( ORIGIN + '/cart**', () => {} );
					await tab.locator( '[name="terms"]' ).check();
					await tab.locator( '[data-checkout-place]' ).click();
					await ( touch ? tab.locator( LINK ).tap( { noWaitAfter: true } ) : tab.locator( LINK ).click( { noWaitAfter: true } ) );
					await tab.waitForTimeout( 500 );
					assert.deepEqual( [ tab.url(), server.pages ], [ home( from, 'review' ), [] ] );
					await one.context.close();
				} );
				await check( `${ at }: an order found after a lost answer is gone to, with nothing sent or said while its page comes`, async () => {
					const one = await start( 'review' );
					const { tab } = one;
					let placed = 0;
					let made = false;
					const looked = [];
					await tab.route( ORIGIN + '/checkout', ( route ) => { placed++; return route.abort(); } );
					await tab.route( ORIGIN + '/placed', ( route ) => {
						looked.push( made );
						return made ? route.fulfill( { contentType: 'application/json', body: JSON.stringify( { url: ORIGIN + '/order/' } ) } ) : route.abort();
					} );
					// The order's page is slow, and what the checkout says meanwhile is read by the page itself.
					let arrive;
					await tab.route( ORIGIN + '/order/', async ( route ) => { await new Promise( ( done ) => { arrive = done; } ); return route.fulfill( { contentType: 'text/html', body: '<title>Order</title>' } ).catch( () => {} ); } );
					const said = [];
					// The drawn offline line, as inc/checkout-page.php prints it for the script.
					await tab.evaluate( () => document.querySelector( '[data-checkout]' ).insertAdjacentHTML( 'beforeend', '<template data-checkout-offline><p class="mizzey-offline">Offline</p></template>' ) );
					await tab.exposeFunction( 'heard', ( text ) => { said.push( text ); } );
					await tab.locator( '[name="terms"]' ).check();
					await tab.locator( '[data-checkout-place]' ).click();
					await tab.waitForSelector( '.mizzey-offline', { state: 'attached' } );
					await tab.evaluate( () => {
						document.querySelectorAll( '.mizzey-offline' ).forEach( ( line ) => line.remove() );
						new MutationObserver( () => { if ( document.querySelector( '.mizzey-offline' ) ) { window.heard( 'offline' ); } } ).observe( document.body, { childList: true, subtree: true } );
					} );
					made = true;
					await tab.locator( '[data-checkout-place]' ).click();
					await tab.waitForTimeout( 900 );
					assert.deepEqual( { placed, looked, said }, { placed: 1, looked: [ false, true ], said: [] } );
					assert.ok( arrive, 'the order page was asked for' );
					arrive();
					await tab.waitForURL( ORIGIN + '/order/' );
					await one.context.close();
				} );
				await check( `${ at }: a file that failed on the way to the link is asked for again by the press`, async () => {
					const one = await start( 'address', { helper: 'once' } );
					await one.tab.locator( '[name="full_name"]' ).fill( 'Mona Adel' );
					const failed = one.tab.waitForEvent( 'requestfailed' );
					await one.tab.locator( LINK ).focus();
					await failed;
					await one.tab.waitForTimeout( 100 );
					await cross( one );
					has( await read( one.tab ), { full_name: 'Mona Adel', left: null } );
					await one.context.close();
				} );
				await check( `${ at }: a choice made before the late file came is left as it is`, async () => {
					const late = async ( step, values, act ) => {
						const one = await start( step );
						await one.tab.evaluate( ( [ key, copy ] ) => sessionStorage.setItem( key, JSON.stringify( { at: Date.now(), ...copy } ) ), [ KEY, { step, shopper: 'one', to, values } ] );
						one.server.helper = 'held';
						// WebKit holds the load event for the late file, so the file's own request is what is waited for.
						const asked = one.tab.waitForRequest( /checkout-language\.js/ );
						await one.tab.goto( home( to, step ), { waitUntil: 'domcontentloaded' } );
						await asked;
						await act( one.tab );
						one.server.release();
						await one.tab.waitForFunction( ( key ) => ! sessionStorage.getItem( key ), KEY );
						await one.tab.waitForTimeout( 200 );
						const got = await read( one.tab );
						assert.deepEqual( one.errors, [] );
						await one.context.close();
						return got;
					};
					// The server drew card, cash was kept, and the shopper pressed wallet.
					has( await late( 'payment', { method: 'cod' }, ( tab ) => choose( tab, 'method', 'wallet' ) ), { method: 'wallet' } );
					has( await late( 'address', { state: 'EGC', city: 'c1', code: 'd2', district: 'x', unlisted: false }, ( tab ) => pick( tab, 'state', PLACES[ to ].state.EGGZ ) ), { state: 'EGGZ', city: '', district: '' } );
				} );
				await check( `${ at }: an old copy, another step, another shopper and another language are dropped, not shown`, async () => {
					const one = await start( 'address' );
					const { tab, server, errors } = one;
					const plant = async ( change ) => {
						await tab.goto( home( from ), { waitUntil: 'load' } );
						await tab.evaluate( ( [ key, copy, late ] ) => sessionStorage.setItem( key, JSON.stringify( { at: Date.now() - late, ...copy } ) ), [ KEY, { step: 'address', shopper: 'one', to, values: { full_name: 'Mona Adel' }, ...change }, change.late || 0 ] );
						await tab.goto( home( to ), { waitUntil: 'load' } );
						await tab.waitForTimeout( 150 );
						return read( tab );
					};
					for ( const change of [ {}, { late: 14 * 60000 } ] ) { has( await plant( change ), { full_name: 'Mona Adel', left: null } ); }
					for ( const change of [ { late: ( 15 * 60000 ) + 1000 }, { late: -60000 }, { step: 'review' }, { shopper: 'two' }, { to: from } ] ) {
						has( await plant( change ), { full_name: '', left: null } );
					}
					await tab.goto( home( from ), { waitUntil: 'load' } );
					await tab.locator( '[name="full_name"]' ).fill( 'Mona Adel' );
					server.shopper = 'after sign-out';
					await cross( one );
					has( await read( tab ), { full_name: '', left: null } );
					assert.deepEqual( errors, [] );
					await one.context.close();
				} );
				await check( `${ at }: storage refused or full: the link works as today, with no console error`, async () => {
					for ( const init of [
						'Object.defineProperty(window, "sessionStorage", { get() { throw new DOMException("refused", "SecurityError"); } });',
						'Storage.prototype.setItem = () => { throw new DOMException("full", "QuotaExceededError"); };',
					] ) {
						const one = await start( 'address', {}, init );
						await one.tab.locator( '[name="full_name"]' ).fill( 'Mona Adel' );
						await cross( one );
						has( await read( one.tab ), { full_name: '', left: null } );
						assert.deepEqual( one.errors, [] );
						await one.context.close();
					}
				} );
				await check( `${ at }: a press for a new tab keeps nothing and is the browser's own`, async () => {
					const one = await start( 'address' );
					await one.tab.locator( '[name="full_name"]' ).fill( 'Mona Adel' );
					const got = await one.tab.evaluate( async ( [ selector, key ] ) => {
						const link = document.querySelector( selector );
						const out = [];
						// Read last, then stopped here, so no tab opens.
						addEventListener( 'click', ( event ) => { out.push( event.defaultPrevented ); event.preventDefault(); } );
						for ( const name of [ 'ctrlKey', 'metaKey', 'shiftKey', 'altKey' ] ) { link.dispatchEvent( new MouseEvent( 'click', { bubbles: true, cancelable: true, [ name ]: true } ) ); }
						await new Promise( ( done ) => { setTimeout( done, 200 ); } );
						return { out, left: sessionStorage.getItem( key ) };
					}, [ LINK, KEY ] );
					assert.deepEqual( got, { out: [ false, false, false, false ], left: null } );
					await one.context.close();
				} );
				await check( `${ at }: the browser's Back after the switch is the page as now, and the file is in no plain load`, async () => {
					const one = await start( 'address' );
					assert.deepEqual( one.server.asked, [], 'the helper is not in the page load' );
					await one.tab.locator( '[name="full_name"]' ).fill( 'Mona Adel' );
					await cross( one );
					await one.tab.goBack( { waitUntil: 'load' } );
					await one.tab.waitForTimeout( 150 );
					assert.equal( one.tab.url(), home( from ) );
					has( await read( one.tab ), { left: null, wrong: 0, active: 'BODY' } );
					assert.deepEqual( one.errors, [] );
					await one.context.close();
				} );
			}
		}
		await browser.close();
	}
	console.log( failures.length ? `${ failures.length } FAILED` : 'ALL PASSED' );
	process.exit( failures.length ? 1 : 0 );
} )();
