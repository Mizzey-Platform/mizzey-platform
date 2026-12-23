/**
 * Every Mizzey email with its pictures blocked (specs/077-emails-invoice-as-drawn, FR-003, the owner's report of
 * 21 December 2026: broken pictures must not stretch the layout).
 *
 * The emails are drawn by the PHP command line through tools/tests/test_email_pictures.py (every account letter, the
 * welcome, both code emails, Order confirmed and every order update, in English and Arabic). Each is opened in Chromium
 * at 600, 375 and 320 wide twice, always without web fonts (as Gmail on a phone): once with every picture served,
 * once with every picture request aborted. With pictures blocked each picture keeps its drawn width and height, each box
 * that holds a picture (the round status mark, the step mark, the product and review picture boxes) keeps the box it has
 * with pictures and the email is exactly as tall as with pictures. With or without pictures nothing is wider than the
 * screen (the owner's ruling of 21 December 2026). Fix round 2: text breaks at spaces first; at 375 no word breaks
 * except a link or a long code, at 320 a word breaks only when it alone is wider than its cell; a label (the left cell
 * of a label and value row) never breaks inside a word; each amount, order number, code and date held on one line
 * stays on one line; the review names keep room at 320. Phones (375 and 320) also run dark. The six-digit code stays
 * on one line at 375, 360 and 320 with and without the <style> block (a client that drops it).
 * Re-check 22 December: Delivered also runs with long review names (a 66-character name whose first word is wider than
 * its cell); nothing is wider than the screen and only that word may break, at 375 too.
 * Run: node mizzey-site/tests/browser/email-pictures-blocked-unit.cjs   (add --numbers to print the measured boxes;
 * MIZZEY_ENGINES=chromium or webkit runs one engine, both by default)
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, REPO } = require( './_theme-preview.cjs' );

const ASSETS = path.join( REPO, 'mizzey-site', 'assets', 'email' );
const NUMBERS = process.argv.includes( '--numbers' );
const WIDTHS = [ 600, 375, 320 ];

const emails = JSON.parse( execFileSync( 'python', [ '-c', 'import json, sys; from tools.tests.test_email_pictures import every_email; sys.stdout.write(json.dumps(every_email()))' ], { cwd: REPO, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 } ) );

async function open( browser, html, width, pictures, colorScheme = 'light' ) {
	const context = await browser.newContext( { viewport: { width, height: 900 }, colorScheme } );
	await context.route( '**/*', ( route ) => {
		const request = route.request();
		if ( request.url() === 'http://email.test/' ) {
			return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: html } );
		}
		if ( request.resourceType() !== 'image' || ! pictures ) {
			return route.abort();
		}
		// A product picture has no file here: the footer logo stands in for it.
		const file = path.join( ASSETS, path.basename( new URL( request.url() ).pathname ) );
		return route.fulfill( { status: 200, contentType: 'image/png', body: fs.readFileSync( fs.existsSync( file ) ? file : path.join( ASSETS, 'logo-footer.png' ) ) } );
	} );
	const tab = await context.newPage();
	await tab.goto( 'http://email.test/' );
	await tab.waitForLoadState( 'load' );
	return { context, tab };
}

const measure = ( tab ) => tab.evaluate( () => {
	const shown = ( el ) => getComputedStyle( el ).display !== 'none';
	const box = ( el ) => {
		const r = el.getBoundingClientRect();
		return { x: Math.round( r.x * 10 ) / 10, y: Math.round( r.y * 10 ) / 10, w: Math.round( r.width * 10 ) / 10, h: Math.round( r.height * 10 ) / 10 };
	};
	const name = ( img ) => ( img.getAttribute( 'src' ) || '' ).split( '/' ).pop() + ( img.alt ? ` "${ img.alt }"` : '' );
	const holders = [ ...document.querySelectorAll( 'span' ) ].filter( ( el ) => el.getAttribute( 'role' ) === 'img' || ( el.firstElementChild && el.firstElementChild.tagName === 'IMG' ) );
	return {
		scroll: document.documentElement.scrollWidth,
		height: document.documentElement.scrollHeight,
		pictures: [ ...document.images ].filter( shown ).map( ( img ) => ( { name: name( img ), drawn: [ Number( img.getAttribute( 'width' ) ), Number( img.getAttribute( 'height' ) ) ], ...box( img ) } ) ),
		holders: holders.filter( shown ).map( ( el ) => ( { name: el.getAttribute( 'aria-label' ) || name( el.querySelector( 'img' ) ), ...box( el ) } ) ),
		loaded: [ ...document.images ].filter( ( img ) => img.complete && img.naturalWidth > 0 ).length,
	};
} );

/* Each word (a run without spaces) that the page shows on more than one line, with its own width and its cell's width;
 * the words of a label cell; the one-line holds; the review name cells. */
