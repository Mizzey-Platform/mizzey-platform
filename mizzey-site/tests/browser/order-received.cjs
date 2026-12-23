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
const { say, fail } = require( './_answer.cjs' );
const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const { localSite } = require( './_local.cjs' );
const site = localSite( plan.quiet.url );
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
				pageEnd: getComputedStyle( document.querySelector( '.mizzey-received__page' ) ).paddingBottom,
			};
		} )(),
		type: [ '.mizzey-received__item-name', '.mizzey-received__price', '.mizzey-received__row--total' ].map( ( sel ) => [ px( css( sel ).fontSize ), px( css( sel ).lineHeight ) ] ),
		dir: document.documentElement.dir || 'ltr',
		overflow: document.documentElement.scrollWidth > window.innerWidth,
		text: document.body.innerText,
	};
} );

// The field's own sentence under it (C1-Components, error; C1-Order-Confirmed, 19 December 2026): the row 4 under the
// input, its 16 alert 2 lower at the inline start, the words 13/20 at +20; the field's border, its end padding, the 24
// alert inside it (its size and its distance from the end) or none, the value it keeps and whether it holds the focus.
// Measured once the field's one-off error motion (the box's nudge, the sentence's rise) has settled: the boards draw the
// state at rest.
const messageOf = ( page, id ) => page.evaluate( async ( id ) => {
	const input = document.getElementById( id );
	const moving = input.closest( '.mizzey-field' ).getAnimations( { subtree: true } ).filter( ( a ) => Infinity !== a.effect?.getComputedTiming().endTime );
	await Promise.all( moving.map( ( a ) => a.finished.catch( () => null ) ) );
	const rtl = 'rtl' === document.documentElement.dir;
	const ir = input.getBoundingClientRect();
	const field = input.closest( '.mizzey-field' );
	const s = getComputedStyle( input );
	const status = field.querySelector( '.mizzey-field__status' )?.getBoundingClientRect();
	const mark = field.querySelector( '.mizzey-field__message-icon svg' )?.getBoundingClientRect();
	const words = field.querySelector( '.mizzey-field__message-text' );
	const text = words.getBoundingClientRect();
	const start = ( r ) => Math.round( rtl ? ir.right - r.right : r.left - ir.left );
	return {
		border: s.borderTopColor,
		end: s[ rtl ? 'paddingLeft' : 'paddingRight' ],
		status: status && status.width > 0 ? [ Math.round( status.width ), Math.round( rtl ? status.left - ir.left : ir.right - status.right ) ] : null,
		mark: mark && mark.width > 0 ? [ Math.round( mark.width ), Math.round( mark.top - ir.bottom ), start( mark ) ] : null,
		text: [ Math.round( text.top - ir.bottom ), start( text ), ...[ 'fontSize', 'lineHeight' ].map( ( k ) => Math.round( parseFloat( getComputedStyle( words )[ k ] ) ) + 'px' ) ],
		value: input.value,
		focus: document.activeElement === input,
	};
}, id );

// The shadows the boards draw, as the browser computes them: the card's elevation and the primary button's glow.
const shadows = ( page ) => page.evaluate( () => Object.fromEntries( [ 'elevation-1', 'elevation-glow-primary' ].map( ( name ) => {
	const probe = document.createElement( 'div' );
	probe.style.boxShadow = 'var(--mizzey-' + name + ')';
	document.body.append( probe );
	const value = getComputedStyle( probe ).boxShadow;
	probe.remove();
	return [ name, value ];
} ) ) );

// A card as the boards draw it (C1-Order-Confirmed, 19 December 2026): its inline start, its top under the header, its
// width, padding, radius, fill and whether its shadow is the card elevation.
const card = ( page, sel ) => page.evaluate( ( sel ) => {
	const el = document.querySelector( sel );
	const r = el.getBoundingClientRect();
	const top = document.querySelector( '.mizzey-received__page' ).getBoundingClientRect().top;
	const probe = document.createElement( 'div' );
	probe.style.boxShadow = 'var(--mizzey-elevation-1)';
	document.body.append( probe );
	const elevation = getComputedStyle( probe ).boxShadow;
	probe.remove();
	const s = getComputedStyle( el );
	const rtl = 'rtl' === document.documentElement.dir;
	return [ Math.round( rtl ? window.innerWidth - r.right : r.left ), Math.round( r.top - top ), Math.round( r.width ), s.paddingTop, s.borderTopLeftRadius, s.backgroundColor, s.boxShadow === elevation ];
}, sel );

