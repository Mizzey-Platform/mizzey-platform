/**
 * Saved for later (specs/076), loaded once the cart is idle: their motion only. What they say, their Undo and their focus
 * are cart-page.js's, there with or without this module (a refusal is saved-refusal.js's).
 */
import { SEEN, TILE, bare, boxed, known, places, rect, roll, still } from 'mizzey-theme/saved-room';

// Where everything stood in the last frame.
let last;
// The glides and the ghost; without them (reduced motion, a failed download) things only change place.
const flight = ! still() && await import( 'mizzey-theme/saved-flight' ).catch( () => 0 );

/** The page never scrolls by itself: when a line comes in over the window, what the shopper is looking at keeps its place. */
function hold( root, last ) {
	const line = [ ...root.querySelectorAll( '.mizzey-cart__line' ) ].find( ( el ) => ! last.has( known( el ) ) );
	if ( ! ( rect( line ).y < 0 ) ) return;
	const by = [ '.mizzey-saved', '.mizzey-cart__continue' ].map( ( one ) => rect( root.querySelector( one ) ).y - last.get( one.slice( 1 ) )?.y ).find( isFinite );
	// Room to scroll in until the foot's own move has it.
	root.style.marginBlockEnd = '100vh';
	scrollBy( { top: by || 0, behavior: 'instant' } );
}

/** To or from an empty cart, what leaves fades where it stood; a saved section with nothing left closes there (320 ms). */
function veil( root, last ) {
	const swap = last.bare !== bare( root );
	const box = ! boxed( root ) && last.box;
	if ( ! swap && ! box ) return;
	const old = root.cloneNode();
	old.inert = true;
	old.classList.toggle( 'mizzey-cart--empty', last.bare );
	old.classList.add( 'mizzey-cart--veil' );
	old.style.cssText = `left:${ last.root.x }px;top:${ last.root.y }px;width:${ last.root.width }px`;
	if ( swap ) {
		for ( const el of last.kids.filter( ( one ) => ! one.isConnected ) ) {
			old.append( el );
			el.animate( { opacity: 0 }, { duration: still() ? 100 : 160, fill: 'forwards' } );
		}
	}
	if ( box ) {
		const at = last.get( 'mizzey-saved' );
		box.style.cssText = `position:absolute;visibility:visible;margin:0;left:${ at.x - last.root.x }px;top:${ at.y - last.root.y }px;width:${ at.width }px`;
		old.append( box );
		box.animate( { clipPath: [ 'inset(0)', still() ? 'inset(0)' : 'inset(0 0 100%)' ], opacity: [ 1, 0 ] }, { duration: still() ? 200 : 320, easing: 'ease-out', fill: 'forwards' } );
	}
	// Out of the page's block, whose padding knows an empty cart by its class (cart-page.css).
	document.body.append( old );
	setTimeout( () => old.remove(), 330 );
}

/** Reduced motion: only what is new fades in (200 ms, after an empty cart's or its first line's old page has gone). */
function calm( root ) {
	const wait = document.querySelector( '.mizzey-cart--veil' ) ? 100 : 0;
	const done = [];
	for ( const el of root.querySelectorAll( SEEN ) ) {
		if ( last.has( known( el ) ) || done.some( ( up ) => up.contains( el ) ) ) continue;
		done.push( el );
		el.animate( { opacity: [ 0, 1 ] }, { duration: 200 - wait, delay: wait, fill: 'backwards' } );
	}
	roll( root, last, 200 );
}

/** The answer is drawn: all of it goes on from where it stood. An error here never costs the change. */
function go( root, time, pic, hooks ) {
	try {
		hold( root, last );
		veil( root, last );
		if ( still() ) return calm( root );
		flight.glide( last, root, time, 0, pic );
		hooks?.arrive( time, last );
		roll( root, last, 240, time - 180 );
	} catch {
		hooks?.gone();
	} finally {
		// hold()'s room to scroll in never stays, whatever the motion did.
		root.style.marginBlockEnd = '';
	}
}

