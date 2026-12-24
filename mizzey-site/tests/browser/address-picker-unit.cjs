/**
 * Database-free checks of the address picker (mizzey-theme/assets/js/address-picker.js and its stylesheet) in a real
 * browser, against the boards' district picker (C1-Checkout ck-address dependent_fields, C1-Components select): the
 * page is served by Playwright's request routing on a made-up address, so no site and no database are touched.
 * Run: node mizzey-site/tests/browser/address-picker-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const STYLES = [ 'tokens.css', 'fonts.css', 'base.css', 'components.css', 'address-picker.css', 'checkout-page.css', 'account-addresses.css' ];
const ICON = '<svg width="24" height="24" viewBox="0 0 24 24"><path d="M0 0h24v24H0z"/></svg>';

// The list the picker opens, as address_picker_popup() prints it: a sheet on a phone, a panel under the field on a desk.
const popup = ( id, title, search, none, options = '' ) => `<dialog class="mizzey-picker__popup" id="${ id }-popup" aria-labelledby="${ id }-popup-title"><div class="mizzey-overlay__panel" tabindex="-1">
<span class="mizzey-overlay__handle" aria-hidden="true"></span><div class="mizzey-overlay__header"><h2 class="mizzey-overlay__title" id="${ id }-popup-title">${ title }</h2><button type="button" class="mizzey-button mizzey-button--icon" aria-label="Close">${ ICON }</button></div>
<span class="mizzey-picker__search">${ ICON }<input type="text" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="true" aria-controls="${ id }-list" aria-label="${ search }" placeholder="${ search }"></span>
<ul class="mizzey-picker__options" id="${ id }-list" role="listbox" aria-label="${ title }" tabindex="-1">${ options }</ul>
<p class="mizzey-picker__none" role="status" data-none="${ none }"></p></div></dialog>`;
const FAILED = 'That did not work. Please try again.';
const NONE = 'No area matches. Check the spelling.';
const NO_DISTRICT = 'No area matches. Check the spelling, or choose My area is not listed.';

// The fields as checkout-page.php's choose() and district() and account-addresses.php's form_field() print them.
const select = ( id, name, label, options, chosen = '' ) => `<div class="mizzey-field mizzey-picker mizzey-checkout__select">
<label class="mizzey-field__label" for="${ id }">${ label }</label><span class="mizzey-field__box">
<select class="mizzey-field__control" id="${ id }" name="${ name }" aria-describedby="${ id }-message" data-picker=""${ options.length < 2 ? ' disabled' : '' }>
${ options.map( ( [ value, text, search ] ) => `<option value="${ value }"${ value === chosen ? ' selected' : '' }${ search ? ` data-search="${ search }"` : '' }>${ text }</option>` ).join( '' ) }
</select><span class="mizzey-picker__chevron" aria-hidden="true">${ ICON }</span><span class="mizzey-field__line" aria-hidden="true"></span>${ popup( id, label, name === 'state' ? 'Search governorates' : 'Search cities and areas', NONE ) }</span>
<span class="mizzey-field__helper" id="${ id }-message"></span></div>`;

const GOVERNORATES = {
	en: [ [ '', 'Choose a governorate' ], [ 'EGC', 'Cairo', 'Cairo|القاهرة' ], [ 'EGGZ', 'Giza', 'Giza|الجيزة' ], [ 'EGALX', 'Alexandria', 'Alexandria|الإسكندرية' ] ],
	ar: [ [ '', 'اختر المحافظة' ], [ 'EGC', 'القاهرة', 'Cairo|القاهرة' ], [ 'EGGZ', 'الجيزة', 'Giza|الجيزة' ], [ 'EGALX', 'الإسكندرية', 'Alexandria|الإسكندرية' ] ],
};

// My Account's address form, as form_field() prints a governorate the server found wrong.
const ACCOUNT = `<main class="mizzey-addresses" style="max-inline-size:480px;padding:16px"><form id="address">
<div class="mizzey-field mizzey-addresses__field mizzey-picker is-error mizzey-field--status" data-field="state"><label class="mizzey-field__label" for="mizzey-address-state">Governorate</label>
<span class="mizzey-field__box"><select id="mizzey-address-state" name="state" class="mizzey-field__control" required aria-invalid="true" aria-describedby="mizzey-address-state-message" data-picker="">
${ GOVERNORATES.en.map( ( [ value, text, search ] ) => `<option value="${ value }"${ search ? ` data-search="${ search }"` : '' }>${ text }</option>` ).join( '' ) }</select>
<span class="mizzey-picker__chevron" aria-hidden="true">${ ICON }</span>${ popup( 'mizzey-address-state', 'Governorate', 'Search governorates', NONE ) }<span class="mizzey-field__line" aria-hidden="true"></span><span class="mizzey-field__status" aria-hidden="true">${ ICON }</span></span>
<span id="mizzey-address-state-message" class="mizzey-field__message" role="alert">Choose a governorate.</span></div></form></main>`;

// The same form with a district typed by hand, and what the server answers to "Choose from the list".
const TYPED = `<main class="mizzey-addresses" data-failure="Try again." style="max-inline-size:480px;padding:16px"><h1 class="mizzey-account__title">Addresses</h1><form id="address" class="mizzey-addresses__form" action="/save/" method="post">
<select name="state"><option value="EGC" selected>Cairo</option></select><div data-field="city"><select name="city"><option value="Cairo" selected>Cairo</option></select></div>
<div class="mizzey-field mizzey-addresses__field mizzey-picker" data-field="district"><label class="mizzey-field__label" for="mizzey-address-district">District</label><span class="mizzey-field__box"><input id="mizzey-address-district" name="district" class="mizzey-field__control mizzey-picker__control" data-picker-typed type="text" value=""><button type="button" class="mizzey-picker__back" data-address-listed>Choose from the list</button></span></div>
<button type="submit">Save</button></form></main>`;
const LISTED = `<main class="mizzey-addresses"><div data-field="city"></div>${ select( 'mizzey-address-district', 'district', 'District', [ [ '', 'Choose a district' ], [ 'Maadi', 'Maadi' ], [ '__unlisted', 'My area is not listed' ] ] ).replace( '<div class="', '<div data-field="district" class="' ) }</main>`;

// The checkout as the store serves it: the steps' history script, the overlays' own (ui.js, overlay-motion.js), the
// header's (which marks the form a key brought the focus to) and the terms popup, with the real files.
const STORE = `<dialog class="mizzey-overlay mizzey-policies" id="mizzey-policies" aria-label="Terms"><div class="mizzey-overlay__panel" tabindex="-1"><div class="mizzey-overlay__header"><button type="button" aria-label="Close">x</button></div>
<button type="button" role="tab" data-mizzey-policy-tab="terms">Terms</button><div><div data-mizzey-policy-text="terms" tabindex="0">Words</div></div></div></dialog>
<script type="importmap">{"imports":{"mizzey-theme/phone":"/js/phone.js","@wordpress/interactivity":"/js/stub.js","mizzey-theme/overlay-motion":"/js/overlay-motion.js","mizzey-theme/policies":"/js/policies.js","mizzey-theme/address-sheet":"/js/address-sheet.js"}}</script>
<script src="/js/checkout-history.js"></script><script type="module" src="/js/ui.js"></script><script type="module" src="/js/header.js"></script><script type="module" src="/js/checkout-page.js"></script>`;
const STUB = 'export const store=()=>({state:{},actions:{}});export const getContext=()=>({});export const getElement=()=>({});export const getConfig=()=>({});export const withSyncEvent=(f)=>f;';

const page = ( lang, script = true ) => lang === 'typed' ? `<!doctype html><html lang="en"><head><meta charset="utf-8">
${ STYLES.map( ( file ) => `<link rel="stylesheet" href="/css/${ file }">` ).join( '' ) }</head><body>${ TYPED }
<script>window.inPlaceNavigation={push:(add)=>add({register:(name,script)=>document.querySelector(script.selector)&&script.mount(document.body,{first:true})})}</script><script src="/js/address-picker.js" defer></script><script src="/js/account-addresses.js" defer></script></body></html>` : lang === 'account' ? `<!doctype html><html lang="en"><head><meta charset="utf-8">
${ STYLES.map( ( file ) => `<link rel="stylesheet" href="/css/${ file }">` ).join( '' ) }</head><body>${ ACCOUNT }
<script src="/js/address-picker.js" defer></script></body></html>` : `<!doctype html><html lang="${ lang }" dir="${ lang === 'ar' ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
${ STYLES.map( ( file ) => `<link rel="stylesheet" href="/css/${ file }">` ).join( '' ) }</head><body>
<main class="mizzey-checkout" data-checkout data-messages='${ JSON.stringify( { failed: FAILED, cityHint: 'Choose a governorate first.' } ) }' style="max-inline-size:480px;padding:16px"><form id="address" data-checkout-form data-checkout-address><div data-checkout-done hidden></div><div data-checkout-open>
${ select( 'mizzey-checkout-state', 'state', lang === 'ar' ? 'المحافظة' : 'Governorate', GOVERNORATES[ lang ] ) }
${ select( 'mizzey-checkout-city', 'city', lang === 'ar' ? 'المدينة' : 'City or area', [ [ '', 'Choose a city' ] ] ) }
<div class="mizzey-field mizzey-picker mizzey-checkout__district"><label class="mizzey-field__label" for="mizzey-checkout-district">District</label>
<span class="mizzey-field__box">
<input type="text" class="mizzey-field__control mizzey-picker__control" id="mizzey-checkout-district" name="district" placeholder="Choose a district" data-choose="Choose a district" data-type="Type your district or area" data-picker="">
<span class="mizzey-picker__chevron" aria-hidden="true">${ ICON }</span><span class="mizzey-field__line" aria-hidden="true"></span>
<button type="button" class="mizzey-picker__back" aria-haspopup="dialog" aria-expanded="false" aria-controls="mizzey-checkout-district-popup">Choose from the list</button>
${ popup( 'mizzey-checkout-district', 'District', 'Search districts', NO_DISTRICT, `<li class="mizzey-picker__option" role="option" id="d-0" aria-selected="false" data-value="Maadi" data-search="Maadi|المعادي">Maadi</li>
<li class="mizzey-picker__option" role="option" id="d-1" aria-selected="false" data-value="Zamalek" data-search="Zamalek|الزمالك">Zamalek</li>
<li class="mizzey-picker__option mizzey-picker__option--unlisted" role="option" id="d-u" aria-selected="false" data-value="__unlisted" data-unlisted="">My area is not listed</li>` ) }</span>
<span class="mizzey-field__helper" id="mizzey-checkout-district-message" data-hint="" data-parent-hint="Choose a city first." data-unlisted-hint="Not on our list: the courier reads it as you type it." data-unlisted-label="My area is not listed"></span>
<div class="mizzey-checkout__unlisted"><label class="mizzey-check"><input type="checkbox" class="mizzey-check__box" name="district_unlisted" value="1"><span class="mizzey-check__tick" aria-hidden="true">${ ICON }</span><span>My area is not listed</span></label></div>
<span class="mizzey-visually-hidden" role="status" data-checkout-district-status></span></div>
<label><input type="checkbox" name="mizzey_terms"> I agree to the <a href="/terms/" data-mizzey-policies="terms">terms</a></label>
<button type="submit">Pay</button>
</div></form></main>
<script>
// What the checkout and the account do on a change: a new governorate clears the city and loads its cities.
window.changes = [];
window.submits = [];
document.getElementById('address').addEventListener('submit', (event) => { event.preventDefault(); window.submits.push(new FormData(event.target).get('state')); });
document.getElementById('address').addEventListener('change', (event) => {
	window.changes.push(event.target.name + '=' + event.target.value);
	if (event.target.name === 'state' && !window.quiet) {
		const city = event.target.form.elements.city;
		city.length = 1;
		const option = new Option(event.target.value === 'EGC' ? 'Nasr City' : 'Dokki', 'c1');
		option.dataset.search = event.target.value === 'EGC' ? 'Nasr City|مدينة نصر' : 'Dokki|الدقي';
		city.add(option);
		city.disabled = false;
	}
});
document.addEventListener('mizzey-picker-choose', (event) => window.changes.push('choose:' + event.detail.value + (event.detail.unlisted ? ':unlisted' : '')));
</script>
${ script ? '<script src="/js/address-picker.js" defer></script>' : '' }${ script === 'checkout' ? '<script type="importmap">{"imports":{"mizzey-theme/phone":"/js/phone.js","mizzey-theme/address-sheet":"/js/address-sheet.js"}}</script><script type="module" src="/js/checkout-page.js"></script>' : '' }${ script === 'store' ? STORE : '' }</body></html>`;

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
			console.log( 'not ok - ' + name + '\n' + error.message );
		}
	};
	const open = async ( browser, lang, options = {}, script = true ) => {
		const context = await browser.newContext( options );
		const tab = await context.newPage();
		const errors = [];
		tab.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await tab.route( ORIGIN + '/**', ( route ) => {
			const url = new URL( route.request().url() );
			if ( url.pathname === '/js/stub.js' ) {
				return route.fulfill( { status: 200, contentType: 'text/javascript', body: STUB } );
			}
			if ( url.pathname.startsWith( '/css/' ) || url.pathname.startsWith( '/js/' ) ) {
				const file = path.join( THEME, 'assets', url.pathname.slice( 1 ) );
				return route.fulfill( { status: 200, contentType: url.pathname.endsWith( '.css' ) ? 'text/css' : 'text/javascript', body: fs.existsSync( file ) ? fs.readFileSync( file ) : '' } );
			}
			return route.fulfill( { status: 200, contentType: 'text/html', body: page( lang, script ) } );
		} );
		await tab.goto( ORIGIN + '/checkout/' );
		await tab.waitForLoadState( 'load' );
		tab.errors = errors;
		assert.deepEqual( errors, [], 'the page runs without errors' );
		return tab;
	};
	const box = ( tab, selector ) => tab.locator( selector ).evaluate( ( node ) => {
		const rect = node.getBoundingClientRect();
		const style = getComputedStyle( node );
		return { x: Math.round( rect.x ), right: Math.round( rect.right ), y: Math.round( rect.y ), width: Math.round( rect.width ), height: Math.round( rect.height ), display: style.display,
			paddingStart: style.paddingInlineStart, paddingEnd: style.paddingInlineEnd, radius: style.borderTopLeftRadius, weight: style.fontWeight, color: style.color, padding: style.padding, outline: style.outlineStyle };
	} );

	// The search box of a field's list, and what the list shows.
	const search = ( tab, id ) => tab.locator( `#${ id }-popup [role="combobox"]` );
	const listed = ( tab, id ) => tab.locator( `#${ id }-list [role="option"]:not([hidden])` ).allTextContents();
	const shut = ( tab, id ) => tab.waitForFunction( ( name ) => ! document.getElementById( name ).open, `${ id }-popup` );
	const DISTRICT = 'mizzey-checkout-district';
	const STATE = 'mizzey-checkout-state';

	// The answer to a new governorate, held until the test lets it go; later ones come at once.
	const held = async ( tab ) => {
		let go;
		const gate = new Promise( ( resolve ) => ( go = resolve ) );
		await tab.route( ORIGIN + '/checkout/**', async ( route ) => {
			if ( route.request().method() !== 'POST' ) {
				return route.fallback();
			}
			await gate;
			return route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { city: { c1: 'Dokki' }, district: { A: 'Agouza', M: 'Mohandessin', O: 'Omrania' }, search: {} } ) } );
		} );
		return () => go();
	};

	// Review point 1: the steps' history entries (checkout-history.js) and the overlays' (overlay-motion.js) together.
	const backCloses = async ( browser, extra = {} ) => {
		const tab = await open( browser, 'en', { viewport: { width: 390, height: 844 }, hasTouch: true, ...extra }, 'store' );
		( await held( tab ) )();
		const marked = ( yes ) => tab.waitForFunction( ( on ) => Boolean( history.state?.mizzeyOverlay ) === on, yes );
		await tab.evaluate( () => history.pushState( { step: 'address' }, '', '/checkout/?step=address' ) );
		const back = async ( id ) => {
			await marked( true );
			await tab.evaluate( () => history.back() );
			await tab.waitForFunction( ( name ) => ! document.getElementById( name ).open, id, { timeout: 5000 } );
			await marked( false );
			assert.deepEqual( await tab.evaluate( () => [ history.state.step, location.search ] ), [ 'address', '?step=address' ], 'the step stays' );
		};
		await tab.locator( '#mizzey-checkout-state-search' ).tap();
		await back( 'mizzey-checkout-state-popup' );
		await tab.waitForFunction( () => document.getElementById( 'mizzey-checkout-state-search' ).getAttribute( 'aria-expanded' ) === 'false' );
		// A choice closes the sheet and takes its entry with it; the next sheet has its own.
		await tab.locator( '#mizzey-checkout-state-search' ).tap();
		await marked( true );
		await tab.locator( '#mizzey-checkout-state-list [data-value="EGGZ"]' ).tap();
		await shut( tab, STATE );
		await marked( false );
		await tab.locator( '#mizzey-checkout-city-search' ).tap();
		await back( 'mizzey-checkout-city-popup' );
		// The terms popup on Review goes the same way.
		await tab.locator( 'a[data-mizzey-policies]' ).tap();
		await tab.waitForFunction( () => document.getElementById( 'mizzey-policies' ).open );
		await back( 'mizzey-policies' );
		// The pill has no ring after a tap (the owner's rule), the search focused or not.
		await tab.locator( '#mizzey-checkout-state-search' ).tap();
		await search( tab, STATE ).tap();
		assert.equal( await tab.locator( '#mizzey-checkout-state-popup .mizzey-picker__search' ).evaluate( ( node ) => getComputedStyle( node ).boxShadow ), 'none' );
		assert.deepEqual( tab.errors, [] );
		await tab.context().close();
	};

	// Two dozen cities, some with a name in two parts, in either language.
	const CITIES = { en: [ 'New Cairo', 'Nasr City', 'New Capital', ...Array.from( { length: 21 }, ( _, at ) => `Area ${ at + 1 }` ) ],
		ar: [ '\u0627\u0644\u0642\u0627\u0647\u0631\u0629 \u0627\u0644\u062c\u062f\u064a\u062f\u0629', '\u0645\u062f\u064a\u0646\u0629 \u0646\u0635\u0631', '\u0627\u0644\u0639\u0627\u0635\u0645\u0629', ...Array.from( { length: 21 }, ( _, at ) => `\u062d\u064a ${ at + 1 }` ) ] };
	const CITY = 'mizzey-checkout-city';
	const cities = ( tab, lang, names = CITIES[ lang ] ) => tab.evaluate( ( all ) => {
		const select = document.getElementById( 'mizzey-checkout-city' );
		select.length = 1;
		all.forEach( ( name, at ) => select.add( new Option( name, 'c' + at ) ) );
		select.disabled = false;
	}, names );
	// A phone's keyboard, which no engine here has: iOS leaves the layout alone and says what is left in visualViewport.
	const keyboard = ( tab, height, offsetTop = 0 ) => tab.evaluate( ( [ left, top ] ) => {
		const say = ( name, value ) => Object.defineProperty( visualViewport, name, { configurable: true, get: () => value } );
		say( 'height', left );
		say( 'offsetTop', top );
		visualViewport.dispatchEvent( new Event( 'resize' ) );
		return new Promise( ( done ) => requestAnimationFrame( () => requestAnimationFrame( () => done() ) ) );
	}, [ height, offsetTop ] );
	const still = ( tab ) => tab.evaluate( () => Promise.all( document.getAnimations().map( ( motion ) => motion.finished.catch( () => 0 ) ) ) );
	const sheet = ( tab ) => tab.evaluate( ( id ) => {
		const popup = document.getElementById( `${ id }-popup` );
		const edges = ( node ) => { const rect = node.getBoundingClientRect(); return [ Math.round( rect.top ), Math.round( rect.bottom ) ]; };
		const rows = [ ...popup.querySelectorAll( '[role="option"]:not([hidden])' ) ].map( edges );
		return { panel: edges( popup.querySelector( '.mizzey-overlay__panel' ) ), search: edges( popup.querySelector( '.mizzey-picker__search' ) ), list: edges( popup.querySelector( 'ul' ) ), rows, wide: document.documentElement.scrollWidth - innerWidth };
	}, CITY );
	// The sheet's own script (address-sheet.js) comes after the sheet has opened: it holds the height once it is there.
	const stands = ( tab ) => tab.waitForFunction( ( id ) => document.querySelector( `#${ id }-popup .mizzey-overlay__panel` ).style.blockSize !== '', CITY );
	// The browser says "close" a moment after the sheet has gone.
	const cleared = ( tab ) => tab.waitForFunction( ( id ) => [ `#${ id }-popup .mizzey-overlay__panel`, `#${ id }-popup` ].every( ( part ) => document.querySelector( part ).style.cssText === '' ), CITY, { timeout: 2000 } );
	const inline = ( tab ) => tab.evaluate( ( id ) => [ `#${ id }-popup .mizzey-overlay__panel`, `#${ id }-popup` ].map( ( part ) => document.querySelector( part ).style.cssText ).join( '' ), CITY );
	const TOUCH = { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true };
	// The owner's fault: a list made short by typing drew the whole sheet down behind the keyboard, its search with it.
	const aboveKeyboard = async ( browser, extra = {} ) => {
		for ( const lang of [ 'en', 'ar' ] ) {
			const tab = await open( browser, lang, { ...TOUCH, ...extra }, 'store' );
			await cities( tab, lang );
			await tab.locator( `#${ CITY }-search` ).tap();
			await still( tab );
			await stands( tab );
			const whole = await sheet( tab );
			assert.deepEqual( whole.panel, [ 96, 844 ], `${ lang }: the sheet as it opens` );
			// The last names are in view when the shopper goes to the search: what is found starts from the first again.
			await tab.locator( `#${ CITY }-list` ).evaluate( ( list ) => { list.scrollTop = list.scrollHeight; } );
			await search( tab, CITY ).tap();
			const typed = lang === 'en' ? [ 'n', 'ne', 'new', 'new c', 'new cairo', 'new cairox', '' ] : [ '\u0627', '\u0627\u0644', '\u0627\u0644\u0642', '\u0627\u0644\u0642\u0627\u0647\u0631\u0629 \u0627\u0644\u062c\u062f\u064a\u062f\u0629x', '' ];
			// Safari may also push what is seen down the page to reach the field (offsetTop).
			for ( const [ height, top ] of [ [ 390, 0 ], [ 390, 120 ], [ 390, 454 ] ] ) {
				await keyboard( tab, height, top );
				const places = [];
				for ( const words of typed ) {
					await search( tab, CITY ).fill( words );
					const got = await sheet( tab );
					const at = `${ lang }, "${ words }", ${ height } left from ${ top }: ${ JSON.stringify( got ) }`;
					assert.ok( got.panel[ 0 ] >= top && got.search[ 0 ] >= top && got.search[ 1 ] <= top + height, `the search is above the keyboard; ${ at }` );
					if ( got.rows.length ) { assert.ok( got.rows[ 0 ][ 0 ] >= got.list[ 0 ] && got.rows[ Math.min( 1, got.rows.length - 1 ) ][ 1 ] <= Math.min( got.list[ 1 ], top + height ), `the first results are above the keyboard; ${ at }` ); }
					assert.equal( got.wide, 0, at );
					places.push( got.panel.join() );
				}
				assert.equal( new Set( places ).size, 1, `${ lang }: the sheet keeps its place at every length of the list: ${ places }` );
			}
			// The keyboard gone, with words still typed, the sheet stands as it opened; opened again too.
			await search( tab, CITY ).fill( lang === 'en' ? 'new c' : '\u0627\u0644\u0642' );
			await keyboard( tab, 844 );
			assert.deepEqual( ( await sheet( tab ) ).panel, whole.panel, `${ lang }: the keyboard gone` );
			await keyboard( tab, 390 );
			await tab.locator( `#${ CITY }-list [data-value="c0"]` ).tap();
			await shut( tab, CITY );
			assert.equal( await tab.locator( `#${ CITY }` ).inputValue(), 'c0' );
			await cleared( tab );
			await keyboard( tab, 844 );
			await keyboard( tab, 390 );
			assert.equal( await inline( tab ), '', `${ lang }: a closed sheet no longer hears the keyboard` );
			await keyboard( tab, 844 );
			await cities( tab, lang, CITIES[ lang ].slice( 0, 3 ) );
			await tab.locator( `#${ CITY }-search` ).tap();
			await still( tab );
			await stands( tab );
			const few = await sheet( tab );
			assert.deepEqual( [ few.panel[ 1 ], few.panel[ 1 ] - few.rows.at( -1 )[ 1 ], few.rows.length ], [ 844, 24, 3 ], `${ lang }: a short list opens as tall as it is` );
			await search( tab, CITY ).fill( 'zzz' );
			assert.deepEqual( ( await sheet( tab ) ).panel, few.panel, `${ lang }: a short list too keeps its height` );
			// A longer list that arrives meanwhile has its room.
			await cities( tab, lang );
			await tab.waitForFunction( () => document.querySelectorAll( '#mizzey-checkout-city-list li' ).length === 24 );
			await search( tab, CITY ).fill( '' );
			assert.deepEqual( ( await sheet( tab ) ).panel, [ 96, 844 ], `${ lang }: a list that arrives late` );
			// The phone turned while the sheet is open: it stands within the new height, and a desk's list has none of it.
			await tab.setViewportSize( { width: 844, height: 390 } );
			await keyboard( tab, 390 );
			const turned = await sheet( tab );
			assert.ok( turned.panel[ 0 ] >= 0 && turned.panel[ 1 ] === 390 && turned.search[ 1 ] <= 390 && turned.wide === 0, `${ lang }: a turned phone: ${ JSON.stringify( turned ) }` );
			await tab.locator( `#${ CITY }-popup [aria-label="Close"]` ).tap();
			await shut( tab, CITY );
			await cleared( tab );
			await tab.setViewportSize( { width: 1440, height: 900 } );
			await keyboard( tab, 900 );
			await tab.locator( `#${ CITY }-search` ).click();
			await search( tab, CITY ).fill( 'zzz' );
			await tab.waitForTimeout( 100 );
			assert.equal( await inline( tab ), '', `${ lang }: a desk's list` );
			assert.equal( await tab.locator( `#${ CITY }-popup` ).evaluate( ( popup ) => popup.matches( ':modal' ) ), false );
			assert.deepEqual( tab.errors, [] );
			await tab.context().close();
		}
	};
	// Little is left above the keyboard on a small phone and on a turned one: the search and whole rows still show, and
	// the title gives way to them where it must, as the dialog's name all the same.
	const smallScreens = async ( browser ) => {
		for ( const lang of [ 'en', 'ar' ] ) {
			// The page, what the keyboard leaves of it, the whole rows wanted, and whether the title keeps its place.
			for ( const [ width, all, left, want, titled ] of [ [ 375, 553, 250, 2, false ], [ 375, 647, 300, 2, true ], [ 390, 745, 330, 2, true ], [ 390, 844, 360, 2, true ], [ 844, 390, 190, 1, false ], [ 844, 390, 150, 1, false ] ] ) {
				const tab = await open( browser, lang, { ...TOUCH, viewport: { width, height: all } }, 'store' );
				await cities( tab, lang );
				await tab.locator( `#${ CITY }-search` ).tap();
				await still( tab );
				await stands( tab );
				const whole = await sheet( tab );
				assert.equal( whole.panel[ 0 ], 96, 'with no keyboard the sheet leaves its 96 over it' );
				await search( tab, CITY ).tap();
				const head = () => tab.locator( `#${ CITY }-popup .mizzey-overlay__header` ).evaluate( ( node ) => ( { shown: getComputedStyle( node ).clipPath === 'none', box: node.getBoundingClientRect().toJSON() } ) );
				const named = () => tab.getByRole( 'dialog', { name: lang === 'ar' ? '\u0627\u0644\u0645\u062f\u064a\u0646\u0629' : 'City or area' } ).count();
				for ( const top of [ 0, Math.min( 120, all - left ) ] ) {
					await keyboard( tab, left, top );
					const places = [];
					for ( const words of lang === 'en' ? [ '', 'n', 'new', 'new cairox', '' ] : [ '', '\u0627\u0644', '\u0627\u0644\u0642x', '' ] ) {
						await search( tab, CITY ).fill( words );
						const got = await sheet( tab );
						const at = `${ lang } ${ width }x${ all }, ${ left } left from ${ top }, "${ words }": ${ JSON.stringify( { ...got, rows: got.rows.slice( 0, 4 ) } ) }`;
						assert.ok( got.panel[ 0 ] >= top + 8 && got.panel[ 1 ] === top + left, `the sheet stands on the keyboard, under the edge; ${ at }` );
						assert.ok( got.search[ 0 ] >= got.panel[ 0 ] && got.search[ 1 ] <= top + left, `the search shows; ${ at }` );
						const seen = got.rows.filter( ( [ from, to ] ) => from >= got.list[ 0 ] && to <= Math.min( got.list[ 1 ], got.panel[ 1 ] ) ).length;
						assert.ok( seen >= Math.min( want, got.rows.length ), `${ seen } whole rows of ${ want }; ${ at }` );
						assert.equal( got.wide, 0, at );
						const { shown, box } = await head();
						assert.equal( shown, titled, `the title ${ titled ? 'stays' : 'gives way' }; ${ at }` );
						if ( shown ) { assert.ok( box.top >= got.panel[ 0 ] && box.bottom <= got.search[ 0 ], `the title is whole; ${ at }` ); }
						assert.equal( await named(), 1, `the title names the dialog; ${ at }` );
						places.push( [ got.panel, got.search ].join() );
					}
					assert.equal( new Set( places ).size, 1, `${ lang } ${ width }x${ all }, ${ left } left: nothing moves while typing: ${ places }` );
				}
				await keyboard( tab, all );
				assert.deepEqual( await sheet( tab ), whole, `${ lang } ${ width }x${ all }: the keyboard gone, the sheet as it opened` );
				assert.equal( ( await head() ).shown, true );
				await keyboard( tab, left );
				await tab.locator( `#${ CITY }-list [data-value="c0"]` ).tap();
				await shut( tab, CITY );
				await cleared( tab );
				assert.equal( await tab.locator( `#${ CITY }-popup .mizzey-visually-hidden` ).count(), 0, 'nothing left for the next opening' );
				assert.deepEqual( tab.errors, [] );
				await tab.context().close();
			}
			// A short list takes its height back when the keyboard goes: three names fill the turned phone's sheet, two do not.
			for ( const names of [ 3, 2 ] ) {
				const tab = await open( browser, lang, { ...TOUCH, viewport: { width: 844, height: 390 } }, 'store' );
				await cities( tab, lang, CITIES[ lang ].slice( 0, names ) );
				await tab.locator( `#${ CITY }-search` ).tap();
				await still( tab );
				await stands( tab );
				const whole = await sheet( tab );
				for ( let time = 0; time < 2; time++ ) {
					await keyboard( tab, 150 );
					await keyboard( tab, 390 );
					assert.deepEqual( await sheet( tab ), whole, `${ lang }: ${ names } names, the keyboard gone, time ${ time + 1 }` );
				}
				await tab.context().close();
			}
		}
	};
	// The sheet's own script may be slow, or never come: the picker works without it, and it takes up what it finds.
	const slowSheet = async ( browser ) => {
		for ( const lang of [ 'en', 'ar' ] ) {
			const words = lang === 'en' ? [ 'n', 'new c', 'new cairox', '' ] : [ '\u0627\u0644', '\u0627\u0644\u0642', '\u0627\u0644\u0642x', '' ];
			const places = [];
			for ( const late of [ 0, 1500, -1 ] ) {
				const tab = await open( browser, lang, TOUCH, 'store' );
				let asked = 0;
				await tab.route( '**/js/address-sheet.js', async ( route ) => {
					asked = Date.now();
					if ( late < 0 ) { return route.abort(); }
					await new Promise( ( next ) => { setTimeout( next, late ); } );
					return route.fallback();
				} );
				await cities( tab, lang );
				await tab.locator( `#${ CITY }-search` ).tap();
				await still( tab );
				if ( ! late ) { await stands( tab ); }
				await search( tab, CITY ).tap();
				await keyboard( tab, 390, 120 );
				await search( tab, CITY ).fill( words[ 0 ] );
				await search( tab, CITY ).fill( words[ 1 ] );
				if ( late > 0 ) {
					assert.equal( await inline( tab ), '', 'typing began before the script came' );
					await stands( tab );
					assert.ok( Date.now() - asked >= late );
				}
				if ( late < 0 ) {
					await tab.waitForTimeout( 300 );
					assert.equal( await inline( tab ), '' );
				} else {
					for ( const typed of [ words[ 1 ], ...words ] ) {
						await search( tab, CITY ).fill( typed );
						const got = await sheet( tab );
						assert.ok( got.search[ 0 ] >= 120 && got.search[ 1 ] <= 510 && got.rows.every( ( row, at ) => at || ( row[ 0 ] >= got.list[ 0 ] && row[ 1 ] <= 510 ) ), `${ lang }, ${ late } late, "${ typed }": ${ JSON.stringify( got ) }` );
						places.push( got.panel.join() );
					}
				}
				await search( tab, CITY ).fill( words[ 1 ] );
				assert.deepEqual( await tab.locator( `#${ CITY }-list [role="option"]:not([hidden])` ).count(), lang === 'en' ? 2 : 1, 'what is typed still narrows the list' );
				assert.equal( await tab.locator( `#${ CITY }-list` ).evaluate( ( list ) => list.classList.contains( 'is-typed' ) ), true );
				await tab.locator( `#${ CITY }-list [data-value="c0"]` ).tap();
				await shut( tab, CITY );
				assert.equal( await tab.locator( `#${ CITY }` ).inputValue(), 'c0' );
				await cleared( tab );
				assert.deepEqual( tab.errors, [] );
				await tab.context().close();
			}
			assert.equal( new Set( places ).size, 1, `${ lang }: in time or late, the sheet stands in one place: ${ places }` );
		}
		// Closed before the script came: it does nothing to a closed sheet.
		const tab = await open( browser, 'en', TOUCH, 'store' );
		await tab.route( '**/js/address-sheet.js', async ( route ) => { await new Promise( ( next ) => { setTimeout( next, 1200 ); } ); return route.fallback(); } );
		await cities( tab, 'en' );
		await tab.locator( `#${ CITY }-search` ).tap();
		await still( tab );
		const came = tab.waitForResponse( '**/js/address-sheet.js' );
		await tab.locator( `#${ CITY }-popup [aria-label="Close"]` ).tap();
		await shut( tab, CITY );
		await came;
		await tab.waitForTimeout( 200 );
		await keyboard( tab, 390 );
		assert.equal( await inline( tab ), '', 'closed before the script came' );
		assert.deepEqual( tab.errors, [] );
		await tab.context().close();
	};
	// Every space between words is the one the name has, before the typed part, after it and with none typed.
	const oneSpace = async ( browser ) => {
		for ( const options of [ TOUCH, { viewport: { width: 1440, height: 900 } } ] ) {
			const tab = await open( browser, 'en', options );
			await cities( tab, 'en' );
			await tab.locator( `#${ CITY }-search` ).click();
			const row = tab.locator( `#${ CITY }-list [data-value="c0"]` );
			const tall = await row.evaluate( ( item ) => item.offsetHeight );
			for ( const words of [ 'new', 'cairo', 'w c', 'New Cairo' ] ) {
				await search( tab, CITY ).fill( words );
				// The same words in one plain line say how wide the space is (it differs with the weight and the engine).
				const got = await row.evaluate( ( item ) => {
					const gap = () => {
						const letters = [];
						const walk = document.createTreeWalker( item, NodeFilter.SHOW_TEXT );
						while ( walk.nextNode() ) { for ( let at = 0; at < walk.currentNode.length; at++ ) { const range = document.createRange(); range.setStart( walk.currentNode, at ); range.setEnd( walk.currentNode, at + 1 ); letters.push( range.getBoundingClientRect() ); } }
						return letters[ 4 ].left - letters[ 2 ].right;
					};
					const drawn = gap();
					item.style.display = 'block';
					const width = gap();
					item.style.display = '';
					const weight = ( node ) => getComputedStyle( node ).fontWeight;
					return { gap: drawn, width, text: item.textContent, tall: item.offsetHeight, rest: weight( item.querySelector( 'mark' ).parentElement ), mark: weight( item.querySelector( 'mark' ) ) };
				} );
				// The board's look of a typed list: the rest of the name bold, the typed part regular, the row as tall.
				assert.deepEqual( [ got.rest, got.mark, got.tall ], [ '700', '400', tall ] );
				assert.equal( got.text, 'New Cairo' );
				assert.ok( Math.abs( got.gap - got.width ) < 0.5 && got.width > 1, `one word space with "${ words }" typed: ${ JSON.stringify( got ) }` );
			}
			await tab.context().close();
			// An Arabic name stays one piece of text, so its letters join, and is as wide and tall as before typing.
			const arabic = await open( browser, 'ar', options );
			await cities( arabic, 'ar' );
			await arabic.locator( `#${ CITY }-search` ).click();
			const name = arabic.locator( `#${ CITY }-list [data-value="c0"]` );
			const drawn = () => name.evaluate( ( item ) => {
				const range = document.createRange();
				range.selectNodeContents( item );
				item.style.fontWeight = '700';
				const width = Math.round( range.getBoundingClientRect().width );
				item.style.fontWeight = '';
				return { text: item.textContent, parts: item.childNodes.length, inside: item.childElementCount, tall: item.offsetHeight, width };
			} );
			const before = await drawn();
			for ( const words of [ '\u0627\u0644\u0642', '\u0627\u0644\u062c\u062f\u064a\u062f\u0629' ] ) {
				await search( arabic, CITY ).fill( words );
				assert.deepEqual( await drawn(), before );
				assert.deepEqual( [ before.text, before.parts, before.inside ], [ CITIES.ar[ 0 ], 1, 0 ] );
				assert.equal( await name.evaluate( ( item ) => getComputedStyle( item ).fontWeight ), '700' );
			}
			await arabic.context().close();
		}
	};

	// A list opened as soon as another has closed stays open: the first sheet's own step back lands after it.
	const NEXT = { city: 'mizzey-checkout-city', district: DISTRICT };
	const nextStays = async ( browser, options ) => {
		const tab = await open( browser, 'en', options, 'store' );
		( await held( tab ) )();
		const wide = options.viewport.width >= 1024;
		// A slow phone: the step back lands a moment after it was asked for.
		await tab.evaluate( () => { const go = history.go.bind( history ); history.go = ( by ) => setTimeout( go, 80, by ); } );
		const press = ( locator ) => ( options.hasTouch ? locator.tap() : locator.click() );
		const isOpen = ( id ) => tab.evaluate( ( name ) => [ document.getElementById( `${ name }-popup` ).open, document.querySelector( `[aria-controls="${ name }-popup"]` ).getAttribute( 'aria-expanded' ) ], id );
		await press( tab.locator( '#mizzey-checkout-state-search' ) );
		await press( tab.locator( '#mizzey-checkout-state-list [data-value="EGGZ"]' ) );
		await tab.waitForFunction( () => document.querySelector( '#mizzey-checkout-district-list [data-value="M"]' ) );
		await shut( tab, STATE );
		await tab.waitForFunction( () => ! history.state?.mizzeyOverlay );
		const city = tab.locator( '#mizzey-checkout-city-search' );
		const district = tab.locator( '#' + DISTRICT );
		const entries = await tab.evaluate( () => history.length );
		for ( const way of [ 'at once, by a press', 'at once, by a key', 'by a press', 'by a key' ] ) {
			await press( city );
			if ( ! wide ) {
				await tab.waitForFunction( () => history.state?.mizzeyOverlay === 1 );
			}
			const now = way.startsWith( 'at once' );
			if ( now ) {
				// In the same moment the first list has closed, before its step back can land.
				await tab.evaluate( ( [ from, to, key ] ) => document.getElementById( `${ from }-popup` ).addEventListener( 'close', () => {
					const field = document.getElementById( to );
					field.focus();
					if ( key ) { field.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'ArrowDown', bubbles: true, cancelable: true } ) ); } else { field.click(); }
				}, { once: true } ), [ NEXT.city, NEXT.district, way.endsWith( 'key' ) ] );
			}
			await tab.keyboard.press( 'Escape' );
			await shut( tab, NEXT.city );
			if ( ! now && way.endsWith( 'key' ) ) {
				await district.focus();
				await tab.keyboard.press( 'ArrowDown' );
			} else if ( ! now ) {
				await press( district );
			}
			await tab.waitForFunction( ( id ) => document.getElementById( `${ id }-popup` ).open, DISTRICT );
			await tab.waitForTimeout( 500 );
			assert.deepEqual( await isOpen( DISTRICT ), [ true, 'true' ], `${ way }: the next list stays open` );
			if ( ! wide ) {
				assert.equal( await tab.evaluate( () => history.state?.mizzeyOverlay ), 1, `${ way }: one entry for the one sheet open` );
				await tab.evaluate( () => history.back() );
				await shut( tab, DISTRICT );
				await tab.waitForFunction( () => ! history.state?.mizzeyOverlay );
			} else {
				await tab.keyboard.press( 'Escape' );
				await shut( tab, DISTRICT );
				assert.equal( await tab.evaluate( () => history.length ), entries );
			}
		}
		assert.deepEqual( tab.errors, [] );
		await tab.context().close();
	};
	const PHONE = { viewport: { width: 390, height: 844 }, hasTouch: true };

	const chromium = await loaded.pw.chromium.launch( loaded.launch );
	const only = process.argv[ 2 ];
	const all = check;
	const pick = async ( name, body ) => ( ! only || name.includes( only ) ? all( name, body ) : undefined );
	try {
		await pick( 'governorate closed: a 56 high field with the 24 chevron 16 from the end, the select kept as the hidden field', async () => {
			const tab = await open( chromium, 'en' );
			const input = tab.locator( '#mizzey-checkout-state-search' );
			assert.equal( await input.getAttribute( 'role' ), 'combobox' );
			assert.equal( await input.getAttribute( 'aria-expanded' ), 'false' );
			assert.equal( await input.getAttribute( 'name' ), null, 'the text box sends nothing of its own' );
			assert.equal( await input.getAttribute( 'placeholder' ), 'Choose a governorate' );
			assert.equal( await tab.locator( 'label[for="mizzey-checkout-state-search"]' ).count(), 1, 'the label names the text box' );
			const field = await box( tab, '#mizzey-checkout-state-search' );
			assert.equal( field.height, 56 );
			assert.equal( field.radius, '16px' );
			assert.equal( field.paddingEnd, '56px' );
			assert.equal( ( await box( tab, '#mizzey-checkout-state' ) ).display, 'none' );
			const chevron = await box( tab, '#mizzey-checkout-state ~ .mizzey-picker__chevron' );
			assert.equal( chevron.width, 24 );
			assert.equal( field.right - chevron.right, 16 + 0, 'chevron 16 from the end' );
			assert.equal( chevron.color, 'rgb(38, 59, 115)' );
			assert.equal( ( await box( tab, '#mizzey-checkout-state-popup' ) ).display, 'none' );
			assert.equal( await input.evaluate( ( node ) => node.readOnly ), true, 'the field opens the list; the search is in it' );
			assert.deepEqual( tab.errors, [] );
			console.log( '  closed field', JSON.stringify( { height: field.height, radius: field.radius, paddingEnd: field.paddingEnd, chevron: chevron.width } ) );
			await tab.context().close();
		} );

		// C1 rows 7 and 8: the field stays, primary with its line and chevron; the list 8 under it, in the page.
		await pick( 'open at 1440, English and Arabic: the list 8 under the field, corners 20, padding 8, the 44 search inside with the focus, rows 44', async () => {
			for ( const lang of [ 'en', 'ar' ] ) {
				const tab = await open( chromium, lang, { viewport: { width: 1440, height: 900 } } );
				await tab.locator( '#mizzey-checkout-state-search' ).click();
				assert.equal( await tab.locator( '#mizzey-checkout-state-search' ).getAttribute( 'aria-expanded' ), 'true' );
				const got = await tab.evaluate( async () => {
					await Promise.all( document.getAnimations().map( ( motion ) => motion.finished.catch( () => 0 ) ) );
					const at = ( selector ) => document.querySelector( selector ).getBoundingClientRect();
					const css = ( selector ) => getComputedStyle( document.querySelector( selector ) );
					const rtl = document.documentElement.dir === 'rtl';
					const field = at( '#mizzey-checkout-state-search' ), list = at( '#mizzey-checkout-state-popup' ), pill = at( '#mizzey-checkout-state-popup .mizzey-picker__search' );
					const glass = at( '#mizzey-checkout-state-popup .mizzey-picker__search svg' );
					const rows = [ ...document.querySelectorAll( '#mizzey-checkout-state-list [role="option"]' ) ].map( ( node ) => node.getBoundingClientRect() );
					return {
						gap: list.top - field.bottom, wide: list.width - field.width, radius: css( '#mizzey-checkout-state-popup' ).borderTopLeftRadius,
						pill: [ pill.top - list.top, pill.left - list.left, pill.height ], pillFill: css( '#mizzey-checkout-state-popup .mizzey-picker__search' ).backgroundColor,
						glass: rtl ? pill.right - glass.right : glass.left - pill.left, rows: rows.map( ( row ) => row.height ), first: rows[ 0 ].top - pill.bottom, last: list.bottom - rows.at( -1 ).bottom,
						border: css( '#mizzey-checkout-state-search' ).borderTopColor, chevron: css( '#mizzey-checkout-state ~ .mizzey-picker__chevron' ).display,
						header: css( '#mizzey-checkout-state-popup .mizzey-overlay__header' ).display, focus: document.activeElement === document.querySelector( '#mizzey-checkout-state-popup [role="combobox"]' ),
						pushed: at( 'label[for="mizzey-checkout-district"]' ).top > list.bottom, modal: document.querySelector( '#mizzey-checkout-state-popup' ).matches( ':modal' ),
					};
				} );
				console.log( '  open 1440', lang, JSON.stringify( got ) );
				assert.deepEqual( got, { gap: 8, wide: 0, radius: '20px', pill: [ 8, 8, 44 ], pillFill: 'rgb(238, 241, 250)', glass: 12, rows: [ 44, 44, 44 ], first: 8, last: 8,
					border: 'rgb(38, 59, 115)', chevron: 'flex', header: 'none', focus: true, pushed: true, modal: false } );
				assert.equal( ( await listed( tab, STATE ) ).length, 3, 'the empty "Choose" line is the placeholder, not an option' );
				await tab.context().close();
			}
		} );

		// C1-Checkout-Phone: under 1024 the list is a sheet from the bottom.
		await pick( 'open at 390, English and Arabic: a bottom sheet with the handle, the field\'s name, Close, the 44 search and rows 52', async () => {
			for ( const lang of [ 'en', 'ar' ] ) {
				const tab = await open( chromium, lang, { viewport: { width: 390, height: 844 }, reducedMotion: 'reduce' } );
				await tab.locator( '#' + DISTRICT ).click();
				const got = await tab.evaluate( () => {
					const top = document.querySelector( '#mizzey-checkout-district-popup' );
					const at = ( selector ) => top.querySelector( selector ).getBoundingClientRect();
					const panel = at( '.mizzey-overlay__panel' ), pill = at( '.mizzey-picker__search' ), handle = at( '.mizzey-overlay__handle' ), close = at( 'button' );
					return { modal: top.matches( ':modal' ), foot: innerHeight - panel.bottom, wide: panel.width, radius: getComputedStyle( top.querySelector( '.mizzey-overlay__panel' ) ).borderTopLeftRadius,
						handle: [ handle.top - panel.top, handle.width, handle.height ], close: [ close.top - panel.top, close.width, close.height ], pill: [ pill.top - close.bottom, pill.left, pill.height ],
						first: at( '[role="option"]' ).top - pill.bottom, row: at( '[role="option"]' ).height, last: panel.bottom - at( '[data-unlisted]' ).bottom, search: document.activeElement === top.querySelector( '[role="combobox"]' ) };
				} );
				console.log( '  open 390', lang, JSON.stringify( got ) );
				assert.deepEqual( got, { modal: true, foot: 0, wide: 390, radius: '28px', handle: [ 8, 36, 4 ], close: [ 24, 44, 44 ], pill: [ 12, 16, 44 ], first: 12, row: 52, last: 24, search: false }, 'the search takes no focus by itself: no keyboard over the sheet' );
				await tab.locator( '#mizzey-checkout-district-popup button' ).click();
				await shut( tab, DISTRICT );
				assert.equal( await tab.evaluate( () => document.activeElement.id ), DISTRICT, 'Close gives the focus back' );
				assert.equal( await tab.locator( '#' + DISTRICT ).getAttribute( 'aria-expanded' ), 'false' );
				// A press outside closes it too; the keyboard works in it.
				await tab.locator( '#' + DISTRICT ).click();
				await tab.mouse.click( 100, 20 );
				await shut( tab, DISTRICT );
				await tab.locator( '#' + DISTRICT ).click();
				await tab.keyboard.press( 'ArrowDown' );
				await tab.keyboard.press( 'Enter' );
				await shut( tab, DISTRICT );
				assert.equal( await tab.locator( '#' + DISTRICT ).inputValue(), 'Maadi' );
				assert.deepEqual( tab.errors, [] );
				await tab.context().close();
			}
		} );

		await pick( 'a long list shows six rows and scrolls; a press outside closes it and keeps the choice', async () => {
			const tab = await open( chromium, 'en' );
			await tab.evaluate( () => { const select = document.getElementById( 'mizzey-checkout-state' ); for ( let i = 0; i < 9; i++ ) { select.add( new Option( 'More ' + i, 'm' + i ) ); } } );
			await tab.locator( '#mizzey-checkout-state-search' ).click();
			assert.equal( ( await box( tab, '#mizzey-checkout-state-list' ) ).height, 264 );
			await search( tab, STATE ).fill( 'Gi' );
			await tab.mouse.click( 900, 5 );
			await shut( tab, STATE );
			assert.equal( await tab.locator( '#mizzey-checkout-state' ).inputValue(), '' );
			await tab.locator( '#mizzey-checkout-state-search' ).click();
			assert.equal( await search( tab, STATE ).inputValue(), '', 'opened again, the whole list' );
			// The field pressed again closes it.
			await tab.locator( '#mizzey-checkout-state-search' ).click();
			await shut( tab, STATE );
			await tab.context().close();
		} );

		await pick( 'a long list on a phone: the sheet stops 96 under the top and only its list scrolls', async () => {
			const tab = await open( chromium, 'en', { viewport: { width: 390, height: 844 } } );
			await tab.evaluate( () => { const select = document.getElementById( 'mizzey-checkout-state' ); for ( let i = 0; i < 24; i++ ) { select.add( new Option( 'More ' + i, 'm' + i ) ); } } );
			await tab.locator( '#mizzey-checkout-state-search' ).click();
			await tab.evaluate( () => Promise.all( document.getAnimations().map( ( motion ) => motion.finished.catch( () => 0 ) ) ) );
			const panel = await box( tab, '#mizzey-checkout-state-popup .mizzey-overlay__panel' );
			assert.deepEqual( [ panel.y, panel.height ], [ 96, 748 ] );
			assert.equal( await tab.locator( '#mizzey-checkout-state-list' ).evaluate( ( node ) => node.scrollHeight > node.clientHeight && node.getBoundingClientRect().bottom <= innerHeight ), true );
			await tab.context().close();
		} );

		await pick( 'search by the English or the Arabic name, the typed part regular and the rest bold', async () => {
			const tab = await open( chromium, 'en' );
			const input = search( tab, STATE );
			await tab.locator( '#mizzey-checkout-state-search' ).click();
			await input.fill( 'القاهره' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-state-list [role="option"]:not([hidden])' ).allTextContents(), [ 'Cairo' ], 'Arabic name, ta marbuta typed as ha' );
			await input.fill( 'giz' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-state-list [role="option"]:not([hidden])' ).allTextContents(), [ 'Giza' ] );
			const giza = tab.locator( '#mizzey-checkout-state-list [role="option"]:not([hidden])' );
			assert.equal( await giza.locator( 'mark' ).textContent(), 'Giz' );
			assert.equal( await giza.evaluate( ( node ) => getComputedStyle( node ).fontWeight ), '700' );
			assert.equal( await giza.locator( 'mark' ).evaluate( ( node ) => getComputedStyle( node ).fontWeight ), '400' );
			await input.fill( 'Paris' );
			assert.equal( await tab.locator( '#mizzey-checkout-state-popup .mizzey-picker__none' ).textContent(), NONE, 'nothing found says so' );
			assert.deepEqual( await listed( tab, STATE ), [] );
			await input.fill( '' );
			assert.equal( await tab.locator( '#mizzey-checkout-state-popup .mizzey-picker__none' ).isVisible(), false );
			await tab.context().close();
		} );

		await pick( 'keyboard: arrows open and move, Enter chooses; the select changes once and the choice is marked as drawn', async () => {
			const tab = await open( chromium, 'en' );
			const input = tab.locator( '#mizzey-checkout-state-search' );
			await input.focus();
			await tab.keyboard.press( 'ArrowDown' );
			assert.equal( await input.getAttribute( 'aria-expanded' ), 'true' );
			assert.equal( await search( tab, STATE ).evaluate( ( node ) => document.activeElement === node ), true );
			await tab.keyboard.press( 'ArrowDown' );
			const first = await search( tab, STATE ).getAttribute( 'aria-activedescendant' );
			assert.equal( first && await tab.locator( `#${ first }` ).textContent(), 'Cairo', 'ArrowDown makes an option active' );
			await tab.keyboard.press( 'ArrowDown' );
			const active = await search( tab, STATE ).getAttribute( 'aria-activedescendant' );
			assert.equal( await tab.locator( `#${ active }` ).textContent(), 'Giza' );
			assert.equal( await tab.locator( `#${ active }` ).getAttribute( 'aria-selected' ), 'true' );
			await tab.keyboard.press( 'Enter' );
			assert.equal( await input.getAttribute( 'aria-expanded' ), 'false' );
			assert.equal( await input.inputValue(), 'Giza' );
			assert.equal( await tab.locator( '#mizzey-checkout-state' ).inputValue(), 'EGGZ' );
			assert.deepEqual( await tab.evaluate( () => window.changes ), [ 'state=EGGZ', 'choose:EGGZ' ] );
			await tab.keyboard.press( 'ArrowDown' );
			const chosen = tab.locator( '#mizzey-checkout-state-list .is-chosen' );
			assert.equal( await chosen.textContent(), 'Giza' );
			assert.equal( await tab.locator( '#mizzey-checkout-state-list [role="option"]:not([hidden])' ).count(), 3, 'reopened on a choice, the whole list shows' );
			assert.equal( await search( tab, STATE ).getAttribute( 'aria-activedescendant' ), await chosen.getAttribute( 'id' ) );
			const mark = await chosen.evaluate( ( node ) => {
				const after = getComputedStyle( node, '::after' );
				return { weight: getComputedStyle( node ).fontWeight, color: getComputedStyle( node ).color, background: getComputedStyle( node ).backgroundColor, check: [ after.width, after.height ], end: Math.round( node.getBoundingClientRect().right ) };
			} );
			assert.equal( mark.weight, '500' );
			assert.equal( mark.color, 'rgb(38, 59, 115)' );
			assert.deepEqual( mark.check, [ '20px', '20px' ] );
			await tab.keyboard.press( 'Escape' );
			assert.equal( await input.getAttribute( 'aria-expanded' ), 'false' );
			assert.equal( await tab.evaluate( () => document.activeElement.id ), 'mizzey-checkout-state-search', 'Escape gives the focus back to the field' );
			// A letter typed on the closed field starts the search with it.
			await tab.keyboard.press( 'g' );
			assert.equal( await search( tab, STATE ).inputValue(), 'g' );
			assert.deepEqual( await listed( tab, STATE ), [ 'Giza' ] );
			await tab.keyboard.press( 'Tab' );
			await shut( tab, STATE );
			assert.equal( await input.inputValue(), 'Giza', 'leaving keeps the choice' );
			console.log( '  chosen', JSON.stringify( mark ) );
			await tab.context().close();
		} );

		await pick( 'a new governorate gives the city picker its new list; the city waits, disabled, until then', async () => {
			const tab = await open( chromium, 'en' );
			const city = tab.locator( '#mizzey-checkout-city-search' );
			assert.equal( await city.isDisabled(), true );
			assert.equal( await city.getAttribute( 'placeholder' ), 'Choose a city' );
			await tab.locator( '#mizzey-checkout-state-search' ).click();
			await tab.locator( '#mizzey-checkout-state-list [role="option"]', { hasText: 'Cairo' } ).click();
			await tab.waitForFunction( () => ! document.getElementById( 'mizzey-checkout-city-search' ).disabled );
			await city.click();
			await search( tab, 'mizzey-checkout-city' ).fill( 'نصر' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-city-list [role="option"]:not([hidden])' ).allTextContents(), [ 'Nasr City' ] );
			await tab.keyboard.press( 'ArrowDown' );
			await tab.keyboard.press( 'Enter' );
			assert.equal( await tab.locator( '#mizzey-checkout-city' ).inputValue(), 'c1' );
			assert.deepEqual( await tab.evaluate( () => window.changes ), [ 'state=EGC', 'choose:EGC', 'city=c1', 'choose:c1' ] );
			await tab.context().close();
		} );


		await pick( 'the district (a typed field) uses the same picker: same list, "My area is not listed" always shows', async () => {
			const tab = await open( chromium, 'en' );
			const input = tab.locator( '#mizzey-checkout-district' );
			await input.click();
			await search( tab, DISTRICT ).fill( 'زمالك' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-district-list [role="option"]:not([hidden])' ).allTextContents(), [ 'Zamalek', 'My area is not listed' ] );
			assert.equal( ( await box( tab, '#d-1' ) ).height, 44 );
			await tab.keyboard.press( 'ArrowDown' );
			await tab.keyboard.press( 'Enter' );
			assert.equal( await input.inputValue(), 'Zamalek' );
			await input.click();
			await search( tab, DISTRICT ).fill( 'Gold' );
			await tab.locator( '#d-u' ).click();
			assert.equal( await input.inputValue(), 'Gold', 'not listed keeps what was typed' );
			assert.deepEqual( await tab.evaluate( () => window.changes ), [ 'choose:Zamalek', 'choose:__unlisted:unlisted' ] );
			await tab.context().close();
		} );

		await pick( 'Arabic: the chevron at the left, Arabic names found by English', async () => {
			const tab = await open( chromium, 'ar' );
			const input = tab.locator( '#mizzey-checkout-state-search' );
			const closed = await box( tab, '#mizzey-checkout-state-search' );
			const chevron = await box( tab, '#mizzey-checkout-state ~ .mizzey-picker__chevron' );
			assert.equal( chevron.x - closed.x, 16, 'chevron 16 from the left end' );
			await input.click();
			await search( tab, STATE ).fill( 'giza' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-state-list [role="option"]:not([hidden])' ).allTextContents(), [ 'الجيزة' ] );
			assert.equal( await input.getAttribute( 'placeholder' ), 'اختر المحافظة' );
			await tab.context().close();
		} );

		await pick( 'My Account: the same picker, a wrong governorate keeps its alert icon 8 from the chevron', async () => {
			const tab = await open( chromium, 'account' );
			const input = tab.locator( '#mizzey-address-state-search' );
			assert.equal( await input.getAttribute( 'aria-invalid' ), 'true', 'the error reaches the text box' );
			const field = await box( tab, '#mizzey-address-state-search' );
			assert.equal( field.height, 56 );
			assert.equal( field.paddingEnd, '88px', 'the text clear of both icons' );
			const gap = await tab.locator( '[data-field="state"]' ).evaluate( ( el ) => {
				const a = el.querySelector( '.mizzey-picker__chevron' ).getBoundingClientRect();
				const b = el.querySelector( '.mizzey-field__status' ).getBoundingClientRect();
				return Math.max( a.x, b.x ) - Math.min( a.right, b.right );
			} );
			assert.equal( gap, 8 );
			await input.click();
			assert.equal( await tab.locator( '#mizzey-address-state-list [role="option"]' ).first().evaluate( ( node ) => Math.round( node.getBoundingClientRect().height ) ), 44 );
			await tab.locator( '#mizzey-address-state-list [data-value="EGC"]' ).click();
			assert.equal( await tab.locator( '#mizzey-address-state' ).inputValue(), 'EGC' );
			console.log( '  account', JSON.stringify( { height: field.height, paddingEnd: field.paddingEnd, gap } ) );
			await tab.context().close();
		} );


		await pick( 'My Account: "Choose from the list" brings the list back, opened; a failed answer keeps what was typed', async () => {
			const tab = await open( chromium, 'typed' );
			let ok = false;
			let asked = '';
			await tab.route( ORIGIN + '/save/', ( route ) => {
				asked = route.request().postData();
				return route.fulfill( ok ? { status: 200, contentType: 'application/json', body: JSON.stringify( { html: LISTED } ) } : { status: 500, body: '' } );
			} );
			await tab.locator( '#mizzey-address-district' ).fill( 'New Quarter' );
			await tab.locator( '.mizzey-picker__back' ).click();
			await tab.locator( '.mizzey-addresses__request-error' ).waitFor();
			assert.equal( await tab.locator( '#mizzey-address-district' ).inputValue(), 'New Quarter' );
			ok = true;
			await tab.locator( '.mizzey-picker__back' ).click();
			await tab.waitForFunction( () => document.querySelector( '#mizzey-address-district-popup' )?.open );
			assert.match( asked, /name="district"\r\n\r\n\r\n/, 'the typed words are not sent as a district of the list' );
			assert.deepEqual( await listed( tab, 'mizzey-address-district' ), [ 'Maadi', 'My area is not listed' ] );
			await tab.context().close();
		} );

		await pick( 'no match: the sentence and the not-listed row, under its line', async () => {
			const tab = await open( chromium, 'en' );
			await tab.locator( '#' + DISTRICT ).click();
			await search( tab, DISTRICT ).fill( 'ewfwef' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-district-list [role="option"]:visible' ).allTextContents(), [ 'My area is not listed' ] );
			assert.equal( await tab.locator( '#mizzey-checkout-district-popup .mizzey-picker__none' ).textContent(), NO_DISTRICT );
			const row = await tab.locator( '#d-u' ).evaluate( ( node ) => { const style = getComputedStyle( node ); return [ node.offsetHeight, style.borderTopWidth, style.color, style.fontWeight ]; } );
			assert.deepEqual( row, [ 44, '1px', 'rgb(38, 59, 115)', '500' ] );
			await tab.context().close();
		} );

		// C1: "My area is not listed" makes the field typed; its helper says who reads it, and the way back is in it.
		await pick( 'not listed: the words stay, the helper and "Choose from the list" show, focus and caret stay, the status speaks; the way back opens the list', async () => {
			for ( const [ lang, width ] of [ [ 'en', 1440 ], [ 'ar', 1440 ], [ 'en', 390 ], [ 'ar', 390 ] ] ) {
				const tab = await open( chromium, lang, { viewport: { width, height: 844 }, reducedMotion: 'reduce' }, 'checkout' );
				const input = tab.locator( '#' + DISTRICT );
				const flag = tab.locator( 'input[name="district_unlisted"]' );
				const back = tab.locator( '.mizzey-picker__back' );
				assert.equal( await back.isVisible(), false );
				await input.click();
				await search( tab, DISTRICT ).fill( 'ewfwef' );
				await tab.locator( '#d-u' ).click();
				await shut( tab, DISTRICT );
				assert.deepEqual( await input.evaluate( ( node ) => [ 'role', 'aria-haspopup', 'aria-controls', 'aria-expanded' ].map( ( name ) => node.getAttribute( name ) ) ), [ null, null, null, null ], 'a plain text field now' );
				assert.ok( await tab.getByRole( 'button', { name: 'Choose from the list', expanded: false } ).isVisible(), 'the way back says its list is closed' );
				assert.equal( await input.inputValue(), 'ewfwef', 'the typed words are the district' );
				assert.equal( await flag.isChecked(), true );
				assert.equal( await tab.locator( '.mizzey-checkout__unlisted .mizzey-check' ).isVisible(), false, 'the box is the way without script' );
				assert.equal( ( await tab.locator( '#mizzey-checkout-district-message' ).textContent() ).trim(), 'Not on our list: the courier reads it as you type it.' );
				await tab.waitForFunction( () => document.activeElement.id === 'mizzey-checkout-district' );
				assert.deepEqual( await input.evaluate( ( node ) => [ node.selectionStart, node.selectionEnd, node.readOnly, node.placeholder ] ), [ 6, 6, false, 'Type your district or area' ] );
				await tab.waitForFunction( () => document.querySelector( '[data-checkout-district-status]' ).textContent.trim() !== '' );
				const inside = await tab.evaluate( () => {
					const field = document.querySelector( '#mizzey-checkout-district' ), button = document.querySelector( '.mizzey-picker__back' );
					const a = field.getBoundingClientRect(), b = button.getBoundingClientRect(), style = getComputedStyle( field );
					const range = document.createRange(); range.selectNodeContents( button ); const words = range.getBoundingClientRect();
					const rtl = style.direction === 'rtl';
					return { field: a.height, end: Math.round( rtl ? words.left - a.left : a.right - words.right ), clear: Math.round( rtl ? a.left + parseFloat( style.paddingLeft ) - words.right : words.left - ( a.right - parseFloat( style.paddingRight ) ) ), tall: b.height, font: getComputedStyle( button ).fontSize, weight: getComputedStyle( button ).fontWeight };
				} );
				console.log( '  typed field', lang, width, JSON.stringify( inside ) );
				assert.equal( inside.field, 56 );
				assert.equal( inside.end, 16, 'the way back ends 16 from the field\'s end' );
				assert.ok( inside.clear >= 8, 'typed words stop before it' );
				assert.ok( inside.tall >= 44, 'a finger\'s height' );
				assert.deepEqual( [ inside.font, inside.weight ], [ await tab.evaluate( () => document.documentElement.lang ) === 'ar' ? '14px' : '13px', '500' ] );
				await input.press( 'End' );
				await input.type( ' x' );
				assert.equal( await input.inputValue(), 'ewfwef x' );
				await back.click();
				assert.equal( await flag.isChecked(), false );
				assert.equal( await input.getAttribute( 'aria-expanded' ), 'true', 'the list opens again' );
				assert.equal( await back.isVisible(), false, 'the button that said closed is gone while the list is open' );
				assert.deepEqual( await listed( tab, DISTRICT ), [ 'Maadi', 'Zamalek', 'My area is not listed' ] );
				assert.equal( ( await tab.locator( '#mizzey-checkout-district-message' ).textContent() ).trim(), '' );
				await tab.locator( '#d-0' ).click();
				await shut( tab, DISTRICT );
				assert.equal( await input.inputValue(), 'Maadi' );
				assert.equal( await back.isVisible(), false );
				assert.deepEqual( tab.errors, [] );
				await tab.context().close();
			}
		} );

		await pick( 'Enter in the search: an exact name is the choice, words that match nothing keep the list open, and the form is never sent', async () => {
			const tab = await open( chromium, 'en' );
			const input = tab.locator( '#mizzey-checkout-state-search' );
			await input.click();
			await search( tab, STATE ).fill( 'الجيزة' );
			await tab.keyboard.press( 'Enter' );
			assert.equal( await tab.locator( '#mizzey-checkout-state' ).inputValue(), 'EGGZ', 'the exact name, in either language, is the choice' );
			assert.equal( await input.inputValue(), 'Giza' );
			await input.click();
			await search( tab, STATE ).fill( 'Zzz' );
			await tab.keyboard.press( 'Enter' );
			assert.equal( await input.getAttribute( 'aria-expanded' ), 'true' );
			assert.deepEqual( await tab.evaluate( () => window.submits ), [] );
			assert.deepEqual( await tab.evaluate( () => window.changes ), [ 'state=EGGZ', 'choose:EGGZ' ], 'the search tells the form nothing' );
			await tab.context().close();
		} );

		await pick( 'the text box follows the select when something else changes it (autofill)', async () => {
			const tab = await open( chromium, 'en' );
			await tab.evaluate( () => {
				const state = document.getElementById( 'mizzey-checkout-state' );
				state.value = 'EGALX';
				state.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			} );
			assert.equal( await tab.locator( '#mizzey-checkout-state-search' ).inputValue(), 'Alexandria', 'after input' );
			await tab.evaluate( () => {
				const state = document.getElementById( 'mizzey-checkout-state' );
				state.value = 'EGC';
				state.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
			assert.equal( await tab.locator( '#mizzey-checkout-state-search' ).inputValue(), 'Cairo', 'after change' );
			assert.equal( await tab.locator( '#mizzey-checkout-state-list .is-chosen' ).getAttribute( 'data-value' ), 'EGC' );
			await tab.context().close();
		} );

		await pick( 'a list that arrives while the shopper types keeps the typed words and the open list', async () => {
			const tab = await open( chromium, 'en' );
			await tab.locator( '#mizzey-checkout-state-search' ).click();
			await tab.locator( '#mizzey-checkout-state-list [data-value="EGC"]' ).click();
			const city = tab.locator( '#mizzey-checkout-city-search' );
			await city.click();
			await search( tab, 'mizzey-checkout-city' ).fill( 'Hel' );
			await tab.evaluate( () => {
				const select = document.getElementById( 'mizzey-checkout-city' );
				select.length = 1;
				select.add( new Option( 'Nasr City', 'c1' ) );
				select.add( new Option( 'Heliopolis', 'c2' ) );
			} );
			await tab.waitForFunction( () => document.querySelectorAll( '#mizzey-checkout-city-list [role="option"]' ).length === 2 );
			assert.equal( await search( tab, 'mizzey-checkout-city' ).inputValue(), 'Hel', 'the typed words stay' );
			assert.equal( await city.getAttribute( 'aria-expanded' ), 'true', 'the list stays open' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-city-list [role="option"]:not([hidden])' ).allTextContents(), [ 'Heliopolis' ] );
			await tab.context().close();
		} );

		// Review point 5: the server's answer to the governorate arrives while the district's list is open and searched.
		await pick( 'a district list that arrives while its list is open is narrowed by what is typed, and the no-match line follows it', async () => {
			for ( const [ width, hasTouch ] of [ [ 1440, false ], [ 390, true ] ] ) {
				const tab = await open( chromium, 'en', { viewport: { width, height: 844 }, hasTouch, isMobile: hasTouch, reducedMotion: 'reduce' }, 'checkout' );
				const answer = await held( tab );
				await tab.locator( '#mizzey-checkout-state-search' ).click();
				await tab.locator( '#mizzey-checkout-state-list [data-value="EGGZ"]' ).click();
				await shut( tab, STATE );
				await tab.locator( '#' + DISTRICT ).click();
				await search( tab, DISTRICT ).fill( 'Mohan' );
				assert.notEqual( await tab.locator( `#${ DISTRICT }-popup [data-none]` ).textContent(), '', 'nothing matches the first list' );
				await tab.keyboard.press( 'ArrowDown' );
				await answer();
				await tab.waitForFunction( () => document.querySelector( '#mizzey-checkout-district-list [data-value="M"]' ) );
				assert.deepEqual( await listed( tab, DISTRICT ), [ 'Mohandessin', 'My area is not listed' ], String( width ) );
				assert.equal( await tab.locator( `#${ DISTRICT }-popup [data-none]` ).textContent(), '' );
				assert.equal( await tab.locator( `#${ DISTRICT }-list [aria-selected="true"]` ).count(), 0, 'no active row is kept from the old list' );
				assert.equal( await search( tab, DISTRICT ).getAttribute( 'aria-activedescendant' ), '' );
				assert.deepEqual( tab.errors, [] );
				await tab.context().close();
			}
		} );

		// Review point 3: the shopper loses nothing by looking at the list.
		await pick( 'not listed: "Choose from the list" closed without a choice gives the typed district back, flagged and editable', async () => {
			for ( const [ width, how ] of [ [ 1440, 'escape' ], [ 390, 'button' ], [ 390, 'outside' ] ] ) {
				const tab = await open( chromium, 'en', { viewport: { width, height: 844 }, reducedMotion: 'reduce' }, 'checkout' );
				const input = tab.locator( '#' + DISTRICT );
				const flag = tab.locator( 'input[name="district_unlisted"]' );
				const typed = async ( words ) => {
					await tab.waitForFunction( () => document.querySelector( '#mizzey-checkout-district' ).hasAttribute( 'data-picker-typed' ) );
					assert.deepEqual( [ await input.inputValue(), await flag.isChecked(), await input.evaluate( ( node ) => node.readOnly ) ], [ words, true, false ], how );
					assert.equal( ( await tab.locator( '#mizzey-checkout-district-message' ).textContent() ).trim(), 'Not on our list: the courier reads it as you type it.' );
				};
				await input.click();
				await search( tab, DISTRICT ).fill( 'New Quarter' );
				await tab.locator( '#d-u' ).click();
				await shut( tab, DISTRICT );
				await tab.locator( '.mizzey-picker__back' ).click();
				assert.equal( await input.getAttribute( 'aria-expanded' ), 'true' );
				if ( how === 'escape' ) {
					await tab.keyboard.press( 'Escape' );
				} else if ( how === 'button' ) {
					await tab.locator( `#${ DISTRICT }-popup .mizzey-overlay__header button` ).click();
				} else {
					await tab.mouse.click( 100, 20 );
				}
				await shut( tab, DISTRICT );
				await typed( 'New Quarter' );
				// A choice is a choice: closing the list later never brings the old words back.
				await tab.locator( '.mizzey-picker__back' ).click();
				await tab.locator( '#d-1' ).click();
				await shut( tab, DISTRICT );
				await input.click();
				await tab.keyboard.press( 'Escape' );
				await shut( tab, DISTRICT );
				assert.deepEqual( [ await input.inputValue(), await flag.isChecked() ], [ 'Zamalek', false ] );
				assert.deepEqual( tab.errors, [] );
				await tab.context().close();
			}
		} );

		await pick( 'a district typed while the new city\'s list is on its way stays typed when it arrives', async () => {
			const tab = await open( chromium, 'en', { viewport: { width: 1440, height: 900 } }, 'checkout' );
			const answer = await held( tab );
			const input = tab.locator( '#' + DISTRICT );
			await tab.locator( '#mizzey-checkout-state-search' ).click();
			await tab.locator( '#mizzey-checkout-state-list [data-value="EGGZ"]' ).click();
			await input.click();
			await search( tab, DISTRICT ).fill( 'New Quarter' );
			await tab.locator( '#d-u' ).click();
			await answer();
			await tab.waitForFunction( () => document.querySelector( '#mizzey-checkout-district-list [data-value="M"]' ) );
			assert.deepEqual( [ await input.inputValue(), await tab.locator( 'input[name="district_unlisted"]' ).isChecked(), await input.evaluate( ( node ) => node.readOnly ) ], [ 'New Quarter', true, false ] );
			assert.equal( ( await tab.locator( '#mizzey-checkout-district-message' ).textContent() ).trim(), 'Not on our list: the courier reads it as you type it.' );
			// A district typed before the city changed belongs to the old city: it goes, as a chosen one does.
			await tab.locator( '#mizzey-checkout-state-search' ).click();
			await tab.locator( '#mizzey-checkout-state-list [data-value="EGC"]' ).click();
			await tab.waitForFunction( () => ! document.querySelector( '#mizzey-checkout-district' ).hasAttribute( 'data-picker-typed' ) );
			assert.deepEqual( [ await input.inputValue(), await tab.locator( 'input[name="district_unlisted"]' ).isChecked() ], [ '', false ] );
			await tab.context().close();
		} );

		await pick( 'My Account: "Choose from the list" closed without a choice gives the typed district back', async () => {
			const tab = await open( chromium, 'typed' );
			await tab.route( ORIGIN + '/save/', ( route ) => route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { html: LISTED } ) } ) );
			const field = tab.locator( '#mizzey-address-district' );
			const list = () => tab.waitForFunction( () => document.querySelector( '#mizzey-address-district-popup' )?.open );
			await field.fill( 'New Quarter' );
			await tab.locator( '.mizzey-picker__back' ).click();
			await list();
			await tab.keyboard.press( 'Escape' );
			await tab.waitForFunction( () => document.querySelector( 'input#mizzey-address-district' )?.value === 'New Quarter' );
			assert.equal( await tab.evaluate( () => document.activeElement.id ), 'mizzey-address-district', 'the focus is on the field again' );
			assert.equal( await tab.locator( '[data-field="district"]' ).count(), 1 );
			// The way back works again, and a choice is kept.
			await tab.locator( '.mizzey-picker__back' ).click();
			await list();
			await tab.locator( '#mizzey-address-district-list [data-value="Maadi"]' ).click();
			await shut( tab, 'mizzey-address-district' );
			await tab.waitForTimeout( 100 );
			assert.equal( await tab.locator( 'select#mizzey-address-district' ).inputValue(), 'Maadi' );
			assert.deepEqual( tab.errors, [] );
			await tab.context().close();
		} );

		// The store's search field's ring (header.css), on the keyboard's focus only.
		await pick( 'the search shows the keyboard\'s focus: the ring on its pill after a key, none after a press', async () => {
			for ( const lang of [ 'en', 'ar' ] ) {
				const tab = await open( chromium, lang, { viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' }, 'store' );
				const ring = () => tab.locator( '#mizzey-checkout-state-popup .mizzey-picker__search' ).evaluate( ( node ) => getComputedStyle( node ).boxShadow );
				await tab.locator( '#mizzey-checkout-state-search' ).click();
				await tab.locator( '#mizzey-checkout-state-popup [role="combobox"]:focus' ).waitFor();
				assert.equal( await ring(), 'none', 'after a press' );
				await tab.keyboard.press( 'Escape' );
				await shut( tab, STATE );
				await tab.locator( '#mizzey-checkout-state-search' ).focus();
				await tab.keyboard.press( 'Enter' );
				await tab.locator( '#mizzey-checkout-state-popup [role="combobox"]:focus' ).waitFor();
				assert.match( await ring(), /rgb\(38, 59, 115\) 0px 0px 0px 2px/, 'after a key' );
				await tab.context().close();
			}
		} );

		await pick( 'Chromium touch: the search and the first results stay above the keyboard at every length of the list, the sheet in one place', () => aboveKeyboard( chromium ) );
		await pick( 'Chromium touch, reduced motion: the sheet above the keyboard as well', () => aboveKeyboard( chromium, { reducedMotion: 'reduce' } ) );
		await pick( 'Chromium touch: with little left above the keyboard, the search and whole rows show, and a short list gets its height back', () => smallScreens( chromium ) );
		await pick( 'Chromium touch: the sheet when its script comes 1.5 s late, after typing began, or never', () => slowSheet( chromium ) );
		await pick( 'Chromium: one word space between the typed part and the rest', () => oneSpace( chromium ) );
		await pick( 'Chromium touch: Back closes the sheet on a step reached by Change, the step stays, and the next sheet too', () => backCloses( chromium, { isMobile: true } ) );

		// The lists of a governorate or a city that do not come, or come late (074 FR-021).
		const PLACES = { EGC: [ { c1: 'Nasr City', c2: 'Maadi' }, { N: 'Zahraa' } ], EGGZ: [ { c3: 'Dokki', c4: 'Haram' }, { M: 'Mohandessin' } ] };
		const lists = async ( tab, plan ) => {
			await tab.evaluate( () => { window.quiet = true; } );
			await tab.route( ORIGIN + '/checkout/**', async ( route ) => {
				if ( route.request().method() !== 'POST' ) { return route.fallback(); }
				const sent = ( name ) => ( new RegExp( `name="${ name }"\\r\\n\\r\\n([^\\r]*)` ).exec( route.request().postData() ) || [] )[ 1 ] || '';
				const state = sent( 'state' );
				const city = sent( 'city' );
				const how = plan( state, city );
				if ( how === 'offline' ) { return route.abort(); }
				if ( typeof how === 'string' ) { return route.fulfill( { status: 200, contentType: 'text/html', body: how } ); }
				if ( how.wait ) { await how.wait; }
				return route.fulfill( { status: how.status || 200, contentType: 'application/json', body: JSON.stringify( how.status ? { state: 'limited' } : { city: PLACES[ state ][ 0 ], district: city ? { [ city ]: `District of ${ city }` } : {}, search: {} } ) } );
			} );
		};
		const take = async ( tab, id, value ) => {
			await tab.locator( `#mizzey-checkout-${ id }-search` ).click();
			await tab.locator( `#mizzey-checkout-${ id }-list [data-value="${ value }"]` ).click();
			await shut( tab, `mizzey-checkout-${ id }` );
		};
		const says = ( tab, id, words ) => tab.waitForFunction( ( [ name, text ] ) => document.getElementById( `mizzey-checkout-${ name }-message` ).textContent === text, [ id, words ], { timeout: 4000 } );
		const offers = ( tab, id, value ) => tab.waitForFunction( ( [ name, one ] ) => document.querySelector( `#mizzey-checkout-${ name }-list [data-value="${ one }"]` ), [ id, value ], { timeout: 4000 } );
		for ( const [ name, how ] of [ [ 'no connection', 'offline' ], [ 'a 429', { status: 429 } ], [ 'a 500', { status: 500 } ], [ 'an answer that is no JSON', '<p>Oops</p>' ] ] ) {
			await pick( `a list that does not come (${ name }) is said in its field, and asked for again`, async () => {
				for ( const width of [ 390, 1440 ] ) {
					const tab = await open( chromium, 'en', { viewport: { width, height: 844 }, reducedMotion: 'reduce' }, 'checkout' );
					let down = true;
					await lists( tab, () => ( down ? how : {} ) );
					await take( tab, 'state', 'EGGZ' );
					await says( tab, 'city', FAILED );
					const city = tab.locator( '#mizzey-checkout-city-search' );
					assert.equal( await city.isEnabled(), true, 'the city can be opened' );
					assert.equal( await city.getAttribute( 'aria-invalid' ), 'true' );
					// Opening the city asks again.
					down = false;
					await city.click();
					await tab.locator( '#mizzey-checkout-city-list [data-value="c3"]' ).click();
					await shut( tab, 'mizzey-checkout-city' );
					assert.equal( await tab.locator( '#mizzey-checkout-city-message' ).textContent(), '' );
					assert.equal( await city.getAttribute( 'aria-invalid' ), null );
					await offers( tab, 'district', 'c3' );
					// The districts of the next city do not come: the old city's go, and the district asks again.
					down = true;
					await take( tab, 'city', 'c4' );
					await says( tab, 'district', FAILED );
					assert.equal( await tab.locator( '#mizzey-checkout-district-list [role="option"]' ).count(), 0 );
					down = false;
					await tab.locator( '#mizzey-checkout-district' ).click();
					await tab.locator( '#mizzey-checkout-district-list [data-value="c4"]' ).click();
					await shut( tab, 'mizzey-checkout-district' );
					assert.equal( await tab.locator( '#mizzey-checkout-district' ).inputValue(), 'District of c4' );
					// The same governorate chosen again asks again too.
					down = true;
					await take( tab, 'state', 'EGC' );
					await says( tab, 'city', FAILED );
					down = false;
					await take( tab, 'state', 'EGC' );
					await offers( tab, 'city', 'c1' );
					await says( tab, 'city', '' );
					assert.deepEqual( tab.errors, [], 'nothing reaches the console' );
					await tab.context().close();
				}
			} );
		}

		await pick( 'only the newest choice is answered, whichever answer lands last', async () => {
			const tab = await open( chromium, 'en', { viewport: { width: 1440, height: 844 }, reducedMotion: 'reduce' }, 'checkout' );
			let late;
			let slow = 'EGC';
			let wait = new Promise( ( done ) => ( late = done ) );
			await lists( tab, ( state, city ) => ( ( city || state ) === slow ? { wait } : {} ) );
			const landed = () => tab.waitForResponse( ( answer ) => answer.request().method() === 'POST' );
			await take( tab, 'state', 'EGC' );
			await take( tab, 'state', 'EGGZ' );
			await offers( tab, 'city', 'c3' );
			let last = landed();
			late();
			await ( await last ).finished();
			await tab.waitForTimeout( 100 );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-city option' ).evaluateAll( ( all ) => all.map( ( one ) => one.value ) ), [ '', 'c3', 'c4' ], 'the cities are the newer governorate\'s' );
			slow = 'c3';
			wait = new Promise( ( done ) => ( late = done ) );
			await take( tab, 'city', 'c3' );
			await take( tab, 'city', 'c4' );
			await offers( tab, 'district', 'c4' );
			last = landed();
			late();
			await ( await last ).finished();
			await tab.waitForTimeout( 100 );
			assert.equal( await tab.locator( '#mizzey-checkout-district-list [data-value="c3"]' ).count(), 0, 'the districts are the newer city\'s' );
			// While a new governorate's cities are on their way, the old ones cannot be chosen.
			slow = 'EGC';
			wait = new Promise( ( done ) => ( late = done ) );
			await take( tab, 'state', 'EGC' );
			assert.equal( await tab.locator( '#mizzey-checkout-city-list [role="option"]' ).count(), 0, 'the old cities are gone' );
			late();
			await offers( tab, 'city', 'c1' );
			assert.deepEqual( tab.errors, [] );
			await tab.context().close();
		} );

		await pick( 'a list opened as another closes stays open, on a phone and at 1440, by touch, mouse and keyboard', async () => {
			await nextStays( chromium, { ...PHONE, isMobile: true } );
			await nextStays( chromium, { viewport: { width: 1440, height: 900 } } );
		} );

		await pick( 'a required select makes its text box aria-required', async () => {
			const tab = await open( chromium, 'account' );
			assert.equal( await tab.locator( '#mizzey-address-state-search' ).getAttribute( 'aria-required' ), 'true' );
			assert.equal( await tab.locator( '#mizzey-address-state-search' ).getAttribute( 'required' ), null, 'the hidden select keeps the rule' );
			await tab.context().close();
		} );

		await pick( 'without script the native select stays the field, with its chevron', async () => {
			const tab = await open( chromium, 'en', {}, false );
			const field = await box( tab, '#mizzey-checkout-state' );
			assert.notEqual( field.display, 'none' );
			assert.equal( field.height, 56 );
			assert.equal( await tab.locator( '#mizzey-checkout-state-search' ).count(), 0 );
			assert.equal( ( await box( tab, '#mizzey-checkout-state ~ .mizzey-picker__chevron' ) ).display, 'flex' );
			await tab.context().close();
		} );
	} finally {
		await chromium.close();
	}

	// Touch in WebKit: a tap opens and chooses; no ring and no stuck highlight are left after it.
	const webkit = await loaded.pw.webkit.launch( loaded.launch ).catch( () => null );
	if ( webkit ) {
		try {
			await pick( 'WebKit touch: a tap chooses, no ring on the box and no option left highlighted', async () => {
				const tab = await open( webkit, 'en', { hasTouch: true, isMobile: true, viewport: { width: 390, height: 844 } } );
				await tab.locator( '#mizzey-checkout-state-search' ).tap();
				assert.equal( await tab.locator( '#mizzey-checkout-state-search' ).getAttribute( 'aria-expanded' ), 'true' );
				await tab.locator( '#mizzey-checkout-state-list [role="option"]', { hasText: 'Giza' } ).tap();
				await shut( tab, STATE );
				assert.equal( await tab.evaluate( () => document.activeElement.id ), 'mizzey-checkout-state-search' );
				assert.equal( await tab.locator( '#mizzey-checkout-state' ).inputValue(), 'EGGZ' );
				// The tapped option keeps no hover fill and the box no ring shadow; nothing is left marked active.
				const tapped = await tab.locator( '#mizzey-checkout-state-list [data-value="EGGZ"]' ).evaluate( ( node ) => getComputedStyle( node ).backgroundColor );
				assert.equal( tapped, 'rgba(0, 0, 0, 0)', 'no stuck highlight on the tapped option' );
				assert.equal( await tab.locator( '#mizzey-checkout-state-search' ).evaluate( ( node ) => getComputedStyle( node ).boxShadow ), 'none' );
				assert.equal( await tab.locator( '#mizzey-checkout-state-list [aria-selected="true"]' ).count(), 0 );
				await tab.context().close();
			} );

			await pick( 'WebKit touch: the search and the first results stay above the keyboard at every length of the list, the sheet in one place', () => aboveKeyboard( webkit ) );
			await pick( 'WebKit touch, reduced motion: the sheet above the keyboard as well', () => aboveKeyboard( webkit, { reducedMotion: 'reduce' } ) );
			await pick( 'WebKit touch: with little left above the keyboard, the search and whole rows show, and a short list gets its height back', () => smallScreens( webkit ) );
			await pick( 'WebKit touch: the sheet when its script comes 1.5 s late, after typing began, or never', () => slowSheet( webkit ) );
			await pick( 'WebKit: one word space between the typed part and the rest', () => oneSpace( webkit ) );
			await pick( 'WebKit touch: Back closes the sheet on a step reached by Change, the step stays, and the next sheet too', () => backCloses( webkit ) );

			await pick( 'WebKit: a list opened as another closes stays open, on a phone and at 1440', async () => {
				await nextStays( webkit, PHONE );
				await nextStays( webkit, { viewport: { width: 1440, height: 900 } } );
			} );

			await pick( 'WebKit Arabic: a typed part does not split an Arabic name (the letters stay joined), English still marks it', async () => {
				const tab = await open( webkit, 'ar' );
				const input = tab.locator( '#mizzey-checkout-state-search' );
				await input.click();
				await search( tab, STATE ).fill( 'جيز' );
				const giza = tab.locator( '#mizzey-checkout-state-list [data-value="EGGZ"]' );
				assert.equal( await giza.isVisible(), true );
				assert.equal( await giza.locator( 'mark' ).count(), 0, 'no regular mark inside the bold Arabic name' );
				assert.equal( await giza.textContent(), 'الجيزة' );
				await tab.context().close();
				const english = await open( webkit, 'en' );
				await english.locator( '#mizzey-checkout-state-search' ).click();
				await search( english, STATE ).fill( 'Gi' );
				assert.equal( await english.locator( '#mizzey-checkout-state-list [data-value="EGGZ"] mark' ).textContent(), 'Gi' );
				await english.context().close();
			} );
		} finally {
			await webkit.close();
		}
	} else {
		console.log( 'SKIP: WebKit was not found.' );
	}

	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	} else {
		console.log( '\nall passed' );
	}
} )();
