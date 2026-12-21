/**
 * The Arabic phone sentence that names +20 (C1-Components, final round of 19 December 2026; the owner's ruling of
 * 14 December 2026, +20 on every phone field), rendered right to left in Chromium and WebKit, database free. Without
 * a direction isolate the bidirectional algorithm pulls the "+" to the right of the digits and the sentence reads
 * "20+"; the translation wraps +20 in U+2066 (left-to-right isolate) and U+2069 (pop directional isolate), so it
 * reads "+20" with the full stop at the sentence's end (the left in Arabic). The compiled l10n.php carries the same
 * words as the .po.
 * The address book's +20 field (C1-Components, the phone field; the owner's ruling of 21 December 2026): in both
 * languages the number starts 16 inside its box beside the +20 box, Latin 16/24 in tabular figures ("10 1699 9700"
 * 114.3 wide, as drawn), the 24 px alert sits 16 from the box's right edge clear of the number in every error state,
 * and the 16 px alert of the sentence sits 2 under the sentence's top. Served by request routing, the theme's own
 * stylesheets and faces.
 * Run: node mizzey-site/tests/browser/phone-words-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, REPO, THEME } = require( './_theme-preview.cjs' );

const LANG = path.join( REPO, 'mizzey-site', 'languages' );
const PO = fs.readFileSync( path.join( LANG, 'mizzey-site-ar.po' ), 'utf8' );
const L10N = fs.readFileSync( path.join( LANG, 'mizzey-site-ar.l10n.php' ), 'utf8' );

// Every Arabic msgstr whose English msgid carries +20.
const sentences = [ ...PO.matchAll( /^msgid "((?:[^"\\]|\\.)*)"\r?\nmsgstr "((?:[^"\\]|\\.)*)"/gm ) ]
	.filter( ( m ) => m[ 1 ].includes( '+20' ) )
	.map( ( m ) => ( { id: m[ 1 ], ar: m[ 2 ] } ) );

// The address book's phone field, as account-addresses.php makes it, with the stylesheets the account loads.
const ORIGIN = 'http://store.test';
const THEME_JSON = JSON.parse( fs.readFileSync( path.join( THEME, 'theme.json' ), 'utf8' ) );
const FACES = THEME_JSON.settings.typography.fontFamilies.flatMap( ( f ) => f.fontFace || [] ).map( ( f ) => `@font-face{font-family:"${ f.fontFamily }";font-weight:${ f.fontWeight };font-style:normal;src:url("/fonts/${ path.basename( f.src[ 0 ] ) }") format("woff2");unicode-range:${ f.unicodeRange }}` ).join( '\n' );
const STYLES = [ 'tokens', 'fonts', 'base', 'components', 'account', 'address-picker', 'account-addresses' ].map( ( file ) => fs.readFileSync( path.join( THEME, 'assets', 'css', file + '.css' ), 'utf8' ) ).join( '\n' );
const ALERT = ( size ) => `<svg class="mizzey-icon mizzey-icon--alert" viewBox="0 0 24 24" width="${ size }" height="${ size }" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/></svg>`;
const phoneField = ( id, value, error ) => `<div class="mizzey-field mizzey-addresses__field mizzey-profile-step__phone${ error ? ' is-error mizzey-field--status' : '' }" data-field="phone" id="f-${ id }"><label class="mizzey-field__label" for="i-${ id }">Phone</label><span class="mizzey-field__box"><input id="i-${ id }" class="mizzey-field__control" inputmode="numeric" placeholder="10 1234 5678" data-mizzey-phone type="tel" value="${ value }" dir="ltr"><span class="mizzey-profile-step__prefix" dir="ltr">+20</span><span class="mizzey-field__line" aria-hidden="true"></span>${ error ? `<span class="mizzey-field__status" aria-hidden="true">${ ALERT( 24 ) }</span>` : '' }</span><span class="${ error ? 'mizzey-field__message' : 'mizzey-field__helper' }"${ error ? ' role="alert"' : '' }>${ error ? ALERT( 16 ) + error : 'For the courier.' }</span></div>`;
const addressPage = ( lang ) => `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><style>${ FACES }\n${ STYLES }</style></head><body style="margin:0;padding:16px"><div class="mizzey-account" style="inline-size:600px"><div class="mizzey-addresses"><form class="mizzey-addresses__form"><div class="mizzey-addresses__fields">
${ phoneField( 'filled', '10 1699 9700', '' ) }${ phoneField( 'short', '10 1699', 'Enter the 10 digits after +20.' ) }${ phoneField( 'start', '18 1699 9700', 'Enter a mobile number that starts with 10, 11, 12 or 15.' ) }${ phoneField( 'taken', '10 1699 9700', 'This number is already used by another account.' ) }
</div></form></div></div></body></html>`;

( async () => {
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
	await check( 'the .po has the Arabic phone sentences that carry +20, each with +20 isolated (U+2066 +20 U+2069), and l10n.php carries the same', async () => {
		assert.ok( sentences.length >= 1, 'no Arabic sentence with +20 was found' );
		for ( const s of sentences ) {
			assert.ok( s.ar.includes( '\u2066+20\u2069' ), `"${ s.id }" is not isolated: ${ JSON.stringify( s.ar ) }` );
			assert.ok( L10N.includes( `'${ s.id }'=>'${ s.ar }'` ), `l10n.php does not carry the .po's "${ s.id }"` );
		}
	} );

	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
	} else {
		for ( const engine of [ 'chromium', 'webkit' ] ) {
			const browser = await loaded.pw[ engine ].launch( loaded.launch );
			try {
				for ( const s of sentences ) {
					await check( `${ engine }: Arabic, right to left: "${ s.id }" shows "+20" in that order, and the full stop ends the sentence on the left`, async () => {
						const tab = await browser.newPage( { viewport: { width: 390, height: 300 } } );
						await tab.setContent( `<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"></head><body><p id="s" style="font:14px/22px sans-serif;margin:16px">${ s.ar }</p></body></html>` );
						const x = await tab.evaluate( () => {
							const node = document.querySelector( '#s' ).firstChild;
							const at = ( ch ) => {
								const i = node.data.lastIndexOf( ch );
								const range = document.createRange();
								range.setStart( node, i );
								range.setEnd( node, i + 1 );
								return range.getBoundingClientRect().left;
							};
							return { plus: at( '+' ), two: at( '2' ), zero: at( '0' ), stop: at( '.' ) };
						} );
						assert.ok( x.plus < x.two && x.two < x.zero, 'reads "+20" left to right: ' + JSON.stringify( x ) );
						assert.ok( x.stop < x.plus, 'the full stop is the last thing on the left: ' + JSON.stringify( x ) );
						await tab.close();
					} );
				}
				for ( const lang of [ 'en', 'ar' ] ) {
					await check( `${ engine }: address book, ${ lang }: the number starts 16 inside beside +20 at Latin 16/24 in tabular figures (114.3 wide), the alert 16 from the right edge clear of the number, the sentence's alert 2 down`, async () => {
						const tab = await browser.newPage( { viewport: { width: 1440, height: 900 } } );
						await tab.route( ORIGIN + '/**', ( request ) => {
							const url = new URL( request.request().url() );
							if ( url.pathname.startsWith( '/fonts/' ) ) {
								return request.fulfill( { status: 200, contentType: 'font/woff2', body: fs.readFileSync( path.join( THEME, 'assets', 'fonts', path.basename( url.pathname ) ) ) } );
							}
							return request.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: addressPage( lang ) } );
						} );
						await tab.goto( ORIGIN + '/' );
						await tab.evaluate( () => document.fonts.ready );
						const m = await tab.evaluate( () => [ ...document.querySelectorAll( '[data-field="phone"]' ) ].map( ( f ) => {
							const input = f.querySelector( 'input' );
							const c = getComputedStyle( input );
							const I = input.getBoundingClientRect();
							const P = f.querySelector( '.mizzey-profile-step__prefix' ).getBoundingClientRect();
							const B = f.querySelector( '.mizzey-field__box' ).getBoundingClientRect();
							// The typed number drawn in the input's own type, to place and measure it.
							const mirror = document.createElement( 'span' );
							for ( const k of [ 'fontFamily', 'fontSize', 'fontWeight', 'fontStyle', 'lineHeight', 'fontVariantNumeric', 'fontFeatureSettings', 'letterSpacing' ] ) {
								mirror.style[ k ] = c[ k ];
							}
							mirror.style.whiteSpace = 'pre';
							mirror.textContent = input.value;
							document.body.append( mirror );
							const width = mirror.getBoundingClientRect().width;
							mirror.remove();
							const left = 'right' === c.textAlign || ( 'end' === c.textAlign && 'ltr' === c.direction ) ? I.right - parseFloat( c.paddingRight ) - width : I.left + parseFloat( c.paddingLeft );
							const status = f.querySelector( '.mizzey-field__status svg' );
							const S = status ? status.getBoundingClientRect() : null;
							const msg = f.querySelector( '.mizzey-field__message' );
							const icon = msg ? msg.querySelector( 'svg' ).getBoundingClientRect() : null;
							return { id: f.id, font: `${ c.fontSize }/${ c.lineHeight }`, tnum: c.fontVariantNumeric, value: input.value, width, start: left - I.left, beside: I.left - P.right, textEnd: left + width,
								statusRight: S ? B.right - S.right : null, statusLeft: S ? S.left : null, iconDown: icon ? icon.top - msg.getBoundingClientRect().top : null };
						} ) );
						for ( const f of m ) {
							assert.equal( f.font, '16px/24px', `${ f.id }: ${ JSON.stringify( f ) }` );
							assert.equal( f.tnum, 'tabular-nums', `${ f.id }: ${ JSON.stringify( f ) }` );
							assert.equal( f.start, 16, `${ f.id } starts 16 inside: ${ JSON.stringify( f ) }` );
							assert.equal( f.beside, 8, `${ f.id } is 8 from the +20 box: ${ JSON.stringify( f ) }` );
							if ( '10 1699 9700' === f.value ) {
								assert.ok( Math.abs( f.width - 114.3 ) < 0.6, `${ f.id } is 114.3 wide: ${ JSON.stringify( f ) }` );
							}
							if ( null !== f.statusRight ) {
								assert.ok( Math.abs( f.statusRight - 16 ) < 0.6, `${ f.id }: the alert 16 from the right edge: ${ JSON.stringify( f ) }` );
								assert.ok( f.textEnd <= f.statusLeft, `${ f.id }: the number is clear of the alert: ${ JSON.stringify( f ) }` );
								assert.equal( f.iconDown, 2, `${ f.id }: the sentence's alert 2 down: ${ JSON.stringify( f ) }` );
							}
						}
						await tab.close();
					} );
				}
			} finally {
				await browser.close();
			}
		}
	}
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	} else {
		console.log( '\nall passed' );
	}
} )();
