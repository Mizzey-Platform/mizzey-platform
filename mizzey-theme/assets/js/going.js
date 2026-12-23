/**
 * On the way to another page (specs/071 FR-020 to FR-022; the owner's word of 22 December 2026): the pressed link keeps
 * its pressed look until the next page is here, and in a bar of places (the account's section links, the header's
 * category links, the tab bar) the look of the current place moves to the pressed one at once.
 *
 * Only the look moves: `is-chosen` on the pressed place, `is-left` on the current one. `aria-current` stays the page's
 * own and changes with the page. The look returns when the change fails, is cancelled or the page is shown again from
 * the browser's cache; of two quick presses the last one wins. A change in place is read from the layer's state on
 * <html> (`data-navigation-state`), so this works the same for a page put in place and for one that loads in full,
 * where the loading line is early-taps.js's.
 *
 * Imported by header-lazy.js once the page has loaded, with its stylesheet, so neither is in a page's budget.
 */
const html = document.documentElement;
const PLACES = '.mizzey-account-nav__links, .mizzey-header__links, .mizzey-tabbar';
/** A link whose page never comes lets go after this long, in ms. */
const GIVE_UP = 15000;

let letGo = () => {};
/** The link on its way: { link, full, at, timer }. */
let held = null;
/** The bar whose look moved: { group, chosen, left }. */
let moved = null;
/** The last plain press, until the layer says that it is loading for it. */
let asked = null;
/** The pointer: whether it is up, and when it last went down (header.js keeps a quick tap's press for SHOWN ms). */
let up = true;
let downAt = 0;
const SHOWN = 160;
/** Safari, and every browser on an iPhone: it stops drawing the page as soon as another starts to load. */
const FREEZES = navigator.vendor?.startsWith( 'Apple' );

/**
 * The account's filled pill slides from the place it is on to the chosen one (account-hub.css). In a change in place
 * only: WebKit holds a page's motion while the next page loads in full, so there the look moves with no slide.
 */
function slide( list, from, to ) {
	const at = ( link ) => {
		const box = link.getBoundingClientRect();
		const all = list.getBoundingClientRect();
		const start = 'rtl' === getComputedStyle( list ).direction ? all.right - box.right : box.left - all.left;
		Object.entries( { start, top: box.top - all.top, width: box.width, height: box.height } )
			.forEach( ( [ name, value ] ) => list.style.setProperty( `--mizzey-pill-${ name }`, `${ value }px` ) );
	};
	at( from );
	list.classList.add( 'is-moving' );
	void list.offsetWidth; // its place is taken at once; only what follows moves
	at( to );
}

const tell = () => document.dispatchEvent( new CustomEvent( 'mizzey-place' ) );

function putBack() {
	if ( ! moved ) {
		return;
	}
	moved.chosen.classList.remove( 'is-chosen' );
	moved.left?.classList.remove( 'is-left' );
	moved.group.querySelector( '.is-moving' )?.classList.remove( 'is-moving' );
	moved = null;
	tell();
}

function choose( link, full ) {
	const group = link.closest( PLACES );
	const before = moved?.group === group ? moved.chosen : null;
	putBack();
	if ( ! group || link.hasAttribute( 'aria-current' ) ) {
		return;
	}
	const left = group.querySelector( '[aria-current]' );
	moved = { group, chosen: link, left };
	link.classList.add( 'is-chosen' );
	left?.classList.add( 'is-left' );
	if ( ! full && left && group.matches( '.mizzey-account-nav__links' ) ) {
		slide( link.closest( 'ul' ), before || left, link );
	}
	tell();
}

/**
 * From one section of the account to another the head names the new one at once (specs/071 FR-025): its words in the
 * place they have, kept as high as it is until the placeholder stands under it (navigation.css): the breadcrumb its
 * name, as its link has it, and the H1 its page's title (`data-title`). The Wishlist's title stands elsewhere, so its
 * link has none and the H1 keeps its words until the placeholder is here. The Overview has a head of its own, so to it
 * nothing changes.
 */
let named = [];
function name( link ) {
	const head = link && document.querySelector( '.mizzey-account__head' );
	const [ , ...sections ] = head ? document.querySelectorAll( '.mizzey-account-nav__links a' ) : [];
	const to = sections.find( ( section ) => section.href === link.href );
	named.forEach( ( { el, words } ) => { el.textContent = words; el.style.minBlockSize = ''; } );
	named = to ? [ ...head.querySelectorAll( '.mizzey-account__crumbs [aria-current], h1' ) ].map( ( el ) => ( { el, words: el.textContent } ) ) : [];
	named.forEach( ( { el } ) => {
		const title = 'H1' === el.tagName;
		title && ( el.style.minBlockSize = `${ el.offsetHeight }px` );
		el.textContent = title ? to.dataset.title || el.textContent : to.textContent;
	} );
}

function release() {
	if ( held ) {
		clearTimeout( held.timer );
		held.link.classList.remove( 'is-pressed' );
		held = null;
	}
}

function clear() {
	name( null );
	release();
	putBack();
}

/** A change with no press of its own, as Back is: the link held goes, and the section at the address it goes to shows. */
function returning() {
	release();
	const link = [ ...document.querySelectorAll( '.mizzey-account-nav__links a:not([aria-current])' ) ].find( ( one ) => one.href === location.href );
	link ? choose( link, false ) : putBack();
	name( link );
}

