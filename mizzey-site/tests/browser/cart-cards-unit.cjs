/**
 * Database-free checks of the cart on white cards (C1-Cart-Cards), the one-column layout under 1024: free delivery, the
 * items, and the code with the totals each stand on a card of their own, 12 apart, and the empty cart on one. A line's
 * limit words and links take the card's width under the picture, and the stepper goes under a price it does not fit
 * beside. Measured against the board's numbers at 390, 360 and 320 (and 430 and 768) in English and Arabic, with the
 * theme's own CSS and fonts. From 1024 the cart has no cards: its numbers there are pinned as they were before them.
 * The markup is the shape mizzey-theme/inc/cart-page.php renders; no script runs, so this is the no-script page too.
 * Served by Playwright's request routing on a made-up address, so no site is touched.
 *
 * MIZZEY_CART_BASE=<an older cart-only.css> also compares every box and every computed style from 1024 with that file.
 * MIZZEY_CART_SHOTS=<a folder> saves a picture of each state.
 * Run: node mizzey-site/tests/browser/cart-cards-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const SHEETS = [ 'fonts', 'tokens', 'base', 'components', 'mini-cart', 'cart-page', 'cart-only' ];
const BASE = process.env.MIZZEY_CART_BASE || '';
const SHOTS = process.env.MIZZEY_CART_SHOTS || '';
const TYPES = { '.css': 'text/css', '.woff2': 'font/woff2' };
const PICTURE = 'data:image/svg+xml,' + encodeURIComponent( '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="#263b73"/></svg>' );
const ICON = '<svg class="mizzey-icon" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor"/></svg>';

const WORDS = {
	en: {
		title: 'Your cart', count: '4 items', clear: 'Remove all', links: [ 'Remove', 'Save for later', 'Move to wishlist' ], limit: 'You have reached the limit for this item',
		each: ( n ) => money( 'en', n ) + ' each', uncounted: 'Not counted in your total', out: 'This item is out of stock. Remove it or move it to your wishlist.',
		error: 'We could not change the quantity. Please try again.', back: 'Continue shopping', summary: 'Order summary', code: 'Have a code?', sub: 'Subtotal', delivery: 'Delivery', later: 'Calculated at checkout', total: 'Total', before: 'Total before delivery', applied: 'Code applied', comma: ', ',
		checkout: 'Checkout', saved: 'Saved for later', free: 'You have free delivery', empty: 'Your cart is empty', waiting: 'Add something you like and it will wait for you here.', start: 'Start shopping',
		names: [ 'MySweetSmile Toothpaste with Strawberry Flavour', 'Bulletproof Brain Octane MCT Oil, 3 oz', 'Demita Electric Toothbrush for Teeth', 'Peach Perfect Creatine Monohydrate Powder with Collagen and BCAAs, Unflavoured, for Women, 24 Ounces, 60 Servings, Pack of 2' ],
		options: [ '72 strips', '0.65 oz stick', 'Colour: White', '24 oz, Unflavoured' ],
	},
	ar: {
		title: 'سلتك', count: '4 منتجات', clear: 'إزالة الكل', links: [ 'إزالة', 'احفظ لوقت لاحق', 'انقل إلى المفضلة' ], limit: 'وصلت إلى الحد المتاح من هذا المنتج',
		each: ( n ) => money( 'ar', n ) + ' للقطعة', uncounted: 'غير محسوب في الإجمالي', out: 'هذا المنتج غير متوفر. أزله أو انقله إلى المفضلة.',
		error: 'لم نتمكن من تغيير الكمية. حاول مرة أخرى.', back: 'متابعة التسوق', summary: 'ملخص الطلب', code: 'هل لديك كود؟', sub: 'المجموع الفرعي', delivery: 'التوصيل', later: 'يُحسب عند إتمام الشراء', total: 'الإجمالي', before: 'الإجمالي قبل التوصيل', applied: 'تم تطبيق الكود', comma: '، ',
		checkout: 'إتمام الشراء', saved: 'محفوظ لوقت لاحق', free: 'لديك توصيل مجاني', empty: 'سلتك فارغة', waiting: 'أضف شيئًا يعجبك وسينتظرك هنا.', start: 'ابدأ التسوق',
		names: [ 'MySweetSmile معجون أسنان بنكهة الفراولة', 'Bulletproof زيت MCT برين أوكتين، 3 أونصات', 'Demita فرشاة أسنان كهربائية', 'Peach Perfect مسحوق كرياتين مونوهيدرات مع الكولاجين والأحماض الأمينية، بدون نكهة، للنساء، 24 أونصة، 60 حصة، عبوتان' ],
		options: [ '72 شريحة', '0.65 أونصة', 'اللون: أبيض', '24 أونصة، بدون نكهة' ],
	},
};
const money = ( lang, n ) => 'ar' === lang ? `<span class="mizzey-cart__money"><bdi><span dir="ltr">${ n }</span>&nbsp;ج.م</bdi></span>` : `<bdi dir="ltr" class="mizzey-cart__money">EGP&nbsp;${ n }</bdi>`;

const stepper = ( qty, off ) => `<span class="mizzey-stepper mizzey-cart__stepper" role="group" aria-label="Quantity"><button type="submit" class="mizzey-stepper__button mizzey-cart__less"${ qty <= 1 ? ' disabled' : '' }>${ ICON }</button>
<span class="mizzey-stepper__value" dir="ltr"><span class="mizzey-cart__qty">${ qty }</span></span><button type="submit" class="mizzey-stepper__button mizzey-cart__more"${ off ? ' disabled' : '' }>${ ICON }</button></span>`;
const says = ( kind, text ) => `<p class="mizzey-cart__says mizzey-cart__says--${ kind }">${ 'limit' === kind ? '' : ICON }<span>${ text }</span></p>`;
/** One line: { key, n: which words, price, each, was, qty, state }. */
const line = ( lang, { key, n, price, each, was, qty = 1, state = '' } ) => {
	const w = WORDS[ lang ];
	const under = ( each ? `<span class="mizzey-cart__each">${ w.each( each ) }</span>` : '' ) + ( was ? `<s class="mizzey-cart__was">${ money( lang, was ) }</s>` : '' );
	return `<li class="mizzey-cart__line${ state ? ' mizzey-cart__line--' + state : '' }" data-key="${ key }"><a class="mizzey-cart__tile" href="#" tabindex="-1" aria-hidden="true"><img class="mizzey-cart__image" src="${ PICTURE }" alt=""></a>`
		+ `<div class="mizzey-cart__main"><a class="mizzey-cart__name" href="#">${ w.names[ n ] }</a><p class="mizzey-cart__options">${ w.options[ n ] }</p>`
		+ `<div class="mizzey-cart__row"><div class="mizzey-cart__prices"><span class="mizzey-cart__price">${ money( lang, price ) }</span>${ under }</div>${ 'out' === state ? `<span class="mizzey-cart__uncounted">${ w.uncounted }</span>` : stepper( qty, 'limit' === state ) }</div>`
		+ ( state ? says( state, w[ state ] ) : '' )
		+ `<div class="mizzey-cart__links"><a class="mizzey-cart__link" href="#">${ w.links[ 0 ] }</a><button class="mizzey-cart__link mizzey-cart__save" type="submit">${ w.links[ 1 ] }</button><button class="mizzey-cart__link mizzey-cart__move" type="submit">${ w.links[ 2 ] }</button></div></div></li>`;
};
const delivery = ( lang, where ) => `<div class="mizzey-minicart__delivery mizzey-cart__delivery mizzey-cart__delivery--${ where } is-reached" style="--mizzey-minicart-fill:1"><span class="mizzey-minicart__delivery-text"><span class="mizzey-minicart__delivery-tick">${ ICON }</span><span>${ WORDS[ lang ].free }</span></span>
<span class="mizzey-minicart__track" role="img" aria-label="Free delivery reached"><span class="mizzey-minicart__rail"></span><span class="mizzey-minicart__fill"></span><span class="mizzey-minicart__tick">${ ICON }</span></span></div>`;
const saved = ( lang ) => `<details class="mizzey-saved" id="saved"><summary class="mizzey-saved__summary"><h2 class="mizzey-saved__title">${ WORDS[ lang ].saved } <span class="mizzey-saved__count">(3)</span></h2></summary></details>`;
const LINES = [
	{ key: 'a1', n: 0, price: '1,750', each: '350', qty: 5, state: 'limit' },
	{ key: 'a2', n: 1, price: '1,400', was: '1,630' },
	{ key: 'a3', n: 2, price: '2,980' },
	{ key: 'a4', n: 3, price: '10,390' },
	{ key: 'a5', n: 1, price: '1,400', state: 'out' },
];
const notice = '<div class="mizzey-cart__notices"><div class="mizzey-notice mizzey-notice--warning mizzey-cart__notice mizzey-cart__notice--grouped" role="status"><span class="mizzey-notice__icon">' + ICON + '</span><div class="mizzey-notice__text"><p class="mizzey-cart__attention-title">Some items in your cart need your attention.</p></div></div></div>';

