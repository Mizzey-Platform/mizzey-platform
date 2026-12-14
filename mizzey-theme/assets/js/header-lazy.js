/**
 * The header's parts header.js imports at their first need or once the page has loaded, so they are not in a page's
 * script budget (D-21; header.js's later() and afterLoad()). Each starts once, whichever call comes first:
 *
 * - On the first scroll, the sticky header's tuck (C1-Motion-Playground): scrolling down past 200 px tucks the strip
 *   and the chips away, scrolling up brings them back (header.css). With it, the account menu (specs/069 FR-013).
 * - When a pointer or the keyboard first reaches the desktop category row: "More" placed under its button (a native
 *   popover; until then it opens under the row's end), and the row's sliding underline (the owner's design addition,
 *   26 November 2026): one bar slides to the item under the pointer or in focus and settles back on the page's own
 *   item when they leave, on the soft spring (header.css); it fades where the page has no item of its own; reduced
 *   motion moves it without sliding. Until then the page's own item keeps its static bar.
 */

const visible = ( el ) => el.getClientRects().length > 0;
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
	const own = () => list.querySelector( ':scope > .mizzey-header__item > .mizzey-header__link[aria-current]' );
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
	list.addEventListener( 'beforetoggle', ( event ) => {
		if ( event.newState === 'open' ) {
			place();
		}
		control().setAttribute( 'aria-expanded', event.newState === 'open' ? 'true' : 'false' );
	} );
	const close = () => {
		if ( list.matches( ':popover-open' ) ) {
			list.hidePopover();
		}
	};
	window.addEventListener( 'scroll', close, { passive: true } );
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

function account() {
	if ( started.has( document ) ) {
		return;
	}
	started.set( document, true );
	document.addEventListener( 'beforetoggle', ( event ) => accountList( event.target ), true );
	accountList( document.getElementById( ACCOUNT ) );
	if ( ! ( 'popover' in HTMLElement.prototype ) ) {
		document.addEventListener( 'click', ( event ) => {
			const button = event.target.closest?.( `[popovertarget="${ ACCOUNT }"]` );
			button && location.assign( button.dataset.url );
		} );
	}
}

/* The header's visible foot, for the panels that stick under it (the sign-in panel, the cart's and the order's
   summaries, the product gallery, the profile panel): --mizzey-header-visible-bottom on the root, where the header
   settles, so a panel moves with it. Whole, its height; tucked, the foot of the bar and the category row less the
   strip slid away. Followed as it tucks (its class and --mizzey-tuck), changes size or its fonts arrive, once a frame
   at most. Until this starts, header.css holds the whole header's height, and only this module tucks it. */
function publish( part ) {
	let frame = 0;
	let last = '';
	const measure = () => {
		frame = 0;
		let bottom = part.offsetHeight;
		if ( part.classList.contains( 'is-tucked' ) ) {
			const top = part.getBoundingClientRect().top;
			const rest = [ ...part.querySelectorAll( '.mizzey-header__bar, .mizzey-header__row' ) ].map( ( el ) => el.getBoundingClientRect().bottom - top );
			bottom = Math.max( 0, ...rest ) - ( parseFloat( part.style.getPropertyValue( '--mizzey-tuck' ) ) || 0 );
		}
		const value = Math.round( bottom ) + 'px';
		if ( value !== last ) {
			last = value;
			document.documentElement.style.setProperty( '--mizzey-header-visible-bottom', value );
		}
	};
	const soon = () => ( frame = frame || requestAnimationFrame( measure ) );
	measure();
	new MutationObserver( soon ).observe( part, { attributes: true, attributeFilter: [ 'class', 'style' ] } );
	if ( window.ResizeObserver ) {
		new ResizeObserver( soon ).observe( part );
	}
	addEventListener( 'resize', soon, { passive: true } );
	document.fonts?.ready.then( soon );
}

export function tuck( root ) {
	account();
	const part = root.closest( '.wp-block-template-part' );
	if ( ! part || started.has( part ) ) {
		return;
	}
	started.set( part, true );
	const strip = part.querySelector( '.mizzey-announcement' );
	const measure = () => part.style.setProperty( '--mizzey-tuck', `${ strip ? strip.offsetHeight : 0 }px` );
	measure();
	publish( part );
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
