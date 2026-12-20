/**
 * The Arabic phone sentence that names +20 (C1-Components, final round of 19 December 2026; the owner's ruling of
 * 14 December 2026, +20 on every phone field), rendered right to left in Chromium and WebKit, database free. Without
 * a direction isolate the bidirectional algorithm pulls the "+" to the right of the digits and the sentence reads
 * "20+"; the translation wraps +20 in U+2066 (left-to-right isolate) and U+2069 (pop directional isolate), so it
 * reads "+20" with the full stop at the sentence's end (the left in Arabic). The compiled l10n.php carries the same
 * words as the .po.
 * Run: node mizzey-site/tests/browser/phone-words-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, REPO } = require( './_theme-preview.cjs' );

const LANG = path.join( REPO, 'mizzey-site', 'languages' );
const PO = fs.readFileSync( path.join( LANG, 'mizzey-site-ar.po' ), 'utf8' );
const L10N = fs.readFileSync( path.join( LANG, 'mizzey-site-ar.l10n.php' ), 'utf8' );

// Every Arabic msgstr whose English msgid carries +20.
const sentences = [ ...PO.matchAll( /^msgid "((?:[^"\\]|\\.)*)"\r?\nmsgstr "((?:[^"\\]|\\.)*)"/gm ) ]
	.filter( ( m ) => m[ 1 ].includes( '+20' ) )
	.map( ( m ) => ( { id: m[ 1 ], ar: m[ 2 ] } ) );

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
