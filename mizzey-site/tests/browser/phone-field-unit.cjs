/**
 * The phone field with the +20 box (the owner's ruling of 14 December 2026), database free: the shared script
 * (mizzey-theme/assets/js/phone.js) on a page of its own, in Chromium and WebKit, with touch at 390 and a mouse at
 * 1440, English and Arabic. The field holds the national number without its leading 0, grouped 2-4-4 as typed; a
 * typed or pasted +20, 0020, 20 or leading 0 is corrected; Arabic-Indic digits read as digits; the caret stays where
 * the shopper is; a saved number shows in the field's form when the page opens.
 *
 * Run: node mizzey-site/tests/browser/phone-field-unit.cjs
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const { pw, launch } = loadPlaywright();
const SCRIPT = fs.readFileSync( path.resolve( __dirname, '../../../mizzey-theme/assets/js/phone.js' ), 'utf8' );
const ORIGIN = 'https://store.test/';
const SHOWN = '10 1699 9700';

const page = ( lang, saved ) => `<!doctype html><html lang="${ lang }" dir="${ lang === 'ar' ? 'rtl' : 'ltr' }"><head><meta name="viewport" content="width=device-width"></head><body>
<div class="mizzey-field mizzey-checkout__phone"><label for="phone">${ lang === 'ar' ? 'رقم الموبايل' : 'Mobile number' }</label>
<span class="mizzey-field__box" style="direction:ltr"><input id="phone" name="phone" type="tel" inputmode="numeric" dir="ltr" data-mizzey-phone value="${ saved }"><span dir="ltr">+20</span></span></div>
<input id="other" type="text"><script type="module" src="/phone.js"></script></body></html>`;

async function open( browser, width, lang, saved = '' ) {
	const phone = width === 390;
	const context = await browser.newContext( { viewport: { width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone && browser.browserType().name() !== 'firefox' } );
	await context.route( '**/*', ( route ) => {
		const url = route.request().url();
		if ( url.endsWith( '/phone.js' ) ) return route.fulfill( { contentType: 'text/javascript', body: SCRIPT } );
		return route.fulfill( { contentType: 'text/html; charset=utf-8', body: page( lang, saved ) } );
	} );
	const tab = await context.newPage();
	await tab.goto( ORIGIN );
	await tab.waitForFunction( () => document.querySelector( '#phone' ).dataset.mizzeyPhoneWas !== undefined );
	const field = tab.locator( '#phone' );
	const focus = async () => ( phone ? field.tap() : field.click() );
	return { context, tab, field, focus };
}

async function clear( tab, field ) {
	await field.evaluate( ( el ) => { el.value = ''; el.dataset.mizzeyPhoneWas = ''; el.focus(); } );
}

async function paste( field, text ) {
	return field.evaluate( ( el, words ) => {
		const data = new DataTransfer();
		data.setData( 'text/plain', words );
		el.dispatchEvent( new ClipboardEvent( 'paste', { clipboardData: data, bubbles: true, cancelable: true } ) );
		return el.value;
	}, text );
}

