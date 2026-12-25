/**
 * The swap (README.md, "How a change runs"): checks a page the router fetched and puts it on screen, loaded by the
 * router after the page, on idle, or at the first change if it comes sooner (while the page is fetched).
 *
 * - parse: an answer changes the page in place only when it is a page of this site (a success, or a drawn 404, 410,
 *   429 or 500), HTML, not redirected to an address that loads in full, with a content region, no script module this page
 *   cannot load, in the language shown, with the WordPress toolbar if and only if this page has it, and drawn for the same sign-in state as this page
 *   (config.cache.private: a session that ended or began since);
 *   otherwise it throws and the router loads the address in full.
 * - Changed with the region: the title, the head (config.head), new stylesheets (waited for), the body's classes,
 *   the page's script data, the parts it keeps at the end of the body, the classic scripts and script modules it has
 *   and this page has not, the Interactivity state and islands (stopped on the old region, started on the new).
 * - In the persistent parts (config.persist): the current item of every menu, and config.sync (a part with an id: its
 *   list items by id, the nodes kept for the scripts that hold them; the others part for part); the address of every link outside the region that config.links names (the language switch).
 * - Focus lands on the new main heading or the region; the title is said in a polite live region.
 * - Motion: a same-document view transition (the stylesheet draws it), or config.transition on the region where a
 *   view transition cannot be used; none under reduced motion.
 */

import { privateApis } from '@wordpress/interactivity';
import { config, read, router } from 'in-place-navigation';
import { mountAll, unmountAll } from 'in-place-navigation/lifecycle';
import { emit } from 'in-place-navigation/events';

let api;
try {
	api = privateApis( 'I acknowledge that using private APIs means my theme or plugin will inevitably break in the next version of WordPress.' );
	[ 'render', 'getRegionRootFragment', 'toVdom', 'batch', 'populateServerData', 'parseServerData' ].forEach( ( name ) => {
		if ( 'function' !== typeof api[ name ] ) { throw new Error( `The Interactivity runtime has no ${ name }.` ); }
	} );
} catch ( error ) {
	// The runtime's calls are missing, or one this module uses is: found here, before any page is touched. From here no
	// link is taken, and the one that asked loads in full.
	router.off = true;
	throw error;
}
const look = config.transition || {};
const ISLAND = '[data-wp-interactive]';
// WebKit renders a same-document view transition that swaps the region badly (seen 7 December 2026): it is told
// apart by a value only it supports, and drawn on the region instead.
const WEBKIT = CSS.supports( 'background', '-webkit-named-image(i)' );
const mainOf = ( doc ) => doc.querySelector( config.region || 'main' );
// What stands around the region at the top of the page: a product's region is in a wrapper of WooCommerce's, every other
// one stands there itself. It is the first element up from the region with a persistent part beside it: any of them, since
// the staff toolbar stands further out than the header. A page without them has the region alone.
const frameOf = ( doc ) => {
	const main = mainOf( doc );
	let frame = main;
	while ( config.persist && frame.parentElement && ! frame.parentElement.querySelector( config.persist ) ) { frame = frame.parentElement; }
	return config.persist && frame.parentElement ? frame : main;
};
const words = ( text ) => text.split( /\s+/ ).filter( Boolean );
const ms = ( value ) => parseFloat( read( value ) ) || 0;
// The body classes the server gave the page on screen.
let serverBody = document.body.className;
const languageOf = ( url ) => ( ( config.fullLoad?.languages || [] ).includes( url.pathname.split( '/' )[ 1 ] ) ? url.pathname.split( '/' )[ 1 ] : '' );
const importsOf = ( doc ) => {
	try {
		return Object.keys( JSON.parse( doc.querySelector( 'script[type="importmap"]' )?.textContent || '{}' ).imports || {} );
	} catch ( error ) {
		return [];
	}
};
// The script modules this page can load: its import map, read before any change (this module loads before the first).
const known = new Set( importsOf( document ) );

/** Fetches are marked so speculative renders cannot consume queued session events. */
export async function load( href, signal, prefetch = false ) {
	const response = await fetch( href, { credentials: 'same-origin', cache: 'no-cache', headers: { Accept: 'text/html', 'X-In-Place-Navigation': prefetch ? 'prefetch' : 'navigate' }, signal } );
	const head = ( name ) => response.headers.get( name ) || '';
	return { status: response.status, ok: response.ok, url: response.url || href, redirected: response.redirected, type: head( 'content-type' ), control: head( 'cache-control' ), text: await response.text() };
}

/** An action's own wait before it asks (router.js, go: delay). */
export const rest = ( delay ) => new Promise( ( done ) => setTimeout( done, delay ) );