const words = ( tab ) => tab.evaluate( () => {
	const lines = ( rects ) => {
		const tops = [];
		for ( const r of rects ) {
			if ( r.width > 0 && ! tops.some( ( t ) => Math.abs( t - r.top ) < 3 ) ) {
				tops.push( r.top );
			}
		}
		return tops.length;
	};
	// A link written out or a long code may break anywhere; every other word follows the rule.
	const anywhere = ( el ) => {
		for ( let at = el; at && at.nodeType === 1; at = at.parentElement ) {
			if ( at.tagName === 'A' || getComputedStyle( at ).wordBreak === 'break-all' ) {
				return true;
			}
		}
		return false;
	};
	const broken = [];
	const labels = [];
	const walker = document.createTreeWalker( document.body, NodeFilter.SHOW_TEXT );
	for ( let node = walker.nextNode(); node; node = walker.nextNode() ) {
		const el = node.parentElement;
		if ( ! el || ! el.getClientRects().length || getComputedStyle( el ).display === 'none' ) {
			continue;
		}
		const cell = el.closest( 'td' );
		const row = cell && cell.parentElement;
		const label = !! ( row && row.children.length === 2 && row.firstElementChild === cell && cell.nextElementSibling.textContent.trim() && /\d/.test( cell.nextElementSibling.textContent ) );
		for ( const match of node.data.matchAll( /\S+/g ) ) {
			const range = document.createRange();
			range.setStart( node, match.index );
			range.setEnd( node, match.index + match[ 0 ].length );
			const rects = [ ...range.getClientRects() ];
			if ( label ) {
				labels.push( { word: match[ 0 ], lines: lines( rects ) } );
			}
			if ( lines( rects ) > 1 ) {
				const css = getComputedStyle( cell || el );
				const room = ( cell || el ).clientWidth - parseFloat( css.paddingLeft ) - parseFloat( css.paddingRight );
				broken.push( { word: match[ 0 ], width: Math.round( rects.reduce( ( sum, r ) => sum + r.width, 0 ) ), room: Math.round( room ), anywhere: anywhere( el ) } );
			}
		}
	}
	const holds = [ ...document.querySelectorAll( '[style*="white-space:nowrap"]' ) ].filter( ( el ) => el.tagName !== 'IMG' && el.getClientRects().length && el.textContent.trim() && getComputedStyle( el ).display !== 'none' );
	// The name cell of each review row: the cell before the one holding the Write a review link.
	const reviews = [ ...document.querySelectorAll( 'a' ) ].filter( ( a ) => /^(Write a review|كتابة تقييم)$/.test( a.textContent.trim() ) ).map( ( a ) => a.closest( 'td' ).previousElementSibling );
	return {
		broken,
		labels,
		holds: holds.map( ( el ) => ( { text: el.textContent.trim(), lines: lines( el.getClientRects() ) } ) ),
		reviews: reviews.map( ( td ) => ( { text: td.textContent.trim().slice( 0, 24 ), w: Math.round( td.getBoundingClientRect().width ) } ) ),
		code: ( () => {
			const code = document.querySelector( '.mz-code' );
			const r = code && code.getBoundingClientRect();
			return code ? { lines: lines( code.getClientRects() ), w: Math.round( r.width ), left: Math.floor( r.left ), right: Math.ceil( r.right ), size: getComputedStyle( code ).fontSize } : null;
		} )(),
	};
} );

