/**
 * Spec 074 slice 4, driven by t167: the order received page in a real browser, measured against C1-Order-Confirmed
 * (Desktop 1440, Phone 390) and C1-Motion-Moments 4.10. Chromium and WebKit with touch, English and Arabic (mirrored).
 * Each case is a fresh cash order seen for the first time: the success motion as drawn and its reduced form, Copy order
 * number with its polite answer, the account offer opened, refused and declined in place with no page load, no ring
 * after a tap and one after the keyboard, and the no-script offer.
 */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const { pw, launch } = loadPlaywright();

// What a touch leaves behind: no outline and no tap highlight on the focused control.
async function noRing( page ) {
	const left = await page.evaluate( () => {
		const el = document.activeElement;
		if ( ! el || el === document.body ) return null;
		const css = getComputedStyle( el );
		const tap = css.getPropertyValue( '-webkit-tap-highlight-color' );
		return css.outlineStyle !== 'none' || ( tap && tap !== 'rgba(0, 0, 0, 0)' ) ? [ el.className, css.outlineStyle, tap ] : null;
	} );
	assert.equal( left, null, 'Touch left a ring ' + JSON.stringify( left ) );
}

// The board's numbers, read from the page.
const measure = ( page ) => page.evaluate( () => {
	const q = ( s ) => document.querySelector( s );
	const box = ( s ) => { const r = q( s ).getBoundingClientRect(); return { x: Math.round( r.left ), y: Math.round( r.top ), w: Math.round( r.width ), h: Math.round( r.height ), b: Math.round( r.bottom ), r: Math.round( r.right ) }; };
	const css = ( s ) => getComputedStyle( q( s ) );
	const px = ( v ) => Math.round( parseFloat( v ) ) + 'px';
	const page = q( '.mizzey-received__page' );
	const pad = getComputedStyle( page );
	const cards = [ ...document.querySelectorAll( '.mizzey-received__detail' ) ].map( ( el ) => { const r = el.getBoundingClientRect(); return { x: Math.round( r.left ), y: Math.round( r.top ), w: Math.round( r.width ) }; } );
	return {
		column: Math.round( page.getBoundingClientRect().width - parseFloat( pad.paddingLeft ) - parseFloat( pad.paddingRight ) ),
		gap: pad.rowGap,
		head: box( '.mizzey-checkout__head' ).h,
		secure: !! q( '.mizzey-checkout__secure' ),
		art: box( '.mizzey-received__art' ),
		disc: box( '.mizzey-received__disc' ),
		title: [ px( css( '.mizzey-received__title' ).fontSize ), px( css( '.mizzey-received__title' ).lineHeight ), css( '.mizzey-received__title' ).fontWeight ],
		number: [ px( css( '.mizzey-received__number-value' ).fontSize ), px( css( '.mizzey-received__number-value' ).lineHeight ) ],
		panel: [ css( '.mizzey-received__number' ).paddingTop, css( '.mizzey-received__number' ).borderTopLeftRadius ],
		copy: box( '[data-received-copy]' ),
		card: [ css( '.mizzey-received__items' ).paddingTop, css( '.mizzey-received__items' ).borderTopLeftRadius, css( '.mizzey-received__items' ).rowGap ],
		cardTitle: [ px( css( '.mizzey-received__card-title' ).fontSize ), px( css( '.mizzey-received__card-title' ).lineHeight ) ],
		image: box( '.mizzey-received__item-image' ),
		body: box( '.mizzey-received__item-body' ),
		cards,
		track: box( '[data-received-track]' ),
		offer: box( '[data-received-offer]' ),
		links: [ ...document.querySelectorAll( '.mizzey-received__policy' ) ].map( ( el ) => Math.round( el.getBoundingClientRect().height ) ),
		dir: document.documentElement.dir || 'ltr',
		overflow: document.documentElement.scrollWidth > window.innerWidth,
		text: document.body.innerText,
	};
} );

