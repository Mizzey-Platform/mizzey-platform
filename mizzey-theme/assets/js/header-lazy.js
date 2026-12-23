/**
 * The header's parts header.js imports at their first need or once the page has loaded, so they are not in a page's
 * script budget (D-21; header.js's later() and afterLoad()). Each starts once, whichever call comes first:
 *
 * - On the first scroll, the sticky header's tuck (C1-Motion-Playground): scrolling down past 200 px tucks the strip
 *   and the chips away, scrolling up brings them back (header.css). With it, the account menu (specs/069 FR-013) and
 *   the ways back to the saved list, their number and their press (specs/076 FR-010).
 * - When a pointer or the keyboard first reaches the desktop category row: "More" placed under its button (a native
 *   popover; until then it opens under the row's end), and the row's sliding underline (the owner's design addition,
 *   26 November 2026): one bar slides to the item under the pointer or in focus and settles back on the page's own
 *   item when they leave, on the soft spring (header.css); it fades where the page has no item of its own; reduced
 *   motion moves it without sliding. Until then the page's own item keeps its static bar.
 * - Once the page has loaded, the way to another page (going.js, specs/071 FR-020), and the numbers the product cards
 *   show, kept through a change in place.
 */
import { start } from 'mizzey-theme/going';

import { store } from '@wordpress/interactivity';

const visible = ( el ) => el.getClientRects().length > 0;

/* A page's cards are drawn without the number in the cart, which their script adds: a card that showed it on the page
   left would blink without it, on the quiet refresh after Back above all. The new card starts with the old one's words,
   in its context too, and the cart's answer has the last word (product-card/view.js). */
let counted = [];
document.addEventListener( 'navigation:before-leave', ( { detail } ) => {
	counted = [ ...detail.root.querySelectorAll( '.mizzey-card.has-qty' ) ].map( ( card ) => [ card.dataset.productId, [ '.mizzey-card__bubble', '.mizzey-card__qty' ].map( ( part ) => card.querySelector( part )?.textContent || '' ) ] );
} );
document.addEventListener( 'navigation:swapped', ( { detail } ) => {
	const words = new Map( counted );
	counted = [];
	words.size && detail.root.querySelectorAll( '.mizzey-card[data-wp-context]' ).forEach( ( card ) => {
		const [ qtyText, qtyLine ] = words.get( card.dataset.productId ) || [];
		const bubble = card.querySelector( '.mizzey-card__bubble' );
		if ( ! qtyText || ! bubble ) {
			return;
		}
		const context = JSON.parse( card.dataset.wpContext );
		const addLabel = context.labels.added;
		card.dataset.wpContext = JSON.stringify( { ...context, qty: parseInt( qtyText, 10 ), qtyText, qtyLine, addLabel } );
		card.classList.add( 'has-qty' );
		bubble.hidden = false;
		bubble.textContent = qtyText;
		card.querySelector( '.mizzey-card__qty' )?.replaceChildren( qtyLine );
		card.querySelector( '.mizzey-card__add' )?.setAttribute( 'aria-label', addLabel );
	} );
} );
const isRtl = ( el ) => getComputedStyle( el ).direction === 'rtl';

