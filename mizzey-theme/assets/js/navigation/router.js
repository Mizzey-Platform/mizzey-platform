/**
 * The router (README.md, "How a change runs"): a link to a page of this site changes the content region in place;
 * the persistent parts stay, with what the new page changes in them. Loaded only on pages the server lets change in
 * place; should the Interactivity runtime's calls be missing (swap.js asks for them), every link loads in full.
 *
 * - The page is fetched as a browser loads it, with the visitor's cookies, revalidated with the server, from this
 *   origin only. A drawn 404 or 410 page shows in place at its address, a drawn 500 page at the address shown; any
 *   other error, another origin, a refusal or the timeout loads the address in full. Of two quick taps the last wins
 *   (the first request is aborted); a second tap on the link loading, or a tap on the page shown, sends nothing.
 * - Changed with the region: the title, the head (config.head), new stylesheets (waited for), the body's classes,
 *   the page's script data, the parts it keeps at the end of the body, the classic scripts and script modules it has
 *   and this page has not, the Interactivity state and islands (stopped on the old region, started on the new).
 * - In the persistent parts (config.persist): the current item of every menu, and config.sync part for part.
 * - A page the browser shows again from its caches (Back to a page loaded in full) is refreshed in place, quietly.
 * - Focus lands on the new main heading or the region, the title is said in a polite live region, one history entry
 *   per change (Back and Forward change in place, with the scroll put back), a new page opens at the top.
 * - Motion: a same-document view transition (the stylesheet draws it), or config.transition on the region where a
 *   view transition cannot be used; none under reduced motion.
 * - Loading look: the tapped link pressed; progress.js (start as the request starts, done) draws the rest (README.md,
 *   "The loading look").
 * - swap.js checks the fetched page (parse) and puts it on screen; it and prefetch.js (intent and idle prefetch, the memory cache,
 *   speculation rules) load after the page, on idle, or at the first change if it comes sooner.
 */

import '@wordpress/interactivity';
import { config, router } from 'in-place-navigation';
import { emit } from 'in-place-navigation/events';

const html = document.documentElement;
const list = config.fullLoad || {};
const REGION = config.region || 'main';

// The runtime's own mark on this load's history entries: it loads an entry without it in full.
const session = history.state?.wpInteractivityId;

const mainOf = ( doc ) => doc.querySelector( REGION );
const languageOf = ( url ) => ( ( list.languages || [] ).includes( url.pathname.split( '/' )[ 1 ] ) ? url.pathname.split( '/' )[ 1 ] : '' );
const page = ( url ) => url.pathname + url.search;

// The page on screen (its address without the part, its history entry's key), the change under way and the scroll
// of each entry.
let shown = page( location );
let key = history.state?.navigationKey || String( Date.now() );
let shownKey = key;
let token = 0;
let request = null;
let queue = Promise.resolve();
// Reloaded, or come back to, the page stands where it was left at once, not when its quiet refresh arrives.
history.state?.navigationScroll && scrollTo( 0, history.state.navigationScroll );
let lastScroll = scrollY;
let scrolling = 0;
let loading = '';
/** The change could not be made in place and its address is loading in full: the change's look stays until it is here. */
let whole = false;
let progress = null;
const positions = new Map();

// The fetch may belong to a prefetch and have no signal of its own. Stop waiting for it on every abort.
const until = ( promise, signal ) => new Promise( ( resolve, reject ) => {
	const aborted = () => reject( signal.reason );
	signal.addEventListener( 'abort', aborted );
	Promise.resolve( promise ).then( resolve, reject );
	signal.aborted && aborted();
} );