/**
 * A saved move in flight (C1-Account-Motion-Additions 5.1, 5.2). While the server answers, the cart notes where each
 * block, line and card stood in the last frame; the answer's repaint goes on from there. A repaint that still has the
 * subject answers another change: the waiting card takes its fresh twin's place back, loader and all (`spare` keeps the
 * twin for a refusal), and `hooks.place` keeps a line's place in the box. Returns what the move's own answer calls as it
 * lands (a partial move: the fresh card stays).
 */
export function fly( subject, root, hooks ) {
	last = places( root );
	if ( ! subject ) return;
	if ( hooks ) flight.glide( last, root, 340, 180, hooks.place() );
	const start = performance.now();
	const twin = `[data-${ subject.dataset.key ? 'key' : 'saved' }="${ known( subject ) }"]`;
	let on = 1, done, pic;
	const stop = () => document.removeEventListener( 'mizzey-cart-changed', land, on = 0 );
	const frame = () => {
		if ( ! on ) return;
		if ( subject.isConnected && subject.matches( '[hidden], .is-saving, .is-moving' ) ) {
			last = places( root );
			const tile = subject.querySelector( TILE );
			pic = Object.assign( rect( tile ), { src: tile?.querySelector( 'img' )?.currentSrc } );
			requestAnimationFrame( frame );
		} else {
			stop();
			// Refused: the line is back in place, so its ghost and the place kept for it go.
			if ( hooks ) flight.glide( last, root, 340, 0, hooks.gone() );
		}
	};
	// After the repaint's own callbacks: they tell the subject's own answer from another change's.
	const land = () => {
		const now = root.querySelector( twin );
		// (An answer that is not a saved one keeps the box on the page: the twin is then the waiting card itself.)
		if ( now ) hooks ? hooks.place( subject = now ) : now !== subject && ( subject.spare = now ).replaceWith( subject );
		queueMicrotask( () => {
			if ( now && ! done ) return;
			stop();
			// The picture is on its line now, not in a box that closes.
			subject.querySelector( TILE ).style.visibility = 'hidden';
			go( root, hooks?.wait ? 520 : Math.max( start + 700 - performance.now(), 340 ), pic, hooks );
		} );
	};
	document.addEventListener( 'mizzey-cart-changed', land );
	frame();
	return () => {
		done = 1;
		if ( subject.isConnected ) subject.replaceWith( subject.spare );
	};
}

/** Any other change (`change` makes it): what it moves goes on from where it stood. */
export function ease( root, change ) {
	last = places( root );
	change();
	go( root, 340 );
}

/** Save for later (5.1): the line keeps its place unseen and closes, its ghost (saved-flight.js) carries the picture. */
export function leave( line, root ) {
	// Answered or refused by now: nothing leaves any more.
	if ( ! line.isConnected ) return;
	line.style.setProperty( '--mizzey-saved-height', rect( line ).height + 'px' );
	line.addEventListener( 'animationend', ( event ) => {
		if ( event.target === line ) line.hidden = true;
	} );
	// No flight (its download failed) or a motion that fails: cart-page.js lets the line just go.
	try {
		const hooks = ! still() && flight.ghost( line, root );
		line.classList.replace( 'is-moving', 'is-saving' );
		fly( line, root, hooks );
	} catch ( error ) {
		document.querySelectorAll( '.mizzey-cart--flight, [data-saved="0"]' ).forEach( ( el ) => el.remove() );
		throw error;
	}
}

// The account menu's way back to the list (specs/076 FR-010): its number follows the list as the cart is drawn again,
// and pressed on this page it opens the list and closes the menu over it. Both need no motion.
const cart = document.querySelector( '.mizzey-cart' );
const count = () => {
	const list = cart.querySelector( '.mizzey-saved' );
	for ( const way of document.querySelectorAll( '[data-saved-way]' ) ) {
		way.hidden = ! list;
		way.querySelector( 'bdi' ).textContent = list?.dataset.savedCount ?? '';
	}
};
if ( cart ) {
	new MutationObserver( count ).observe( cart, { childList: true } );
	count();
	document.addEventListener( 'click', ( event ) => {
		const way = event.target.closest?.( '[data-saved-way]' );
		const list = way && cart.querySelector( '.mizzey-saved' );
		if ( ! list ) return;
		list.open = true;
		way.closest( '[popover]' )?.hidePopover();
	} );
}
