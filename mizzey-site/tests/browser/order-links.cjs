#!/usr/bin/env node
/**
 * t152's browser part (specs/086 slice 1): a press on an order line's picture or name opens the product in place, Back
 * returns to the same scroll, no press by touch or mouse leaves a ring, and the line rests as it did without its links.
 *
 * One JSON plan, one JSON verdict (the last line). A document load is a new performance.timeOrigin or a lost window
 * marker. The plan: engine, order (the customer's order page), product (the address its line opens), signIn (the
 * customer's cookie { name, value }).
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const os = require( 'node:os' );
const { answer } = require( './_answer.cjs' );
const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const checks = [];
const check = ( ok, what ) => checks.push( { ok: !! ok, what: `${ plan.engine } ${ what }` } );

function playwright() {
	const candidates = [ process.env.PLAYWRIGHT_DIR, 'playwright' ].filter( Boolean );
	for ( const root of [ path.join( os.homedir(), 'AppData/Local/npm-cache/_npx' ), path.join( os.homedir(), '.npm/_npx' ) ] ) {
		if ( fs.existsSync( root ) ) { fs.readdirSync( root ).forEach( ( dir ) => candidates.push( path.join( root, dir, 'node_modules/playwright' ) ) ); }
	}
	for ( const candidate of candidates ) {
		try {
			const pw = require( candidate );
			if ( fs.existsSync( pw[ plan.engine ].executablePath() ) ) { return pw; }
		} catch ( error ) { /* The next installed copy. */ }
	}
	return null;
}

const LINE = '.mizzey-order__item';
// Short windows, so that the line can stand mid window with the page scrolled.
const VIEWS = {
	phone: { viewport: { width: 390, height: 560 }, hasTouch: true },
	desktop: { viewport: { width: 1280, height: 480 } },
};

/** In the page: how a line looks, first as it is and then with its links taken out, as it was drawn before them. */
const looks = ( selector ) => {
	const line = document.querySelector( selector );
	const read = ( one ) => {
		const top = one.getBoundingClientRect();
		const box = ( of ) => [ of.left - top.left, of.top - top.top, of.width, of.height ].map( ( value ) => Math.round( value * 10 ) / 10 ).join( ' ' );
		const name = one.querySelector( '.mizzey-order__item-name' ), words = document.createRange(), style = getComputedStyle( name );
		words.selectNodeContents( name );
		return { name: box( words.getBoundingClientRect() ), picture: box( one.querySelector( '.mizzey-hub__thumb' ).getBoundingClientRect() ), line: box( top ),
			type: [ style.color, style.fontSize, style.fontWeight, style.lineHeight, style.fontFamily, style.textDecorationLine ].join( ' / ' ) };
	};
	const plain = line.cloneNode( true );
	const picture = plain.querySelector( 'a.mizzey-order__item-picture' ), name = plain.querySelector( 'a.mizzey-order__item-name' );
	const linked = !! picture && !! name;
	picture?.replaceWith( ...picture.childNodes );
	if ( name ) {
		const span = document.createElement( 'span' );
		span.className = name.className;
		span.append( ...name.childNodes );
		name.replaceWith( span );
	}
	const now = read( line );
	line.replaceWith( plain );
	const before = read( plain );
	plain.replaceWith( line );
	return { linked, now: JSON.stringify( now ), before: JSON.stringify( before ) };
};

/** In the page: marks the document and notes, on every frame, a ring round what has the focus or was pressed. */
const watch = ( selector ) => {
	window.mizzeyMark = 1;
	window.mizzeyRings = [];
	const link = document.querySelector( selector );
	const look = () => {
		for ( const one of new Set( [ link, document.activeElement ] ) ) {
			if ( ! one?.isConnected || document.body === one ) { continue; }
			const style = getComputedStyle( one );
			if ( 'none' !== style.outlineStyle && parseFloat( style.outlineWidth ) > 0 ) { window.mizzeyRings.push( `${ one.localName }.${ one.className }` ); }
		}
		window.mizzeyWatch = requestAnimationFrame( look );
	};
	cancelAnimationFrame( window.mizzeyWatch );
	look();
};