/** A code in use, as mizzey-theme/inc/cart-page.php renders it: its name, and what it takes off. */
const applied = ( lang, name, saves ) => `<div class="mizzey-cart__code mizzey-cart__code--applied"><div class="mizzey-cart__code-row"><span class="mizzey-cart__code-label">${ WORDS[ lang ].applied }</span><span class="mizzey-cart__code-chip" tabindex="-1" data-code="${ name }"><span class="mizzey-cart__code-text" title="${ name }"><bdi dir="ltr">${ name }</bdi>${ saves ? WORDS[ lang ].comma + money( lang, '\u2212' + saves ).replace( 'EGP&nbsp;\u2212', '\u2212EGP&nbsp;' ) : '' }</span><a class="mizzey-cart__code-remove" href="#">${ ICON.replaceAll( '"20"', '"16"' ) }</a></span></div></div>`;

const full = ( lang, grouped, { lines = LINES, code = '', total = WORDS[ lang ].total, amount = '16,520' } = {} ) => {
	const w = WORDS[ lang ];
	const sum = ( label, value, more = '' ) => `<div class="mizzey-cart__sum${ more }"><dt>${ label }</dt><dd>${ value }</dd></div>`;
	return `<div class="mizzey-cart"><div class="mizzey-cart__head"><h1 class="mizzey-cart__title" tabindex="-1">${ w.title }</h1><span class="mizzey-cart__count">${ w.count }</span><button class="mizzey-cart__link mizzey-cart__clear">${ w.clear }</button></div>
<div class="mizzey-cart__grid">${ grouped ? notice : '' }${ delivery( lang, 'top' ) }<section class="mizzey-cart__lines"><form class="mizzey-cart__form" id="mizzey-cart-form"><ul class="mizzey-cart__list" role="list">${ lines.map( ( one ) => line( lang, one ) ).join( '' ) }</ul><input type="hidden" name="update_cart" value="1"></form>
<form id="mizzey-save-a1" hidden></form><div class="mizzey-cart__toasts-spot"></div><a class="mizzey-cart__continue" href="#">${ ICON }<span>${ w.back }</span></a></section>
<aside class="mizzey-cart__summary"><h2 class="mizzey-cart__summary-title">${ w.summary }</h2>${ delivery( lang, 'summary' ) }${ code || `<div class="mizzey-cart__code"><button type="button" class="mizzey-cart__code-toggle"><span>${ w.code }</span>${ ICON }</button></div>` }
<dl class="mizzey-cart__sums">${ sum( w.sub, money( lang, '16,520' ) ) }${ sum( w.delivery, w.later ) }${ sum( total, money( lang, amount ), ' mizzey-cart__sum--total' ) }</dl><a href="#" class="mizzey-button mizzey-button--primary mizzey-button--large mizzey-button--block mizzey-cart__checkout"><span class="mizzey-button__label">${ w.checkout }</span></a></aside>
${ saved( lang ) }</div><div class="mizzey-cart-bar"><span class="mizzey-cart-bar__sum"><span class="mizzey-cart-bar__label">${ w.total }</span><span class="mizzey-cart-bar__amount">${ money( lang, '16,520' ) }</span></span><a href="#" class="mizzey-button mizzey-button--primary mizzey-button--regular mizzey-cart-bar__checkout"><span class="mizzey-button__label">${ w.checkout }</span></a></div></div>`;
};
const empty = ( lang, withSaved ) => {
	const w = WORDS[ lang ];
	return `<div class="mizzey-cart mizzey-cart--empty"><div class="mizzey-empty mizzey-cart__empty"><span class="mizzey-empty__disc" aria-hidden="true">${ ICON }</span><h1 class="mizzey-empty__title mizzey-cart__empty-title" tabindex="-1">${ w.empty }</h1><p class="mizzey-empty__text mizzey-cart__empty-text">${ w.waiting }</p>
<a href="#" class="mizzey-button mizzey-button--primary mizzey-button--large mizzey-cart__start"><span class="mizzey-button__label">${ w.start }</span></a></div>${ withSaved ? saved( lang ) : '' }<div class="mizzey-cart__toasts-spot"></div><section class="mizzey-products" data-cart-rail="popular"><h2 class="mizzey-products__heading">Popular now</h2></section></div>`;
};
/** Inter and Tajawal: WordPress prints their faces from theme.json, so the page here does the same. */
const FACES = JSON.parse( fs.readFileSync( path.join( THEME, 'theme.json' ), 'utf8' ) ).settings.typography.fontFamilies
	.flatMap( ( family ) => family.fontFace || [] )
	.map( ( face ) => `@font-face{font-family:${ face.fontFamily };font-weight:${ face.fontWeight };font-style:normal;src:url("${ [ face.src ].flat()[ 0 ].replace( 'file:.', '' ) }")${ face.unicodeRange ? ';unicode-range:' + face.unicodeRange : '' }}` )
	.join( '' );