// Round A finding 1 (C1-Order-Confirmed, 19 December 2026, ended states): no card; the heading centred at 39/47 (28/34
// on a phone), its sentence 8 under it, the number 24 under that; the one action 24 under What you ordered (16 on a
// phone), a 320 x 56 primary with its glow (358 x 52 on a phone); Try again then Continue shopping, 4 apart, when the
// failed order can still be paid.
async function ended( page, c, label ) {
	const phone = c.width === 390;
	const glow = ( await shadows( page ) )[ 'elevation-glow-primary' ];
	for ( const [ status, url ] of Object.entries( c.ended ) ) {
		await page.goto( url );
		const m = await page.evaluate( () => {
			const q = ( s ) => document.querySelector( s );
			const r = ( s ) => q( s ).getBoundingClientRect();
			const h = q( 'h1' );
			const t = getComputedStyle( h );
			const main = q( '.mizzey-received__actions .mizzey-button' );
			const link = q( '.mizzey-received__actions .mizzey-received__link' );
			const mr = main.getBoundingClientRect();
			return {
				frame: q( '[data-received]' ).dataset.received,
				card: !! h.closest( '.mizzey-received__card' ),
				top: Math.round( h.getBoundingClientRect().top - r( '.mizzey-received__page' ).top ),
				title: [ Math.round( parseFloat( t.fontSize ) ), Math.round( parseFloat( t.lineHeight ) ), t.fontWeight, t.textAlign ],
				gaps: [ r( '.mizzey-received__intro' ).top - h.getBoundingClientRect().bottom, r( '.mizzey-received__number' ).top - r( '.mizzey-received__intro' ).bottom, mr.top - r( '.mizzey-received__items' ).bottom ].map( Math.round ),
				main: [ Math.round( mr.width ), Math.round( mr.height ), getComputedStyle( main ).boxShadow, Math.round( mr.left + mr.width / 2 - window.innerWidth / 2 ), main.textContent.trim(), main.hasAttribute( 'data-received-try' ) ],
				link: link ? [ Math.round( link.getBoundingClientRect().top - mr.bottom ), Math.round( link.getBoundingClientRect().height ), getComputedStyle( link ).textDecorationLine, link.textContent.trim() ] : null,
			};
		} );
		const failed = 'failed' === status;
		const en = 'en' === c.lang;
		assert.deepEqual(
			{ ...m, title: en ? m.title : m.title.slice( 2 ), main: [ ...m.main.slice( 0, 4 ), en ? m.main[ 4 ] : '', m.main[ 5 ] ], link: m.link && ! en ? [ ...m.link.slice( 0, 3 ), '' ] : m.link },
			{
				frame: 'ended', card: false, top: phone ? 40 : 56,
				title: en ? ( phone ? [ 28, 34, '900', 'center' ] : [ 39, 47, '900', 'center' ] ) : [ '900', 'center' ],
				gaps: [ 8, 24, phone ? 16 : 24 ],
				main: [ phone ? 358 : 320, phone ? 52 : 56, glow, 0, en ? ( failed ? 'Try again' : 'Continue shopping' ) : '', failed ],
				link: failed ? [ 4, 44, 'underline', en ? 'Continue shopping' : '' ] : null,
			},
			label + ' finding 1, ' + status + ': no card, the heading centred, 8 and 24, the action as drawn ' + JSON.stringify( m )
		);
	}
}

