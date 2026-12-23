#!/usr/bin/env node
/**
 * The header, the strip and the footer in the editor's canvas, beside the store, in a real browser (spec 066, "Preview";
 * SSC-13, US-22-10). Driven by t137, which passes a JSON plan as the only argument: { admin, editor: { en, ar },
 * parts: { en: { header, footer }, ar: {...} }, page: { en, ar }, store: { en, ar }, cookies }; prints one JSON object: { checks: [{ ok, what }] }.
 *
 * At 1440 and at 390 wide, in English and in Arabic, on a template that holds the parts: every part seen in the canvas is
 * the one the store shows: its words, its place and size, its letters, its colours. Then: the canvas reads in the
 * direction of the language edited; the two parts alone and a page's own editor look the same; no script of the store runs
 * there; nothing in it answers a press; and none of the store's styles reach the admin screen around it. Last, the blocks
 * a page is made of, on every template that has one (inc/structure.php): named, and locked.
 *
 * Playwright is test tooling on the developer's machine, not a dependency of the site (see _theme-preview.cjs).
 */

const fs = require( 'node:fs' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const { answer } = require( './_answer.cjs' );

const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const checks = [];
const check = ( ok, what ) => checks.push( { ok: !! ok, what } );
const T = 180000;
const PARTS = [ '.mizzey-announcement', '.mizzey-header', '.mizzey-tabbar', '.mizzey-footer' ];

/** Every element seen in a part: what it is, its words, its place in the part, its letters and its colours. */
const read = ( frame, parts ) => frame.evaluate( ( all ) => {
	const out = {};
	for ( const part of all ) {
		const root = document.querySelector( part );
		if ( ! root ) {
			continue;
		}
		const origin = root.getBoundingClientRect();
		const rows = {};
		for ( const el of [ root, ...root.querySelectorAll( '*' ) ] ) {
			const box = el.getBoundingClientRect();
			const cs = getComputedStyle( el );
			const name = ( el.getAttribute( 'class' ) || '' ).split( ' ' ).find( ( c ) => c.startsWith( 'mizzey-' ) ) || '';
			if ( ! name || ! box.width || ! box.height || cs.visibility === 'hidden' || el.closest( '[hidden], .mizzey-visually-hidden, .mizzey-tooltip, .mizzey-header__indicator' ) ) {
				continue;
			}
			const own = [ ...el.childNodes ].filter( ( n ) => n.nodeType === 3 ).map( ( n ) => n.textContent.trim() ).join( '' );
			const key = `${ name } "${ own }"`;
			let at = key;
			for ( let i = 2; rows[ at ]; i++ ) {
				at = `${ key } ${ i }`;
			}
			rows[ at ] = {
				box: [ box.left - origin.left, box.top - origin.top, box.width, box.height ].map( Math.round ),
				look: [ cs.fontFamily.split( ',' )[ 0 ], cs.fontSize, cs.lineHeight, cs.fontWeight, cs.letterSpacing, cs.color, cs.backgroundColor, cs.textDecorationLine, cs.listStyleType, cs.borderTopLeftRadius ].join( ' ' ),
			};
		}
		out[ part ] = rows;
	}
	return out;
}, parts );

/** What differs between the store and the canvas, in words. A pixel of rounding is no difference. */
function differences( store, canvas, parts ) {
	const out = [];
	for ( const part of parts ) {
		const a = store[ part ] || {};
		const b = canvas[ part ] || {};
		for ( const key of new Set( [ ...Object.keys( a ), ...Object.keys( b ) ] ) ) {
			if ( ! a[ key ] || ! b[ key ] ) {
				out.push( `${ key } only in the ${ a[ key ] ? 'store' : 'canvas' }` );
			} else if ( a[ key ].box.some( ( n, i ) => Math.abs( n - b[ key ].box[ i ] ) > 1 ) ) {
				out.push( `${ key } ${ a[ key ].box } in the store, ${ b[ key ].box } in the canvas` );
			} else if ( a[ key ].look !== b[ key ].look ) {
				out.push( `${ key } ${ a[ key ].look } in the store, ${ b[ key ].look } in the canvas` );
			}
		}
	}
	return out;
}

/** An editor's canvas, drawn, at a width. */
async function canvasOf( context, url, width, wait ) {
	const page = await context.newPage();
	await page.goto( url, { waitUntil: 'load', timeout: T } );
	const frame = await ( await page.waitForSelector( 'iframe[name="editor-canvas"]', { timeout: T } ) ).contentFrame();
	await page.evaluate( () => {
		[ 'core', 'core/edit-site', 'core/edit-post' ].forEach( ( s ) => [ 'welcomeGuide', 'welcomeGuideTemplate', 'welcomeGuidePage' ].forEach( ( g ) => wp.data.dispatch( 'core/preferences' ).set( s, g, false ) ) );
		if ( wp.data.select( 'core/editor' ).getCurrentPostType() === 'page' ) {
			wp.data.dispatch( 'core/editor' ).setRenderingMode( 'template-locked' );
		}
	} );
	await frame.waitForSelector( wait, { timeout: T } );
	await at( page, frame, width );
	return { page, frame };
}

async function at( page, frame, width ) {
	await page.evaluate( ( w ) => {
		const iframe = document.querySelector( 'iframe[name="editor-canvas"]' );
		for ( let el = iframe; el && ! el.matches( '.editor-visual-editor' ); el = el.parentElement ) {
			el.style.setProperty( 'width', `${ w }px`, 'important' );
			el.style.setProperty( 'max-width', 'none', 'important' );
			el.style.setProperty( 'padding-left', '0', 'important' );
			el.style.setProperty( 'padding-right', '0', 'important' );
		}
	}, width );
	await frame.waitForFunction( ( w ) => innerWidth === w, width, { timeout: T } );
	await frame.evaluate( () => document.fonts.ready );
	await page.waitForTimeout( 1200 );
}

( async () => {
	const { pw, launch } = loadPlaywright();
	const browser = await pw.chromium.launch( launch );
	const context = await browser.newContext( { viewport: { width: 1768, height: 1000 }, reducedMotion: 'reduce' } );
	const { hostname, origin } = new URL( plan.admin );
	await context.addCookies( plan.cookies.map( ( c ) => ( { ...c, domain: hostname, path: '/' } ) ) );
	await context.addCookies( [ { name: 'mizzey_consent', value: 'denied', url: origin } ] );

	const store = {};
	for ( const l of [ 'en', 'ar' ] ) {
		for ( const w of [ 1440, 390 ] ) {
			const page = await context.newPage();
			await page.setViewportSize( { width: w, height: 900 } );
			await page.goto( plan.store[ l ], { waitUntil: 'load', timeout: T } );
			await page.evaluate( () => document.fonts.ready );
			await page.waitForTimeout( 1200 );
			store[ `${ l } ${ w }` ] = await read( page, PARTS );
			await page.close();
		}
	}

	for ( const l of [ 'en', 'ar' ] ) {
		const { page, frame } = await canvasOf( context, plan.editor[ l ], 1440, '.mizzey-footer' );
		await frame.waitForSelector( '.mizzey-header', { timeout: T } );
		check( await frame.evaluate( ( d ) => getComputedStyle( document.body ).direction === d && document.documentElement.lang.slice( 0, 2 ) === ( d === 'rtl' ? 'ar' : 'en' ), l === 'ar' ? 'rtl' : 'ltr' ), `${ l }: the canvas reads in the direction of the language edited` );
		for ( const w of [ 1440, 390 ] ) {
			await at( page, frame, w );
			const diff = differences( store[ `${ l } ${ w }` ], await read( frame, PARTS ), PARTS );
			check( diff.length === 0, `${ l } ${ w }: the header, the strip, the tab bar and the footer are the store's (${ Object.keys( store[ `${ l } ${ w }` ][ '.mizzey-footer' ] || {} ).length } parts of the footer; ${ diff.length } differ: ${ diff.slice( 0, 4 ).join( '; ' ) })` );
		}
		const inside = await frame.evaluate( () => ( {
			scripts: [ ...document.scripts ].map( ( s ) => s.src ).filter( ( s ) => s && /mizzey/.test( new URL( s ).pathname ) ),
			open: [ ...document.querySelectorAll( 'dialog[open], .mizzey-mega:not([hidden]), .mizzey-categories:not([hidden])' ) ].length,
			live: [ ...document.querySelectorAll( '.mizzey-header, .mizzey-tabbar, .mizzey-footer, .mizzey-announcement' ) ].filter( ( e ) => ! e.closest( '[inert]' ) ).length,
			sticky: [ ...document.querySelectorAll( '.wp-block-template-part' ) ].filter( ( e ) => [ 'sticky', 'fixed' ].includes( getComputedStyle( e ).position ) ).length,
			consent: document.querySelectorAll( '.mizzey-consent' ).length,
		} ) );
		check( ! inside.scripts.length && ! inside.open && ! inside.live && ! inside.sticky && ! inside.consent, `${ l }: no script of the store runs in the canvas, its menus are closed, nothing in it answers a press or sticks (${ JSON.stringify( inside ) })` );
		const leaked = await page.evaluate( () => ( {
			sheets: [ ...document.styleSheets ].filter( ( s ) => /mizzey-theme\/assets\/css/.test( s.href || '' ) ).map( ( s ) => s.href ),
			token: getComputedStyle( document.documentElement ).getPropertyValue( '--mizzey-color-brand-royal-indigo' ) + getComputedStyle( document.body ).getPropertyValue( '--mizzey-space-4' ),
			dir: document.documentElement.dir || 'ltr',
			font: getComputedStyle( document.body ).fontFamily,
		} ) );
		check( ! leaked.sheets.length && leaked.token === '' && leaked.dir === 'ltr' && ! /Inter|Tajawal/.test( leaked.font ), `${ l }: none of the store's styles reach the screen around it (${ JSON.stringify( leaked ) })` );
		await page.close();

		for ( const [ part, names ] of [ [ 'header', [ '.mizzey-announcement', '.mizzey-header' ] ], [ 'footer', [ '.mizzey-footer' ] ] ] ) {
			const alone = await canvasOf( context, plan.parts[ l ][ part ], 1440, names[ names.length - 1 ] );
			const diff = differences( store[ `${ l } 1440` ], await read( alone.frame, names ), names );
			check( diff.length === 0, `${ l } 1440: the ${ part } on its own too (${ diff.length } differ: ${ diff.slice( 0, 4 ).join( '; ' ) })` );
			await alone.page.close();
		}
		if ( plan.page && plan.page[ l ] ) {
			const own = await canvasOf( context, plan.page[ l ], 1440, '.mizzey-footer' );
			await own.frame.waitForSelector( '.mizzey-header', { timeout: T } );
			const diff = differences( store[ `${ l } 1440` ], await read( own.frame, PARTS ), PARTS );
			check( diff.length === 0, `${ l } 1440: and in a page's own editor, with its template shown (${ diff.length } differ: ${ diff.slice( 0, 4 ).join( '; ' ) })` );
			await own.page.close();
		}
	}

	// The blocks a page is made of: each template's is named in the canvas, in no case "not supported", and locked.
	for ( const l of [ 'en', 'ar' ] ) {
		for ( const { slug, url, blocks } of ( plan.templates || {} )[ l ] || [] ) {
			const { page, frame } = await canvasOf( context, url, 1440, `[data-type="${ blocks[ 0 ] }"]` );
			// Only the page's own blocks: the strip above them has a box of WordPress's too while the store has no message.
			const seen = await frame.evaluate( ( own ) => ( {
				missing: document.querySelectorAll( '[data-type="core/missing"], .block-editor-warning' ).length,
				unknown: /support for the|doesn.t include support/.test( document.body.textContent ),
				named: [ ...document.querySelectorAll( '[data-type^="mizzey/"] .components-placeholder' ) ].filter( ( e ) => own.includes( e.closest( '[data-type]' ).dataset.type ) ).map( ( e ) => {
					const box = e.getBoundingClientRect();
					return { name: e.closest( '[data-type]' ).dataset.type, words: e.textContent, font: getComputedStyle( e ).fontSize, seen: box.width > 200 && box.height > 60, dir: getComputedStyle( e ).direction };
				} ),
			} ), blocks );
			// What a manager would try: to remove each block and the group around it, and to move them.
			const held = await page.evaluate( ( names ) => {
				const { select, dispatch } = wp.data;
				const s = select( 'core/block-editor' );
				const ids = names.flatMap( ( n ) => s.getBlocksByName( n ) );
				const all = [ ...new Set( ids.flatMap( ( id ) => [ id, ...s.getBlockParents( id ).filter( ( p ) => s.getBlockName( p ) === 'core/group' ) ] ) ) ];
				const free = all.filter( ( id ) => s.canRemoveBlock( id ) || s.canMoveBlock( id ) ).map( s.getBlockName );
				dispatch( 'core/block-editor' ).removeBlocks( all, false );
				const left = ids.filter( ( id ) => s.getBlock( id ) ).length;
				return { blocks: ids.length, groups: all.length - ids.length, free, left, lockable: ids.filter( ( id ) => s.canLockBlockType( s.getBlockName( id ) ) ).length, dirty: select( 'core' ).__experimentalGetDirtyEntityRecords().length };
			}, blocks );
			const good = ! seen.missing && ! seen.unknown && seen.named.length === blocks.length && seen.named.every( ( n ) => n.seen && n.words.length > 10 && n.dir === 'ltr' );
			check( good && held.blocks === blocks.length && held.left === blocks.length && held.groups >= 1 && ! held.free.length && ! held.lockable && ! held.dirty, `${ l }: ${ slug }: its blocks are named, and cannot be removed, moved or unlocked (${ JSON.stringify( seen.named.map( ( n ) => n.words ) ) } ${ JSON.stringify( held ) }${ good ? '' : ' ' + JSON.stringify( seen ) })` );
			if ( process.env.SHOTS && l === 'en' ) {
				await page.screenshot( { path: `${ process.env.SHOTS }/${ slug }.png` } );
			}
			await page.close();
		}
	}
	// A page with a card and a rail in its own content: known, and free to take out.
	{
		const { page } = await canvasOf( context, plan.page.en, 1440, '[data-type="core/post-content"], .wp-block-post-content' );
		await page.evaluate( () => wp.data.dispatch( 'core/editor' ).setRenderingMode( 'post-only' ) );
		await page.waitForTimeout( 1500 );
		const found = await page.evaluate( async () => {
			const b = wp.blocks.parse( '<!-- wp:mizzey/product-card {"productId":1} /--><!-- wp:mizzey/product-rail {"products":[1]} /-->' );
			wp.data.dispatch( 'core/block-editor' ).insertBlocks( b, 0, undefined, false );
			const boxes = () => document.querySelector( 'iframe[name="editor-canvas"]' ).contentDocument.querySelectorAll( '[data-type^="mizzey/product-"] .components-placeholder' ).length;
			for ( let i = 0; i < 60 && boxes() < 2; i++ ) {
				await new Promise( ( r ) => setTimeout( r, 500 ) );
			}
			const s = wp.data.select( 'core/block-editor' );
			return { names: b.map( ( x ) => x.name ), free: b.filter( ( x ) => s.canRemoveBlock( x.clientId ) ).length, boxes: boxes(), unknown: wp.blocks.getBlockTypes().length && s.getBlocks().filter( ( x ) => x.name === 'core/missing' ).length };
		} );
		check( found.names.join() === 'mizzey/product-card,mizzey/product-rail' && ! found.unknown, `a product card and rail in a page's content are known (${ JSON.stringify( found ) })` );
		check( found.boxes === 2, 'and shown by name' );
		check( found.free === 2, 'and may be taken out' );
		await page.close();
	}
	await browser.close();
	answer( { checks } );
} )().catch( ( e ) => {
	answer( { checks, error: String( e && e.stack ? e.stack : e ) }, 1 );
} );