/** A fetched answer ({ status, ok, url, redirected, type, text }) as the page to show, { doc, url }, or an error. */
export function parse( got, href ) {
	const url = new URL( got.url );
	url.hash = new URL( href ).hash;
	if ( ! ( got.ok || /^(404|410|429|500)$/.test( got.status ) ) || url.origin !== location.origin || ! /text\/html/.test( got.type ) || ( got.redirected && ! router.inPlace( Object.assign( document.createElement( 'a' ), { href: url.href } ) ) ) ) {
		throw new Error( 'not in place' );
	}
	const doc = new DOMParser().parseFromString( got.text, 'text/html' );
	const toolbar = ( page ) => !! page.getElementById( 'wpadminbar' );
	const signedIn = ( classes = '' ) => !! config.cache?.private && words( classes ).includes( config.cache.private );
	// The mark, not the words: a service in front of the site may rewrite an email address in what it sends (Cloudflare
	// hides it and a script puts it back, which a fetched page never runs), so the words never match.
	const who = ( page ) => {
		const el = config.cache?.who && page.querySelector( config.cache.who );
		return el && ( el.dataset?.who || el.textContent );
	};
	// Drawn for another sign-in, or for another customer's: a private page never stays on screen for what was typed in it
	// (router.js, fail). A drawn 500 has no header and no body class, so it says nothing of the sign-in.
	const state = 500 !== got.status && ( toolbar( doc ) !== toolbar( document ) || signedIn( doc.body?.className ) !== signedIn( serverBody ) || who( doc ) !== who( document ) );
	if ( state || ! mainOf( doc ) || importsOf( doc ).some( ( name ) => ! known.has( name ) ) || languageOf( url ) !== languageOf( location ) ) {
		throw Object.assign( new Error( 'not in place' ), { state } );
	}
	// A page the limit refused: a quiet refresh keeps the one on screen (show).
	doc.refused = 429 === got.status;
	return { doc, url };
}

/** The live region the new title is said in. */
function region() {
	let el = document.getElementById( 'navigation-status' );
	if ( ! el ) {
		el = Object.assign( document.createElement( 'div' ), { id: 'navigation-status', className: config.hidden || '' } );
		el.setAttribute( 'role', 'status' );
		el.setAttribute( 'aria-live', 'polite' );
		el.setAttribute( 'aria-atomic', 'true' );
		document.body.append( el );
	}
	return el;
}

const skin = config.progress || {};
const bone = skin.class + '-skeleton';
let saying = 0;
// Where the skeleton shows: the region, or the panel in it (config.progress.panel).
let covered = null;
/** The part of a page that changes between the pages of a panel, under a head and links they share. */
const panelOf = ( doc ) => ( skin.panel ? mainOf( doc )?.querySelector( skin.panel.selector ) : null );

/** The page type of an address: the link's hint, the first type whose paths or params match, or "page". */
function typeOf( href, link ) {
	const url = new URL( href, location.href );
	const hint = link?.closest?.( '[data-navigation-skeleton]' )?.dataset.navigationSkeleton;
	const found = Object.entries( skin.types || {} ).find( ( [ , match ] ) => ( match.paths || [] ).some( ( part ) => url.pathname.includes( part ) ) || ( match.params || [] ).some( ( param ) => url.searchParams.has( param ) ) );
	return hint || found?.[ 0 ] || 'page';
}

/**
 * Build a shape list into an element: each item is "name", "name modifier" or "name*count" (an <i> with the classes
 * `<class>-skeleton__name` and `<class>-skeleton__name--modifier`), or [ item, ...items inside it ]. A shape with
 * nothing inside also takes config.progress.bone (the design system's skeleton), or its own config.progress.parts.
 * "name|Text" holds those words (all after the first |), so that the shape is as wide as they are.
 */
function build( items, into ) {
	items.forEach( ( item ) => {
		const [ whole, ...inside ] = [].concat( item );
		const [ spec, text = '' ] = whole.split( /\|(.*)/s );
		const [ what, times = 1 ] = spec.split( '*' );
		const [ part, ...mods ] = what.split( ' ' );
		for ( let i = 0; i < times; i++ ) {
			const el = into.appendChild( document.createElement( 'i' ) );
			el.className = [ part, ...mods.map( ( mod ) => part + '--' + mod ) ].map( ( c ) => bone + '__' + c ).concat( ( skin.parts || {} )[ part ] ?? ( inside.length ? [] : skin.bone || [] ) ).join( ' ' );
			el.textContent = text;
			build( inside, el );
		}
	} );
}

/** The row of the pages' shared links on screen (config.progress.panel.row): the placeholder's, or the page's. */
const rowOf = ( root ) => skin.panel?.row && [ ...root.querySelectorAll( skin.panel.row ) ].find( ( row ) => row.getClientRects().length );

/** A row of links that scrolls sideways starts where the one before it stood, moved only so far that its current link shows whole. */
function settle( row, at = 0 ) {
	if ( ! row ) { return; }
	row.scrollLeft = at;
	const its = row.querySelector( '[aria-current], [class*="--current"]' )?.getBoundingClientRect();
	const box = row.getBoundingClientRect();
	const pad = parseFloat( getComputedStyle( row ).scrollPaddingInlineStart ) || 0;
	if ( its ) {
		const left = its.left - box.left - pad;
		row.scrollLeft += left < 0 ? left : Math.max( its.right - box.right + pad, 0 );
	}
}

/** What a row of links shows: what is in each, and its width. */
const shownIn = ( row ) => [ ...( row.querySelector( 'a' ) ? row.querySelectorAll( 'a' ) : row.children ) ].filter( ( one ) => one.getClientRects().length )
	.map( ( one ) => ( { words: one.textContent, parts: one.cloneNode( true ).childNodes, width: one.getBoundingClientRect().width, current: one.matches( '[aria-current], [class*="--current"]' ) } ) );