// Round A finding 4 (C1-Order-Confirmed, gate frames): the email check and "another account" in one card, 520 at
// x460 under 56 (a phone: 358 at 16 under 32), padding 32 (24), radius 24, the card elevation; the heading 31/39 (25/33).
const gateCard = ( phone ) => [ phone ? 16 : 460, phone ? 32 : 56, phone ? 358 : 520, phone ? '24px' : '32px', '24px', 'rgb(255, 255, 255)', true ];
const gateTitle = ( phone ) => phone ? [ 25, 33, '900' ] : [ 31, 39, '900' ];
// C1-Components (error) on the gate's field: red border, the 24 alert 16 from the end (52 kept for it), the sentence row
// 4 under with its 16 alert, the words at +20 (13/20 in English; the Arabic line is the checkout's own), the email kept.
// The 16 alert centred on the sentence's first line, 4 under the field: 6 on the 20 English line, 7 on the 22 Arabic one
// (C1-Components draws the rule in English only).
const markAt = ( m ) => [ 16, 4 + ( parseInt( m.text[ 3 ], 10 ) - 16 ) / 2, 0 ];
const wrongEmail = ( value, c, m ) => ( { border: 'rgb(205, 41, 73)', end: '52px', status: [ 24, 16 ], mark: markAt( m ), text: [ 4, 20, ...( 'ar' === c.lang ? m.text.slice( 2 ) : [ '13px', '20px' ] ) ], value, focus: true } );

async function other( page, c, label ) {
	const phone = c.width === 390;
	const glow = ( await shadows( page ) )[ 'elevation-glow-primary' ];
	await page.goto( c.other );
	const box = await card( page, '.mizzey-received__card' );
	const m = await page.evaluate( () => {
		const q = ( s ) => document.querySelector( s );
		const r = ( s ) => q( s ).getBoundingClientRect();
		const t = getComputedStyle( q( 'h1' ) );
		const b = q( '.mizzey-received__card .mizzey-button' );
		const br = b.getBoundingClientRect();
		return {
			frame: q( '[data-received]' ).dataset.received,
			title: [ Math.round( parseFloat( t.fontSize ) ), Math.round( parseFloat( t.lineHeight ) ), t.fontWeight ],
			gaps: [ r( '.mizzey-received__card p' ).top - r( 'h1' ).bottom, br.top - r( '.mizzey-received__card p' ).bottom, r( '.mizzey-received__card .mizzey-received__link' ).top - br.bottom ].map( Math.round ),
			button: [ Math.round( br.width ), Math.round( br.height ), getComputedStyle( b ).boxShadow ],
		};
	} );
	assert.deepEqual( { box, ...m, title: 'en' === c.lang ? m.title : null }, { box: gateCard( phone ), frame: 'none', title: 'en' === c.lang ? gateTitle( phone ) : null, gaps: [ 16, 16, 16 ], button: [ phone ? 310 : 456, 52, glow ] }, label + ' finding 4, another account: the gate\'s card, 16 apart, Sign in 52 with its glow ' + JSON.stringify( { box, m } ) );
}