function take( link, full ) {
	release();
	letGo(); // the short press of header.js ends here, and this one goes on
	link.classList.add( 'is-pressed' );
	held = { link, full, at: performance.now(), timer: full ? setTimeout( stopped, GIVE_UP ) : 0 };
	choose( link, full );
	name( full ? null : link );
}

/** A full load that was stopped: the line goes too, also the one early-taps.js is still waiting to show. */
function stopped() {
	if ( ! held?.full ) {
		return;
	}
	clear();
	const line = () => held || html.classList.remove( 'mizzey-nav' );
	line();
	setTimeout( line, 350 );
}

/** The press is drawn first and the page asked for after, one frame later; a newer press or Escape in between wins.
    An open window's step in the browser's history is taken back first (overlay-motion.js), so Back is this page, closed. */
function follow( link ) {
	let gone = false;
	const go = () => {
		if ( ! gone && held?.link === link ) {
			gone = true;
			document.dispatchEvent( new CustomEvent( 'mizzey-leave', { cancelable: true, detail: link.href } ) ) && location.assign( link.href );
		}
	};
	requestAnimationFrame( () => requestAnimationFrame( go ) );
	setTimeout( go, 100 ); // no frame comes while the page is hidden
}

/** A press that leads to another page: not a new tab, a file or a place on this page. A file the store
 * may refuse with a page of its own says its `type`, never `download`, which would save that page as the file. */
function leading( event ) {
	const link = event.target.closest?.( 'a[href]' );
	if ( ! link || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || ( link.target && '_self' !== link.target ) || link.matches( '[download],[type]' ) ) {
		return null;
	}
	const to = new URL( link.href, location.href );
	const here = to.pathname + to.search === location.pathname + location.search;
	return to.origin === location.origin && ! ( here && link.href.includes( '#' ) ) ? link : null;
}

/** A product was saved, on this page or in a panel over it: the header's heart moves once (going.css). */
function saved( event ) {
	const heart = event.detail && [ ...document.querySelectorAll( '.mizzey-header__wishlist' ) ].find( ( el ) => el.getClientRects().length );
	if ( heart ) {
		heart.classList.remove( 'is-popping' );
		void heart.offsetWidth; // starts again when one is still running
		heart.classList.add( 'is-popping' );
		heart.addEventListener( 'animationend', () => heart.classList.remove( 'is-popping' ), { once: true } );
	}
}

export function start( end ) {
	letGo = end;
	const sheet = document.createElement( 'link' );
	sheet.rel = 'stylesheet';
	sheet.href = new URL( `../css/going.css${ new URL( import.meta.url ).search }`, import.meta.url ).href;
	document.head.append( sheet );

	addEventListener( 'pointerdown', () => { up = false; downAt = performance.now(); }, true );
	addEventListener( 'pointerup', () => { up = true; }, true );
	addEventListener( 'click', ( event ) => {
		const link = leading( event );
		asked = link && { link, at: performance.now() };
	}, true );
	// A change in flight gives way to a page loaded in full (an iPhone sends no beforeunload; navigation/router.js).
	const giveWay = () => import( 'in-place-navigation' ).then( ( { router } ) => router.cancel?.() ).catch( () => {} );
	addEventListener( 'submit', ( event ) => event.defaultPrevented || giveWay() );
	// Last in the click's path, so whoever answers the press in place has said so.
	addEventListener( 'click', ( event ) => {
		if ( asked && ! event.defaultPrevented ) {
			const { link } = asked;
			take( link, true );
			giveWay();
			asked = null;
			if ( FREEZES ) {
				event.preventDefault();
				follow( link );
			}
		}
	} );
	new MutationObserver( () => {
		const loading = 'loading' === html.dataset.navigationState;
		// An open panel closes first, so the layer's answer may come a moment after the press.
		if ( loading && asked && performance.now() - asked.at < 1000 ) {
			take( asked.link, false );
			asked = null;
		} else if ( loading ) {
			held?.full || returning();
		} else {
			if ( ! held?.full ) {
				clear();
			}
			// A link tapped while another change was loading, one that opened a panel for instance: header.js keeps the
			// press of any link until the loading is over, so it ends here.
			if ( up && performance.now() - downAt >= SHOWN ) {
				letGo();
			}
		}
	} ).observe( html, { attributes: true, attributeFilter: [ 'data-navigation-state' ] } );
	document.addEventListener( 'mizzey-wishlist-changed', saved );
	addEventListener( 'pageshow', ( event ) => event.persisted && clear() );
	// My Account left in full: no page transition. Chromium writes an error in the next page's console when that page has
	// none (base.css), and only ending it here, with its promises answered, prevents that (specs/071 FR-025).
	addEventListener( 'pageswap', ( { viewTransition } ) => {
		if ( viewTransition && document.querySelector( '.mizzey-account' ) ) {
			[ 'ready', 'finished', 'updateCallbackDone' ].forEach( ( key ) => viewTransition[ key ]?.catch( () => {} ) );
			viewTransition.skipTransition();
		}
	} );
	addEventListener( 'keydown', ( event ) => 'Escape' === event.key && stopped() );
	// The browser's own Stop. A second press ends the first load too, and is on its way itself by then.
	window.navigation?.addEventListener( 'navigateerror', () => held && performance.now() - held.at > 100 && stopped() );
}