/** The placeholder's row has the links that the page left has, one that came later too, each as wide as it is there. */
function sameLinks( row, links ) {
	const current = row?.querySelector( '[class*="--current"]' );
	const other = current && [ ...row.children ].find( ( one ) => one !== current );
	if ( ! other || ! links.some( ( one ) => one.words === current.textContent ) ) { return; }
	row.replaceChildren( ...links.map( ( one ) => {
		const its = one.words === current.textContent;
		const pill = ( its ? current : other ).cloneNode();
		pill.append( ...one.parts );
		// The current link's letters are heavier: a link that starts or stops being it takes the width of its words.
		its === one.current && ( pill.style.inlineSize = `${ one.width }px` );
		return pill;
	} ) );
}

/**
 * The loading look's skeleton (progress.js draws the line, says the label and keeps the time): the region
 * (config.region) shows a skeleton of the page an address goes to in place of its children (hidden, <class>-busy), and
 * aria-busy="true": config.progress.shapes[type] built in a <div class="<class>-skeleton" data-type="<type>">. The type is the link's data-navigation-skeleton, else the first of
 * config.progress.types whose paths are in the address (or whose params it has), else "page". No address: it goes.
 *
 * config.progress.panel (optional: { selector, types, frame, untitled, row }) names pages that share a head and links:
 * from a page with the panel (selector, in the region) to one of its types, only the panel shows the skeleton. From any
 * other page the region shows it, with frame[type] (a shape: the shared head and links) before the shape. So does the
 * panel when it matches untitled (a selector: the page being left keeps its title in the panel, so the head has none to
 * show). row (a selector) is the row of links, the page's and the placeholder's: it stays scrolled where it was, and
 * the placeholder's has the links the page's has. title (a selector) is the shape's title: it takes the words of the
 * link's data-title, or of the link to the same address in the row. around (a selector) holds the row and the parts that
 * stay with it: to a page whose placeholder has a row, and with no panel to change alone, it shows the skeleton
 * (<class>-skeleton--kept) beside them, and they stay on the screen. fades (a selector) is all in it that does not stay.
 */
export function skeleton( href = '', link = null ) {
	const status = document.getElementById( 'navigation-status' );
	const row = rowOf( document );
	const at = row?.scrollLeft;
	const links = row ? shownIn( row ) : [];
	const words = link?.dataset.title || [ ...row?.querySelectorAll( 'a[data-title]' ) || [] ].find( ( one ) => one.href === href )?.dataset.title;
	covered?.querySelector( ':scope > .' + bone )?.remove();
	covered?.classList.remove( skin.class + '-busy' );
	covered?.removeAttribute( 'aria-busy' );
	covered = null;
	const type = href && typeOf( href, link );
	const shared = !! href && ( skin.panel?.types || [] ).includes( type );
	const panel = shared ? panelOf( document ) : null;
	if ( ! mainOf( document ) || ! href ) {
		clearTimeout( saying );
		status?.textContent === skin.label && ( status.textContent = '' );
		return;
	}
	const bones = document.createElement( 'div' );
	shared && ( ! panel || ( skin.panel.untitled && panel.matches( skin.panel.untitled ) ) ) && build( skin.panel.frame?.[ type ] || [], bones );
	build( ( skin.shapes || {} )[ type ] || ( skin.shapes || {} ).page || [], bones );
	const kept = ! panel && row && bones.querySelector( skin.panel.row ) && row.closest( skin.panel.around );
	const main = covered = panel || kept || mainOf( document );
	main.classList.add( skin.class + '-busy' );
	bones.className = bone + ( panel ? ` ${ bone }--panel` : kept ? ` ${ bone }--kept` : '' );
	bones.dataset.type = type;
	bones.setAttribute( 'aria-hidden', 'true' );
	main.setAttribute( 'aria-busy', 'true' );
	const title = words && skin.panel?.title && bones.querySelector( skin.panel.title );
	title && ( title.textContent = words );
	main.prepend( bones );
	const drawn = rowOf( bones );
	sameLinks( drawn, links );
	// A page's own script may size the row before it is seen (the event 'navigation:row').
	const place = () => {
		// Gone before its letters came: it has no widths to size a row by.
		if ( ! drawn?.isConnected ) { return; }
		emit( 'row', drawn );
		settle( drawn, at );
	};
	place();
	// Its words may be the first in their letters: the row again once those are here.
	document.fonts?.ready.then( place );
	scrollTo( 0, 0 );
}

/** config.progress.label, said once in the polite live region. */
export function say() {
	clearTimeout( saying );
	saying = setTimeout( () => skin.label && ( region().textContent = skin.label ), 50 );
}

/** The Interactivity islands in an element that no other island in it holds. */
const islands = ( root ) => [ ...( root.matches( ISLAND ) ? [ root ] : [] ), ...root.querySelectorAll( ISLAND ) ].filter( ( el ) => el === root || ! root.contains( el.parentElement.closest( ISLAND ) ) );

/** Run a script of the fetched page: a copy, which the browser executes, after the one it replaces. */
const run = ( script ) => new Promise( ( done ) => {
	const copy = document.createElement( 'script' );
	[ ...script.attributes ].forEach( ( a ) => copy.setAttribute( a.name, a.value ) );
	if ( script.src ) {
		copy.async = false;
		copy.onload = copy.onerror = done;
	} else {
		copy.textContent = script.textContent;
		setTimeout( done );
	}
	script.id && document.getElementById( script.id )?.remove();
	document.body.append( copy );
} );

