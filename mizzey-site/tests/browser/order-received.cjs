/**
 * Spec 074 slice 4, driven by t167: the order received page in a real browser, measured against C1-Order-Confirmed
 * (Desktop 1440, Phone 390) and C1-Motion-Moments 4.10. Chromium and WebKit with touch, English and Arabic (mirrored).
 * Each case is a fresh cash order seen for the first time: the success motion as drawn and its reduced form, Copy order
 * number with its polite answer, the account offer opened, refused and declined in place with no page load, no ring
 * after a tap and one after the keyboard, and the no-script offer. With a real custom logo (293 x 100); each case also
 * measures payment pending (frames 5 and 4) and the guest email check an hour later (frames 7 and 6).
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
	const zz = q( '.mizzey-received__zz' );
	const inner = q( '.mizzey-received__zz .mizzey-zz' );
	const priceLine = q( '.mizzey-received__price > span' ).getBoundingClientRect();
	const each = q( '.mizzey-received__each' )?.getBoundingClientRect();
	const help = q( '.mizzey-checkout__help-text' );
	return {
		padTop: pad.paddingTop,
		logo: box( '.mizzey-checkout__logo-image' ),
		help: help ? [ px( css( '.mizzey-checkout__help-text' ).fontSize ), px( css( '.mizzey-checkout__help-text' ).lineHeight ), css( '.mizzey-checkout__help-text' ).fontWeight, Math.round( help.getBoundingClientRect().width ) > 0, Math.round( q( '.mizzey-checkout__help svg' )?.getBoundingClientRect().width || 0 ) ] : null,
		zz: { opacity: Math.round( parseFloat( getComputedStyle( zz ).opacity ) * parseFloat( getComputedStyle( inner ).opacity ) * 100 ) / 100, inner: getComputedStyle( inner ).animationName, w: Math.round( zz.getBoundingClientRect().width ) },
		img: box( '.mizzey-received__item-img' ),
		stack: { each: each ? Math.round( each.top - priceLine.bottom ) : null, qty: Math.round( q( '.mizzey-received__qty' ).getBoundingClientRect().top - priceLine.top ) },
		intro: css( '.mizzey-received__intro' ).color,
		underline: [ css( '.mizzey-received__actions .mizzey-received__link' ).textDecorationLine, css( '.mizzey-received__actions .mizzey-received__link' ).textUnderlineOffset ],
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
		// FR-016 the compact after-purchase footer, as drawn on C1-Order-Confirmed (19 December 2026).
		after: ( () => {
			const f = document.querySelector( '.mizzey-after' );
			if ( ! f ) return null;
			const s = getComputedStyle( f );
			const legal = document.querySelector( '.mizzey-after__legal' );
			return {
				h: Math.round( f.getBoundingClientRect().height ),
				pad: [ s.paddingTop, s.paddingInlineStart ],
				radius: s.borderTopLeftRadius,
				links: [ ...f.querySelectorAll( '.mizzey-after__link' ) ].map( ( el ) => Math.round( el.getBoundingClientRect().height ) ),
				titles: [ ...f.querySelectorAll( '.mizzey-after__title' ) ].map( ( el ) => Math.round( el.getBoundingClientRect().height ) ),
				legal: legal ? Math.round( legal.getBoundingClientRect().height ) : 0,
				bottom: Math.round( f.getBoundingClientRect().bottom - document.documentElement.getBoundingClientRect().bottom ),
			};
		} )(),
		type: [ '.mizzey-received__item-name', '.mizzey-received__price', '.mizzey-received__row--total' ].map( ( sel ) => [ px( css( sel ).fontSize ), px( css( sel ).lineHeight ) ] ),
		dir: document.documentElement.dir || 'ltr',
		overflow: document.documentElement.scrollWidth > window.innerWidth,
		text: document.body.innerText,
	};
} );

async function exercise( browser, c ) {
	const phone = c.width === 390;
	const context = await browser.newContext( { viewport: { width: c.width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone } );
	await context.route( /^https?:\/\/(?!mizzey\.local\/)/, ( route ) => route.abort() );
	// mizzey.local is not a secure context, so the clipboard is stubbed: it records what was written, or refuses on __refuse.
	await context.addInitScript( () => {
		Object.defineProperty( navigator, 'clipboard', { configurable: true, value: { writeText: ( text ) => window.__refuse ? Promise.reject( new Error( 'refused' ) ) : ( window.__copied = String( text ), Promise.resolve() ) } } );
	} );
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
		// Phone: 40 at the top and 16 between the sections; 1440: 24 between them.
		assert.equal( m.gap, phone ? '16px' : '24px', label + ' section gap' );
		if ( phone ) assert.equal( m.padTop, '40px', label + ' top padding 40' );
		// The custom logo at the board's size: 94 x 32 on a phone, 117 x 40 from 1024.
		assert.deepEqual( [ m.logo.w, m.logo.h ], phone ? [ 94, 32 ] : [ 117, 40 ], label + ' logo ' + JSON.stringify( m.logo ) );
		if ( phone ) assert.deepEqual( m.help, [ '13px', '20px', '500', true, 20 ], label + ' Help said on a phone, 13/20 500 with a 20 icon' );
		assert.deepEqual( m.zz, { opacity: 0.08, inner: 'none', w: phone ? 280 : 360 }, label + ' the ZZ static at .08' );
		assert.deepEqual( [ m.img.w, m.img.h ], [ 44, 44 ], label + ' the picture contained 44 x 44 in its tile' );
		assert.ok( m.stack.each !== null && m.stack.each >= 0 && Math.abs( m.stack.qty ) <= 2, label + ' each under the price, Qty on the price line ' + JSON.stringify( m.stack ) );
		assert.equal( m.intro, 'rgb(30, 30, 30)', label + ' sentence in Ink' );
		assert.deepEqual( m.underline, [ 'underline', '4px' ], label + ' links underlined at rest, offset 4' );
		// The Arabic on this page as drawn: item name 14/22, price 17/26, the total 21/30 at 1440, the number 23/29 on a phone.
		if ( c.lang === 'ar' ) {
			assert.deepEqual( m.type.slice( 0, 2 ), [ [ '14px', '22px' ], [ '17px', '26px' ] ], label + ' Arabic item name and price ' + JSON.stringify( m.type ) );
			if ( ! phone ) assert.deepEqual( m.type[ 2 ], [ '21px', '30px' ], label + ' Arabic total at 1440' );
			if ( phone ) assert.deepEqual( m.number, [ '23px', '29px' ], label + ' Arabic order number on a phone' );
		}
		assert.equal( m.head, phone ? 52 : 72, label + ' header height' );
		assert.deepEqual( [ m.disc.w, m.disc.h ], [ 80, 80 ], label + ' disc 80' );
		assert.deepEqual( [ m.art.w, m.art.h ], phone ? [ 280, 176 ] : [ 360, 272 ], label + ' art' );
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
		console.log( label, 'after', JSON.stringify( m.after ) );
		assert.ok( m.after, label + ' the compact after-purchase footer' );
		assert.ok( m.after.links.length > 0 && m.after.links.every( ( h ) => h >= 44 ), label + ' footer links 44 ' + m.after.links );
		assert.ok( m.after.titles.every( ( h ) => h === 32 ), label + ' footer titles 32 ' + m.after.titles );
		assert.equal( m.after.legal, 56, label + ' footer legal row 56' );
		// The page's own margin beside it: 16 on a phone, the desktop layout margin (84 at 1440) from 1024.
		assert.deepEqual( m.after.pad, phone ? [ '24px', '16px' ] : [ '32px', c.width === 1440 ? '84px' : m.after.pad[ 1 ] ], label + ' footer padding ' + m.after.pad );
		assert.equal( m.after.radius, '24px', label + ' footer top corners 24' );
		assert.ok( ! /\b\d+\s+(in stock|left)\b/i.test( m.text ) && ! /متبق|في المخزون/.test( m.text ), label + ' never a stock number' );

		let loads = 0;
		page.on( 'framenavigated', ( frame ) => { if ( frame === page.mainFrame() ) loads++; } );

		// Copy order number: the displayed number only, the tick and a polite Copied for 1,100, then reset.
		const copy = page.locator( '[data-received-copy]' );
		await tap( copy );
		const said = await page.locator( '[data-received-copied]' ).innerText();
		assert.equal( said, await copy.getAttribute( 'data-copied' ), label + ' Copied' );
		assert.ok( await copy.evaluate( ( el ) => el.classList.contains( 'is-copied' ) ), label + ' the tick' );
		assert.equal( await page.evaluate( () => window.__copied ), String( c.number ), label + ' copied the number' );
		assert.equal( await page.locator( '[data-received-copied]' ).getAttribute( 'aria-live' ), 'polite', label + ' polite' );
		// The tick in the success green, and Copied centred under the button in either direction.
		const tip = await page.evaluate( () => {
			const b = document.querySelector( '[data-received-copy]' ).getBoundingClientRect();
			const t = document.querySelector( '[data-received-copied]' ).getBoundingClientRect();
			const tick = getComputedStyle( document.querySelector( '.mizzey-received__copy-tick' ) );
			return { centre: Math.round( ( t.left + t.width / 2 ) - ( b.left + b.width / 2 ) ), under: Math.round( t.top - b.bottom ), color: tick.color };
		} );
		assert.ok( Math.abs( tip.centre ) <= 1 && tip.under >= 0, label + ' Copied centred under Copy ' + JSON.stringify( tip ) );
		assert.equal( tip.color, 'rgb(36, 123, 71)', label + ' the tick in success green' );
		if ( phone ) await noRing( page );
		await page.waitForTimeout( 1250 );
		assert.equal( await page.locator( '[data-received-copied]' ).innerText(), '', label + ' reset after 1,100' );
		// A refused copy says so, never Copied, and draws no tick.
		await page.evaluate( () => { window.__refuse = true; } );
		await tap( copy );
		assert.equal( await page.locator( '[data-received-copied]' ).innerText(), await copy.getAttribute( 'data-copy-failed' ), label + ' a refused copy says so' );
		assert.ok( ! await copy.evaluate( ( el ) => el.classList.contains( 'is-copied' ) ), label + ' no tick when refused' );
		await page.evaluate( () => { window.__refuse = false; } );
		await page.waitForTimeout( 1250 );

		// The offer opens, refuses and declines in place.
		await tap( page.locator( '[data-received-open]' ) );
		await page.locator( '[data-received-offer-form]' ).waitFor( { state: 'visible' } );
		if ( phone ) await noRing( page );
		assert.ok( ( await page.evaluate( () => document.activeElement?.className || '' ) ).includes( 'mizzey-received__offer-title' ), label + ' the opened offer takes the focus' );
		await offerDrawn( page, c, label, tap, phone );
		await tap( page.locator( '[data-received-offer-form] button[type="submit"]:not([name])' ) );
		await page.locator( '#mizzey-received-password[aria-invalid="true"]' ).waitFor();
		assert.equal( await page.evaluate( () => document.activeElement?.id ), 'mizzey-received-password', label + ' the field with the error takes the focus' );
		if ( phone ) await noRing( page );
		// Finding 6: in the error state the field makes room for the alert icon before Show, as Create an account does: 88, then 120.
		const room = await page.evaluate( () => {
			const input = document.querySelector( '#mizzey-received-password' );
			const s = getComputedStyle( input );
			const icon = input.closest( '.mizzey-field' ).querySelector( '.mizzey-field__status' )?.getBoundingClientRect();
			const show = input.closest( '.mizzey-field' ).querySelector( '[data-mizzey-auth-show]' ).getBoundingClientRect();
			return { end: Math.round( parseFloat( 'rtl' === document.documentElement.dir ? s.paddingLeft : s.paddingRight ) ), apart: !! icon && ( icon.right <= show.left + 0.5 || icon.left >= show.right - 0.5 ) };
		} );
		// Finding 2: typing again clears the error, as on Create an account, and the meter shows again.
		await page.locator( '#mizzey-received-password' ).fill( 'orangecat77' );
		await page.locator( '#mizzey-received-password-strength[data-level="fair"]' ).waitFor( { state: 'attached' } );
		const cleared = await page.evaluate( () => {
			const input = document.querySelector( '#mizzey-received-password' );
			const field = input.closest( '.mizzey-field' );
			return { invalid: input.getAttribute( 'aria-invalid' ), error: field.classList.contains( 'is-error' ) || field.classList.contains( 'mizzey-field--status' ), icon: !! field.querySelector( '.mizzey-field__status' ), message: ( document.querySelector( '#mizzey-received-password-message .mizzey-field__message-text' )?.textContent || '' ).trim(), meter: ! document.querySelector( '#mizzey-received-password-strength' ).hidden };
		} );
		// Both measured before either is asserted, so one run says both.
		assert.deepEqual( { room, cleared }, { room: { end: 120, apart: true }, cleared: { invalid: 'false', error: false, icon: false, message: '', meter: true } }, label + ' finding 6: the error keeps room for its icon before Show; finding 2: typing clears the error and the meter shows ' + JSON.stringify( { room, cleared } ) );
		await page.locator( '#mizzey-received-password' ).fill( '' );
		await tap( page.locator( '.mizzey-received__decline' ) );
		await page.locator( '[data-received-offer="declined"]' ).waitFor();
		assert.ok( await page.evaluate( () => !! document.activeElement?.closest( '[data-received-offer]' ) ), label + ' the offer\'s answer takes the focus, not the heading' );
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
		await pending( page, c, label );
		await gate( page, c, label );
		assert.deepEqual( errors, [], label + ' page errors' );
	} finally {
		await context.close();
	}
}

// Payment pending (frames 5 and 4): the 80 disc alone, the heading 20 under it at 23/29, then 12, 12, 12, and the panel
// 16 (1440) or 12 (390) above the address card.
// The guest account offer, opened (C1-Order-Confirmed, 14 December 2026 frames "the guest account offer, opened", Fair,
// Strong and Good AR): the order's email, mobile number and address read-only, the password with Show, the helper
// until a key is typed, then the meter in its level's colour, filling from the inline start (the right in Arabic).
async function offerDrawn( page, c, label, tap, phone ) {
	const rows = await page.evaluate( () => [ ...document.querySelectorAll( '.mizzey-received__offer-rows > div' ) ].map( ( row ) => {
		const value = row.querySelector( 'dd' );
		const ltr = value.querySelector( '[dir="ltr"]' );
		const s = getComputedStyle( row );
		return { label: row.querySelector( 'dt' ).innerText.trim(), value: value.innerText.trim(), ltr: !! ltr, font: [ s.fontSize, s.lineHeight ], latin: ltr ? getComputedStyle( ltr ).fontFamily.includes( 'Inter' ) && 'tabular-nums' === getComputedStyle( ltr ).fontVariantNumeric : false };
	} ) );
	assert.equal( rows.length, 3, label + ' three read-only rows ' + JSON.stringify( rows ) );
	assert.ok( rows[ 0 ].ltr && rows[ 0 ].value.includes( '@' ), label + ' the email, left to right ' + JSON.stringify( rows[ 0 ] ) );
	assert.ok( rows[ 1 ].ltr && /^\+20 \d{2} \d{4} \d{4}$/.test( rows[ 1 ].value ), label + ' the mobile number as saved, +20 then 2-4-4, left to right ' + JSON.stringify( rows[ 1 ] ) );
	assert.ok( rows[ 2 ].value.length > 0, label + ' the order\'s address' );
	// The board's rows: 13/20 in English, 14/22 in Arabic (type-cart-meta per script); the email and the number in Inter, tabular.
	assert.deepEqual( rows[ 0 ].font, 'ar' === c.lang ? [ '14px', '22px' ] : [ '13px', '20px' ], label + ' rows at the board\'s size' );
	assert.ok( rows[ 0 ].latin && rows[ 1 ].latin, label + ' the email and the mobile number in Inter, tabular figures' );
	if ( c.lang === 'en' ) assert.deepEqual( rows.map( ( r ) => r.label ), [ 'Email address', 'Mobile number', 'Address' ], label + ' row labels' );
	const box = await page.evaluate( () => { const s = getComputedStyle( document.querySelector( '.mizzey-received__offer-rows' ) ); return [ s.paddingTop, s.paddingInlineStart, s.borderTopLeftRadius, s.backgroundColor, s.rowGap ]; } );
	assert.deepEqual( box, [ '12px', '16px', '16px', 'rgb(238, 241, 250)', '8px' ], label + ' the read-only box 12/16, radius 16, Indigo 25, gap 8 ' + box );
	assert.equal( await page.locator( '[data-received-offer-form] input[type="email"]' ).count(), 0, label + ' no email field: the email is read-only text' );
	// Empty: the helper says the rule, no meter.
	const empty = await page.evaluate( () => [ document.querySelector( '#mizzey-received-password-strength' ).hidden, document.querySelector( '[data-received-offer-form] .mizzey-field__helper' )?.checkVisibility() ] );
	assert.deepEqual( empty, [ true, true ], label + ' empty: the helper and no meter ' + empty );
	if ( c.lang === 'en' ) assert.equal( await page.locator( '[data-received-offer-form] .mizzey-field__helper' ).innerText(), 'At least 10 characters.', label + ' the helper' );
	// Show, then Hide; no ring after a tap.
	const show = page.locator( '[data-received-offer-form] [data-mizzey-auth-show]' );
	assert.ok( await show.isVisible(), label + ' Show inside the field' );
	await tap( show );
	assert.equal( await page.locator( '#mizzey-received-password' ).getAttribute( 'type' ), 'text', label + ' Show shows the password' );
	if ( phone ) await noRing( page );
	await tap( show );
	assert.equal( await page.locator( '#mizzey-received-password' ).getAttribute( 'type' ), 'password', label + ' and hides it again' );
	const meter = async ( password, level, on, colour ) => {
		await page.locator( '#mizzey-received-password' ).fill( password );
		await page.locator( '#mizzey-received-password-strength[data-level="' + level + '"]' ).waitFor();
		// The segments ease to their colour (password-meter.css): measured once the easing has ended.
		await page.waitForFunction( ( want ) => {
			const lit = document.querySelector( '#mizzey-received-password-strength .mizzey-strength__segment.is-on' );
			return lit && want === getComputedStyle( lit ).backgroundColor;
		}, colour, { timeout: 2000 } ).catch( () => {} );
		const m = await page.evaluate( () => {
			const segments = [ ...document.querySelectorAll( '#mizzey-received-password-strength .mizzey-strength__segment' ) ];
			const lit = segments.filter( ( s ) => s.classList.contains( 'is-on' ) );
			const first = segments[ 0 ].getBoundingClientRect();
			const last = segments[ 3 ].getBoundingClientRect();
			return {
				on: lit.length,
				colour: getComputedStyle( lit[ 0 ] ).backgroundColor,
				word: getComputedStyle( document.querySelector( '#mizzey-received-password-strength .mizzey-strength__level' ) ).color,
				hint: document.querySelector( '#mizzey-received-password-strength .mizzey-strength__hint' ).innerText,
				helper: document.querySelector( '[data-received-offer-form] .mizzey-field__helper' )?.checkVisibility(),
				h: Math.round( first.height ),
				fromRight: first.left > last.left,
				label: document.querySelector( '#mizzey-received-password-strength [role="img"]' ).getAttribute( 'aria-label' ),
			};
		} );
		assert.equal( m.on, on, label + ' ' + level + ' lights ' + on );
		assert.equal( m.colour, colour, label + ' ' + level + ' segments ' + m.colour );
		assert.equal( m.word, colour, label + ' ' + level + ' word ' + m.word );
		assert.equal( m.helper, false, label + ' the meter takes the helper\'s place' );
		assert.equal( m.h, 6, label + ' segments 6 high' );
		assert.equal( m.fromRight, c.lang === 'ar', label + ' fills from the inline start' );
		return m;
	};
	const fair = await meter( 'orangecat77', 'fair', 2, 'rgb(145, 99, 0)' );
	if ( c.lang === 'en' ) assert.deepEqual( [ fair.hint, fair.label ], [ 'Getting there. Add a number or a symbol.', 'Password strength: Fair' ], label + ' the drawn Fair words' );
	await meter( 'pinkhouse2024', 'good', 3, 'rgb(36, 123, 71)' );
	const strong = await meter( 'blue-river-42', 'strong', 4, 'rgb(36, 123, 71)' );
	if ( c.lang === 'en' ) assert.equal( strong.hint, 'Strong password.', label + ' the drawn Strong words' );
	// Finding 4: the order's name and number count against the password here too, as the typed ones do on Create an account.
	await page.locator( '#mizzey-received-password' ).fill( 'nourhassan2026' );
	await page.locator( '#mizzey-received-password-strength[data-level="weak"]' ).waitFor( { timeout: 3000 } ).catch( () => {} );
	assert.equal( await page.locator( '#mizzey-received-password-strength' ).getAttribute( 'data-level' ), 'weak', label + ' finding 4: the order\'s name in the password is Weak' );
	const actions = await page.evaluate( () => {
		const make = document.querySelector( '[data-received-offer-form] .mizzey-received__offer-actions .mizzey-button' ).getBoundingClientRect();
		const no = document.querySelector( '.mizzey-received__decline' ).getBoundingClientRect();
		return { make: Math.round( make.height ), no: Math.round( no.height ), row: Math.abs( Math.round( make.top - no.top ) ), gap: Math.round( document.documentElement.dir === 'rtl' ? make.left - no.right : no.left - make.right ) };
	} );
	assert.deepEqual( actions, { make: 52, no: 52, row: 0, gap: 8 }, label + ' Create account and No thanks in one row, 52 high, 8 apart ' + JSON.stringify( actions ) );
	await page.locator( '#mizzey-received-password' ).fill( '' );
}

async function pending( page, c, label ) {
	await page.goto( c.pending );
	const m = await page.evaluate( () => {
		const q = ( s ) => document.querySelector( s );
		const r = ( s ) => q( s ).getBoundingClientRect();
		const css = getComputedStyle( q( '.mizzey-received__title' ) );
		return {
			frame: q( '[data-received]' ).dataset.received,
			art: !! q( '.mizzey-received__art, .mizzey-received__zz' ),
			disc: [ Math.round( r( '.mizzey-received__disc' ).width ), Math.round( r( '.mizzey-received__disc' ).height ) ],
			gaps: [ r( '.mizzey-received__title' ).top - r( '.mizzey-received__disc' ).bottom, r( '.mizzey-received__status' ).top - r( '.mizzey-received__title' ).bottom, r( '.mizzey-received__intro' ).top - r( '.mizzey-received__status' ).bottom, r( '.mizzey-received__number' ).top - r( '.mizzey-received__intro' ).bottom, r( '.mizzey-received__detail' ).top - r( '.mizzey-received__number' ).bottom ].map( Math.round ),
			title: [ Math.round( parseFloat( css.fontSize ) ), Math.round( parseFloat( css.lineHeight ) ), css.letterSpacing ],
			intro: getComputedStyle( q( '.mizzey-received__intro' ) ).color,
		};
	} );
	console.log( label, 'pending', JSON.stringify( m ) );
	const phone = c.width === 390;
	assert.equal( m.frame, 'pending', label + ' pending frame' );
	assert.equal( m.art, false, label + ' pending: no art, no ZZ' );
	assert.deepEqual( m.disc, [ 80, 80 ], label + ' pending disc 80' );
	assert.deepEqual( m.gaps, [ 20, 12, 12, 12, phone ? 12 : 16 ], label + ' pending spacing' );
	if ( c.lang === 'en' ) assert.deepEqual( m.title, [ 23, 29, 'normal' ], label + ' pending heading 23/29, no tracking' );
	assert.equal( m.intro, 'rgb(30, 30, 30)', label + ' pending sentence in Ink' );
}

// The guest email check an hour later (frames 7 and 6): 23/29 900, Show order 40 under the input, no card on a phone.
async function gate( page, c, label ) {
	await page.goto( c.gate );
	const m = await page.evaluate( () => {
		const q = ( s ) => document.querySelector( s );
		const r = ( s ) => q( s ).getBoundingClientRect();
		const t = getComputedStyle( q( '.mizzey-received__gate-title' ) );
		const card = getComputedStyle( q( '.mizzey-received__card' ) );
		return {
			frame: q( '[data-received]' ).dataset.received,
			title: [ Math.round( parseFloat( t.fontSize ) ), Math.round( parseFloat( t.lineHeight ) ), t.fontWeight ],
			text: getComputedStyle( q( '.mizzey-received__gate p' ) ).color,
			button: Math.round( r( '.mizzey-received__gate button[type="submit"]' ).top - r( '#mizzey-received-email' ).bottom ),
			message: Math.round( r( '.mizzey-received__gate .mizzey-field__message' ).height ),
			card: [ card.paddingTop, card.boxShadow ],
			width: Math.round( r( '.mizzey-received__gate' ).width ),
			link: getComputedStyle( q( '.mizzey-received__gate .mizzey-received__link' ) ).textDecorationLine,
		};
	} );
	console.log( label, 'gate', JSON.stringify( m ) );
	const phone = c.width === 390;
	assert.equal( m.frame, 'verify', label + ' the gate' );
	if ( c.lang === 'en' ) assert.deepEqual( m.title, [ 23, 29, '900' ], label + ' gate title 23/29 900' );
	assert.equal( m.text, 'rgb(30, 30, 30)', label + ' gate sentence in Ink' );
	// The field keeps its empty sentence row (4 + the row + 16), so an error never moves Show order: 40 in English as drawn;
	// the Arabic row is the checkout's Arabic sentence line (no Arabic gate is drawn).
	assert.equal( m.button, 4 + m.message + 16, label + ' the sentence row is kept under the input' );
	if ( c.lang === 'en' ) assert.equal( m.button, 40, label + ' Show order 40 under the input' );
	if ( phone ) assert.deepEqual( [ m.card[ 0 ], m.card[ 1 ], m.width ], [ '0px', 'none', 358 ], label + ' on a phone the gate stands on the page, 358 wide' );
	assert.equal( m.link, 'underline', label + ' Sign in instead underlined' );
	// N-7: the gate passed with script is the order's first full view here, and its purchase reaches the data layer once.
	if ( c.width !== 1440 || c.engine !== 'chromium' ) return;
	// C1-Notices: Mizzey out of reach says so under Show order, keeps the email typed and loads nothing.
	await page.locator( '#mizzey-received-email' ).fill( c.email );
	await page.context().setOffline( true );
	await page.locator( '.mizzey-received__gate button[type="submit"]' ).click();
	const offline = page.locator( '.mizzey-received__offline' );
	await offline.filter( { hasText: /./ } ).waitFor( { state: 'visible' } );
	const said = await page.evaluate( () => [ document.querySelector( '.mizzey-received__offline' ).textContent, document.querySelector( '#mizzey-received-email' ).value, document.querySelector( '.mizzey-received__gate' ).hasAttribute( 'aria-busy' ) ] );
	await page.context().setOffline( false );
	const sentence = c.lang === 'en' ? 'We could not reach Mizzey. Check your connection and try again.' : await offline.getAttribute( 'data-received-offline' );
	assert.ok( sentence, label + ' offline: the sentence is carried' );
	assert.deepEqual( said, [ sentence, c.email, false ], label + ' offline: said under the button, the email kept ' + said );
	await page.locator( '.mizzey-received__gate button[type="submit"]' ).click();
	await page.locator( '[data-received="confirmed"]' ).waitFor( { state: 'visible' } );
	const bought = await page.evaluate( ( id ) => ( window.dataLayer || [] ).filter( ( e ) => e.event === 'purchase' && e.ecommerce && String( e.ecommerce.transaction_id ) === String( id ) ).length, c.gate_id );
	assert.equal( bought, 1, label + ' the purchase pushed once after the gate' );
}

// N-2: the gate passed in place on an unpaid card order answers with the card return page, once: one post, no second.
async function unpaid( browser, c ) {
	const context = await browser.newContext( { viewport: { width: c.width, height: 900 } } );
	await context.route( /^https?:\/\/(?!mizzey\.local\/)/, ( route ) => route.abort() );
	const page = await context.newPage();
	page.setDefaultTimeout( 15000 );
	let posts = 0;
	page.on( 'request', ( request ) => { if ( request.method() === 'POST' && request.url().split( '?' )[ 0 ] === c.url.split( '?' )[ 0 ] ) posts++; } );
	try {
		await page.goto( c.url );
		await page.locator( '#mizzey-received-email' ).fill( c.email );
		await page.locator( '.mizzey-received__gate button[type="submit"]' ).click();
		await page.locator( '[data-return]' ).waitFor( { state: 'visible' } );
		await page.waitForTimeout( 500 );
		assert.equal( posts, 1, 'unpaid card order: the gate posts once' );
	} finally {
		await context.close();
	}
}

// Finding 7: on Pay for your order the language link stays on the same order's pay page, in the other language.
async function pay( browser, c ) {
	const context = await browser.newContext( { viewport: { width: c.width, height: 900 } } );
	await context.route( /^https?:\/\/(?!mizzey\.local\/)/, ( route ) => route.abort() );
	const page = await context.newPage();
	page.setDefaultTimeout( 15000 );
	try {
		await page.goto( c.url );
		const link = page.locator( 'a[href*="mizzey_language=ar"]:visible' ).first();
		const href = await link.getAttribute( 'href' );
		assert.ok( href.includes( '/order-pay-ar/' + c.id + '/' ) && href.includes( 'key=' + c.key ), 'pay page: the language link keeps the order and its key ' + href );
		await Promise.all( [ page.waitForURL( ( url ) => url.href !== c.url, { timeout: 20000 } ), link.click() ] );
		const landed = page.url();
		assert.ok( landed.includes( '/order-pay-ar/' + c.id + '/' ) && landed.includes( 'key=' + c.key ) && 'ar' === ( await page.locator( 'html' ).getAttribute( 'lang' ) || '' ).slice( 0, 2 ), 'pay page: the click lands on the same order\'s pay page in Arabic ' + landed );
		console.log( 'pay page language link stays on the order' );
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
			if ( engine === 'chromium' && plan.unpaid ) await unpaid( browser, plan.unpaid );
			if ( engine === 'chromium' && plan.pay ) await pay( browser, plan.pay );
		} finally {
			await browser.close();
		}
	}
	console.log( passed + ' combinations passed' );
} )().catch( ( e ) => { console.error( e ); process.exitCode = 1; } );