async function exercise( browser, c ) {
	const phone = c.width === 390;
	const context = await browser.newContext( { viewport: { width: c.width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone } );
	await context.route( site.outside, ( route ) => route.abort() );
	// The clipboard is stubbed (mizzey.local is not a secure context, and no run touches a real clipboard): it records what was written, or refuses on __refuse.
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
		// Fix 12: the page's own space above the footer, as C1-Order-Confirmed draws its main (56 0; on a phone 40 16 32).
		assert.equal( m.after.pageEnd, phone ? '32px' : '56px', label + ' fix 12 space above the footer ' + m.after.pageEnd );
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
		// Round A finding 15: the offer's error state draws no alert icon in the field (C1-Order-Confirmed, short): Show alone, 88.
		const room = await messageOf( page, 'mizzey-received-password' );
		const wordsAt = ( m ) => 'ar' === c.lang ? m.text.slice( 2 ) : [ '13px', '20px' ];
		// Finding 2: typing again clears the error, as on Create an account, and the meter shows again.
		await page.locator( '#mizzey-received-password' ).fill( 'orangecat77' );
		await page.locator( '#mizzey-received-password-strength[data-level="fair"]' ).waitFor( { state: 'attached' } );
		const cleared = await page.evaluate( () => {
			const input = document.querySelector( '#mizzey-received-password' );
			const field = input.closest( '.mizzey-field' );
			return { invalid: input.getAttribute( 'aria-invalid' ), error: field.classList.contains( 'is-error' ) || field.classList.contains( 'mizzey-field--status' ), icon: !! field.querySelector( '.mizzey-field__status' ), message: ( document.querySelector( '#mizzey-received-password-message .mizzey-field__message-text' )?.textContent || '' ).trim(), meter: ! document.querySelector( '#mizzey-received-password-strength' ).hidden };
		} );
		// Both measured before either is asserted, so one run says both.
		assert.deepEqual( { room, cleared }, { room: { border: 'rgb(205, 41, 73)', end: '88px', status: null, mark: markAt( room ), text: [ 4, 20, ...wordsAt( room ) ], value: '', focus: true }, cleared: { invalid: 'false', error: false, icon: false, message: '', meter: true } }, label + ' finding 15: no alert icon in the field, Show alone, the sentence 4 under it with its 16 alert and the words at +20; finding 2: typing clears the error and the meter shows ' + JSON.stringify( { room, cleared } ) );
		await page.locator( '#mizzey-received-password' ).fill( '' );
		await tap( page.locator( '.mizzey-received__decline' ) );
		await page.locator( '[data-received-offer="declined"]' ).waitFor();
		// Round A finding 5, No thanks: the same white card (padding 16 on a phone), the title one line of 24, the sentence 4 under.
		const declined = await card( page, '[data-received-offer="declined"]' );
		const lines = await page.evaluate( () => {
			const r = ( s ) => document.querySelector( '[data-received-offer="declined"] ' + s ).getBoundingClientRect();
			return [ Math.round( r( '.mizzey-received__quiet-title' ).height ), Math.round( r( '.mizzey-received__quiet-text' ).top - r( '.mizzey-received__quiet-title' ).bottom ) ];
		} );
		if ( 'en' !== c.lang ) lines[ 0 ] = 24;
		assert.deepEqual( [ declined.slice( 3 ), lines ], [ [ phone ? '16px' : '24px', '20px', 'rgb(255, 255, 255)', true ], [ 24, 4 ] ], label + ' finding 5: No thanks answered in its card ' + JSON.stringify( [ declined, lines ] ) );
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
		await ended( page, c, label );
		await other( page, c, label );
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
	// Round A findings 6, 14 and 15 (C1-Order-Confirmed, opened): the card 24 in (16 on a phone), the email's label on one
	// line, Show's end 17 from the field's edge (16 and the border), and No thanks with no underline.
	const open = await page.evaluate( () => {
		const rtl = 'rtl' === document.documentElement.dir;
		const input = document.querySelector( '#mizzey-received-password' ).getBoundingClientRect();
		const show = document.querySelector( '[data-received-offer-form] [data-mizzey-auth-show]' ).getBoundingClientRect();
		return {
			padding: getComputedStyle( document.querySelector( '.mizzey-received__offer.is-open' ) ).paddingTop,
			label: ( ( dt ) => { const r = document.createRange(); r.selectNodeContents( dt ); return 1 === new Set( [ ...r.getClientRects() ].map( ( x ) => Math.round( x.top ) ) ).size; } )( document.querySelector( '.mizzey-received__offer-rows dt' ) ),
			show: Math.round( rtl ? show.left - input.left : input.right - show.right ),
			decline: getComputedStyle( document.querySelector( '.mizzey-received__decline' ) ).textDecorationLine,
		};
	} );
	assert.deepEqual( open, { padding: phone ? '16px' : '24px', label: true, show: 17, decline: 'none' }, label + ' the opened offer: padding, the email label on one line, Show 17 from the end, No thanks plain ' + JSON.stringify( open ) );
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
				under: Math.round( first.top - document.querySelector( '#mizzey-received-password' ).getBoundingClientRect().bottom ),
			};
		} );
		assert.equal( m.on, on, label + ' ' + level + ' lights ' + on );
		assert.equal( m.colour, colour, label + ' ' + level + ' segments ' + m.colour );
		assert.equal( m.word, colour, label + ' ' + level + ' word ' + m.word );
		assert.equal( m.helper, false, label + ' the meter takes the helper\'s place' );
		assert.equal( m.h, 6, label + ' segments 6 high' );
		assert.equal( m.under, 8, label + ' finding 7: the meter 8 under the input' );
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
		return { make: [ Math.round( make.width ), Math.round( make.height ) ], no: [ Math.round( no.width ), Math.round( no.height ) ], row: Math.abs( Math.round( make.top - no.top ) ), gap: Math.round( document.documentElement.dir === 'rtl' ? make.left - no.right : no.left - make.right ), under: Math.round( no.top - make.bottom ) };
	} );
	// Finding 6: on a phone the two stand stacked, the column's width (326), 8 apart; from 1024 in one row, 8 apart.
	if ( phone ) assert.deepEqual( [ actions.make, actions.no, actions.under ], [ [ 326, 52 ], [ 326, 52 ], 8 ], label + ' finding 6: Create account over No thanks, 326 x 52, 8 apart ' + JSON.stringify( actions ) );
	else assert.deepEqual( [ actions.make[ 1 ], actions.no[ 1 ], actions.row, actions.gap ], [ 52, 52, 0, 8 ], label + ' Create account and No thanks in one row, 52 high, 8 apart ' + JSON.stringify( actions ) );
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
			quiet: [ 'backgroundColor', 'color', 'boxShadow' ].map( ( k ) => getComputedStyle( q( '.mizzey-received__disc' ) )[ k ] ),
		};
	} );
	console.log( label, 'pending', JSON.stringify( m ) );
	// Fix 13 (C1-Order-Confirmed, pending and on hold): the quiet disc is Indigo 50 with the Indigo mark and no ring or glow.
	assert.deepEqual( m.quiet, [ 'rgb(238, 241, 250)', 'rgb(38, 59, 115)', 'none' ], label + ' pending: the quiet disc ' + m.quiet );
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
		return {
			frame: q( '[data-received]' ).dataset.received,
			title: [ Math.round( parseFloat( t.fontSize ) ), Math.round( parseFloat( t.lineHeight ) ), t.fontWeight ],
			text: getComputedStyle( q( '.mizzey-received__gate p' ) ).color,
			button: Math.round( r( '.mizzey-received__gate button[type="submit"]' ).top - r( '#mizzey-received-email' ).bottom ),
			message: Math.round( r( '.mizzey-received__gate .mizzey-field__message' ).height ),
			show: getComputedStyle( q( '.mizzey-received__gate button[type="submit"]' ) ).boxShadow,
			link: getComputedStyle( q( '.mizzey-received__gate .mizzey-received__link' ) ).textDecorationLine,
			pad: [ getComputedStyle( q( '.mizzey-received__page' ) ).paddingTop, getComputedStyle( q( '.mizzey-received__page' ) ).paddingBottom ],
		};
	} );
	console.log( label, 'gate', JSON.stringify( m ) );
	const phone = c.width === 390;
	const box = await card( page, '.mizzey-received__card' );
	const glow = ( await shadows( page ) )[ 'elevation-glow-primary' ];
	assert.equal( m.frame, 'verify', label + ' the gate' );
	assert.deepEqual( { box, title: c.lang === 'en' ? m.title : null, show: m.show }, { box: gateCard( phone ), title: c.lang === 'en' ? gateTitle( phone ) : null, show: glow }, label + ' finding 4: the gate\'s card, its heading, Show order with its glow ' + JSON.stringify( { box, m } ) );
	assert.equal( m.text, 'rgb(30, 30, 30)', label + ' gate sentence in Ink' );
	// The field keeps its empty sentence row (4 + the row + 16), so an error never moves Show order: 40 in English as drawn;
	// the Arabic row is the checkout's Arabic sentence line (no Arabic gate is drawn).
	assert.equal( m.button, 4 + m.message + 16, label + ' the sentence row is kept under the input' );
	if ( c.lang === 'en' ) assert.equal( m.button, 40, label + ' Show order 40 under the input' );
	assert.equal( m.link, 'underline', label + ' Sign in instead underlined' );
	// Fix 12: the gate's main as drawn, 56 0 from 1024 and 32 16 40 on a phone.
	assert.deepEqual( m.pad, phone ? [ '32px', '40px' ] : [ '56px', '56px' ], label + ' fix 12 the gate page padding ' + m.pad );
	// Round A finding 2: another email is said under the field (13/20 with its 16 alert), the field marked red with its 24
	// alert, the typed email kept and the focus on the field. Two tries of the five: Chromium 390 English, WebKit 1440 Arabic.
	if ( ( c.engine === 'chromium' && phone && c.lang === 'en' ) || ( c.engine === 'webkit' && ! phone && c.lang === 'ar' ) ) {
		await page.locator( '#mizzey-received-email' ).fill( 'someone@example.invalid' );
		await page.locator( '.mizzey-received__gate button[type="submit"]' ).click();
		await page.locator( '#mizzey-received-email[aria-invalid="true"]' ).waitFor( { state: 'attached' } );
		const wrong = await messageOf( page, 'mizzey-received-email' );
		assert.deepEqual( wrong, { ...wrongEmail( 'someone@example.invalid', c, wrong ) }, label + ' finding 2: another email said under the field ' + JSON.stringify( wrong ) );
		if ( phone ) await noRing( page );
	}
	// N-7: the gate passed with script is the order's first full view here, and its purchase reaches the data layer once.
	if ( c.width !== 1440 || c.engine !== 'chromium' ) return;
	// C1-Notices: Mizzey out of reach says so under Show order, keeps the email typed and loads nothing.
	await page.locator( '#mizzey-received-email' ).fill( c.email );
	await page.context().setOffline( true );
	await page.locator( '.mizzey-received__gate button[type="submit"]' ).click();
	const offline = page.locator( '.mizzey-received__offline' );
	await offline.filter( { hasText: /./ } ).waitFor( { state: 'visible' } );
	const said = await page.evaluate( () => [ document.querySelector( '.mizzey-received__offline' ).textContent, document.querySelector( '#mizzey-received-email' ).value, document.querySelector( '.mizzey-received__gate' ).hasAttribute( 'aria-busy' ) ] );
	// Fix 10: the checkout's drawn offline line (the crossed-out signal in the danger colour, 13/20 ink), not plain text.
	const drawn = await page.evaluate( () => {
		const line = document.querySelector( '.mizzey-received__offline' );
		const css = getComputedStyle( line );
		const button = line.closest( '.mizzey-received__gate' ).querySelector( 'button[type="submit"]' ).getBoundingClientRect();
		return [ line.classList.contains( 'mizzey-offline' ), css.fontSize, Math.round( parseFloat( css.lineHeight ) ) + 'px', getComputedStyle( line.querySelector( 'svg' ) ?? line ).stroke, Math.round( line.getBoundingClientRect().top - button.bottom ) ];
	} );
	assert.deepEqual( drawn, [ true, ...( c.lang === 'ar' ? [ '14px', '24px' ] : [ '13px', '20px' ] ), 'rgb(205, 41, 73)', 12 ], label + ' offline: the drawn offline line, 12 under the button ' + drawn );
	await page.context().setOffline( false );
	const sentence = c.lang === 'en' ? 'We could not reach Mizzey. Check your connection and try again.' : await offline.getAttribute( 'data-received-offline' );
	assert.ok( sentence, label + ' offline: the sentence is carried' );
	assert.deepEqual( said, [ sentence, c.email, false ], label + ' offline: said under the button, the email kept ' + said );
	await page.locator( '.mizzey-received__gate button[type="submit"]' ).click();
	await page.locator( '[data-received="confirmed"]' ).waitFor( { state: 'visible' } );
	const bought = await page.evaluate( ( id ) => ( window.dataLayer || [] ).filter( ( e ) => e.event === 'purchase' && e.ecommerce && String( e.ecommerce.transaction_id ) === String( id ) ).length, c.gate_id );
	assert.equal( bought, 1, label + ' the purchase pushed once after the gate' );
	// Round A finding 5, created (C1-Order-Confirmed): the white card, radius 20, padding 24, the card elevation; the 32
	// success tile (radius 12) with its 20 tick, the words 12 after it, the sentence 4 under the title, the link 16 under.
	await page.waitForTimeout( 3200 );
	await page.locator( '[data-received-open]' ).click();
	await page.locator( '#mizzey-received-password' ).fill( 'blue-river-42-T167' );
	await page.locator( '[data-received-offer-form] .mizzey-received__offer-actions .mizzey-button' ).click();
	await page.locator( '[data-received-offer="done"]' ).waitFor();
	const made = await card( page, '[data-received-offer="done"]' );
	const done = await page.evaluate( () => {
		const q = ( s ) => document.querySelector( '[data-received-offer="done"] ' + s );
		const r = ( s ) => q( s ).getBoundingClientRect();
		const tile = q( '.mizzey-received__ending-tile' );
		const t = tile.getBoundingClientRect();
		const tick = q( '.mizzey-received__ending-tile svg' ).getBoundingClientRect();
		const rtl = 'rtl' === document.documentElement.dir;
		return {
			tile: [ Math.round( t.width ), Math.round( t.height ), getComputedStyle( tile ).backgroundColor, getComputedStyle( tile ).borderTopLeftRadius, Math.round( tick.width ), getComputedStyle( q( '.mizzey-received__ending-tile svg' ) ).color ],
			after: Math.round( rtl ? t.left - r( '.mizzey-received__quiet-title' ).right : r( '.mizzey-received__quiet-title' ).left - t.right ),
			title: Math.round( r( '.mizzey-received__quiet-title' ).height ),
			gaps: [ r( '.mizzey-received__quiet-text' ).top - r( '.mizzey-received__quiet-title' ).bottom, r( '.mizzey-received__link' ).top - r( '.mizzey-received__quiet-text' ).bottom ].map( Math.round ),
		};
	} );
	if ( 'en' !== c.lang ) done.title = 28;
	assert.deepEqual( { box: made.slice( 2 ), ...done }, { box: [ 720, '24px', '20px', 'rgb(255, 255, 255)', true ], tile: [ 32, 32, 'rgb(230, 243, 235)', '12px', 20, 'rgb(36, 123, 71)' ], after: 12, title: 28, gaps: [ 4, 16 ] }, label + ' finding 5: the account made, as drawn ' + JSON.stringify( { made, done } ) );
}