/** The new page's stylesheets this page has not loaded, waited for so nothing shows unstyled. */
function styles( doc ) {
	const have = new Set( [ ...document.querySelectorAll( 'link[rel="stylesheet"]' ) ].map( ( link ) => link.href ) );
	return Promise.all( [ ...doc.querySelectorAll( 'link[rel="stylesheet"]' ) ].filter( ( link ) => ! have.has( link.href ) ).map( ( link ) => new Promise( ( done ) => {
		const copy = document.importNode( link, true );
		copy.onload = copy.onerror = done;
		setTimeout( done, 5000 );
		document.head.append( copy );
	} ) ) );
}

/** The head and the body around the region, as the new page has them. Returns the parts added at the body's end. */
function surroundings( doc, next ) {
	const swapAll = ( selector, where ) => {
		document.querySelectorAll( selector ).forEach( ( el ) => el.remove() );
		doc.querySelectorAll( selector ).forEach( ( el ) => ! next.contains( el ) && where.append( document.importNode( el, true ) ) );
	};
	swapAll( config.head || 'link[rel="canonical"]', document.head );
	swapAll( 'script[type="application/ld+json"]', document.body );
	// Inline styles and script data with an id: the new page's text.
	doc.querySelectorAll( 'style[id], script[type="application/json"][id]' ).forEach( ( el ) => {
		const have = document.getElementById( el.id );
		have ? ( have.textContent = el.textContent ) : ( el.matches( 'style' ) ? document.head : document.body ).append( document.importNode( el, true ) );
	} );
	document.body.className = bodyClasses( document.body.className, serverBody, doc.body.className );
	serverBody = doc.body.className;
	// The parts the new page keeps at the end of the body (a toast, its template) that this page has not.
	const parts = [ ...doc.body.children ].filter( ( el ) => ! el.contains( next ) && ! el.matches( 'script, style, link, #navigation-status' ) && ( el.id ? ! document.getElementById( el.id ) : el.classList.length && ! document.body.querySelector( ':scope > .' + CSS.escape( el.classList[ 0 ] ) ) ) );
	document.body.append( ...parts );
	return parts;
}

/**
 * The new page's scripts this page has not run, in its order, and its inline ones that differ: the classic ones
 * (modules false), or the script modules (modules true). all: the new page's scripts as it had them; next: its region,
 * now in this page.
 */
async function scripts( all, next, modules ) {
	const ran = new Set( [ ...document.scripts ].filter( ( s ) => ! next.contains( s ) ).map( ( s ) => s.src ).filter( Boolean ) );
	for ( const script of all ) {
		const type = script.type.trim().toLowerCase();
		if ( modules ? type !== 'module' || ! script.src : type && ! /^(text|application)\/javascript$/.test( type ) ) {
			continue;
		}
		if ( script.src ? ! ran.has( script.src ) : next.contains( script ) || ( script.id && document.getElementById( script.id )?.textContent !== script.textContent ) ) {
			ran.add( script.src );
			await run( script );
		}
	}
}

/**
 * The body's classes after a change: the new page's (now), without those a script took off the page shown (in was, the
 * server's, not in live), with those a script added (in live, not in was).
 */
export function bodyClasses( live, was, now ) {
	const [ on, before ] = [ words( live ), words( was ) ];
	return [ ...new Set( [ ...words( now ).filter( ( name ) => on.includes( name ) || ! before.includes( name ) ), ...on.filter( ( name ) => ! before.includes( name ) ) ] ) ].join( ' ' );
}

/** Synced parts as pairs [ mine, theirs ]: a part with an id with the new page's of that id, the others in order. */
export function pairs( mine, theirs ) {
	const plain = theirs.filter( ( el ) => ! el.id );
	let i = 0;
	return mine.map( ( el ) => [ el, el.id ? theirs.find( ( their ) => their.id === el.id ) : plain[ i++ ] ] );
}

/**
 * A part with an id (the toolbar's lists) as the new page draws it, without replacing the nodes its scripts hold
 * (WordPress binds the toolbar's menus once): its list items by id, in the new page's order, each item's link
 * (.ab-item) given the new page's attributes and words; an item only the new page has is added, one only this page
 * has goes. A part whose shape differs (a submenu added or gone) is replaced.
 */
