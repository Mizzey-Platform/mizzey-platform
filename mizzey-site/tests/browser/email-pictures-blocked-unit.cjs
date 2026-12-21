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
 * screen: a long product name wraps inside its cell (the owner's ruling of 21 December 2026).
 * Run: node mizzey-site/tests/browser/email-pictures-blocked-unit.cjs   (add --numbers to print the measured boxes)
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

async function open( browser, html, width, pictures ) {
	const context = await browser.newContext( { viewport: { width, height: 900 } } );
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
	const browser = await loaded.pw.chromium.launch( loaded.launch );
	const seen = {};
	for ( const [ name, html ] of emails ) {
		for ( const width of WIDTHS ) {
			await check( `${ name } at ${ width }, pictures blocked: drawn sizes, the same boxes, the same height, no wider than the screen`, async () => {
				const on = await open( browser, html, width, true );
				const withPictures = await measure( on.tab );
				await on.context.close();
				const off = await open( browser, html, width, false );
				const blocked = await measure( off.tab );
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
				for ( const item of [ ...blocked.pictures, ...blocked.holders ] ) {
					const key = `${ name.split( ' ' ).pop() } ${ width } ${ item.name }`;
					seen[ key ] = `${ item.w }x${ item.h }`;
				}
			} );
		}
	}
	await browser.close();
	if ( NUMBERS ) {
		console.log( Object.entries( seen ).map( ( [ key, size ] ) => `  ${ key }: ${ size }` ).join( '\n' ) );
	}
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed: ${ failures.join( '; ' ) }` );
		process.exitCode = 1;
	}
} )();