// The change is over. Ending its request, also one answered, clears its timer and its loading line and stops listening
// for the leaving (go).
const idle = () => {
	request?.abort();
	// A page on its way in full kept the loading look its request had (go).
	whole && progress?.done();
	request = null;
	quietly = loading = '';
	whole = false;
	html.dataset.navigationState = 'ready';
	press( null );
};
const cancel = () => {
	++token;
	idle();
};
// A move on the page shown ends a change on its way to another page, never a quiet refresh of this one: what it shows
// may be from before a sign-out.
let quietly = '';
const stay = ( own ) => {
	// A page on its way in full is stopped first, or it would land over this one (going.js, halt). Not in cancel, which
	// also runs just after a press that leaves. Where it may not be stopped this page loads in its place: true.
	// `own`: an entry of the page shown, as a window's is (overlay-motion.js), which may be on its way out for that page.
	const halted = ! own && router.halt?.();
	quietly && ! halted ? press( null ) : cancel();
	halted && location.reload();
	return halted;
};

const saveScroll = () => {
	clearTimeout( scrolling );
	// Read here, not from the scroll event: a page left before its next frame never sends it.
	if ( quietly || ! loading ) { lastScroll = scrollY; }
	if ( key !== shownKey ) { return; }
	positions.set( key, lastScroll );
	if ( history.state?.navigationKey === key ) {
		history.replaceState( { ...history.state, navigationScroll: lastScroll }, '' );
	}
};

/** The tapped link, pressed (config.pressed) until its page is shown. */
let pressed = null;
const press = ( link ) => {
	pressed?.classList.remove( config.pressed );
	( pressed = link )?.classList.add( config.pressed );
};

/** Whether a link changes the page in place (README.md, "What loads in full"). */
function inPlace( link, event ) {
	if ( router.off || ! mainOf( document ) || ! ( link instanceof HTMLAnchorElement ) || ! link.href || link.closest( '[data-navigation="off"]' ) ) {
		return false;
	}
	if ( event && ( event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) ) {
		return false;
	}
	const target = link.getAttribute( 'target' );
	const url = new URL( link.href );
	const file = url.pathname.split( '/' ).pop();
	return ! (
		( target && target !== '_self' ) ||
		( list.attributes || [] ).some( ( name ) => link.hasAttribute( name ) ) ||
		url.origin !== location.origin ||
		( url.hash && page( url ) === shown ) ||
		languageOf( url ) !== languageOf( location ) ||
		/\.php$/.test( url.pathname ) ||
		( ( list.paths || [] ).some( ( p ) => url.pathname.startsWith( p ) ) && ! ( list.except || [] ).some( ( p ) => ( url.pathname + '$' ).startsWith( p ) ) ) ||
		( list.params || [] ).some( ( name ) => url.searchParams.has( name ) ) ||
		( file.includes( '.' ) && ( list.extensions || [] ).includes( file.split( '.' ).pop().toLowerCase() ) )
	);
}

/**
 * Go to an address in place (README.md, "go"). push: a new history entry (a link); otherwise the entry is there
 * (Back, Forward) and scroll is where it was. quiet: a page refreshed where it is (no feedback, no focus move). given:
 * the page already fetched (a promise from prefetch.js). again: a page just loaded in full, which a failure never loads
 * once more: what failed then would fail each time, without an end. delay batches actions while aborting older intent at once;
 * feedback refocuses a control and announces its result, suppressing page-level motion and dimming.
 */
