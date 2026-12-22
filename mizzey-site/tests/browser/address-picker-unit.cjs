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

// The fields as checkout-page.php's choose() and district() and account-addresses.php's form_field() print them.
const select = ( id, name, label, options, chosen = '' ) => `<div class="mizzey-field mizzey-picker mizzey-checkout__select">
<label class="mizzey-field__label" for="${ id }">${ label }</label><span class="mizzey-field__box">
<select class="mizzey-field__control" id="${ id }" name="${ name }" aria-describedby="${ id }-message" data-picker=""${ options.length < 2 ? ' disabled' : '' }>
${ options.map( ( [ value, text, search ] ) => `<option value="${ value }"${ value === chosen ? ' selected' : '' }${ search ? ` data-search="${ search }"` : '' }>${ text }</option>` ).join( '' ) }
</select><span class="mizzey-picker__search" aria-hidden="true">${ ICON }</span><span class="mizzey-picker__chevron" aria-hidden="true">${ ICON }</span></span>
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
<span class="mizzey-picker__search" aria-hidden="true">${ ICON }</span><span class="mizzey-picker__chevron" aria-hidden="true">${ ICON }</span><span class="mizzey-field__line" aria-hidden="true"></span><span class="mizzey-field__status" aria-hidden="true">${ ICON }</span></span>
<span id="mizzey-address-state-message" class="mizzey-field__message" role="alert">Choose a governorate.</span></div></form></main>`;

