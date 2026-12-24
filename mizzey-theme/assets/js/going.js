/**
 * On the way to another page (specs/071 FR-020 to FR-022; the owner's word of 22 December 2026): the pressed link keeps
 * its pressed look until the next page is here, and in a bar of places (the account's section links, the header's
 * category links, the tab bar) the look of the current place moves to the pressed one at once. The account's section
 * links go with a press on the same place anywhere else.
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
const ROW = '.mizzey-account-nav__links';
const PLACES = `${ ROW }, .mizzey-header__links, .mizzey-tabbar`;
/** A link whose page never comes lets go after this long, in ms. */
const GIVE_UP = 15000;

let letGo = () => {};
/** The link on its way: { link, full, at, timer }. */
let held = null;
/** The bars whose look moved: the bar, and its { chosen, left }. */
const moved = new Map();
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

/** The header's bar follows its links (header-lazy.js), which reads the layout: told for that row alone. */
const tell = ( group ) => group.matches( '.mizzey-header__links' ) && document.dispatchEvent( new CustomEvent( 'mizzey-place' ) );

function restore( { chosen, left }, group ) {
	chosen.classList.remove( 'is-chosen' );
	left?.classList.remove( 'is-left' );
	group.querySelector( '.is-moving' )?.classList.remove( 'is-moving' );
	moved.delete( group );
	tell( group );
}

/** The look goes back in every bar, but for those a press moves on. */
const putBack = ( ...but ) => moved.forEach( ( look, group ) => but.includes( group ) || restore( look, group ) );

function choose( link, full ) {
	const group = link.closest( PLACES );
	const before = moved.get( group );
	before && restore( before, group );
	if ( ! group || link.hasAttribute( 'aria-current' ) ) {
		return;
	}
	const left = group.querySelector( '[aria-current]' );
	moved.set( group, { chosen: link, left } );
	link.classList.add( 'is-chosen' );
	left?.classList.add( 'is-left' );
	if ( ! full && left && group.matches( ROW ) ) {
		slide( link.closest( 'ul' ), before?.chosen || left, link );
	}
	tell( group );
}

/**
 * From one section of the account to another the head names the new one at once (specs/071 FR-025): its words in the
 * place they have, kept as high as it is until the placeholder stands under it (navigation.css): the breadcrumb its
 * name, as its link has it, and the H1 its page's title (`data-title`). The Wishlist's title stands elsewhere, so its
 * link has none and the H1 keeps its words until the placeholder is here. The Overview has a head of its own, so to it
 * nothing changes. `data-for` says whose title it is by then, since Profile's has a size of its own (account-hub.css).
 */