// Round A finding 2, at the limit (FR-014; the five tries spent by the runs before): said under the field as another
// email is, the typed email kept and the focus on the field; Show order quiet (Mist fill, muted words, no glow).
async function limit( browser, c ) {
	const context = await browser.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } );
	await context.route( site.outside, ( route ) => route.abort() );
	const page = await context.newPage();
	page.setDefaultTimeout( 15000 );
	try {
		await page.goto( c.gate );
		for ( let i = 0; i < 3 && ! await page.locator( '[data-received-quiet]' ).count(); i++ ) {
			await page.locator( '#mizzey-received-email' ).fill( c.email );
			await page.locator( '.mizzey-received__gate button[type="submit"]' ).click();
			await page.locator( '[data-received-quiet], [data-received="confirmed"]' ).first().waitFor( { state: 'attached' } );
		}
		const m = await messageOf( page, 'mizzey-received-email' );
		const show = await page.evaluate( () => {
			const s = getComputedStyle( document.querySelector( '.mizzey-received__gate button[type="submit"]' ) );
			return [ s.backgroundColor, s.color, s.boxShadow ];
		} );
		assert.deepEqual( { m, show }, { m: wrongEmail( c.email, c, m ), show: [ 'rgb(238, 241, 250)', 'rgb(91, 100, 128)', 'none' ] }, 'finding 2 at the limit: said under the field, the email kept, Show order quiet ' + JSON.stringify( { m, show } ) );
		console.log( 'the gate at the limit as drawn' );
	} finally {
		await context.close();
	}
}

// N-2: the gate passed in place on an unpaid card order answers with the card return page, once: one post, no second.
async function unpaid( browser, c ) {
	const context = await browser.newContext( { viewport: { width: c.width, height: 900 } } );
	await context.route( site.outside, ( route ) => route.abort() );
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
	await context.route( site.outside, ( route ) => route.abort() );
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
	await context.route( site.outside, ( route ) => route.abort() );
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
			if ( engine === 'webkit' ) await limit( browser, plan.cases.find( ( x ) => x.engine === 'webkit' && x.lang === 'en' && x.width === 390 ) );
		} finally {
			await browser.close();
		}
	}
	say( passed + ' combinations passed' );
} )().catch( fail );