function rowIndicator( row ) {
	const inner = row.querySelector( '.mizzey-header__row-inner' );
	const bar = row.querySelector( '.mizzey-header__indicator' );
	const list = row.querySelector( '.mizzey-header__links' );
	if ( ! inner || ! bar || ! list ) {
		return () => {};
	}
	const link = ( target ) => {
		const a = target && target.closest ? target.closest( '.mizzey-header__link' ) : null;
		return a && list.contains( a ) && ! a.classList.contains( 'mizzey-header__more-button' ) ? a : null;
	};
	const own = () => list.querySelector( ':scope > .mizzey-header__item > .mizzey-header__link:is(.is-chosen, [aria-current]:not(.is-left))' );
	const to = ( a, instant = false ) => {
		if ( ! a || ! visible( a ) ) {
			bar.classList.remove( 'is-shown' );
			return;
		}
		const box = inner.getBoundingClientRect();
		const r = a.getBoundingClientRect();
		const appearing = ! bar.classList.contains( 'is-shown' );
		if ( instant || appearing ) {
			bar.classList.add( 'is-placing' );
		}
		bar.style.setProperty( '--mizzey-indicator-start', `${ isRtl( inner ) ? box.right - r.right : r.left - box.left }px` );
		bar.style.setProperty( '--mizzey-indicator-size', `${ r.width }px` );
		bar.style.setProperty( '--mizzey-indicator-foot', `${ r.bottom - box.top }px` );
		if ( bar.classList.contains( 'is-placing' ) ) {
			void bar.offsetWidth; // the place is taken at once; only what follows moves
			bar.classList.remove( 'is-placing' );
		}
		bar.classList.add( 'is-shown' );
	};
	list.addEventListener( 'pointerover', ( event ) => {
		const a = link( event.target );
		if ( a ) {
			to( a );
		}
	} );
	list.addEventListener( 'pointerleave', () => to( own() ) );
	list.addEventListener( 'focusin', ( event ) => {
		const a = link( event.target );
		if ( a ) {
			to( a );
		}
	} );
	list.addEventListener( 'focusout', ( event ) => {
		if ( ! list.contains( event.relatedTarget ) ) {
			to( own() );
		}
	} );
	row.classList.add( 'has-indicator' );
	const settle = () => to( own(), true );
	settle();
	// A page changed in place (spec 071): the header stays, and the bar moves to the new current item once it is marked.
	document.addEventListener( 'navigation:swapped', settle );
	// A place was pressed, or its press came to nothing (going.js): the bar goes with the look.
	document.addEventListener( 'mizzey-place', () => to( own() ) );
	// A pointer or a focus already on an item when this started.
	const now = link( list.querySelector( '.mizzey-header__link:hover' ) ) || link( list.contains( document.activeElement ) ? document.activeElement : null );
	if ( now ) {
		to( now );
	}
	return settle;
}

/* "More": a popover in the top layer, placed under its button with their end edges aligned; it closes when the page
   moves under it. The browser opens it, closes it on Escape or a press outside, and returns the focus. */
function popover( list, control ) {
	if ( ! list || typeof list.showPopover !== 'function' ) {
		return;
	}
	const place = () => {
		const box = control().getBoundingClientRect();
		const width = document.documentElement.clientWidth;
		list.style.setProperty( '--mizzey-more-top', `${ Math.round( box.bottom + 4 ) }px` );
		list.style.setProperty( '--mizzey-more-end', `${ Math.round( isRtl( list ) ? box.left : width - box.right ) }px` );
	};
	let at = scrollY;
	list.addEventListener( 'beforetoggle', ( event ) => {
		if ( event.newState === 'open' ) {
			at = scrollY;
			place();
		}
		control().setAttribute( 'aria-expanded', event.newState === 'open' ? 'true' : 'false' );
	} );
	const close = () => {
		if ( list.matches( ':popover-open' ) ) {
			list.hidePopover();
		}
	};
	// A scroll made just before the press tells itself just after it: only a page that has moved since closes the list.
	window.addEventListener( 'scroll', () => scrollY !== at && close(), { passive: true } );
	window.addEventListener( 'resize', close, { passive: true } );
	// Opened before this loaded (a quick first press): placed now.
	if ( list.matches( ':popover-open' ) ) {
		place();
		control().setAttribute( 'aria-expanded', 'true' );
	}
}

/** The row was reached: "More" placed, the underline running; returns the underline's settle, for header.js. */
const started = new WeakMap();

