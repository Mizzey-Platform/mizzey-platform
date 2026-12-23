/**
 * Database-free checks of the incomplete-choice prompt in Quick Look (the product page's buying script,
 * mizzey-site/src/Storefront/product/buy/view.js, inside the Quick Look panel; spec 075, the C1-Quick-Look-Options
 * board, final round of 19 December 2026). The page is served by Playwright's request routing on a made-up address,
 * so no site and no database are touched; the Interactivity API is stood in for by a small store.
 * Run: node mizzey-site/tests/browser/buy-prompt-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, REPO, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const BUY = path.join( REPO, 'mizzey-site', 'src', 'Storefront', 'product', 'buy' );
const FILES = {
	'/view.js': [ path.join( BUY, 'view.js' ), 'text/javascript' ],
	'/buy.css': [ path.join( BUY, 'style.css' ), 'text/css' ],
	'/tokens.css': [ path.join( THEME, 'assets', 'css', 'tokens.css' ), 'text/css' ],
};
// The Interactivity API as far as the script uses it: a store per name, the element of the event, sync events.
const API = `const stores = window.stores = {};
export const store = ( name, def = {} ) => {
	const s = stores[ name ] = stores[ name ] || { state: {}, actions: {}, callbacks: {} };
	Object.assign( s.state, def.state || {} );
	Object.assign( s.actions, def.actions || {} );
	return s;
};
export const getElement = () => ( { ref: window.current } );
export const withSyncEvent = ( fn ) => fn;`;

const WORDS = {
	en: { chooseFirst: 'Choose a %s first.', choose: 'Choose a %s to add this to your cart.', chooseShort: 'Choose a %s', chooseBtn: 'Choose options', add: 'Add to cart', sep: ', ' },
	ar: { chooseFirst: 'اختر %s أولًا.', choose: 'اختر %s لإضافة هذا إلى سلتك.', chooseShort: 'اختر %s', chooseBtn: 'اختر الخيارات', add: 'أضف إلى السلة', sep: '، ' },
};
const LABELS = { en: [ 'Size', 'Flavour' ], ar: [ 'الحجم', 'النكهة' ] };

// One group as ProductBuy::group() prints it: the prompt only where the fields show in another product's place.
const group = ( key, label, values, inLook ) => `<div class="mizzey-buy__group" role="radiogroup" aria-labelledby="g-${ key }" data-key="${ key }" data-label="${ label }">
<div class="mizzey-buy__legend-row"><p class="mizzey-buy__legend" id="g-${ key }"><span class="mizzey-buy__legend-name">${ label }:</span><span class="mizzey-buy__legend-value" data-key="${ key }"></span></p></div>
${ inLook ? '<p class="mizzey-buy__prompt" role="alert" hidden><svg class="mizzey-icon" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/></svg><span class="mizzey-buy__prompt-text"></span></p>' : '' }
<div class="mizzey-buy__options">${ values.map( ( v, i ) => `<button type="button" role="radio" class="mizzey-buy__option" aria-checked="false" tabindex="${ i ? -1 : 0 }" data-key="${ key }" data-value="${ v }">${ v }</button>` ).join( '' ) }</div>
<input type="hidden" name="${ key }" value=""></div>`;

const page = ( lang, inLook ) => {
	const [ size, flavour ] = LABELS[ lang ];
	const ctx = {
		id: 7, variable: true, qty: 1, max: 5, from: 'EGP 5,640', set: '', sets: { '': [] }, chosen: { attribute_size: '', attribute_flavour: '' },
		attributes: [
			{ key: 'attribute_size', name: 'size', label: size, options: [ { value: '150g', label: '150 g' }, { value: '300g', label: '300 g' } ] },
			{ key: 'attribute_flavour', name: 'flavour', label: flavour, options: [ { value: 'peach', label: 'Peach' }, { value: 'mango', label: 'Mango' } ] },
		],
		variations: [ '150g', '300g' ].flatMap( ( s ) => [ 'peach', 'mango' ].map( ( f, i ) => ( { id: i + 10, attrs: { attribute_size: s, attribute_flavour: f }, state: 'in', max: 5, price: 'EGP 5,640' } ) ) ),
	};
	const buy = `<div class="mizzey-buy" data-wp-context='${ JSON.stringify( ctx ) }'><p><span class="mizzey-buy__price"></span><s class="mizzey-buy__old"></s><span class="mizzey-buy__save"></span><span class="mizzey-buy__saving"><span class="mizzey-buy__saving-amount"></span></span></p><form class="mizzey-buy__form">
${ group( 'attribute_size', size, [ '150g', '300g' ], inLook ) }${ group( 'attribute_flavour', flavour, [ 'peach', 'mango' ], inLook ) }
<p class="mizzey-buy__message" hidden><span class="mizzey-buy__message-text"></span></p>
<div class="mizzey-buy__actions"><button type="submit" class="mizzey-buy__add"><span class="mizzey-buy__label">x</span></button></div></form></div>`;
	return `<!doctype html><html lang="${ lang }" dir="${ lang === 'ar' ? 'rtl' : 'ltr' }"><head>
<link rel="stylesheet" href="/tokens.css"><link rel="stylesheet" href="/buy.css">
<script type="importmap">{"imports":{"@wordpress/interactivity":"/api.js"}}</script></head><body>
${ inLook ? `<dialog class="mizzey-look" open>${ buy }</dialog>` : buy }
<script type="module">
import { store } from '@wordpress/interactivity';
store( 'mizzey/buy', { state: { words: ${ JSON.stringify( WORDS[ lang ] ) } } } );
const view = await import( '/view.js' );
const root = document.querySelector( '.mizzey-buy' );
// Quick Look ends with its dialog; the product page gives the signal that ends it.
view.start( root, undefined, root.closest( 'dialog' ) ? undefined : new AbortController().signal );
const actions = store( 'mizzey/buy' ).actions;
root.querySelectorAll( '.mizzey-buy__option' ).forEach( ( b ) => b.addEventListener( 'click', ( event ) => actions.choose( { currentTarget: b } ) ) );
root.querySelector( 'form' ).addEventListener( 'submit', ( event ) => actions.submit( event ) );
window.ready = true;
</script></body></html>`;
};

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
	const open = async ( browser, lang, inLook, options = {} ) => {
		const tab = await browser.newPage( { viewport: { width: 420, height: 900 }, ...options } );
		await tab.route( ORIGIN + '/**', ( route ) => {
			const url = new URL( route.request().url() );
			if ( url.pathname === '/api.js' ) {
				return route.fulfill( { status: 200, contentType: 'text/javascript', body: API } );
			}
			if ( FILES[ url.pathname ] ) {
				return route.fulfill( { status: 200, contentType: FILES[ url.pathname ][ 1 ], body: fs.readFileSync( FILES[ url.pathname ][ 0 ], 'utf8' ) } );
			}
			return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: page( lang, inLook ) } );
		} );
		const errors = [];
		tab.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await tab.goto( ORIGIN + '/p/' );
		await tab.waitForFunction( () => window.ready, null, { timeout: 5000 } ).catch( () => {
			throw new Error( 'the page did not start: ' + errors.join( '; ' ) );
		} );
		return tab;
	};
	const prompts = ( tab ) => tab.evaluate( () => [ ...document.querySelectorAll( '.mizzey-buy__prompt' ) ].map( ( p ) => ( p.hidden ? null : p.textContent ) ) );

	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await loaded.pw[ engine ].launch( loaded.launch );
		try {
			await check( `${ engine }: C1-Quick-Look-Options, an incomplete choice: Add before a choice says "Choose a size first." under Size and focuses its first option, nothing else`, async () => {
				const tab = await open( browser, 'en', true );
				await tab.locator( '.mizzey-buy__add' ).click();
				await tab.waitForTimeout( 50 );
				assert.deepEqual( await prompts( tab ), [ 'Choose a size first.', null ] );
				assert.equal( await tab.evaluate( () => document.activeElement.dataset.value ), '150g' );
				assert.equal( await tab.evaluate( () => document.querySelector( '.mizzey-buy__prompt' ).getAttribute( 'role' ) ), 'alert' );
				await tab.close();
			} );
			await check( `${ engine }: the Flavour frames: Size chosen, Flavour not, the sentence sits under Flavour and names it; choosing a flavour takes it away`, async () => {
				const tab = await open( browser, 'en', true );
				await tab.locator( '[data-value="300g"]' ).click();
				await tab.locator( '.mizzey-buy__add' ).click();
				await tab.waitForTimeout( 50 );
				assert.deepEqual( await prompts( tab ), [ null, 'Choose a flavour first.' ] );
				assert.equal( await tab.evaluate( () => document.activeElement.dataset.value ), 'peach' );
				await tab.locator( '[data-value="mango"]' ).click();
				assert.deepEqual( await prompts( tab ), [ null, null ] );
				await tab.close();
			} );
			await check( `${ engine }: Arabic: the label's own word, "اختر النكهة أولًا."`, async () => {
				const tab = await open( browser, 'ar', true );
				await tab.locator( '[data-value="150g"]' ).click();
				await tab.locator( '.mizzey-buy__add' ).click();
				await tab.waitForTimeout( 50 );
				assert.deepEqual( await prompts( tab ), [ null, 'اختر النكهة أولًا.' ] );
				await tab.close();
			} );
			for ( const lang of [ 'en', 'ar' ] ) {
				const type = 'en' === lang ? [ '13px', 20 ] : [ '14px', 22 ];
				await check( `${ engine }, ${ lang }: the line as drawn: 8 under the name and 8 over the options, the red 16 icon (stroke 1.5 at 16) 4 from Ink ${ type.join( '/' ) } regular words, icon 2 down${ 'ar' === lang ? ', 38 of the group\'s 104 (its legend row is spec 075\'s)' : '' }`, async () => {
					const tab = await open( browser, lang, true );
					await tab.locator( '.mizzey-buy__add' ).click();
					await tab.waitForTimeout( 50 );
					const m = await tab.evaluate( () => {
						const g = document.querySelector( '.mizzey-buy__group' );
						const box = ( el ) => el.getBoundingClientRect();
						const p = g.querySelector( '.mizzey-buy__prompt' );
						const icon = p.querySelector( 'svg' );
						const text = p.querySelector( 'span' );
						const cs = getComputedStyle( p );
						const rtl = 'rtl' === document.dir;
						return {
							above: Math.round( box( p ).top - box( g.querySelector( '.mizzey-buy__legend-row' ) ).bottom ),
							below: Math.round( box( g.querySelector( '.mizzey-buy__options' ) ).top - box( p ).bottom ),
							gap: Math.round( rtl ? box( icon ).left - box( text ).right : box( text ).left - box( icon ).right ),
							icon: [ Math.round( box( icon ).width ), Math.round( box( icon ).top - box( p ).top ), getComputedStyle( icon ).color, parseFloat( getComputedStyle( icon ).strokeWidth ) * box( icon ).width / 24 ],
							type: [ cs.fontSize, Math.round( parseFloat( cs.lineHeight ) ), cs.fontWeight, cs.color ],
							high: Math.round( box( p ).height ),
							group: Math.round( box( g ).height - box( g.querySelector( '.mizzey-buy__legend-row' ) ).height - box( g.querySelector( '.mizzey-buy__options' ) ).height ),
						};
					} );
					const want = { above: 8, below: 8, gap: 4, icon: [ 16, 2, 'rgb(205, 41, 73)', 1.5 ], type: [ ...type, '400', 'rgb(30, 30, 30)' ], high: type[ 1 ] };
					if ( 'ar' === lang ) {
						want.group = 38;
					} else {
						delete m.group;
					}
					assert.deepEqual( m, want );
					await tab.close();
				} );
			}
			await check( `${ engine }: C1-Quick-Look-Options draws one sentence and "Add to cart": the message under the options stays hidden before and after Add, the button never reads "Choose options"`, async () => {
				const tab = await open( browser, 'en', true );
				const state = () => tab.evaluate( () => [ document.querySelector( '.mizzey-buy__message' ).hidden, document.querySelector( '.mizzey-buy__label' ).textContent ] );
				assert.deepEqual( await state(), [ true, 'Add to cart' ], 'before Add' );
				await tab.locator( '.mizzey-buy__add' ).click();
				await tab.waitForTimeout( 50 );
				assert.deepEqual( await state(), [ true, 'Add to cart' ], 'after Add' );
				await tab.locator( '[data-value="300g"]' ).click();
				assert.deepEqual( await state(), [ true, 'Add to cart' ], 'one group still missing' );
				await tab.close();
			} );
			await check( `${ engine }: on the product page (not Quick Look) the drawn message stays the prompt and no line is added under the group`, async () => {
				const tab = await open( browser, 'en', false );
				await tab.locator( '.mizzey-buy__add' ).click();
				await tab.waitForTimeout( 50 );
				assert.deepEqual( await prompts( tab ), [] );
				assert.equal( await tab.evaluate( () => document.querySelector( '.mizzey-buy__message' ).hidden ), false, 'the drawn message stays' );
				assert.equal( await tab.evaluate( () => document.querySelector( '.mizzey-buy__label' ).textContent ), 'Choose options', 'C1-Product boards: "Choose options"' );
				await tab.close();
			} );
		} finally {
			await browser.close();
		}
	}
	if ( failures.length ) {
		console.log( `${ failures.length } failed` );
		process.exit( 1 );
	}
	console.log( 'all passed' );
} )();
