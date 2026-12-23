/**
 * The memory cache (README.md, "Prefetch and the memory cache"): the pages fetched in the last config.cache.ttl ms,
 * at most config.cache.entries, so a page seen or prefetched shows at once. Kept only when the server allows it: a
 * page marked no-store or private, or drawn for a signed-in visitor (config.cache.private, a body class), is used once
 * within config.cache.once ms of its prefetch and never kept. Emptied on the events of config.cache.clear (on
 * document, and through jQuery where the page has it), when the page comes back from the back-forward cache, and with
 * every full load (sign in, sign out, an order placed load in full).
 */

import { config, router } from 'in-place-navigation';

/** Fetch a page as a browser loads it: { status, ok, url, redirected, type, control, text } (swap.js, load). */
router.load = ( ...args ) => import( 'in-place-navigation/swap' ).then( ( module ) => module.load( ...args ) );

const rules = config.cache || {};
const pages = new Map();
const keyOf = ( href ) => href.split( '#' )[ 0 ];

/** Whether a fetched page may be kept and shown again. */
const storable = ( got ) => got.ok && ! /no-store|private/i.test( got.control ) && ! new RegExp( `<body[^>]*class="[^"]*\\b${ rules.private || '-' }\\b` ).test( got.text );

/** The region's words of a page, its scripts left out: what a refresh compares. */
const words = ( text ) => {
	const region = new DOMParser().parseFromString( text, 'text/html' ).querySelector( config.region );
	region?.querySelectorAll( 'script, style' ).forEach( ( el ) => el.remove() );
	return region?.textContent.replace( /\s+/g, ' ' );
};

/**
 * Keep a page, or a prefetch on its way (a promise): a page fetched that may not be kept is dropped, a prefetch the
 * limit refused (429) is no page at all, so a tap asks for it itself, the oldest goes
 * when there are more than the cap.
 */
export function keep( href, page ) {
	const key = keyOf( href );
	if ( pages.get( key )?.page === page ) {
		return;
	}
	pages.delete( key );
	if ( page.then || storable( page ) ) {
		const entry = { page: Promise.resolve( page ).then( ( got ) => ( 429 === got.status ? null : got ) ).catch( () => null ), at: Date.now() };
		entry.page.then( ( got ) => { entry.done = !! got; entry.storable = !! got && storable( got ); } );
		pages.set( key, entry );
		pages.size > ( rules.entries || 10 ) && pages.delete( pages.keys().next().value );
	}
}

/**
 * Once a page shown from memory (one that was in before it was asked for, not a prefetch still on its way) is on screen, it is fetched again; if its region now says something else and no
 * field has the focus, the new one replaces it where it is, without moving the scroll or the focus.
 */
const refresh = ( key, old ) => document.addEventListener( 'navigation:ready', async ( event ) => {
	const got = ! router.busy() && keyOf( event.detail.url ) === key && ( await router.load( key, undefined, true ).catch( () => null ) );
	if ( got && storable( got ) ) {
		keep( key, got );
		! router.busy() && ! document.querySelector( 'dialog[open]' ) && keyOf( location.href ) === key && ! document.activeElement?.closest( 'input, select, textarea, [contenteditable]' ) && words( got.text ) !== words( old.text ) && router.go( key, { push: false, scroll: scrollY, quiet: true, given: got } );
	}
}, { once: true } );

/**
 * The page kept for an address, as a promise, or null. A page kept that may not be shown again (a prefetch the
 * server marked no-store, used or older than config.cache.once) is fetched now instead.
 */
export function take( href, signal ) {
	const key = keyOf( href );
	const entry = pages.get( key );
	const age = entry && Date.now() - entry.at;
	const ready = entry?.done;
	if ( ! entry || age > ( rules.ttl || 300000 ) ) {
		pages.delete( key );
		return null;
	}
	return entry.page.then( ( got ) => {
		if ( ! got || ( ! storable( got ) && ( entry.used || age > ( rules.once || 10000 ) ) ) ) {
			pages.delete( key );
			return router.load( href, signal );
		}
		entry.used = true;
		storable( got ) && ready && age > ( rules.fresh || 0 ) ? refresh( key, got ) : storable( got ) || pages.delete( key );
		return got;
	} );
}

/** Whether a page is kept, or on its way, for an address. */
export const has = ( href ) => pages.has( keyOf( href ) );

/** Whether a page is kept and already here for an address: a change to it shows at once (no loading look). */
export const ready = ( href ) => {
	const entry = pages.get( keyOf( href ) );
	return !! entry?.done && Date.now() - entry.at <= ( rules.ttl || 300000 ) && ( entry.storable || ( ! entry.used && Date.now() - entry.at <= ( rules.once || 10000 ) ) );
};

/** Empty the cache. */
export const clear = () => pages.clear();

( rules.clear || [] ).forEach( ( name ) => {
	document.addEventListener( name, clear, true );
	self.jQuery?.( document.body ).on( name, clear );
} );
addEventListener( 'pageshow', ( event ) => event.persisted && clear() );