const failures = [];
async function check( label, run ) {
	try {
		await run();
		console.log( `ok - ${ label }` );
	} catch ( error ) {
		failures.push( label );
		console.log( `not ok - ${ label }\n  ${ String( error.message ).split( '\n' ).join( '\n  ' ) }` );
	}
}

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'skip - Playwright is not installed' );
		return;
	}
	const seen = {};
	for ( const engine of ( process.env.MIZZEY_ENGINES || 'chromium,webkit' ).split( ',' ) ) {
		let browser;
		try {
			browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : { headless: true } );
		} catch ( error ) {
			failures.push( `${ engine } launch` );
			console.log( `not ok - ${ engine } launch\n  ${ error.message.split( '\n' )[ 0 ] }` );
			continue;
		}
		for ( const [ name, html ] of emails ) {
			for ( const width of WIDTHS ) {
				await check( `${ engine } ${ name } at ${ width }, pictures blocked: drawn sizes, the same boxes, the same height, no wider than the screen`, async () => {
					const on = await open( browser, html, width, true );
					const withPictures = await measure( on.tab );
					await on.context.close();
					const off = await open( browser, html, width, false );
					const blocked = await measure( off.tab );
					const text = await words( off.tab );
					await off.context.close();
					assert.ok( withPictures.loaded > 0, 'the pictures load when served' );
					assert.equal( blocked.loaded, 0, 'no picture loads when blocked' );
					assert.equal( withPictures.scroll, width, 'no wider than the screen without web fonts' );
					assert.equal( blocked.scroll, width, 'no wider than the screen with pictures blocked' );
					assert.equal( blocked.height, withPictures.height, 'the email is as tall as with pictures' );
					for ( const picture of blocked.pictures ) {
						assert.deepEqual( [ picture.name, picture.w, picture.h ], [ picture.name, ...picture.drawn ], 'each blocked picture keeps its drawn size' );
					}
					assert.deepEqual( blocked.pictures.map( ( p ) => [ p.name, p.x, p.y ] ), withPictures.pictures.map( ( p ) => [ p.name, p.x, p.y ] ), 'each picture where it is with pictures' );
					assert.deepEqual( blocked.holders, withPictures.holders, 'each box that holds a picture keeps its box' );
					// The long-names fixture carries a word wider than its cell at 375 too; the standard fixtures never break a word there.
					const stress = name.includes( 'long names' );
					const split = text.broken.filter( ( b ) => ! b.anywhere && ( ( width >= 375 && ! stress ) || b.width < b.room ) );
					assert.deepEqual( split, [], width >= 375 && ! stress ? 'at 375 and wider no word breaks (links and long codes aside)' : 'a word breaks only when it alone is wider than its cell' );
					assert.deepEqual( text.labels.filter( ( l ) => l.lines > 1 ), [], 'a label keeps each word whole' );
					assert.deepEqual( text.holds.filter( ( h ) => h.lines > 1 ), [], 'amounts, numbers, codes and dates held on one line stay on one line' );
					if ( /^(order|failed|on-hold|shipped|tracking|delivered|refunded)/.test( name ) ) {
						assert.ok( text.holds.some( ( h ) => h.text === 'MZ-10482' ), 'the order number is held' );
					}
					if ( name.startsWith( 'refunded' ) ) {
						assert.ok( text.holds.some( ( h ) => h.text === 'RF-7Q2K9M41' ), 'the refund reference is held' );
						assert.ok( text.holds.some( ( h ) => /10,540/.test( h.text ) ), 'the refunded amount is held' );
					}
					if ( name === 'delivered ar' ) {
						assert.ok( text.labels.some( ( l ) => l.word === 'الإجمالي' && l.lines === 1 ), 'Delivered AR: the total label stays whole' );
					}
					if ( name.startsWith( 'delivered' ) ) {
						assert.equal( text.reviews.length, 2, 'both review names measured' );
					}
					for ( const review of text.reviews ) {
						assert.ok( review.w >= 100, `the review name keeps room: ${ review.text } ${ review.w } px` );
					}
					for ( const item of [ ...blocked.pictures, ...blocked.holders ] ) {
						seen[ `${ name.split( ' ' ).pop() } ${ width } ${ item.name }` ] = `${ item.w }x${ item.h }`;
					}
					for ( const review of text.reviews ) {
						seen[ `${ name } ${ width } review ${ review.text }` ] = `${ review.w } px`;
					}
				} );
				if ( width === 600 ) {
					continue;
				}
				await check( `${ engine } ${ name } at ${ width } dark, pictures blocked: the same boxes and height as dark with pictures, no wider than the screen`, async () => {
					const on = await open( browser, html, width, true, 'dark' );
					const withPictures = await measure( on.tab );
					await on.context.close();
					const off = await open( browser, html, width, false, 'dark' );
					const blocked = await measure( off.tab );
					await off.context.close();
					assert.equal( withPictures.scroll, width );
					assert.equal( blocked.scroll, width );
					assert.equal( blocked.height, withPictures.height, 'as tall as with pictures' );
					// Dark mode may set a picture's size (the van on its chip): blocked, each keeps the box it has with pictures.
					// The status glyph alone has no drawn height: blocked, it takes no room, and its disc (a holder, below) keeps its box.
					assert.deepEqual( blocked.pictures.map( ( p ) => [ p.name, p.x, p.y, p.w, p.h ] ), withPictures.pictures.map( ( p ) => [ p.name, p.x, p.y, p.w, p.drawn[ 1 ] ? p.h : 0 ] ), 'each blocked picture keeps its dark box' );
					assert.deepEqual( blocked.holders, withPictures.holders, 'each box that holds a picture keeps its box' );
				} );
			}
			if ( ! name.startsWith( 'code' ) ) {
				continue;
			}
			for ( const width of [ 375, 360, 320 ] ) {
				for ( const styled of [ true, false ] ) {
					await check( `${ engine } ${ name } at ${ width }${ styled ? '' : ' without the <style> block' }: the code on one line inside the screen`, async () => {
						const page = await open( browser, styled ? html : html.replace( /<style>[\s\S]*?<\/style>/g, '' ), width, true );
						const text = await words( page.tab );
						const scroll = await page.tab.evaluate( () => document.documentElement.scrollWidth );
						await page.context.close();
						seen[ `${ name } ${ width }${ styled ? '' : ' unstyled' } code` ] = `${ text.code.w } px at ${ text.code.size }, page ${ scroll }`;
						assert.equal( text.code.lines, 1, 'one line' );
						assert.ok( text.code.left >= 0 && text.code.right <= width, `the code inside the screen: ${ text.code.left } to ${ text.code.right }` );
						if ( styled ) {
							assert.equal( scroll, width, 'no wider than the screen' );
						}
					} );
				}
			}
		}
		await browser.close();
	}
	if ( NUMBERS ) {
		console.log( Object.entries( seen ).map( ( [ key, size ] ) => `  ${ key }: ${ size }` ).join( '\n' ) );
	}
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed: ${ failures.join( '; ' ) }` );
		process.exitCode = 1;
	}
} )();