export function reached( row ) {
	if ( ! started.has( row ) ) {
		popover( row.querySelector( '.mizzey-header__more-list' ), () => row.querySelector( '.mizzey-header__more-button' ) );
		started.set( row, rowIndicator( row ) );
	}
	return started.get( row );
}

/* The account menu (specs/069 FR-013): the "More" list's popover under the account button. Where anchor positioning
   is supported, header.css places it from the first press, before this loads; this placement is for the rest. Each
   list is wired as it first opens, so the one an in-place sign-in puts in works too; the button is looked up each time
   for the same reason. Where popovers are missing, the button leads to My Account (its data-url). */
const ACCOUNT = 'mizzey-header-account-menu';
const accountList = ( list ) => {
	if ( list && ACCOUNT === list.id && ! started.has( list ) ) {
		started.set( list, true );
		popover( list, () => document.querySelector( `[popovertarget="${ ACCOUNT }"]` ) );
	}
};

/* The ways back to the saved list, in the account menu and My Account's pills (specs/076 FR-010): shown while something
   is saved, with its number. Every one on the page is written here, for the runtime does not bind what an in-place
   answer puts in (account.js); the number is kept in the mini cart's state too, which those it did bind read. The
   mini cart, the cart page and the product cards tell each change with mizzey-cart-changed, so no motion is needed. */