async function exercise( browser, c ) {
	const phone = c.width === 390;
	const context = await browser.newContext( { viewport: { width: c.width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone } );
	await context.route( /^https?:\/\/(?!mizzey\.local\/)/, ( route ) => route.abort() );
	if ( c.engine === 'chromium' ) await context.grantPermissions( [ 'clipboard-read', 'clipboard-write' ], { origin: new URL( c.url ).origin } );
	const page = await context.newPage();
	page.setDefaultTimeout( 15000 );
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	const tap = ( locator ) => phone ? locator.tap() : locator.click();
	const label = c.engine + ' ' + c.lang + ' ' + c.width;
	try {
		await page.goto( c.url );
		// 4.10 on the first visit: the ZZ rises 16 over 560, the disc pops at 200 over 360, the tick draws at 200 over 320,
		// the heading, sentence and number rise at 700, 740 and 780 over 240.
		const motion = await page.evaluate( () => {
			const a = ( s ) => { const css = getComputedStyle( document.querySelector( s ) ); return [ css.animationName, css.animationDuration, css.animationDelay ]; };
			return { first: !! document.querySelector( '.mizzey-received.is-first' ), zz: a( '.mizzey-received__zz' ), disc: a( '.mizzey-received__disc' ), tick: a( '.mizzey-received__tick path' ), title: a( '.mizzey-received__title' ), intro: a( '.mizzey-received__intro' ), number: a( '.mizzey-received__number' ) };
		} );
		assert.ok( motion.first, label + ' first visit' );
		assert.deepEqual( motion.zz, [ 'mizzey-received-zz', '0.56s', '0s' ], label + ' ZZ ' + motion.zz );
		assert.deepEqual( motion.disc, [ 'mizzey-received-disc', '0.36s', '0.2s' ], label + ' disc ' + motion.disc );
		assert.deepEqual( motion.tick, [ 'mizzey-received-tick', '0.32s', '0.2s' ], label + ' tick ' + motion.tick );
		assert.deepEqual( [ motion.title[ 2 ], motion.intro[ 2 ], motion.number[ 2 ] ], [ '0.7s', '0.74s', '0.78s' ], label + ' rise delays' );
		assert.equal( motion.title[ 1 ], '0.24s', label + ' rise 240' );
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		const still = await page.evaluate( () => [ '.mizzey-received__zz', '.mizzey-received__disc', '.mizzey-received__tick path', '.mizzey-received__title' ].map( ( s ) => getComputedStyle( document.querySelector( s ) ).animationName ).concat( getComputedStyle( document.querySelector( '.mizzey-received__zz' ) ).opacity, getComputedStyle( document.querySelector( '.mizzey-received__tick path' ) ).strokeDashoffset ) );
		assert.deepEqual( still, [ 'none', 'none', 'none', 'none', '0.08', '0px' ], label + ' reduced motion: the finished frame ' + still );
		await page.emulateMedia( { reducedMotion: 'no-preference' } );
		const decline = page.locator( '.mizzey-consent [data-mizzey-consent="denied"]' );
		if ( await decline.isVisible() ) await tap( decline );
		await page.waitForTimeout( 1100 );

		const m = await measure( page );
		console.log( label, JSON.stringify( { ...m, text: undefined } ) );
		assert.equal( m.dir, c.lang === 'ar' ? 'rtl' : 'ltr', label + ' direction' );
		assert.equal( m.overflow, false, label + ' no sideways scroll' );
		assert.equal( m.secure, false, label + ' the header draws no Secure checkout' );
		assert.equal( m.column, phone ? 358 : 720, label + ' column' );
		assert.equal( m.gap, '24px', label + ' section gap 24' );
		assert.equal( m.head, phone ? 52 : 72, label + ' header height' );
		assert.deepEqual( [ m.disc.w, m.disc.h ], [ 80, 80 ], label + ' disc 80' );
		if ( ! phone ) assert.deepEqual( [ m.art.w, m.art.h ], [ 360, 272 ], label + ' art 360 x 272' );
		assert.deepEqual( m.panel, [ '16px', '20px' ], label + ' number panel 16 padding, 20 radius' );
		assert.deepEqual( m.card, [ '16px', '20px', '16px' ], label + ' card 16 padding, 20 radius, 16 gap' );
		assert.deepEqual( [ m.copy.w, m.copy.h ], [ 44, 44 ], label + ' Copy is a 44 target' );
		assert.deepEqual( [ m.image.w, m.image.h ], [ 56, 56 ], label + ' item image 56' );
		if ( c.lang === 'en' ) {
			assert.deepEqual( m.title.slice( 0, 2 ), phone ? [ '28px', '34px' ] : [ '39px', '47px' ], label + ' heading type' );
			assert.deepEqual( m.number, phone ? [ '23px', '29px' ] : [ '25px', '33px' ], label + ' number type' );
			assert.deepEqual( m.cardTitle, phone ? [ '19px', '25px' ] : [ '20px', '28px' ], label + ' card title type' );
		}
		// Mirrored in Arabic: the image leads at the inline start.
		assert.ok( c.lang === 'ar' ? m.image.x > m.body.x : m.image.x < m.body.x, label + ' item image at the inline start' );
		if ( phone ) {
			assert.ok( m.cards[ 1 ].y > m.cards[ 0 ].y && m.cards[ 0 ].w === 358, label + ' detail cards stacked ' + JSON.stringify( m.cards ) );
			assert.equal( m.track.w, 358, label + ' Track your order stretched' );
		} else {
			assert.ok( m.cards[ 0 ].y === m.cards[ 1 ].y && m.cards[ 0 ].w === m.cards[ 1 ].w && m.cards[ 0 ].w === 354, label + ' detail cards side by side, equal ' + JSON.stringify( m.cards ) );
			assert.ok( m.track.w >= 320, label + ' Track your order at least 320' );
		}
		assert.equal( m.track.h, phone ? 52 : 56, label + ' Track your order 52 on a phone, 56 from 1024' );
		assert.ok( m.links.length === 0 || m.links.every( ( h ) => h >= 44 ), label + ' policy links 44' );
		assert.ok( ! /\b\d+\s+(in stock|left)\b/i.test( m.text ) && ! /متبق|في المخزون/.test( m.text ), label + ' never a stock number' );

		let loads = 0;
		page.on( 'framenavigated', ( frame ) => { if ( frame === page.mainFrame() ) loads++; } );

		// Copy order number: the displayed number only, the tick and a polite Copied for 1,100, then reset.
		const copy = page.locator( '[data-received-copy]' );
		await tap( copy );
		const said = await page.locator( '[data-received-copied]' ).innerText();
		const copied = await copy.getAttribute( 'data-copied' );
		if ( said === copied ) {
			assert.ok( await copy.evaluate( ( el ) => el.classList.contains( 'is-copied' ) ), label + ' the tick' );
			if ( c.engine === 'chromium' ) assert.equal( await page.evaluate( () => navigator.clipboard.readText() ), String( c.number ), label + ' copied the number' );
		} else {
			assert.equal( said, await copy.getAttribute( 'data-copy-failed' ), label + ' a refused copy says so, never Copied' );
		}
		assert.equal( await page.locator( '[data-received-copied]' ).getAttribute( 'aria-live' ), 'polite', label + ' polite' );
		if ( phone ) await noRing( page );
		await page.waitForTimeout( 1250 );
		assert.equal( await page.locator( '[data-received-copied]' ).innerText(), '', label + ' reset after 1,100' );

		// The offer opens, refuses and declines in place.
		await tap( page.locator( '[data-received-open]' ) );
		await page.locator( '[data-received-offer-form]' ).waitFor( { state: 'visible' } );
		assert.ok( ( await page.evaluate( () => document.activeElement?.className || '' ) ).includes( 'mizzey-received__offer-title' ), label + ' the opened offer takes the focus' );
		await tap( page.locator( '[data-received-offer-form] button[type="submit"]:not([name])' ) );
		await page.locator( '#mizzey-received-password[aria-invalid="true"]' ).waitFor();
		assert.equal( await page.evaluate( () => document.activeElement?.id ), 'mizzey-received-password', label + ' the field with the error takes the focus' );
		if ( phone ) await noRing( page );
		await tap( page.locator( '.mizzey-received__decline' ) );
		await page.locator( '[data-received-offer="declined"]' ).waitFor();
		assert.equal( loads, 0, label + ' no page load for Copy and the offer' );
		assert.equal( await page.locator( '.mizzey-received.is-first' ).count(), 0, label + ' an answer in place never replays the motion' );

		// The keyboard gets its ring.
		if ( ! phone ) {
			// WebKit's Tab skips links and buttons unless the system says otherwise (as quick-look.cjs): Alt+Tab there.
			const tab = c.engine === 'webkit' ? 'Alt+Tab' : 'Tab';
			await page.locator( '[data-received-track]' ).focus();
			await page.keyboard.press( tab );
			await page.keyboard.press( 'Shift+' + tab );
			// The stop the keyboard reached (the engines order a programmatic start differently) shows its ring.
			const ring = await page.evaluate( () => [ !! document.activeElement.closest( '[data-received]' ) && document.activeElement !== document.body, document.activeElement.className, document.activeElement.matches( ':focus-visible' ) ? getComputedStyle( document.activeElement ).outlineStyle : 'not focus-visible' ] );
			assert.ok( ring[ 0 ] && ! [ 'none', 'not focus-visible' ].includes( ring[ 2 ] ), label + ' a ring after the keyboard ' + JSON.stringify( ring ) );
		}
		assert.deepEqual( errors, [], label + ' page errors' );
	} finally {
		await context.close();
	}
}

// Without script the offer opens by its link and draws its form; Copy stays hidden and the number selectable.
async function quiet( browser, c ) {
	const context = await browser.newContext( { javaScriptEnabled: false, viewport: { width: c.width, height: 900 } } );
	await context.route( /^https?:\/\/(?!mizzey\.local\/)/, ( route ) => route.abort() );
	const page = await context.newPage();
	try {
		await page.goto( c.url );
		assert.equal( await page.locator( '[data-received-copy]' ).isVisible(), false, 'no-script: no Copy without its script' );
		const href = await page.locator( '[data-received-open]' ).getAttribute( 'href' );
		await page.goto( new URL( href, c.url ).href );
		assert.ok( await page.locator( '[data-received-offer-form]' ).isVisible(), 'no-script: the offer opens by its link' );
	} finally {
		await context.close();
	}
}

( async () => {
	let passed = 0;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( { ...( engine === 'chromium' ? launch : { headless: true } ),
			...( process.env[ engine.toUpperCase() + '_PATH' ] && { executablePath: process.env[ engine.toUpperCase() + '_PATH' ] } ) } );
		try {
			for ( const c of plan.cases.filter( ( x ) => x.engine === engine ) ) {
				await exercise( browser, c );
				passed++;
			}
			if ( engine === 'chromium' && plan.quiet ) await quiet( browser, plan.quiet );
		} finally {
			await browser.close();
		}
	}
	console.log( passed + ' combinations passed' );
} )().catch( ( e ) => { console.error( e ); process.exitCode = 1; } );