export function reconcile( mine, theirs ) {
	const kids = ( el, test ) => [ ...el.children ].filter( test );
	const link = ( el ) => kids( el, ( kid ) => kid.classList.contains( 'ab-item' ) )[ 0 ];
	const lists = ( el ) => 'UL' === el.tagName ? [ el ] : kids( el, ( kid ) => kid.classList.contains( 'ab-sub-wrapper' ) ).flatMap( ( wrap ) => kids( wrap, ( kid ) => 'UL' === kid.tagName ) );
	const [ a, b ] = [ link( mine ), link( theirs ) ];
	if ( !! a !== !! b || lists( mine ).length !== lists( theirs ).length ) {
		mine.replaceWith( document.importNode( theirs, true ) );
		return;
	}
	if ( a ) {
		[ ...a.attributes ].forEach( ( { name } ) => b.hasAttribute( name ) || a.removeAttribute( name ) );
		[ ...b.attributes ].forEach( ( { name, value } ) => a.getAttribute( name ) !== value && a.setAttribute( name, value ) );
		a.innerHTML !== b.innerHTML && ( a.innerHTML = b.innerHTML );
	}
	lists( theirs ).forEach( ( list, n ) => {
		const live = lists( mine )[ n ];
		const items = ( el ) => kids( el, ( kid ) => 'LI' === kid.tagName );
		const ids = new Set( items( list ).map( ( li ) => li.id ).filter( Boolean ) );
		items( live ).filter( ( li ) => ! ids.has( li.id ) ).forEach( ( li ) => li.remove() );
		items( list ).forEach( ( li, i ) => {
			const have = li.id && items( live ).find( ( kid ) => kid.id === li.id );
			const at = items( live )[ i ] || null;
			if ( ! have ) {
				live.insertBefore( document.importNode( li, true ), at );
				return;
			}
			have !== at && live.insertBefore( have, at );
			reconcile( have, li );
		} );
	} );
}

/**
 * The persistent parts as the new page draws them: the current item of each menu, taken from the new page's markup
 * (by class and address, wherever a script moved it), config.form (what the header is by page) and config.sync (pairs,
 * reconcile). Only what differs is written. Returns the parts the header has now and had not.
 */
function marks( doc ) {
	const added = [];
	const within = ( root, selector ) => [ ...root.querySelectorAll( `:is(${ config.persist }) :is(${ selector })` ) ];
	// Without what a script put on it here (an iPhone's tick, haptics.js), which the new page's markup has not.
	const id = ( el ) => el.className.replace( /\s*(is|has)-[\w-]+/g, '' ) + el.getAttribute( 'href' );
	const current = new Map( within( doc, '[aria-current]' ).map( ( el ) => [ id( el ), el.getAttribute( 'aria-current' ) ] ) );
	within( document, 'a,button' ).forEach( ( el ) => {
		el.removeAttribute( 'aria-current' );
		current.get( id( el ) ) && el.setAttribute( 'aria-current', current.get( id( el ) ) );
	} );
	if ( config.links ) {
		// Links outside the region whose address follows the page (the language switch): the new page's, kind for kind.
		const outside = ( root ) => [ ...root.querySelectorAll( config.links ) ].filter( ( el ) => ! el.closest( config.region || 'main' ) );
		const kind = ( el ) => el.className.replace( /\s*is-[\w-]+/g, '' ) + ' ' + ( el.getAttribute( 'hreflang' ) || '' );
		const theirs = new Map();
		outside( doc ).forEach( ( el ) => theirs.has( kind( el ) ) || theirs.set( kind( el ), el.getAttribute( 'href' ) ) );
		outside( document ).forEach( ( el ) => theirs.get( kind( el ) ) && el.getAttribute( 'href' ) !== theirs.get( kind( el ) ) && el.setAttribute( 'href', theirs.get( kind( el ) ) ) );
	}
	if ( config.form ) {
		// The header's form by page: its class and the part only one form has. A form whose control this header was not
		// printed with (nothing would answer it) is not taken: the form without that control is.
		const { root, prefix, part, needs, without, beside } = config.form;
		const [ [ live ], [ their ] ] = [ within( document, root ), within( doc, root ) ];
		const named = ( el ) => [ ...el.classList ].find( ( name ) => name.startsWith( prefix ) );
		const form = live && their && ( their.querySelector( needs ) && ! live.querySelector( needs ) ? prefix + without : named( their ) );
		if ( form && named( live ) !== form ) {
			live.classList.replace( named( live ), form );
			live.querySelector( part )?.remove();
			const fresh = their.querySelector( part );
			fresh && live.insertBefore( document.importNode( fresh, true ), live.children[ [ ...their.children ].indexOf( fresh ) ] || null );
		}
		// The parts beside it that only some headers are printed with (the tab bar): one this page has not is added, one
		// the new page has not is hidden.
		const [ mine, next ] = [ document, doc ].map( ( from ) => ( beside ? within( from, beside ) : [] ) );
		const like = ( all, el ) => all.find( ( one ) => one.classList[ 0 ] === el.classList[ 0 ] );
		mine.forEach( ( el ) => ( el.hidden = like( next, el )?.hidden ?? true ) );
		live && next.forEach( ( el ) => {
			if ( like( mine, el ) ) { return; }
			const copy = document.importNode( el, true );
			live.parentElement.insertBefore( copy, live.parentElement.children[ [ ...el.parentElement.children ].indexOf( el ) ] || null );
			added.push( copy );
		} );
	}
	if ( config.sync ) {
		pairs( within( document, config.sync ), within( doc, config.sync ) ).forEach( ( [ el, their ] ) => {
			their && ( el.id ? reconcile( el, their ) : their.outerHTML !== el.outerHTML.replace( /\s*is-[\w-]+/g, '' ) && el.replaceWith( their ) );
		} );
	}
	return added;
}