async function view( pw, name ) {
	const browser = await pw[ plan.engine ].launch( { headless: true } );
	const errors = [];
	try {
		const context = await browser.newContext( VIEWS[ name ] );
		if ( plan.signIn ) {
			await context.addCookies( [ { name: plan.signIn.name, value: plan.signIn.value, url: new URL( plan.order ).origin } ] );
		}
		const page = await context.newPage();
		page.on( 'pageerror', ( error ) => errors.push( String( error.message ).slice( 0, 200 ) ) );
		const state = () => page.evaluate( () => ( { origin: performance.timeOrigin, marker: 1 === window.mizzeyMark, href: location.href, at: scrollY, line: Math.round( scrollY + ( document.querySelector( '.mizzey-order__item' )?.getBoundingClientRect().top ?? 0 ) ), tall: document.documentElement.scrollHeight, rings: [ ...new Set( window.mizzeyRings || [] ) ] } ) );
		const settled = async ( address ) => {
			await page.waitForFunction( ( want ) => want === location.href && 'loading' !== document.documentElement.dataset.navigationState, address, { timeout: 10000 } ).catch( () => {} );
			// The entrance, and the quiet refresh after Back.
			await page.waitForTimeout( 1200 );
			return state();
		};
		await page.goto( plan.order, { waitUntil: 'load' } );
		await page.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState, null, { timeout: 8000 } ).catch( () => {} );
		await page.evaluate( () => document.fonts.ready );
		// The page's own scripts mount after the router (on idle).
		await page.waitForTimeout( 1500 );
		const order = page.url();

		const look = await page.evaluate( looks, LINE );
		check( look.linked, `${ name }: the line's picture and name are links` );
		check( look.now === look.before, `${ name }: the line rests as it did without its links (${ look.now === look.before ? 'same' : `${ look.now } was ${ look.before }` })` );

		for ( const [ part, selector ] of [ [ 'picture', 'a.mizzey-order__item-picture' ], [ 'name', 'a.mizzey-order__item-name' ] ] ) {
			const link = page.locator( `${ LINE } ${ selector }` ).first();
			await link.evaluate( ( one ) => one.scrollIntoView( { block: 'center', behavior: 'instant' } ) );
			await page.waitForTimeout( 300 );
			await page.evaluate( watch, `${ LINE } ${ selector }` );
			const before = await state();
			check( before.at > 0, `${ name }: the ${ part } is pressed on a scrolled page (${ before.at } px)` );
			await ( 'phone' === name ? link.tap() : link.click() );
			const shown = await settled( plan.product );
			check( shown.href === plan.product, `${ name }: the ${ part } opens the product (${ shown.href })` );
			check( shown.origin === before.origin && shown.marker, `${ name }: the ${ part } opens it in place, no document load` );
			await page.goBack();
			const back = await settled( order );
			check( back.href === order && back.origin === before.origin && back.marker, `${ name }: Back returns to the order in place (${ back.href })` );
			check( Math.abs( back.at - before.at ) <= 1, `${ name }: Back returns to the same scroll (${ before.at } then ${ back.at }; the line at ${ before.line } then ${ back.line }, the page ${ before.tall } then ${ back.tall } high)` );
			check( back.marker && 0 === back.rings.length, `${ name }: no ring from the press to the return, on the ${ part } or on what has the focus (${ back.rings.join( ', ' ) })` );
		}
		check( 0 === errors.length, `${ name }: no script error (${ errors.join( ' | ' ) })` );
	} catch ( error ) {
		check( false, `${ name }: the run finished (${ String( error.message ).split( '\n' )[ 0 ] })` );
	} finally {
		await browser.close();
	}
}

( async () => {
	const pw = playwright();
	if ( ! pw ) {
		answer( { skipped: plan.engine + ' is not installed' } );
		return;
	}
	for ( const name of Object.keys( VIEWS ) ) {
		await view( pw, name );
	}
	answer( { checks } );
} )().catch( ( error ) => answer( { checks: [ ...checks, { ok: false, what: `the script stopped: ${ String( error && error.stack || error ).slice( 0, 1500 ) }` } ] } ) );