async function run() {
	let checks = 0;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( engine === 'chromium' ? launch : { headless: true } );
		for ( const width of [ 390, 1440 ] ) {
			for ( const lang of [ 'en', 'ar' ] ) {
				const where = `${ engine } ${ width } ${ lang }`;
				const { context, tab, field, focus } = await open( browser, width, lang, '01016999700' );

				// A saved number shows in the field's form when the form is opened.
				assert.equal( await field.inputValue(), SHOWN, `${ where }: saved number shown` );

				// Typed: every spelling ends as the national number, grouped as typed.
				for ( const typed of [ '01016999700', '+201016999700', '+20 10 1699 9700', '00201016999700', '1016999700', '٠١٠١٦٩٩٩٧٠٠', '101699970012' ] ) {
					await clear( tab, field );
					await focus();
					await tab.keyboard.type( typed );
					assert.equal( await field.inputValue(), SHOWN, `${ where }: typed ${ typed }` );
					checks++;
				}
				await clear( tab, field );
				await focus();
				await tab.keyboard.type( '+20' );
				assert.equal( await field.inputValue(), '', `${ where }: +20 cannot be typed again` );
				await tab.keyboard.type( '1016' );
				assert.equal( await field.inputValue(), '10 16', `${ where }: grouped as typed` );

				// Pasted, into an empty field and over a number already there.
				for ( const pasted of [ '010 1699 9700', '+20 10 1699 9700', '0020 10 1699 9700', '+2001016999700', '(010) 1699-9700' ] ) {
					await clear( tab, field );
					assert.equal( await paste( field, pasted ), SHOWN, `${ where }: pasted ${ pasted }` );
					checks++;
				}
				await clear( tab, field );
				await tab.keyboard.type( '1122' );
				assert.equal( await paste( field, '+20 10 1699 9700' ), SHOWN, `${ where }: a whole number pasted replaces` );

				// Autofill and drop: the whole text arrives in one input event, past any length.
				await clear( tab, field );
				await tab.keyboard.insertText( '+20 101 699 9700' );
				assert.equal( await field.inputValue(), SHOWN, `${ where }: autofilled +20 number` );

				// The caret stays where the shopper is: a digit typed inside a group.
				await clear( tab, field );
				await tab.keyboard.type( '10169997' );
				for ( let i = 0; i < 3; i++ ) await tab.keyboard.press( 'ArrowLeft' );
				await tab.keyboard.type( '0' );
				assert.equal( await field.inputValue(), '10 1699 097', `${ where }: digit inserted` );
				assert.equal( await field.evaluate( ( el ) => el.selectionStart ), 9, `${ where }: caret after the inserted digit` );

				// Backspace over a group space takes the digit before it.
				await clear( tab, field );
				await tab.keyboard.type( '1016999700' );
				await field.evaluate( ( el ) => el.setSelectionRange( 3, 3 ) );
				await tab.keyboard.press( 'Backspace' );
				assert.equal( await field.inputValue(), '11 6999 700', `${ where }: backspace over the space` );
				assert.equal( await field.evaluate( ( el ) => el.selectionStart ), 1, `${ where }: caret after backspace` );

				// Egyptian mobile only (the owner's ruling of 14 December 2026): the rule the form shows its error by.
				const rule = await tab.evaluate( async () => {
					const { mobile, network, wrong } = await import( '/phone.js' );
					const cases = [ '10 1699 9700', '11 2345 6789', '12 2345 6789', '15 2345 6789', '+20 10 1699 9700', '0020 10 1699 9700', '010 1699 9700', '\u0661\u0660\u0661\u0666\u0669\u0669\u0669\u0667\u0660\u0660',
						'13 1699 9700', '02 2345 6789', '2 2345 6789', '10 1699 970', '10 1699 97001', '', 'abc', '10 1699 97a0' ];
					const early = [ '1', '2', '10', '13', '22', '02', '0', '10 1699 97001', '14' ];
					return { mobile: cases.map( mobile ), wrong: early.map( wrong ), network: [ '22 3456 789', '13 1699 9700', '10 1699 970', '10 1699 97001', '1', '2' ].map( network ) };
				} );
				assert.deepEqual( rule.mobile, [ true, true, true, true, true, true, true, true, false, false, false, false, false, false, false, false ], `${ where }: 10, 11, 12 and 15 only, ten digits` );
				assert.deepEqual( rule.wrong, [ false, false, false, true, true, false, false, true, true ], `${ where }: a landline, a wrong network or a digit too many is wrong as typed (a lone 2 may begin 20 or 0020)` );

				assert.deepEqual( rule.network, [ true, true, false, false, false, false ], `${ where }: a landline or another prefix has its own sentence, a wrong length the board's` );

				// A landline typed keeps its digits, for the error to name; an eleventh digit typed is not taken.
				await clear( tab, field );
				await tab.keyboard.type( '0223456789' );
				assert.equal( await field.inputValue(), '22 3456 789', `${ where }: a landline typed stays as typed` );
				await clear( tab, field );
				await tab.keyboard.type( '\u0661\u0665\u0662\u0663\u0664\u0665\u0666\u0667\u0668\u0669\u0660' );
				assert.equal( await field.inputValue(), '15 2345 6789', `${ where }: Arabic-Indic digits typed, the eleventh not taken` );

				// A number too long pasted is kept whole, never cut into a different number that reads as right.
				await clear( tab, field );
				assert.equal( await paste( field, '+20 10 1699 97001' ), '10 1699 97001', `${ where }: a pasted number too long is kept whole` );
				checks += 5;

				// Another field is left alone.
				await tab.locator( '#other' ).fill( '+20 010' );
				assert.equal( await tab.locator( '#other' ).inputValue(), '+20 010', `${ where }: other fields untouched` );
				checks += 6;
				await context.close();
			}
		}
		await browser.close();
	}
	console.log( `phone-field-unit: ${ checks } checks passed` );
}

run().catch( ( error ) => { console.error( error ); process.exit( 1 ); } );