const PAGE = ( lang, body ) => `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><meta charset="utf-8">${ SHEETS.map( ( name ) => `<link rel="stylesheet" href="/assets/css/${ name }.css">` ).join( '' ) }<style>${ FACES }body{margin:0;font-family:var(--mizzey-font-family-latin)}html[lang=ar] body{font-family:var(--mizzey-font-family-arabic,Tajawal)}</style></head><body class="mizzey-cart-page">${ body }</body></html>`;

/** The cart from 1024 before the cards came: x, y, width and height of each block, rounded. */
const WIDE = JSON.parse( fs.readFileSync( path.join( __dirname, 'cart-cards-wide.json' ), 'utf8' ) );
const BLOCKS = [ '.mizzey-cart__form', '[data-key=a1]', '[data-key=a1] .mizzey-cart__main', '[data-key=a1] .mizzey-stepper', '[data-key=a1] .mizzey-cart__says', '[data-key=a1] .mizzey-cart__links', '[data-key=a4]', '[data-key=a4] .mizzey-stepper', '[data-key=a5]', '.mizzey-cart__continue', '.mizzey-cart__summary', '.mizzey-cart__delivery--summary', '.mizzey-cart__code', '.mizzey-cart__sums', '.mizzey-cart__checkout', '.mizzey-saved' ];
const EMPTY_BLOCKS = [ '.mizzey-cart__empty', '.mizzey-empty__disc', '.mizzey-cart__empty-title', '.mizzey-cart__start', '.mizzey-saved', '.mizzey-products' ];

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const browser = await loaded.pw.chromium.launch( loaded.launch );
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
	const open = async ( width, lang, body, { base = '' } = {} ) => {
		const page = await browser.newPage( { viewport: { width, height: 900 }, reducedMotion: 'reduce' } );
		await page.route( ORIGIN + '/**', ( route ) => {
			const name = new URL( route.request().url() ).pathname;
			if ( base && name.endsWith( '/cart-only.css' ) ) {
				return route.fulfill( { status: 200, contentType: 'text/css', body: fs.readFileSync( base, 'utf8' ) } );
			}
			const file = path.join( THEME, name );
			return name.startsWith( '/assets/' ) && fs.existsSync( file )
				? route.fulfill( { status: 200, contentType: TYPES[ path.extname( file ) ] || 'application/octet-stream', body: fs.readFileSync( file ) } )
				: route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: PAGE( lang, body ) } );
		} );
		await page.goto( ORIGIN + '/cart/' );
		await page.evaluate( () => document.fonts.ready );
		return page;
	};
	const shot = async ( page, name ) => {
		if ( SHOTS ) {
			await page.screenshot( { path: path.join( SHOTS, name + '.png' ), fullPage: true } );
		}
	};
	/** A block's box from the page's reading start: start, end, top, bottom, width, height (rounded to a tenth). */
	const box = ( page, selector ) => page.$eval( selector, ( el ) => {
		const r = el.getBoundingClientRect();
		const w = document.documentElement.clientWidth;
		const rtl = 'rtl' === document.documentElement.dir;
		const n = ( v ) => Math.round( v * 10 ) / 10;
		return { start: n( rtl ? w - r.right : r.left ), end: n( rtl ? w - r.left : r.right ), top: n( r.top + scrollY ), bottom: n( r.bottom + scrollY ), width: n( r.width ), height: n( r.height ) };
	} );
	const css = ( page, selector, props ) => page.$eval( selector, ( el, list ) => Object.fromEntries( list.map( ( p ) => [ p, getComputedStyle( el ).getPropertyValue( p ) ] ) ), props );
	/** How many rows the words of an element stand on. */
	const rows = ( page, selector ) => page.$eval( selector, ( el ) => {
		const walk = document.createTreeWalker( el, NodeFilter.SHOW_TEXT );
		const range = document.createRange();
		const tops = [];
		while ( walk.nextNode() ) {
			range.selectNodeContents( walk.currentNode );
			tops.push( ...[ ...range.getClientRects() ].filter( ( r ) => r.width > 1 ).map( ( r ) => Math.round( r.bottom / 6 ) ) );
		}
		return new Set( tops ).size;
	} );
	/** The two gaps between the words of a line's links. */
	const between = async ( page, key ) => {
		const words = await page.$$eval( `[data-key=${ key }] .mizzey-cart__link`, ( links ) => links.map( ( el ) => {
			const range = document.createRange();
			range.selectNodeContents( el );
			const { left, right } = range.getBoundingClientRect();
			return { left, right };
		} ).sort( ( one, two ) => one.left - two.left ) );
		return [ words[ 1 ].left - words[ 0 ].right, words[ 2 ].left - words[ 1 ].right ];
	};
	/** The white card, 20 round, on elevation 1 (which holds the hairline ring). */
	const isCard = async ( page, selector, padding ) => {
		const token = await page.evaluate( () => {
			const probe = document.body.appendChild( document.createElement( 'i' ) );
			probe.style.boxShadow = 'var(--mizzey-elevation-1)';
			const is = getComputedStyle( probe ).boxShadow;
			probe.remove();
			return is;
		} );
		assert.deepEqual( await css( page, selector, [ 'background-color', 'border-top-left-radius', 'border-top-width', 'box-shadow', 'padding' ] ), { 'background-color': 'rgb(255, 255, 255)', 'border-top-left-radius': '20px', 'border-top-width': '0px', 'box-shadow': token, padding }, selector );
	};
	const near = ( actual, expected, what, slack = 0.6 ) => assert.ok( Math.abs( actual - expected ) <= slack, `${ what }: ${ actual }, drawn ${ expected }` );

	for ( const lang of [ 'en', 'ar' ] ) {
		for ( const width of [ 390, 360, 320, 430 ] ) {
			const at = ` (${ width } ${ lang.toUpperCase() })`;
			const page = await open( width, lang, full( lang, false ) );
			await shot( page, `cart-${ width }-${ lang }` );
			await check( 'three cards 16 from the edges and 12 apart: free delivery 8 under the title row, the items, the code and totals' + at, async () => {
				await isCard( page, '.mizzey-cart__delivery--top', '16px 16px 12px' );
				await isCard( page, '.mizzey-cart__form', '0px 16px' );
				await isCard( page, '.mizzey-cart__summary', '16px' );
				const head = await box( page, '.mizzey-cart__head' );
				const [ one, two, three ] = [ await box( page, '.mizzey-cart__delivery--top' ), await box( page, '.mizzey-cart__form' ), await box( page, '.mizzey-cart__summary' ) ];
				for ( const card of [ one, two, three ] ) {
					assert.deepEqual( [ card.start, card.width ], [ 16, width - 32 ] );
				}
				near( one.top - head.bottom, 8, 'title row to card 1' );
				near( two.top - one.bottom, 12, 'card 1 to card 2' );
				near( three.top - two.bottom, 12, 'card 2 to card 3' );
				near( ( await box( page, '.mizzey-saved' ) ).top - three.bottom, 32, 'card 3 to Saved for later' );
				assert.equal( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), true, 'the page is as wide as the screen' );
			} );
			await check( 'a line: 16 above and 4 under, the picture 72 and 16 round at the start, the words 12 after it to the card\'s inner edge' + at, async () => {
				for ( const key of [ 'a1', 'a2', 'a3', 'a4' ] ) {
					const own = await box( page, `[data-key=${ key }]` );
					const tile = await box( page, `[data-key=${ key }] .mizzey-cart__tile` );
					const name = await box( page, `[data-key=${ key }] .mizzey-cart__name` );
					const links = await box( page, `[data-key=${ key }] .mizzey-cart__links` );
					assert.deepEqual( [ own.start, own.width ], [ 32, width - 64 ] );
					assert.deepEqual( [ tile.start, tile.width, tile.height ], [ 32, 72, 72 ] );
					near( tile.top - own.top, 16, 'over the picture' );
					assert.deepEqual( [ name.start, name.end ], [ 116, width - 32 ] );
					assert.ok( name.height >= 44, 'the name is 44 high at least' );
					near( own.bottom - links.bottom, 5, 'under the links (4 and the hairline)' );
				}
				assert.equal( ( await css( page, '[data-key=a1] .mizzey-cart__tile', [ 'border-top-left-radius' ] ) )[ 'border-top-left-radius' ], '16px' );
				assert.equal( await page.$$eval( '.mizzey-cart__name', ( all ) => all.every( ( el ) => el.scrollWidth <= el.clientWidth + 1 && el.scrollHeight <= el.clientHeight + 1 ) ), true, 'no name is cut' );
			} );
			await check( 'a hairline between the lines only: none over the first, none under the last' + at, async () => {
				assert.deepEqual( await page.$$eval( '.mizzey-cart__line', ( all ) => all.map( ( el ) => [ getComputedStyle( el ).borderTopWidth, getComputedStyle( el ).borderBottomWidth ].join() ) ), [ '0px,1px', '0px,1px', '0px,1px', '0px,1px', '0px,0px' ] );
				assert.equal( ( await css( page, '.mizzey-cart__lines', [ 'border-top-width' ] ) )[ 'border-top-width' ], '0px' );
			} );
			await check( 'the links: one row from the picture\'s edge to the card\'s inner edge, spread, 8 apart at least, 44 high, 4 under the row' + at, async () => {
				for ( const key of [ 'a1', 'a2', 'a3', 'a4', 'a5' ] ) {
					const all = await page.$$( `[data-key=${ key }] .mizzey-cart__link` );
					assert.equal( all.length, 3 );
					const each = [];
					for ( const n of [ 1, 2, 3 ] ) {
						each.push( await box( page, `[data-key=${ key }] .mizzey-cart__link:nth-child(${ n })` ) );
					}
					assert.deepEqual( each.map( ( b ) => b.height ), [ 44, 44, 44 ] );
					assert.equal( new Set( each.map( ( b ) => b.top ) ).size, 1, 'one row' );
					near( each[ 0 ].start, 32, 'the first link' );
					near( each[ 2 ].end, width - 32, 'the last link' );
					// Between the words: the pressed fill of Save for later reaches past its own, over the gap.
					const [ a, b ] = await between( page, key );
					near( a, b, 'the same gap' );
					assert.ok( a >= 7.9, 'gap ' + a );
				}
				near( ( await box( page, '[data-key=a2] .mizzey-cart__links' ) ).top - ( await box( page, '[data-key=a2] .mizzey-cart__row' ) ).bottom, 4, 'over the links' );
			} );
			await check( 'the limit words: one row at the line\'s end across the card, 4 under the stepper and 4 over the links, Muted, the label type' + at, async () => {
				const words = await box( page, '[data-key=a1] .mizzey-cart__says' );
				near( words.end, width - 32, 'the end' );
				assert.equal( words.height, 'ar' === lang ? 24 : 20, 'the label\'s own row' );
				assert.equal( await rows( page, '[data-key=a1] .mizzey-cart__says' ), 1 );
				// (Under the prices where they are higher than the stepper: Arabic at 390, "each" on two rows.)
				near( words.top - Math.max( ( await box( page, '[data-key=a1] .mizzey-stepper' ) ).bottom, ( await box( page, '[data-key=a1] .mizzey-cart__prices' ) ).bottom ), 4, 'over the words' );
				near( ( await box( page, '[data-key=a1] .mizzey-cart__links' ) ).top - words.bottom, 4, 'under the words' );
				const type = await css( page, '[data-key=a1] .mizzey-cart__says', [ 'font-size', 'font-weight', 'color' ] );
				assert.deepEqual( type, { 'font-size': 'ar' === lang ? '14px' : '13px', 'font-weight': '500', color: 'rgb(91, 100, 128)' } );
			} );
			await check( 'the price is never broken; the 140 by 52 stepper stands beside it, or 8 under it at the line\'s end where they do not fit' + at, async () => {
				for ( const key of [ 'a1', 'a2', 'a3', 'a4' ] ) {
					const prices = await box( page, `[data-key=${ key }] .mizzey-cart__prices` );
					const own = await box( page, `[data-key=${ key }] .mizzey-stepper` );
					assert.equal( await rows( page, `[data-key=${ key }] .mizzey-cart__price` ), 1, 'the price is on one row' );
					assert.deepEqual( [ own.width, own.height ], [ 140, 52 ] );
					near( own.end, width - 32, 'the stepper\'s end' );
					const price = await page.$eval( `[data-key=${ key }] .mizzey-cart__price`, ( el ) => {
						const range = document.createRange();
						range.selectNodeContents( el );
						return range.getBoundingClientRect().width;
					} );
					if ( price + 12 + 140 <= width - 32 - 116 ) {
						// (Prices higher than the stepper start with it: it stays where it was as they grow.)
						near( prices.height > 52 ? own.top : ( own.top + own.bottom ) / 2, prices.height > 52 ? prices.top : ( prices.top + prices.bottom ) / 2, 'beside the price' );
					} else {
						near( own.top - prices.bottom, 8, 'under the price' );
					}
				}
				const under = async ( key ) => ( await box( page, `[data-key=${ key }] .mizzey-stepper` ) ).top >= ( await box( page, `[data-key=${ key }] .mizzey-cart__prices` ) ).bottom;
				assert.equal( await under( 'a4' ), width < ( 'ar' === lang ? 375 : 430 ), 'a price of 10,390' );
				assert.equal( await under( 'a2' ), width < 375, 'a price of 1,400' );
			} );
			await check( 'the code first, the totals 16 under it, rows 12 apart, 16 around; no title and no Checkout in the card' + at, async () => {
				const card = await box( page, '.mizzey-cart__summary' );
				const code = await box( page, '.mizzey-cart__code' );
				const sums = await box( page, '.mizzey-cart__sums' );
				assert.deepEqual( [ code.start, code.end, sums.start, sums.end ], [ 32, width - 32, 32, width - 32 ] );
				near( code.top - card.top, 16, 'over the code' );
				near( sums.top - code.bottom, 16, 'code to totals' );
				near( card.bottom - sums.bottom, 16, 'under the totals' );
				near( ( await box( page, '.mizzey-cart__sum:nth-child(2)' ) ).top - ( await box( page, '.mizzey-cart__sum:nth-child(1)' ) ).bottom, 12, 'rows' );
				assert.equal( await page.$eval( '.mizzey-cart__summary-title', ( el ) => el.offsetHeight ), 0 );
				assert.equal( await page.$eval( '.mizzey-cart__summary .mizzey-cart__checkout', ( el ) => el.offsetHeight ), 0 );
			} );
			await check( 'the plus at its limit keeps its rest look on the card' + at, async () => {
				assert.deepEqual( await css( page, '[data-key=a1] .mizzey-cart__more', [ 'background-color', 'color' ] ), { 'background-color': 'rgb(238, 241, 250)', color: 'rgb(123, 132, 160)' } );
			} );
			await page.evaluate( ( words ) => {
				const say = document.createElement( 'p' );
				say.className = 'mizzey-cart__error';
				say.innerHTML = '<svg width="20" height="20"></svg><span>' + words + '</span>';
				document.querySelector( '[data-key=a3] .mizzey-cart__links' ).before( say );
				document.querySelector( '[data-key=a5]' ).hidden = true;
			}, WORDS[ lang ].error );
			await check( 'a refused quantity is told beside the picture, over the links; a removed last line leaves no hairline behind' + at, async () => {
				const say = await box( page, '[data-key=a3] .mizzey-cart__error' );
				assert.deepEqual( [ say.start, say.end ], [ 116, width - 32 ] );
				near( ( await box( page, '[data-key=a3] .mizzey-cart__links' ) ).top - say.bottom, 4, 'under the error' );
				assert.equal( ( await css( page, '[data-key=a4]', [ 'border-bottom-width' ] ) )[ 'border-bottom-width' ], '0px' );
				near( ( await box( page, '.mizzey-cart__form' ) ).bottom - ( await box( page, '[data-key=a4]' ) ).bottom, 0, 'the card ends with the line' );
			} );
			await page.evaluate( () => [ 'a1', 'a2', 'a3' ].forEach( ( key ) => ( document.querySelector( `[data-key=${ key }]` ).hidden = true ) ) );
			await check( 'one line left: no hairline at all, whichever were removed' + at, async () => {
				assert.deepEqual( await css( page, '[data-key=a4]', [ 'border-top-width', 'border-bottom-width' ] ), { 'border-top-width': '0px', 'border-bottom-width': '0px' } );
			} );
			await check( 'the last line leaving: the emptied card is not drawn as a hairline' + at, async () => {
				await page.evaluate( () => ( document.querySelector( '[data-key=a4]' ).hidden = true ) );
				assert.equal( ( await css( page, '.mizzey-cart__form', [ 'box-shadow' ] ) )[ 'box-shadow' ], 'none' );
			} );
			await page.close();
		}

		const held = await open( 390, lang, full( lang, true ) );
		await check( 'the grouped notice stands on the ground, 12 over the items card (390 ' + lang.toUpperCase() + ')', async () => {
			near( ( await box( held, '.mizzey-cart__form' ) ).top - ( await box( held, '.mizzey-cart__notice--grouped' ) ).bottom, 12, 'notice to card 2' );
		} );
		await held.close();

		for ( const width of [ 390, 320, 768 ] ) {
			const at = ` (${ width } ${ lang.toUpperCase() })`;
			const side = 768 === width ? 32 : 16;
			for ( const withSaved of [ true, false ] ) {
				const page = await open( width, lang, empty( lang, withSaved ) );
				await shot( page, `empty-${ width }-${ lang }${ withSaved ? '-saved' : '' }` );
				await check( `the empty cart on one card: 16 over it, 24 above and under, 16 at the sides${ withSaved ? ', the saved list under it' : ', then the rail' }` + at, async () => {
					await isCard( page, '.mizzey-cart__empty', '24px 16px' );
					const card = await box( page, '.mizzey-cart__empty' );
					assert.deepEqual( [ card.top, card.start, card.width ], [ 16, side, width - side * 2 ] );
					const disc = await box( page, '.mizzey-empty__disc' );
					assert.deepEqual( [ disc.width, disc.height ], [ 96, 96 ] );
					near( disc.top - card.top, 24, 'over the disc' );
					near( card.bottom - ( await box( page, '.mizzey-cart__start' ) ).bottom, 24, 'under Start shopping' );
					if ( withSaved ) {
						near( ( await box( page, '.mizzey-saved' ) ).top - card.bottom, 768 === width ? 56 : 40, 'card to the saved list' );
					} else {
						near( ( await box( page, '.mizzey-products' ) ).top - card.bottom, 768 === width ? 72 : 40, 'card to the rail' );
					}
				} );
				await page.close();
			}
		}

		for ( const width of [ 390, 393, 430, 360, 320 ] ) {
			for ( const was of [ '', '1,900' ] ) {
				await check( `1 to 2 of a ${ was ? 'sale' : 'plain' } line: the plus stays under the finger, "each" is whole and clear of the stepper (${ width } ${ lang.toUpperCase() })`, async () => {
					const plus = [];
					for ( const two of [ false, true ] ) {
						const page = await open( width, lang, full( lang, false, { lines: [ { key: 'q', n: 2, price: two ? '3,300' : '1,650', each: two ? '1,650' : '', was: was && ( two ? '3,800' : was ), qty: two ? 2 : 1 } ] } ) );
						await shot( page, `each-${ width }-${ lang }${ was ? '-sale' : '' }-${ two ? 2 : 1 }` );
						plus.push( await box( page, '.mizzey-cart__more' ) );
						if ( two ) {
							const stepper = await box( page, '.mizzey-stepper' );
							const words = await page.$eval( '.mizzey-cart__each', ( el ) => {
								const range = document.createRange();
								range.selectNodeContents( el );
								const all = [ ...range.getClientRects() ];
								const rtl = 'rtl' === document.documentElement.dir;
								const w = document.documentElement.clientWidth;
								return { end: Math.max( ...all.map( ( r ) => rtl ? w - r.left : r.right ) ), top: Math.min( ...all.map( ( r ) => r.top ) ), bottom: Math.max( ...all.map( ( r ) => r.bottom ) ), cut: el.scrollWidth > el.clientWidth + 1 };
							} );
							assert.equal( words.cut, false, 'the words are whole' );
							assert.ok( words.end <= stepper.start - 8 || words.bottom <= stepper.top, `"each" ends at ${ words.end }, the stepper starts at ${ stepper.start }` );
							assert.equal( await rows( page, '.mizzey-cart__each .mizzey-cart__money' ), 1, 'its price is on one row' );
							near( ( await box( page, '.mizzey-cart__links' ) ).top - Math.max( stepper.bottom, ( await box( page, '.mizzey-cart__prices' ) ).bottom ), 4, 'over the links' );
						}
						await page.close();
					}
					near( plus[ 1 ].start, plus[ 0 ].start, 'the plus, along' );
					near( plus[ 1 ].top, plus[ 0 ].top, 'the plus, down', width < 375 ? ( 'ar' === lang ? 24 : 20 ) : 0.6 );
				} );
			}
		}

		for ( const width of [ 430, 390, 360, 320 ] ) {
			for ( const amount of [ '1,650', '16,520', '116,520' ] ) {
				const page = await open( width, lang, full( lang, false, { total: WORDS[ lang ].before, amount } ) );
				if ( '16,520' === amount ) {
					await shot( page, `total-${ width }-${ lang }` );
				}
				await check( `"Total before delivery" beside ${ amount }: the amount never breaks${ width < 360 ? '' : ', the row is one row' } (${ width } ${ lang.toUpperCase() })`, async () => {
					assert.equal( await rows( page, '.mizzey-cart__sum--total dd' ), 1, 'the amount' );
					assert.ok( ( await box( page, '.mizzey-cart__sum--total dd' ) ).end <= width - 32 + 0.6, 'inside the card' );
					assert.ok( width < 360 || await rows( page, '.mizzey-cart__sum--total dt' ) === 1, 'the label is on one row' );
				} );
				await page.close();
			}
			for ( const [ name, saves ] of [ [ 'SAVE10', '165' ], [ 'WELCOME2026', '1,650' ], [ 'SAVE10', '116,520' ], [ 'WELCOME2026', '116,520' ], [ 'A-CODE-LONGER-THAN-ANY-PHONE-IS-WIDE', '116,520' ], [ 'WELCOME2026', '' ] ] ) {
				const page = await open( width, lang, full( lang, false, { code: applied( lang, name, saves ) } ) );
				await shot( page, `code-${ width }-${ lang }-${ name.slice( 0, 7 ) }-${ saves.length }` );
				await check( `the chip of ${ name }${ saves ? ', which saves ' + saves : '' }: the saving is never cut, nor a code of 11 letters (${ width } ${ lang.toUpperCase() })`, async () => {
					const seen = await page.$eval( '.mizzey-cart__code-text', ( el ) => {
						// What each part's words take, and what is left of it inside everything that cuts it.
						const parts = [ ...el.children ].map( ( part ) => {
							const range = document.createRange();
							range.selectNodeContents( part );
							const r = range.getBoundingClientRect();
							const [ a, b ] = [ part, el ].map( ( one ) => one.getBoundingClientRect() );
							const inside = 'inline' === getComputedStyle( part ).display ? [ b ] : [ a, b ];
							return { whole: r.width, shown: Math.min( r.right, ...inside.map( ( one ) => one.right ) ) - Math.max( r.left, ...inside.map( ( one ) => one.left ) ) };
						} );
						return { parts, cut: el.scrollWidth > el.clientWidth };
					} );
					const chip = await box( page, '.mizzey-cart__code-chip' );
					const label = await box( page, '.mizzey-cart__code-label' );
					const own = await box( page, '.mizzey-cart__code' );
					assert.equal( seen.cut, false, 'the chip cuts its words' );
					if ( saves ) {
						near( seen.parts[ 1 ].shown, seen.parts[ 1 ].whole, 'the saving' );
					}
					if ( name.length <= 11 ) {
						near( seen.parts[ 0 ].shown, seen.parts[ 0 ].whole, 'the code' );
					}
					assert.ok( chip.start >= own.start - 0.6 && chip.end <= own.end + 0.6, 'the chip is inside the card' );
					assert.equal( await rows( page, '.mizzey-cart__code-label' ), 1, 'the label is on one row' );
					assert.ok( chip.start >= label.end + 7.4 || chip.top >= label.bottom + 7.4, 'the label is clear of the chip' );
				} );
				await page.close();
			}
		}

		const tablet = await open( 768, lang, full( lang, false ) );
		await shot( tablet, `cart-768-${ lang }` );
		await check( 'at 768 the items and the summary stand on cards 32 from the edges; the picture 96, the links from its edge (' + lang.toUpperCase() + ')', async () => {
			await isCard( tablet, '.mizzey-cart__form', '0px 16px' );
			await isCard( tablet, '.mizzey-cart__summary', '16px' );
			const card = await box( tablet, '.mizzey-cart__form' );
			assert.deepEqual( [ card.start, card.width ], [ 32, 704 ] );
			assert.equal( ( await css( tablet, '.mizzey-cart__lines', [ 'border-top-width' ] ) )[ 'border-top-width' ], '0px' );
			const tile = await box( tablet, '[data-key=a2] .mizzey-cart__tile' );
			assert.deepEqual( [ tile.start, tile.width ], [ 48, 96 ] );
			assert.equal( ( await box( tablet, '[data-key=a2] .mizzey-cart__name' ) ).start, 160 );
			const links = await box( tablet, '[data-key=a2] .mizzey-cart__links' );
			assert.deepEqual( [ links.start, links.end ], [ 48, 720 ] );
			near( ( await box( tablet, '[data-key=a2] .mizzey-cart__link' ) ).start, 48, 'the first link' );
			( await between( tablet, 'a2' ) ).forEach( ( gap ) => near( gap, 16, 'the links stand together' ) );
			near( ( await box( tablet, '.mizzey-cart__summary' ) ).top - ( await box( tablet, '.mizzey-cart__continue' ) ).bottom, 12, 'Continue shopping to card 3' );
			assert.equal( await tablet.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), true );
		} );
		await tablet.close();

		for ( const width of [ 1024, 1440 ] ) {
			const at = `${ width } ${ lang.toUpperCase() }`;
			for ( const [ state, body, blocks ] of [ [ 'cart', full( lang, false ), BLOCKS ], [ 'grouped', full( lang, true ), BLOCKS ], [ 'empty', empty( lang, true ), EMPTY_BLOCKS ] ] ) {
				const page = await open( width, lang, body );
				const now = {};
				for ( const one of blocks ) {
					const b = await box( page, one );
					now[ one ] = [ b.start, b.top, b.width, b.height ].map( Math.round );
				}
				if ( process.env.MIZZEY_CART_PIN ) {
					WIDE[ `${ state } ${ at }` ] = now;
				}
				await check( `from 1024 nothing moves: ${ state } at ${ at }`, async () => assert.deepEqual( now, WIDE[ `${ state } ${ at }` ] ) );
				if ( BASE ) {
					const all = ( tab ) => tab.evaluate( () => [ ...document.body.querySelectorAll( '*' ) ].map( ( el ) => {
						const r = el.getBoundingClientRect();
						const read = ( s ) => [ ...s ].filter( ( p ) => ! p.startsWith( '--' ) ).map( ( p ) => p + ':' + s.getPropertyValue( p ) ).join( ';' );
						return [ el.className.baseVal ?? el.className, r.x, r.y, r.width, r.height, read( getComputedStyle( el ) ), read( getComputedStyle( el, '::before' ) ), read( getComputedStyle( el, '::after' ) ) ].join( '|' );
					} ) );
					const old = await open( width, lang, body, { base: BASE } );
					const [ mine, theirs ] = [ await all( page ), await all( old ) ];
					await check( `every box and computed style as in the older stylesheet: ${ state } at ${ at } (${ mine.length } elements)`, async () => assert.deepEqual( mine, theirs ) );
					await old.close();
				}
				await page.close();
			}
		}
	}

	if ( process.env.MIZZEY_CART_PIN ) {
		fs.writeFileSync( path.join( __dirname, 'cart-cards-wide.json' ), JSON.stringify( WIDE, null, '\t' ).replace( /\[\s+([^\]]*?)\s+\]/g, ( all, list ) => '[ ' + list.replace( /\s+/g, ' ' ) + ' ]' ) + '\n' );
	}
	await browser.close();
	if ( failures.length ) {
		console.log( failures.length + ' failed' );
		process.exitCode = 1;
	}
} )();