async function go( href, { push = true, scroll = null, quiet = false, given = null, again = false, delay = 0, feedback = null } = {} ) {
	if ( quiet && loading ) { return; }
	const link = Object.assign( document.createElement( 'a' ), { href } );
	// A newer press wins over a page still on its way in full, which would otherwise land over it (going.js, halt).
	if ( ( ! quiet && router.halt?.() ) || ! inPlace( link ) ) {
		cancel();
		location.assign( href );
		return;
	}
	history.scrollRestoration = 'manual';
	const silent = quiet || !! feedback;
	request?.abort();
	whole = false;
	const mine = ++token;
	quietly = quiet;
	const { signal } = ( request = new AbortController() );
	// Too long: its page loads in full, and the loading look stays until that page is here (fail, idle).
	const timer = setTimeout( () => { whole = true; request.abort(); }, config.timeout || 15000 );
	signal.addEventListener( 'abort', () => { clearTimeout( timer ); whole || progress?.done(); } );
	// The page may be left: Safari stops the fetch then, and that failure loads nothing in full. Not a cancel, since the
	// browser also says it for a press that leaves nothing (an address of an email or a phone, a file).
	let left = false;
	addEventListener( 'beforeunload', () => { left = true; }, { signal } );
	// A later tap took over: it is that one's to finish. Otherwise the address loads in full.
	const fail = ( error ) => {
		if ( mine === token ) {
			// Drawn for another state of the sign-in (error.state): loaded in full whatever is open, typed or pressed.
			// Never over a form on its way (going.js, sent): its own answer is the page that comes.
			const full = ! again && ! router.sent?.() && ( !! error?.state || ! ( left || ( quiet && ( router.typed || document.querySelector( 'dialog[open]' ) ) ) ) );
			if ( full ) {
				whole = true;
				// The state, and so the look, goes back only when that page does not come (cancel: Escape, a newer press).
				clearTimeout( timer );
				setTimeout( () => mine === token && idle(), config.timeout || 15000 );
			} else {
				idle();
			}
			emit( 'failed', { url: href, reason: String( error?.message || error ), full } );
			if ( full ) {
				// At its own address already, with a part named: an assign would only scroll, and leave a half-made page.
				push && ! ( link.hash && page( link ) === page( location ) ) ? location.assign( href ) : location.reload();
			}
		}
	};
	loading = href;
	html.dataset.navigationState = 'loading';
	// What puts the page on screen, loaded on idle with prefetch, or now, while the page is fetched.
	// Both are asked for at once: one after the other would cost the first change a round trip more.
	const modules = Promise.all( [ import( 'in-place-navigation/swap' ), import( 'in-place-navigation/progress' ) ] );
	// An early rejection must also be handled if a delayed or abandoned change never awaits the modules.
	modules.catch( () => {} );
	let renderer;
	let doc;
	let url;
	let status;
	try {
		[ renderer, { progress } ] = await until( modules, signal );
		delay && await until( renderer.rest( delay ), signal );
		// progress.js owns the timing, counted from here, after an action's own delay (the line and the skeletons after
		// config.wait); a quiet refresh shows none.
		quiet || progress.start( href, pressed, !! feedback );
		// Actions revalidate. History is a page change and may use a valid cached page.
		const got = await until( given || ( ! feedback && router.take?.( href, signal ) ) || renderer.load( href, signal ), signal );
		// Answered: the page was not left.
		left = false;
		status = got.status;
		// What the answer is checked by (swap.js, parse), loaded after the page: not in the first load.
		( { doc, url } = renderer.parse( got, href ) );
		given || router.keep?.( href, got );
	} catch ( error ) {
		fail( error );
		return;
	}
	queue = queue.then( async () => {
		if ( mine !== token ) { return; }
		const commit = () => {
			// A drawn 500 page shows at the address shown: there is no page at the new one to come back to.
			if ( push && 500 !== status ) {
				saveScroll();
				key = Date.now() + Math.random().toString( 36 ).slice( 2, 6 );
				history.pushState( { wpInteractivityId: session, navigationKey: key, navigationScroll: scroll || 0 }, '', url.href );
			}
			shown = page( location );
			shownKey = key;
			lastScroll = scroll || 0;
			quiet || ( config.analytics && window[ config.analytics ]?.( { url: location.href, title: doc.title } ) );
		};
		try {
			const fresh = await until( renderer.show( doc, url, scroll, silent, { feedback, current: () => mine === token && ! signal.aborted, commit, refresh: quiet, signal } ), signal );
			if ( mine !== token ) { return; }
			if ( ! fresh && ! quiet ) { throw new Error( 'swap timed out' ); }
			lastScroll = scrollY;
			idle();
			fresh && emit( 'ready', { root: fresh, url: url.href, title: document.title } );
		} catch ( error ) {
			fail( error );
		}
	} );
	return queue;
}