// A quiet refresh never replaces a region whose form is in use: typed in since the page was shown (before this loaded
// too), or a field has the focus. One typed in is not reloaded either when the refresh fails, unless the sign-in ended (router.js). The header's
// fields stay through a change, so they never hold it.
router.typed = [ ...mainOf( document )?.querySelectorAll( 'input[type="text"], input[type="email"], input[type="tel"], textarea' ) || [] ].some( ( field ) => field.value !== field.defaultValue );
addEventListener( 'input', ( event ) => ( router.typed ||= !! mainOf( document )?.contains( event.target ) ), true );
// A page the browser kept whole comes back with its form as it was typed.
addEventListener( 'pageshow', ( event ) => event.persisted || ( router.typed = false ) );
// Nor one whose form has had a button pressed while it was asked for: an option chosen and not yet in the address.
let chosen = false;
addEventListener( 'click', ( event ) => ( chosen ||= !! mainOf( document )?.contains( event.target.closest?.( 'form button' ) ) ), true );
addEventListener( 'pageshow', () => ( chosen = false ) );

/**
 * Put the fetched page on screen. The new region is moved into this page (adopted), and the title and the
 * stylesheets change with it, inside the transition, so nothing changes before the old page is captured. arrive runs
 * while the old region is still whole (its islands go from the page as they are stopped), and what it returns as the new one
 * stands in the page, before the browser draws it.
 */
async function swap( doc, url, scroll, current, commit, quiet, arrive ) {
	const old = mainOf( document );
	const next = mainOf( doc );
	const all = [ ...doc.scripts ];
	await styles( doc );
	// A quiet refresh is dropped too once the page changed its own address meanwhile (an option chosen or cleared).
	if ( ! current() || ( quiet && ( url.search !== location.search || chosen || router.typed || document.querySelector( 'dialog[open]' ) || ( document.activeElement?.closest?.( 'input, select, textarea' ) && old.contains( document.activeElement ) ) ) ) ) { return null; }
	// A quiet refresh keeps the shopper where they have scrolled to by now (read first: the emptied islands shorten the page).
	if ( quiet ) { scroll = scrollY; }
	emit( 'before-leave', { root: old, url: location.href } );
	commit();
	quiet || document.querySelectorAll( 'dialog[open]' ).forEach( ( dialog ) => dialog.close() );
	const drawn = arrive?.( next );
	unmountAll();
	islands( old ).forEach( ( el ) => {
		try {
			api.render( null, api.getRegionRootFragment( el ) );
		} catch ( error ) {
			// Already gone with its page.
		}
	} );
	const parts = surroundings( doc, next );
	const [ was, frame ] = [ frameOf( document ), frameOf( doc ) ];
	const fresh = next;
	fresh.id ||= old.id;
	const at = rowOf( document )?.scrollLeft;
	was.replaceWith( document.adoptNode( frame ) );
	landed = performance.now();
	settle( rowOf( document ), at );
	// What the next placeholder may count (a list's cards) is as new as this page.
	const told = doc.getElementById( 'wp-script-module-data-in-place-navigation' )?.textContent;
	told && ( skin.shapes = JSON.parse( told ).progress?.shapes || skin.shapes );
	router.typed = chosen = false;
	parts.push( ...marks( doc ) );
	document.title = doc.title;
	const part = url.hash && document.getElementById( decodeURIComponent( url.hash.slice( 1 ) ) );
	part && null === scroll ? part.scrollIntoView() : scrollTo( 0, scroll || 0 );
	drawn?.();
	emit( 'swapped', { root: fresh, url: url.href } );
	await scripts( all, fresh );
	api.batch( () => {
		api.populateServerData( api.parseServerData( doc ) );
		api.navigationSignal && api.navigationSignal.value++;
	} );
	await scripts( all, fresh, true );
	[ fresh, ...parts ].forEach( ( root ) => islands( root ).forEach( ( el ) => api.render( api.toVdom( el ), api.getRegionRootFragment( el ) ) ) );
	mountAll( fresh, { url: url.href, first: false } );
	return fresh;
}

/**
 * Focus the new page's main heading, or its region, and say its title. A page script that put the focus in the page as
 * it was mounted (a field the address names, a message) keeps it there.
 */
function land( fresh ) {
	const heading = fresh.querySelector( 'h1' );
	const target = heading?.getClientRects().length ? heading : fresh;
	target.hasAttribute( 'tabindex' ) || target.setAttribute( 'tabindex', '-1' );
	fresh.contains( document.activeElement ) || target.focus( { preventScroll: true } );
	const status = region();
	status.textContent = '';
	setTimeout( () => ( status.textContent = document.title ), 100 );
}

// The second press of a double tap (or double click) on a link that changes the page in place: it was meant for the link,
// and a fast page has another control under the finger by then. It presses nothing, whoever sends its click: the browser,
// or a script that presses for the finger, on its lift or a moment after it. On the old page only the same link is the
// same press: of two links the last wins. A key is a press of its own.
let landed = 0;
let again = 0;
addEventListener( 'pointerdown', ( { timeStamp, clientX, clientY, target } ) => {
	const { tap } = router;
	again = tap && timeStamp - tap.timeStamp < 300 && Math.hypot( clientX - tap.clientX, clientY - tap.clientY ) < 24 && ( landed >= tap.timeStamp || tap.target.closest( 'a[href]' )?.contains( target ) ) ? timeStamp : 0;
}, true );
[ 'pointercancel', 'keydown' ].forEach( ( type ) => addEventListener( type, () => { again = 0; }, true ) );
addEventListener( 'click', ( event ) => {
	if ( again && event.timeStamp - again < 1000 ) {
		event.preventDefault();
		event.stopImmediatePropagation();
	}
}, true );

