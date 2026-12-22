/** Saved for later (specs/076), loaded once the cart is idle: their motion and notices (a refusal is saved-refusal.js's). */
import { SEEN, TILE, hold, known, places, rect, roll, still, veil } from 'mizzey-theme/saved-room';

// Where everything stood in the last frame.
let last;
// The glides and the ghost; without them (reduced motion, a failed download) things only change place.
const flight = ! still() && await import( 'mizzey-theme/saved-flight' ).catch( () => 0 );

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
	}
}

/**
 * A saved move in flight (C1-Account-Motion-Additions 5.1, 5.2). While the server answers, the cart notes where each
 * block, line and card stood in the last frame; the answer's repaint goes on from there. A repaint that still has the
 * subject answers another change: the waiting card takes its fresh twin's place back, loader and all (`spare` keeps the
 * twin for a refusal), and `hooks.place` keeps a line's place in the box. Returns what the move's own answer calls as it
 * lands (a partial move: the fresh card stays).
 */
function fly( subject, root, hooks ) {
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
		if ( now ) hooks ? hooks.place( subject = now ) : ( subject.spare = now ).replaceWith( subject );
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

/** A notice; from the keyboard the focus goes to its Undo (16b), a tap moves no focus. */
export async function notice( kind, text, undo, keyboard, focus, note ) {
	const { show } = await import( 'mizzey-theme/toast' );
	// The 50 newest kept: said first, so the Undo stays the nearest.
	if ( note ) show( 'cart', 'note', note );
	show( 'cart', kind, text, undo, keyboard );
	if ( keyboard && undo ) focus( document.querySelector( '.mizzey-cart-toasts > :last-child a' ) );
}

/**
 * A saved row's action, its request already on its way: back to the cart, remove (with Undo), to the wishlist, or an Undo.
 * cart-page.js lends its tools and `back`, which puts the card back with the failure sentence. Returns what the answer
 * and a refusal do.
 */
export function act( kind, id, keyboard, token, row, tools, back ) {
	const { focus, root, status, words, saved, savedFor } = tools;
	// The card after this one (the one before when it is the last) takes the focus once it has gone.
	const near = ( row?.nextElementSibling || row?.previousElementSibling )?.dataset.saved;
	const landed = fly( row, root );
	// From the keyboard, a focus out of the window comes into view by the least way, once all stands; a tap moves nothing.
	const to = ( el ) => {
		focus( el );
		if ( keyboard ) setTimeout( () => el === document.activeElement && el.scrollIntoView( { block: 'nearest', behavior: still() ? 'instant' : 'smooth' } ), still() ? 0 : 720 );
	};
	return [ ( answer ) => {
		landed?.();
		// Removed, with Undo: from the keyboard focus goes to Undo (16b); a tap moves none.
		if ( kind === 'remove' ) return notice( 'unsaved', answer.message, () => saved( 'undo', id, undefined, answer.token ), keyboard, focus );
		if ( kind === 'wishlist' ) notice( 'moved', answer.message );
		else status.textContent = answer.message || words.changed;
		// An Undo of a removal past the 50: the oldest other save went, said as a save says it.
		if ( answer.note ) notice( 'note', answer.note );
		// An Undo (or the line's Undo, a token) from the keyboard focuses what came back (its first stop); a move from the card,
		// the next card's first action (a partial move: its own Move to cart, the card stays), or the lid when none is left.
		if ( ! token ) to( savedFor( answer.remaining ? id : near )?.querySelector( '.mizzey-saved__cart, .mizzey-saved__remove' ) || root.querySelector( '.mizzey-saved__summary' ) );
		else if ( keyboard ) to( root.querySelector( `[data-key="${ answer.key }"], [data-saved="${ id }"]` )?.querySelector( ':is(a, button):not([tabindex])' ) );
	// Refused: saved-refusal.js settles the card (the loader stays until it answers) and its sentence makes room; if it never
	// comes, cart-page.js puts the card back with the failure sentence.
	}, ( ...said ) => import( 'mizzey-theme/saved-refusal' ).then( ( m ) => ease( root, () => m.refused( kind, id, keyboard, row, tools, ...said ) ), back ) ];
}