if ( mainOf( document ) ) {
	Object.assign( router, { go, inPlace, cancel, shown: () => shown, busy: () => !! loading } );
	history.scrollRestoration = 'manual';
	history.replaceState( { ...history.state, navigationKey: key }, '' );
	addEventListener( 'scroll', () => {
		if ( ! loading ) { clearTimeout( scrolling ); scrolling = setTimeout( saveScroll, 150 ); }
	}, { passive: true } );
	// Kept whole by the browser, it would come back with the change it was left in.
	addEventListener( 'pagehide', () => { saveScroll(); cancel(); } );
	document.addEventListener( 'click', ( event ) => {
		const link = event.target.closest?.( 'a[href]' );
		// A part of the page shown, also at an address the page's own script gave it (an address form): the browser goes
		// there, and Back returns to here. Not while Back or Forward loads: the address is then another entry's already.
		if ( link?.hash && key === shownKey && page( link ) === page( location ) ) {
			shown = page( link );
			lastScroll = scrollY;
		}
		if ( link && inPlace( link, event ) ) {
			event.preventDefault();
			// The press a double tap repeats (swap.js).
			router.tap = event;
			press( link );
			// The page shown, or the one loading, is not asked for again.
			if ( quietly || loading !== link.href ) {
				const run = page( link ) === shown ? () => { stay(); scrollTo( 0, 0 ); } : () => go( link.href );
				// An open overlay takes its entry back first (overlay-motion; see the navigation README).
				document.dispatchEvent( new CustomEvent( 'mizzey-leave', { cancelable: true, detail: { go: run } } ) ) && run();
			}
		}
	} );
	addEventListener( 'popstate', ( event ) => {
		// A link to a part of this page: an entry of the browser's own, which it puts in place itself (WebKit before this
		// event). It gets a key and the runtime's own mark (without it, the
		// runtime loads the entry in full); the entry left keeps the scroll it had.
		if ( ! event.state && page( location ) === shown ) {
			stay();
			positions.set( shownKey, lastScroll );
			history.replaceState( { wpInteractivityId: session, navigationKey: key = shownKey = String( Date.now() ) }, '' );
			return;
		}
		saveScroll();
		// An entry of an earlier load of the page: the Interactivity runtime loads it in full, which nothing may stop.
		const earlier = event.state?.wpInteractivityId && event.state.wpInteractivityId !== session;
		if ( earlier ? cancel() : stay( event.state?.navigationKey === shownKey ) ) { return; }
		key = event.state?.navigationKey || String( Date.now() );
		// The page shown (also its own entry after an option changed its address), or an entry of an earlier
		// load of the page (the Interactivity runtime loads it in full).
		if ( page( location ) === shown || key === shownKey ) {
			shown = page( location );
			shownKey = key;
			lastScroll = positions.get( key ) ?? event.state?.navigationScroll ?? 0;
			scrollTo( 0, lastScroll );
			return;
		}
		earlier || go( location.href, { push: false, scroll: positions.get( key ) ?? event.state?.navigationScroll ?? 0 } );
	} );
	// A page shown again by Back or Forward from the browser's caches may be from before a sign-in, a sign-out or a cart
	// change: it is asked for again and, quietly, put where the shopper is. The test reads the load's type: back_forward or reload.
	addEventListener( 'pageshow', ( { persisted } ) => {
		const type = performance.getEntriesByType?.( 'navigation' )[ 0 ]?.type;
		( persisted || /^[br]/.test( type ) ) && go( location.href.split( '#' )[ 0 ], { push: false, scroll: scrollY, quiet: true, again: ! persisted && 'reload' === type } );
	} );
	html.dataset.navigationState = 'ready';
	// The rest (the swap, prefetch, the memory cache, speculation rules) after the page has loaded, on idle, or after
	// two seconds on a page never idle.
	const later = () => ( self.requestIdleCallback || ( ( fn ) => setTimeout( fn, 1000 ) ) )( () => Promise.allSettled( [ import( 'in-place-navigation/progress' ), import( 'in-place-navigation/swap' ), import( 'in-place-navigation/prefetch' ) ] ), { timeout: 2000 } );
	'complete' === document.readyState ? later() : addEventListener( 'load', later, { once: true } );
}