/**
 * A finger on the page while the browser still draws its landing: the drawing covers the page, so the tap would reach
 * nothing. Once the old page has faded the finger ends the drawing, and the click that follows goes, once, to the link
 * under it; never to a button, whose action could not be taken back. A mouse and the keyboard change nothing.
 */
function tappable( moving ) {
	const over = new AbortController();
	const listen = ( type, run ) => addEventListener( type, run, { capture: true, signal: over.signal } );
	let touched = false;
	listen( 'pointerdown', ( { pointerType } ) => {
		// The touch before gave no click (a drag): this one is a new tap, and the browser's own.
		if ( touched ) { return over.abort(); }
		// While the old page still shows, the finger is on that one.
		const fading = document.getAnimations().some( ( { effect, playState } ) => '::view-transition-old(root)' === effect?.pseudoElement && 'running' === playState );
		if ( pointerType === 'mouse' || again || fading ) { return; }
		touched = true;
		moving.skipTransition();
		setTimeout( () => over.abort(), 1000 );
	} );
	listen( 'pointercancel', () => over.abort() );
	listen( 'click', ( event ) => {
		if ( ! touched ) { return; }
		over.abort();
		const link = document.elementFromPoint( event.clientX, event.clientY )?.closest( 'a[href]' );
		// The drawing may be gone by the time the finger lifts: the browser's own click is then on the page itself.
		if ( link?.contains( event.target ) ) { return; }
		event.preventDefault();
		event.stopImmediatePropagation();
		// As the finger's own click (its point and count): a click without them reads as the keyboard's.
		link?.dispatchEvent( new PointerEvent( 'click', event ) );
	} );
	const end = () => touched || over.abort();
	moving.finished.then( end, end );
}

/** A row that a script of the skin moves to or from its place: the Overview's, with changing parts beside it. */
const travels = ( row ) => row?.parentElement.querySelector( skin.panel.fades );

/**
 * What was on screen goes where it stands, over the page that takes its place, so that no frame shows neither: the
 * placeholder, or a copy of the page left (the parts that change; what the two pages share stands still under it).
 * Measured while it is laid out, then drawn on the body. What its old place hid in it stays hidden there: the stylesheet
 * tells that by the parts around it. Under a copy the new page stays as tall as the one left. It answers the function that
 * starts it.
 */
function lift( from, fresh ) {
	const { top, left, width, height } = from.getBoundingClientRect();
	const { padding } = getComputedStyle( from );
	const links = rowOf( from );
	const at = links?.scrollLeft;
	const away = links?.getBoundingClientRect().bottom <= 0;
	const copied = ! from.matches( '.' + bone );
	const old = copied ? from.cloneNode( true ) : from;
	const its = [ ...old.querySelectorAll( '*' ) ];
	const looks = [ ...from.querySelectorAll( '*' ) ].map( ( el, i ) => {
		const { display, opacity } = getComputedStyle( el );
		return copied && el.matches( skin.panel.fades ) ? [ its[ i ], { visibility: 'visible', opacity } ] : 'none' === display && [ its[ i ], { display } ];
	} ).filter( Boolean );
	const place = { position: 'absolute', boxSizing: 'border-box', width: `${ width }px`, height: `${ height }px`, minHeight: 0, maxWidth: 'none', margin: 0, padding, overflow: 'hidden', pointerEvents: 'none' };
	if ( copied ) {
		place.visibility = 'hidden';
		old.inert = true;
		old.ariaHidden = 'true';
		[ old, ...its ].forEach( ( el ) => { el.removeAttribute( 'id' ); el.style.viewTransitionName = 'none'; } );
	}
	old.dataset.navigationLeft = '';
	copied && Object.assign( fresh.style, { boxSizing: 'border-box', minHeight: `${ height }px` } );
	return () => {
		// Of a page that was scrolled only what stood below the new one's top: over that is the header's place.
		// Where the row does not travel (between two sections, or it was scrolled away) nothing lies over it: only what stood
		// below the new row, with the card beside it, stays.
		const to = copied && rowOf( fresh );
		const rests = to && ( away || ! [ links, to ].some( travels ) );
		const over = ( rests ? ( travels( to ) ? to : to.parentElement ).getBoundingClientRect().bottom : fresh.getBoundingClientRect().top ) - top;
		Object.assign( old.style, place, { inset: `${ top + scrollY }px auto auto ${ left + scrollX }px` }, over > 0 && { clipPath: `inset(${ over }px 0 0)` } );
		looks.forEach( ( [ el, look ] ) => Object.assign( el.style, look ) );
		document.body.append( old );
		const row = rowOf( old );
		row && ( row.scrollLeft = at );
		const gone = () => {
			old.remove();
			copied && Object.assign( fresh.style, { boxSizing: '', minHeight: '' } );
		};
		old.animate( { opacity: [ 1, 0 ] }, { duration: ms( look.leave ), delay: copied ? ms( look.enterDelay ) : 0, easing: read( look.leaveEasing ), fill: 'forwards' } ).finished.then( gone, gone );
	};
}