const page = ( lang, script = true ) => lang === 'account' ? `<!doctype html><html lang="en"><head><meta charset="utf-8">
${ STYLES.map( ( file ) => `<link rel="stylesheet" href="/css/${ file }">` ).join( '' ) }</head><body>${ ACCOUNT }
<script src="/js/address-picker.js" defer></script></body></html>` : `<!doctype html><html lang="${ lang }" dir="${ lang === 'ar' ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
${ STYLES.map( ( file ) => `<link rel="stylesheet" href="/css/${ file }">` ).join( '' ) }</head><body>
<main class="mizzey-checkout" data-checkout style="max-inline-size:480px;padding:16px"><form id="address" data-checkout-form data-checkout-address>
${ select( 'mizzey-checkout-state', 'state', lang === 'ar' ? 'المحافظة' : 'Governorate', GOVERNORATES[ lang ] ) }
${ select( 'mizzey-checkout-city', 'city', lang === 'ar' ? 'المدينة' : 'City or area', [ [ '', 'Choose a city' ] ] ) }
<div class="mizzey-field mizzey-picker mizzey-checkout__district"><label class="mizzey-field__label" for="mizzey-checkout-district">District</label>
<span class="mizzey-field__box"><span class="mizzey-picker__search" aria-hidden="true">${ ICON }</span>
<input type="text" class="mizzey-field__control mizzey-picker__control" id="mizzey-checkout-district" name="district" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="mizzey-checkout-district-list" data-picker="">
<span class="mizzey-picker__chevron" aria-hidden="true">${ ICON }</span><span class="mizzey-field__line" aria-hidden="true"></span>
<div class="mizzey-picker__popup" hidden><ul class="mizzey-picker__options" id="mizzey-checkout-district-list" role="listbox" aria-label="District">
<li class="mizzey-picker__option" role="option" id="d-0" aria-selected="false" data-value="Maadi" data-search="Maadi|المعادي">Maadi</li>
<li class="mizzey-picker__option" role="option" id="d-1" aria-selected="false" data-value="Zamalek" data-search="Zamalek|الزمالك">Zamalek</li>
<li class="mizzey-picker__option mizzey-picker__option--unlisted" role="option" id="d-u" aria-selected="false" data-value="__unlisted" data-unlisted="">My area is not listed</li>
</ul><p class="mizzey-picker__hint">The list follows the governorate you chose. Compounds are in it.</p></div></span>
<span class="mizzey-field__helper" id="mizzey-checkout-district-message" data-hint="" data-parent-hint="Choose a city first." data-unlisted-hint="Type your district or neighbourhood." data-unlisted-label="My area is not listed"></span>
<div class="mizzey-checkout__unlisted"><label class="mizzey-check"><input type="checkbox" class="mizzey-check__box" name="district_unlisted" value="1"><span class="mizzey-check__tick" aria-hidden="true">${ ICON }</span><span>My area is not listed</span></label></div>
<span class="mizzey-visually-hidden" role="status" data-checkout-district-status></span></div>
<button type="submit">Pay</button>
</form></main>
<script>
// What the checkout and the account do on a change: a new governorate clears the city and loads its cities.
window.changes = [];
window.submits = [];
document.getElementById('address').addEventListener('submit', (event) => { event.preventDefault(); window.submits.push(new FormData(event.target).get('state')); });
document.getElementById('address').addEventListener('change', (event) => {
	window.changes.push(event.target.name + '=' + event.target.value);
	if (event.target.name === 'state') {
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
${ script ? '<script src="/js/address-picker.js" defer></script>' : '' }${ script === 'checkout' ? '<script type="importmap">{"imports":{"mizzey-theme/phone":"/js/phone.js"}}</script><script type="module" src="/js/checkout-page.js"></script>' : '' }</body></html>`;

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

	const chromium = await loaded.pw.chromium.launch( loaded.launch );
	const only = process.argv[ 2 ];
	const all = check;
	const pick = async ( name, body ) => ( ! only || name.includes( only ) ? all( name, body ) : undefined );
	try {
		await pick( 'governorate closed: a 56 high text box with the 24 chevron 16 from the end, the select kept as the hidden field', async () => {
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
			assert.equal( ( await box( tab, '#mizzey-checkout-state ~ .mizzey-picker__search' ) ).display, 'none' );
			assert.deepEqual( tab.errors, [] );
			console.log( '  closed field', JSON.stringify( { height: field.height, radius: field.radius, paddingEnd: field.paddingEnd, chevron: chevron.width } ) );
			await tab.context().close();
		} );

		await pick( 'governorate open: the list as the district is drawn (44 options, 8 list padding, 16 corners), search glass at the start, no chevron', async () => {
			const tab = await open( chromium, 'en' );
			await tab.locator( '#mizzey-checkout-state-search' ).click();
			const input = tab.locator( '#mizzey-checkout-state-search' );
			assert.equal( await input.getAttribute( 'aria-expanded' ), 'true' );
			const field = await box( tab, '#mizzey-checkout-state-search' );
			assert.equal( field.paddingStart, '56px' );
			assert.equal( field.paddingEnd, '16px' );
			const glass = await box( tab, '#mizzey-checkout-state ~ .mizzey-picker__search' );
			assert.equal( glass.display, 'flex' );
			assert.equal( glass.x - field.x, 16, 'glass 16 from the start' );
			assert.equal( ( await box( tab, '#mizzey-checkout-state ~ .mizzey-picker__chevron' ) ).display, 'none' );
			const list = await box( tab, '#mizzey-checkout-state-list' );
			assert.equal( list.padding, '8px' );
			const popup = await box( tab, '#mizzey-checkout-state-list' ).then( () => tab.locator( '#mizzey-checkout-state-list' ).evaluate( ( node ) => getComputedStyle( node.parentElement ).borderTopLeftRadius ) );
			assert.equal( popup, '16px' );
			const options = await tab.locator( '#mizzey-checkout-state-list [role="option"]' ).evaluateAll( ( nodes ) => nodes.map( ( node ) => ( { text: node.textContent, height: Math.round( node.getBoundingClientRect().height ), radius: getComputedStyle( node ).borderTopLeftRadius, weight: getComputedStyle( node ).fontWeight } ) ) );
			assert.deepEqual( options.map( ( item ) => item.text ), [ 'Cairo', 'Giza', 'Alexandria' ], 'the empty "Choose" line is the placeholder, not an option' );
			for ( const item of options ) {
				assert.equal( item.height, 44 );
				assert.equal( item.radius, '12px' );
				assert.equal( item.weight, '400', 'regular until something is typed' );
			}
			console.log( '  open list', JSON.stringify( { inputPadding: [ field.paddingStart, field.paddingEnd ], glassFromStart: glass.x - field.x, listPadding: list.padding, popupRadius: popup, option: options[ 0 ] } ) );
			await tab.context().close();
		} );

		await pick( 'search by the English or the Arabic name, the typed part regular and the rest bold', async () => {
			const tab = await open( chromium, 'en' );
			const input = tab.locator( '#mizzey-checkout-state-search' );
			await input.click();
			await input.fill( 'القاهره' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-state-list [role="option"]:not([hidden])' ).allTextContents(), [ 'Cairo' ], 'Arabic name, ta marbuta typed as ha' );
			await input.fill( 'giz' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-state-list [role="option"]:not([hidden])' ).allTextContents(), [ 'Giza' ] );
			const giza = tab.locator( '#mizzey-checkout-state-list [role="option"]:not([hidden])' );
			assert.equal( await giza.locator( 'mark' ).textContent(), 'Giz' );
			assert.equal( await giza.evaluate( ( node ) => getComputedStyle( node ).fontWeight ), '700' );
			assert.equal( await giza.locator( 'mark' ).evaluate( ( node ) => getComputedStyle( node ).fontWeight ), '400' );
			await input.fill( 'Paris' );
			assert.equal( await input.getAttribute( 'aria-expanded' ), 'false', 'nothing found closes the list' );
			await tab.context().close();
		} );

		await pick( 'keyboard: arrows open and move, Enter chooses; the select changes once and the choice is marked as drawn', async () => {
			const tab = await open( chromium, 'en' );
			const input = tab.locator( '#mizzey-checkout-state-search' );
			await input.focus();
			await tab.keyboard.press( 'ArrowDown' );
			assert.equal( await input.getAttribute( 'aria-expanded' ), 'true' );
			// Opened with no choice, ArrowDown makes the first option active, as the district box always did.
			const first = await input.getAttribute( 'aria-activedescendant' );
			assert.equal( first && await tab.locator( `#${ first }` ).textContent(), 'Cairo', 'ArrowDown makes an option active' );
			await tab.keyboard.press( 'ArrowDown' );
			const active = await input.getAttribute( 'aria-activedescendant' );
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
			assert.equal( await input.getAttribute( 'aria-activedescendant' ), await chosen.getAttribute( 'id' ) );
			const mark = await chosen.evaluate( ( node ) => {
				const after = getComputedStyle( node, '::after' );
				return { weight: getComputedStyle( node ).fontWeight, color: getComputedStyle( node ).color, background: getComputedStyle( node ).backgroundColor, check: [ after.width, after.height ], end: Math.round( node.getBoundingClientRect().right ) };
			} );
			assert.equal( mark.weight, '500' );
			assert.equal( mark.color, 'rgb(38, 59, 115)' );
			assert.deepEqual( mark.check, [ '20px', '20px' ] );
			await tab.keyboard.press( 'Escape' );
			assert.equal( await input.getAttribute( 'aria-expanded' ), 'false' );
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
			await city.fill( 'نصر' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-city-list [role="option"]:not([hidden])' ).allTextContents(), [ 'Nasr City' ] );
			await tab.keyboard.press( 'ArrowDown' );
			await tab.keyboard.press( 'Enter' );
			assert.equal( await tab.locator( '#mizzey-checkout-city' ).inputValue(), 'c1' );
			assert.deepEqual( await tab.evaluate( () => window.changes ), [ 'state=EGC', 'choose:EGC', 'city=c1', 'choose:c1' ] );
			await tab.context().close();
		} );

		await pick( 'leaving the box: a typed exact name (either language) is the choice, anything else goes back to the choice', async () => {
			const tab = await open( chromium, 'en' );
			const input = tab.locator( '#mizzey-checkout-state-search' );
			await input.click();
			await input.fill( 'الإسكندرية' );
			await tab.keyboard.press( 'Tab' );
			assert.equal( await tab.locator( '#mizzey-checkout-state' ).inputValue(), 'EGALX' );
			assert.equal( await input.inputValue(), 'Alexandria' );
			await input.click();
			await input.fill( 'Alex' );
			await tab.keyboard.press( 'Tab' );
			assert.equal( await input.inputValue(), 'Alexandria' );
			assert.equal( await tab.locator( '#mizzey-checkout-state' ).inputValue(), 'EGALX' );
			await tab.context().close();
		} );

		await pick( 'the district (a typed field) uses the same picker: same list, "My area is not listed" always shows', async () => {
			const tab = await open( chromium, 'en' );
			const input = tab.locator( '#mizzey-checkout-district' );
			await input.click();
			await input.fill( 'زمالك' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-district-list [role="option"]:not([hidden])' ).allTextContents(), [ 'Zamalek', 'My area is not listed' ] );
			assert.equal( ( await box( tab, '#d-1' ) ).height, 44 );
			await tab.keyboard.press( 'ArrowDown' );
			await tab.keyboard.press( 'Enter' );
			assert.equal( await input.inputValue(), 'Zamalek' );
			await input.fill( 'Gold' );
			await tab.locator( '#d-u' ).click();
			assert.equal( await input.inputValue(), 'Gold', 'not listed keeps what was typed' );
			assert.deepEqual( await tab.evaluate( () => window.changes ), [ 'choose:Zamalek', 'choose:__unlisted:unlisted' ] );
			await tab.context().close();
		} );

		await pick( 'Arabic: the glass at the right (the start), the chevron at the left, Arabic names found by English', async () => {
			const tab = await open( chromium, 'ar' );
			const input = tab.locator( '#mizzey-checkout-state-search' );
			const closed = await box( tab, '#mizzey-checkout-state-search' );
			const chevron = await box( tab, '#mizzey-checkout-state ~ .mizzey-picker__chevron' );
			assert.equal( chevron.x - closed.x, 16, 'chevron 16 from the left end' );
			await input.click();
			await input.fill( 'giza' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-state-list [role="option"]:not([hidden])' ).allTextContents(), [ 'الجيزة' ] );
			const glass = await box( tab, '#mizzey-checkout-state ~ .mizzey-picker__search' );
			assert.equal( closed.right - glass.right, 16, 'glass 16 from the right start' );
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

		// The owner's finding (14 December 2026): typed words ran under the search glass. The text starts after the
		// glass's box and the 16 gap (56 from the start, as the board's search field), in both directions and widths.
		await pick( 'typed words start after the search glass (governorate, city, district; English and Arabic; 1440 and 390)', async () => {
			const measured = [];
			for ( const lang of [ 'en', 'ar' ] ) {
				for ( const width of [ 1440, 390 ] ) {
					const tab = await open( chromium, lang, { viewport: { width, height: 900 } } );
					await tab.locator( '#mizzey-checkout-state-search' ).click();
					await tab.locator( '#mizzey-checkout-state-list [data-value="EGGZ"]' ).click();
					for ( const [ id, words ] of [ [ 'mizzey-checkout-state-search', lang === 'ar' ? 'جي' : 'Gi' ], [ 'mizzey-checkout-city-search', lang === 'ar' ? 'الد' : 'Do' ], [ 'mizzey-checkout-district', 'ewfwef' ] ] ) {
						const input = tab.locator( '#' + id );
						await input.click();
						await input.fill( words );
						assert.equal( await input.getAttribute( 'aria-expanded' ), 'true', id + ' open on ' + words );
						const gap = await input.evaluate( ( node ) => {
							const field = node.getBoundingClientRect();
							const glass = node.closest( '.mizzey-field__box' ).querySelector( '.mizzey-picker__search' ).getBoundingClientRect();
							const start = parseFloat( getComputedStyle( node ).paddingInlineStart );
							const rtl = getComputedStyle( node ).direction === 'rtl';
							return { start, gap: Math.round( rtl ? glass.left - ( field.right - start ) : field.left + start - glass.right ), glass: Math.round( glass.width ) };
						} );
						measured.push( [ lang, width, id, gap.start, gap.gap ] );
						assert.equal( gap.glass, 24, id + ' glass 24' );
						assert.equal( gap.start, 56, `${ id } ${ lang } ${ width }: the text starts 56 from the start` );
						assert.equal( gap.gap, 16, `${ id } ${ lang } ${ width }: 16 between the glass and the text` );
						await input.press( 'Escape' );
					}
					await tab.context().close();
				}
			}
			console.log( '  text start', JSON.stringify( measured.filter( ( row ) => row[ 2 ] === 'mizzey-checkout-district' ) ) );
		} );

		// Finding C: with nothing matching, the list is the "not listed" row and the hint, spaced as the board's hint
		// line under the last option (16 above its words, 16 plus the list's 8 below and at its sides).
		await pick( 'no match: only the not-listed row and the hint, with the board spacing', async () => {
			const tab = await open( chromium, 'en' );
			const input = tab.locator( '#mizzey-checkout-district' );
			await input.click();
			await input.fill( 'ewfwef' );
			const shown = await tab.locator( '#mizzey-checkout-district-list [role="option"]:visible' ).allTextContents();
			assert.deepEqual( shown, [ 'My area is not listed' ] );
			const spacing = await tab.locator( '.mizzey-checkout__district .mizzey-picker__popup' ).evaluate( ( popup ) => {
				const box = popup.getBoundingClientRect();
				const row = popup.querySelector( '[data-unlisted]' ).getBoundingClientRect();
				// The hint's line box: its box less its padding (a text range measures the glyphs, not the 20 line).
				const hint = popup.querySelector( '.mizzey-picker__hint' );
				const outer = hint.getBoundingClientRect();
				const style = getComputedStyle( hint );
				const words = { top: outer.top + parseFloat( style.paddingTop ), bottom: outer.bottom - parseFloat( style.paddingBottom ), left: outer.left + parseFloat( style.paddingLeft ) };
				return { above: Math.round( words.top - row.bottom ), below: Math.round( box.bottom - words.bottom ), start: Math.round( words.left - box.left ), rowTop: Math.round( row.top - box.top ), height: Math.round( box.height ) };
			} );
			console.log( '  no-match list', JSON.stringify( spacing ) );
			assert.equal( spacing.rowTop, 8, 'the list padding above the row' );
			assert.equal( spacing.above, 16, '16 between the row and the hint words' );
			assert.equal( spacing.below, 24, 'the hint padding and the list padding below' );
			assert.equal( spacing.start, 24, 'the hint words 24 from the list edge' );
			await tab.context().close();
		} );

		// Finding B: "My area is not listed" switches the field to a typed district the shopper can see and hear.
		await pick( 'not listed: the list closes, the words stay, the box under District is ticked, the hint shows, focus and caret stay, the status speaks; unticking returns to the list', async () => {
			const tab = await open( chromium, 'en', {}, 'checkout' );
			const input = tab.locator( '#mizzey-checkout-district' );
			const flag = tab.locator( 'input[name="district_unlisted"]' );
			assert.equal( await flag.isVisible(), false, 'the box waits hidden until the shopper chooses it' );
			await input.click();
			await input.fill( 'ewfwef' );
			await tab.locator( '#mizzey-checkout-district-list [data-unlisted]' ).click();
			assert.equal( await input.getAttribute( 'aria-expanded' ), 'false', 'the list closes' );
			assert.equal( await input.inputValue(), 'ewfwef', 'the typed words are the district' );
			assert.equal( await flag.isChecked(), true );
			assert.equal( await tab.locator( '.mizzey-checkout__unlisted .mizzey-check' ).isVisible(), true, 'the ticked box shows under District' );
			assert.equal( ( await tab.locator( '#mizzey-checkout-district-message' ).textContent() ).trim(), 'Type your district or neighbourhood.' );
			const caret = await input.evaluate( ( node ) => [ document.activeElement === node, node.selectionStart, node.selectionEnd, node.value.length ] );
			assert.deepEqual( caret, [ true, 6, 6, 6 ], 'focus in the field, the caret at the end' );
			await tab.waitForFunction( () => document.querySelector( '[data-checkout-district-status]' ).textContent.trim() !== '' );
			assert.equal( ( await tab.locator( '[data-checkout-district-status]' ).textContent() ).trim(), 'Type your district or neighbourhood.' );
			// Typing more is the district, not a search: the list stays shut.
			await input.press( 'End' );
			await input.type( ' x' );
			assert.equal( await input.getAttribute( 'aria-expanded' ), 'false', 'typing a typed district opens no list' );
			assert.equal( await input.inputValue(), 'ewfwef x' );
			// Unticking returns to the list: whole, open, the box gone, the hint cleared.
			await tab.locator( '.mizzey-checkout__unlisted .mizzey-check' ).click();
			assert.equal( await flag.isChecked(), false );
			assert.equal( await input.getAttribute( 'aria-expanded' ), 'true', 'the list opens again' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-district-list [role="option"]:visible' ).allTextContents(), [ 'Maadi', 'Zamalek', 'My area is not listed' ] );
			assert.equal( await input.evaluate( ( node ) => document.activeElement === node ), true, 'focus back in the field' );
			assert.equal( await flag.isVisible(), false );
			assert.equal( ( await tab.locator( '#mizzey-checkout-district-message' ).textContent() ).trim(), '' );
			await tab.locator( '#mizzey-checkout-district-list [data-value="Maadi"]' ).click();
			assert.equal( await input.inputValue(), 'Maadi' );
			assert.deepEqual( tab.errors, [] );
			await tab.context().close();
		} );

		await pick( 'Enter on typed words: an exact name is the choice and nothing is sent; no match sends no stale choice', async () => {
			const tab = await open( chromium, 'en' );
			const input = tab.locator( '#mizzey-checkout-state-search' );
			await input.click();
			await tab.locator( '#mizzey-checkout-state-list [data-value="EGC"]' ).click();
			await input.fill( 'Giza' );
			await tab.keyboard.press( 'Enter' );
			assert.deepEqual( await tab.evaluate( () => window.submits ), [], 'Enter on typed words does not send the form' );
			assert.equal( await tab.locator( '#mizzey-checkout-state' ).inputValue(), 'EGGZ', 'the exact name is the choice' );
			assert.equal( await input.inputValue(), 'Giza' );
			await input.fill( 'Zzz' );
			await tab.keyboard.press( 'Enter' );
			assert.deepEqual( await tab.evaluate( () => window.submits ), [], 'no match sends nothing' );
			assert.equal( await input.inputValue(), 'Giza', 'the box goes back to the choice' );
			await tab.keyboard.press( 'Enter' );
			assert.deepEqual( await tab.evaluate( () => window.submits ), [ 'EGGZ' ], 'Enter on the choice itself sends the form' );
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
			await city.fill( 'Hel' );
			await tab.evaluate( () => {
				const select = document.getElementById( 'mizzey-checkout-city' );
				select.length = 1;
				select.add( new Option( 'Nasr City', 'c1' ) );
				select.add( new Option( 'Heliopolis', 'c2' ) );
			} );
			await tab.waitForFunction( () => document.querySelectorAll( '#mizzey-checkout-city-list [role="option"]' ).length === 2 );
			assert.equal( await city.inputValue(), 'Hel', 'the typed words stay' );
			assert.equal( await city.getAttribute( 'aria-expanded' ), 'true', 'the list stays open' );
			assert.deepEqual( await tab.locator( '#mizzey-checkout-city-list [role="option"]:not([hidden])' ).allTextContents(), [ 'Heliopolis' ] );
			await tab.context().close();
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
				assert.equal( await tab.locator( '#mizzey-checkout-state' ).inputValue(), 'EGGZ' );
				// The tapped option keeps no hover fill and the box no ring shadow; nothing is left marked active.
				const tapped = await tab.locator( '#mizzey-checkout-state-list [data-value="EGGZ"]' ).evaluate( ( node ) => getComputedStyle( node ).backgroundColor );
				assert.equal( tapped, 'rgba(0, 0, 0, 0)', 'no stuck highlight on the tapped option' );
				assert.equal( await tab.locator( '#mizzey-checkout-state-search' ).evaluate( ( node ) => getComputedStyle( node ).boxShadow ), 'none' );
				assert.equal( await tab.locator( '#mizzey-checkout-state-list [aria-selected="true"]' ).count(), 0 );
				await tab.context().close();
			} );

			await pick( 'WebKit Arabic: a typed part does not split an Arabic name (the letters stay joined), English still marks it', async () => {
				const tab = await open( webkit, 'ar' );
				const input = tab.locator( '#mizzey-checkout-state-search' );
				await input.click();
				await input.fill( 'جيز' );
				const giza = tab.locator( '#mizzey-checkout-state-list [data-value="EGGZ"]' );
				assert.equal( await giza.isVisible(), true );
				assert.equal( await giza.locator( 'mark' ).count(), 0, 'no regular mark inside the bold Arabic name' );
				assert.equal( await giza.textContent(), 'الجيزة' );
				await tab.context().close();
				const english = await open( webkit, 'en' );
				await english.locator( '#mizzey-checkout-state-search' ).click();
				await english.locator( '#mizzey-checkout-state-search' ).fill( 'Gi' );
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