let named = [];
function name( link ) {
	const head = link && document.querySelector( '.mizzey-account__head' );
	const [ , ...sections ] = head ? document.querySelectorAll( '.mizzey-account-nav__links a' ) : [];
	const to = sections.find( ( section ) => section.href === link.href );
	named.forEach( ( { el, words } ) => { el.textContent = words; el.style.minBlockSize = ''; delete el.dataset.for; } );
	named = to ? [ ...head.querySelectorAll( '.mizzey-account__crumbs [aria-current], h1' ) ].map( ( el ) => ( { el, words: el.textContent } ) ) : [];
	named.forEach( ( { el } ) => {
		const title = 'H1' === el.tagName;
		if ( title ) {
			el.style.minBlockSize = `${ el.offsetHeight }px`;
			to.dataset.title && ( el.dataset.for = to.dataset.navigationSkeleton || 'section' );
		}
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
	putBack( link?.closest( PLACES ) );
	link && choose( link, false );
	name( link );
}

/** Once the pressed look has been painted. */
const painted = ( then ) => requestAnimationFrame( () => setTimeout( then ) );

/** When a page was last asked for in full, by a link, a search or a change that failed; 0 when none is on its way. It
    outlasts the look, which ends after a while: a slow page may still land. */
let coming = 0;

function take( link, full ) {
	release();
	full && ( coming = performance.now() );
	letGo(); // the short press of header.js ends here, and this one goes on
	link.classList.add( 'is-pressed' );
	const mine = held = { link, full, at: performance.now(), timer: full ? setTimeout( stopped, GIVE_UP ) : 0 };
	const own = link.closest( PLACES );
	// A link that stands elsewhere (a tile of the Overview, the header's menu, the tab bar) moves the look of the account's
	// row too. Its slide and the head's words read the layout, so in place they follow once the press has been painted.
	const twin = own?.matches( ROW ) ? null : [ ...document.querySelectorAll( `${ ROW } a` ) ].find( ( one ) => one.href === link.href );
	putBack( own, twin?.closest( ROW ) );
	choose( link, full );
	const rest = () => {
		twin && choose( twin, full );
		name( full ? null : link );
	};
	full || own?.matches( ROW ) ? rest() : painted( () => mine === held && rest() );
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
		event.target.closest?.( 'a[href]' ) || act();
	}, true );
	// A change in flight gives way to a page loaded in full (an iPhone sends no beforeunload; navigation/router.js).
	const giveWay = () => import( 'in-place-navigation' ).then( ( { router } ) => router.cancel?.() ).catch( () => {} );
	// When something was last done that may have sent a request of its own, a save for instance: any press but one on a
	// link that leads somewhere, a field changed, a form. And when a form last left for its own page.
	let acted = -GIVE_UP;
	let sent = -GIVE_UP;
	const lately = ( at ) => performance.now() - at < GIVE_UP;
	const act = () => { acted = Math.max( acted, performance.now() ); };
	[ 'submit', 'change' ].forEach( ( name ) => addEventListener( name, act, true ) );
	addEventListener( 'submit', ( event ) => {
		if ( event.defaultPrevented || ( event.target?.target && '_self' !== event.target.target ) ) {
			return;
		}
		// It takes the place of a link's page on its way. One that posts may save, so no later press stops it; a search is
		// a page asked for like any other.
		const method = event.submitter?.formMethod || event.target?.method;
		if ( 'dialog' === method ) {
			return;
		}
		const now = performance.now();
		[ sent, coming ] = 'get' === method ? [ sent, now ] : [ now, 0 ];
		clear();
		giveWay();
	} );
	// A change that failed and loads in full keeps its look (navigation/router.js) until that load is stopped.
	let fallback = 0;
	document.addEventListener( 'navigation:failed', ( { detail } ) => { fallback = detail.full ? coming = performance.now() : 0; } );
	const halted = () => {
		// Not when a newer change is what stopped it: that one says so (the observer below) before this runs.
		const at = fallback;
		sent = -GIVE_UP;
		at && setTimeout( () => at === fallback && giveWay() );
		stopped();
	};
	/**
	 * For the router, before a newer move on this page (a press, Back): a page on its way in full, by its link or by a
	 * change that failed, is stopped, or it would land over the newer one (specs/071 FR-021). That cuts every request of
	 * this page, so after something that may be saving (`acted`) nothing is stopped: true, and the page asked for loads
	 * in full, which takes the first one's place.
	 */
	const halt = () => {
		if ( ! coming ) {
			return false;
		}
		if ( lately( acted ) ) {
			asked ? take( asked.link, true ) : clear();
			asked = null;
			return true;
		}
		fallback = coming = 0;
		if ( held ) {
			clearTimeout( held.timer );
			held.full = false;
		}
		window.stop();
		// The line of the page stopped (early-taps.js), shown or about to: a change that loads by then ends it itself.
		const line = () => held?.full || 'loading' === html.dataset.navigationState || html.classList.remove( 'mizzey-nav' );
		setTimeout( line );
		setTimeout( line, 350 );
		return false;
	};
	let layer;
	import( 'in-place-navigation' ).then( ( { router } ) => { layer = Object.assign( router, { halt, sent: () => lately( sent ) } ); } ).catch( () => {} );
	// Last in the click's path, so whoever answers the press in place has said so.
	addEventListener( 'click', ( event ) => {
		// A link a script of the page answered itself, not the layer.
		event.defaultPrevented && layer && layer.tap !== event && act();
		if ( asked && ! event.defaultPrevented ) {
			const { link } = asked;
			take( link, true );
			sent = -GIVE_UP;
			// A sign-out (its link has WordPress's nonce): what this page shows may be private, so it is not kept again.
			acted = /[?&]_wpnonce=/.test( link.search ) ? Infinity : acted;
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
		fallback = 0;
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
	addEventListener( 'pageshow', ( event ) => {
		if ( event.persisted ) {
			clear();
			acted = sent = -GIVE_UP;
			coming = 0;
		}
	} );
	addEventListener( 'keydown', ( event ) => 'Escape' === event.key && halted() );
	// The browser's own Stop. A second press, or a form, ends the first load too, and is on its way itself by then.
	window.navigation?.addEventListener( 'navigateerror', () => {
		if ( performance.now() - Math.max( coming, held?.at || 0, sent ) > 100 ) {
			coming = Infinity === acted ? coming : 0;
			halted();
		}
	} );
	// The account's card and links travel between the Overview and a section (specs/086 slice 2).
	const morph = () => document.querySelector( ROW ) && import( 'mizzey-theme/account-morph' ).catch( () => {} );
	morph();
	document.addEventListener( 'navigation:swapped', morph );
	// Before the account's loading state shows the links: their letters, and on a phone their side padding (FR-016).
	if ( document.querySelector( '.logged-in' ) ) {
		const { direction, fontFamily } = getComputedStyle( document.body );
		const letters = [ 500, 700 ].map( ( weight ) => document.fonts?.load( `${ weight } 1em ${ fontFamily }`, 'rtl' === direction ? 'ع' : 'a' ) );
		Promise.allSettled( letters ).then( () => matchMedia( '(max-width: 1023px)' ).matches && import( 'mizzey-theme/account-hub' ) ).catch( () => {} );
	}
}