/** Run the change in a view transition, or with config.transition drawn on the region, or at once. */
async function transition( update, signal, both, doc ) {
	if ( matchMedia( '(prefers-reduced-motion: reduce)' ).matches || document.visibilityState !== 'visible' ) {
		return update();
	}
	// Between two pages of a panel only the panel moves: the head and links they share stay still. Between two others
	// that have the row, all but the row and what stays with it: drawn on the region in every browser,
	// so that a script of the skin can move the row and its neighbour from their old places.
	const near = [ document, doc ].every( ( one ) => skin.panel && mainOf( one )?.querySelector( skin.panel.around ) );
	if ( ! near && ! WEBKIT && document.startViewTransition ) {
		// A transition the browser gives up on (a DOM update over its time limit on a slow device) still shows the page:
		// its promises are answered, so nothing is reported as an error.
		const moving = document.startViewTransition( () => update() );
		moving.finished.catch( () => {} );
		// From here the new page is drawn; before, a tap would be meant for the old one.
		moving.ready.then( () => tappable( moving ), () => {} );
		return moving.updateCallbackDone;
	}
	const move = ( ...how ) => ( both ? [ panelOf( document ) ] : near ? [ ...mainOf( document ).querySelectorAll( skin.panel.fades ) ] : [ mainOf( document ) ] ).map( ( el ) => el.animate( ...how ) );
	// The new page's stylesheets first: nothing is on screen from the end of the fade to the new page.
	await styles( doc );
	if ( signal?.aborted ) { return; }
	covered || emit( 'fading', { url: location.href } );
	// Between two pages of the panel's row the page left stays until the new one shows: it goes over that one, below.
	const leaving = covered || ( near && ! both ) ? [] : move( { opacity: 0 }, { duration: ms( look.leave ), easing: read( look.leaveEasing ), fill: 'forwards' } );
	const stop = () => leaving.forEach( ( one ) => one.cancel() );
	signal?.addEventListener( 'abort', stop, { once: true } );
	// Drawn in from the first frame the new page has: its scripts still take their time, and a page seen at rest would hop.
	// Where a placeholder stood nothing rises either: the page takes its place, under it while it goes.
	const arrive = ( fresh ) => {
		const bones = covered?.querySelector( ':scope > .' + bone ) || ( near && ! both ? mainOf( document ) : null );
		const fade = bones && lift( bones, fresh );
		return () => {
			move(
				{ opacity: [ 0, 1 ], ...( bones ? {} : { transform: [ `translateY(${ read( look.rise ) || 0 })`, 'none' ] } ) },
				{ duration: ms( look.enter ), delay: bones ? ms( look.enterDelay ) : 0, easing: read( look.enterEasing ), fill: 'backwards' }
			);
			// Not seen yet, not pressed yet: a press through what stands over it would meet a button nobody saw.
			near && bones && move( { pointerEvents: [ 'none', 'none' ] }, { duration: 20, delay: ms( look.enterDelay ), fill: 'backwards' } );
			fade?.();
		};
	};
	try {
		await Promise.all( leaving.map( ( one ) => one.finished ) ).catch( () => null );
		await update( arrive );
	} finally {
		signal?.removeEventListener( 'abort', stop );
		stop();
	}
}

/** Put a fetched page on screen, with its motion and, unless quiet (a refresh where it is), the focus moved. */
export async function show( doc, url, scroll, quiet, { feedback = null, current = () => true, commit = () => {}, refresh = false, signal } = {} ) {
	// A quiet refresh waits for a part at work (config.hold): replaced now, its press would seem lost. What was fetched
	// before that press was answered is old by then (the header's count), so it is asked for again. A newer change, or the
	// time limit (router.js), ends the wait. When that second page does not come, the one on screen stays: the first answer
	// was for the same sign-in, and its cards have the cart's truth.
	for ( let held = false; refresh && config.hold && ! doc.refused && current(); ) {
		if ( mainOf( document ).querySelector( config.hold ) ) {
			held = true;
			await new Promise( ( resolve ) => setTimeout( resolve, 50 ) );
		} else if ( held ) {
			held = false;
			try {
				const got = await load( url.href, signal );
				( { doc } = parse( got, url.href ) );
				if ( 500 === got.status ) { return null; }
			} catch ( error ) {
				if ( error?.state ) { throw error; }
				return null;
			}
		} else { break; }
	}
	if ( refresh && doc.refused ) { return null; }
	let fresh = null;
	const update = async ( arrive ) => ( fresh = await swap( doc, url, scroll, current, commit, refresh, arrive ) );
	await ( quiet ? update() : transition( update, signal, panelOf( document ) && panelOf( doc ), doc ) );
	if ( ! fresh || ! current() ) { return fresh; }
	if ( feedback ) {
		const target = fresh.querySelector( feedback.focus );
		if ( target ) {
			if ( ! target.matches( 'a[href],button,input,select,textarea,summary,[tabindex]' ) ) { target.tabIndex = -1; }
			target.focus( { preventScroll: true, focusVisible: feedback.focusVisible } );
		}
		const announcement = fresh.querySelector( feedback.announce );
		region().textContent = ( feedback.attribute ? announcement?.getAttribute( feedback.attribute ) : announcement?.textContent ) || '';
	}
	quiet || land( fresh );
	return fresh;
}

region();