function savedWays( root ) {
	const { state } = store( 'mizzey/mini-cart' );
	const all = () => document.querySelectorAll( '[data-saved-way]' );
	let changes = 0;
	const paint = ( count ) => {
		const n = Number( count ) || 0;
		changes++;
		state.savedCount = n || '';
		all().forEach( ( way ) => {
			way.hidden = ! n;
			const number = way.querySelector( 'bdi' );
			const text = n ? String( n ) : '';
			if ( number.textContent !== text ) {
				// The text node stays the runtime's own where there is one.
				number.firstChild ? ( number.firstChild.data = text ) : ( number.textContent = text );
			}
			const words = way.querySelector( '[data-saved-words]' );
			if ( words ) {
				const forms = JSON.parse( words.dataset.savedWords );
				const form = forms[ new Intl.PluralRules( document.documentElement.lang || undefined ).select( n ) ] || forms.other;
				words.textContent = n ? form.replace( '%d', n ) : '';
			}
		} );
	};
	document.addEventListener( 'mizzey-cart-changed', ( event ) => {
		// An answer without the saved number (the wishlist page's) leaves it as it stands.
		const count = event.detail?.cart?.extensions?.[ 'mizzey-saved' ]?.count ?? state.savedCount;
		undefined === count || paint( count );
	} );
	// A menu or pills put in by an in-place answer carry the server's number of now.
	document.addEventListener( 'mizzey-saved-printed', ( event ) => {
		const number = event.target.querySelector?.( '[data-saved-way] bdi' );
		number && paint( number.textContent );
	} );

	// On the cart page the list is here: opened, and the menu over it closed.
	const open = ( menu ) => {
		const list = document.querySelector( '.mizzey-saved' );
		if ( list ) {
			list.open = true;
			menu?.matches( ':popover-open' ) && menu.hidePopover();
		}
	};
	document.addEventListener( 'click', ( event ) => {
		const link = event.target.closest?.( '[data-saved-way] a' );
		// A press for a new tab or window is the browser's.
		if ( link && ! ( event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ) ) {
			open( link.closest( '[popover]' ) );
		}
	} );
	if ( '#saved' === location.hash ) {
		open( document.getElementById( ACCOUNT ) ); // pressed before this came
	}

	// A page restored from the back-forward cache shows the number of now, as header.js does for the cart's.
	addEventListener( 'pageshow', ( event ) => {
		if ( ! event.persisted || ! all().length ) {
			return;
		}
		const ctx = JSON.parse( root.dataset.wpContext || '{}' );
		const before = changes;
		fetch( ctx.rest, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-WP-Nonce': ctx.nonce } } )
			.then( ( response ) => ( response.ok ? response.json() : null ) )
			.then( ( data ) => data?.saved && before === changes && paint( data.saved.count ) )
			.catch( () => {} );
	} );
}

function account( root ) {
	if ( started.has( document ) ) {
		return;
	}
	started.set( document, true );
	savedWays( root );
	document.addEventListener( 'beforetoggle', ( event ) => accountList( event.target ), true );
	accountList( document.getElementById( ACCOUNT ) );
	if ( ! ( 'popover' in HTMLElement.prototype ) ) {
		document.addEventListener( 'click', ( event ) => {
			const button = event.target.closest?.( `[popovertarget="${ ACCOUNT }"]` );
			button && location.assign( button.dataset.url );
		} );
	}
}

/* The panels that stick beside the page at 1024 and up (the product gallery, the cart's and the order's summaries, the
   Complete your profile panel) stick only while the window holds the whole panel under the whole header, with a gap
   above and below; a taller one is marked is-too-tall and scrolls with the page, so its foot is never cut off. The
   sign-in panel does the same in account.js. Checked again when a panel or the header changes size, the window is
   resized, or a panel arrives in place (the profile panel after the code step); only while the window is that wide. */
const PANELS = '.mizzey-gallery, .mizzey-cart__summary, .mizzey-order__summary, .mizzey-confirmed--profile .mizzey-confirmed__panel';

function fitPanels( part ) {
	const wide = matchMedia( '(min-width: 1024px)' );
	const seen = new WeakSet();
	let frame = 0;
	const gap = () => {
		// The token is in rem: turned into pixels, or a panel sticks in a window that cannot hold it.
		const space = getComputedStyle( part ).getPropertyValue( '--mizzey-space-5' ).trim();
		return ( parseFloat( space ) * ( space.endsWith( 'rem' ) ? parseFloat( getComputedStyle( document.documentElement ).fontSize ) : 1 ) ) || 24;
	};
	const fit = () => {
		frame = 0;
		if ( ! wide.matches ) {
			return;
		}
		const panels = document.querySelectorAll( PANELS );
		if ( ! panels.length ) {
			return;
		}
		const room = innerHeight - part.offsetHeight - 2 * gap();
		panels.forEach( ( panel ) => {
			if ( watch && ! seen.has( panel ) ) {
				seen.add( panel );
				watch.observe( panel );
			}
			panel.classList.toggle( 'is-too-tall', panel.offsetHeight > room );
		} );
	};
	const soon = () => ( frame = frame || requestAnimationFrame( fit ) );
	const watch = window.ResizeObserver ? new ResizeObserver( soon ) : null;
	watch?.observe( part );
	new MutationObserver( soon ).observe( document.querySelector( '.wp-site-blocks' ) || document.body, { childList: true, subtree: true } );
	addEventListener( 'resize', soon, { passive: true } );
	wide.addEventListener?.( 'change', soon );
	fit();
}

export function tuck( root, release ) {
	account( root );
	if ( ! started.has( start ) ) {
		started.set( start, true );
		start( release );
	}
	const part = root.closest( '.wp-block-template-part' );
	if ( ! part || started.has( part ) ) {
		return;
	}
	started.set( part, true );
	const strip = part.querySelector( '.mizzey-announcement' );
	const measure = () => part.style.setProperty( '--mizzey-tuck', `${ strip ? strip.offsetHeight : 0 }px` );
	measure();
	fitPanels( part );
	addEventListener( 'resize', measure, { passive: true } );
	let last = 0;
	const update = () => {
		const y = scrollY;
		if ( y > 200 && y > last ) {
			part.classList.add( 'is-tucked' );
		} else if ( y <= 200 || y < last ) {
			part.classList.remove( 'is-tucked' );
		}
		last = y;
	};
	// The scroll that imported this counts too.
	update();
	addEventListener( 'scroll', () => requestAnimationFrame( update ), { passive: true } );
}
