/** Saved for later (specs/076), loaded once the cart is idle: their motion and notices (a refusal is saved-refusal.js's). */
// What a move keeps an eye on: the cart's blocks, its lines, Continue shopping and the saved cards, each known by its key or
// its class. Never the lines block itself: a transform there would carry the fixed notice inside it (N1).
const SEEN = '.mizzey-cart--empty > *, [data-cart-rail], .mizzey-cart__grid > :not(.mizzey-cart__lines), .mizzey-cart__lines > :not(.mizzey-cart__toasts-spot), .mizzey-cart__line, [data-saved]';
const TILE = '[class$="__tile"]';
const known = ( el ) => el.dataset.key || el.dataset.saved || el.dataset.cartRail || el.classList[ 0 ];
const rect = ( el ) => el?.getBoundingClientRect() || {};
const bare = ( root ) => root.matches( '.mizzey-cart--empty' );
const still = () => matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
const shelf = ( root ) => root.querySelector( '.mizzey-saved[open] .mizzey-saved__list, .mizzey-saved--place .mizzey-saved__list' );
const kit = { SEEN, TILE, known, rect, shelf };
// Where everything stood in the last frame.
let last;
// The glides and the ghost; without them (reduced motion, a failed download) things only change place.
const flight = ! still() && await import( 'mizzey-theme/saved-flight' ).catch( () => 0 );

function places( root ) {
	return Object.assign( new Map( [ ...root.querySelectorAll( SEEN ) ].map( ( el ) => [ known( el ), rect( el ) ] ) ), { kids: [ ...root.children ], bare: bare( root ), root: rect( root ), shelf: rect( shelf( root ) ).height } );
}

/** To or from an empty cart: what leaves fades where it stood, over what arrives (never a one-frame swap). */
function veil( root ) {
	if ( last.bare === bare( root ) ) return;
	const old = root.cloneNode();
	old.inert = true;
	old.classList.toggle( 'mizzey-cart--empty', last.bare );
	old.classList.add( 'mizzey-cart--veil' );
	old.style.cssText = `left:${ last.root.x }px;top:${ last.root.y }px;width:${ last.root.width }px`;
	old.append( ...last.kids.filter( ( el ) => ! el.isConnected ) );
	old.animate( { opacity: 0 }, 200 ).onfinish = () => old.remove();
	root.parentNode.append( old );
}

/** Reduced motion: what moved or is new fades in where it now stands, 200 ms; never a jump, never a gap. */
function calm( root ) {
	veil( root );
	const done = [];
	const now = places( root );
	for ( const el of [ root.querySelector( '.mizzey-saved__count' ), ...root.querySelectorAll( SEEN ) ] ) {
		const b = rect( el );
		const a = last.get( el && known( el ) );
		if ( ! b.width || ( a && Math.hypot( a.x - b.x, a.y - b.y ) < 1 ) || done.some( ( up ) => up.contains( el ) ) ) continue;
		done.push( el );
		el.animate( { opacity: [ 0, 1 ] }, 200 );
	}
	last = now;
}

/**
 * A saved move in flight (C1-Account-Motion-Additions 5.1, 5.2). While the server answers, the cart notes where each
 * block, line and card stood in the last frame; the answer's repaint glides from there. A repaint that still hides the
 * subject answers another move (it waits on, and `hooks.place` keeps its place in the box); one that shows it again is a
 * refusal: it reopens in place and `hooks.gone` takes its ghost away, unless the move's own answer says it landed (a partial
 * move: the card stays). Reduced motion: in place. Returns what the move's answer calls as it lands.
 */
function fly( subject, root, hooks ) {
	const was = last = places( root );
	let top = scrollY;
	// The repaint kept the shopper's place (cart-page.js): its scroll is not theirs.
	const held = () => ( top = root.at === top && scrollY );
	// What the move made, the new line or the first save's box: brought into view unless the shopper scrolled meanwhile.
	const made = () => subject && [ ...root.querySelectorAll( '.mizzey-cart__line, .mizzey-saved' ) ].reverse().find( ( el ) => ! was.has( known( el ) ) );
	const bring = ( el, behavior ) => el && scrollY === top && el.scrollIntoView( { block: 'nearest', behavior } );
	if ( still() ) return document.addEventListener( 'mizzey-cart-changed', () => {
		held();
		queueMicrotask( () => {
			const line = made();
			calm( root );
			bring( line, 'instant' );
		} );
	}, { once: true } );
	if ( ! subject ) return;
	if ( hooks ) flight.glide( kit, last, root, 340, 180, hooks.place() );
	const start = performance.now();
	const twin = `[data-${ subject.dataset.key ? 'key' : 'saved' }="${ known( subject ) }"]`;
	let on = 1, done, pic;
	const stop = () => document.removeEventListener( 'mizzey-cart-changed', land, on = 0 );
	const frame = () => {
		if ( ! on ) return;
		if ( subject.isConnected && subject.matches( '[hidden], .is-saving, .is-moving' ) ) {
			last = places( root );
			pic = rect( subject.querySelector( TILE ) );
			requestAnimationFrame( frame );
		} else {
			stop();
			// Refused: the line is back in place, so its ghost and the place kept for it go.
			if ( hooks ) flight.glide( kit, last, root, 340, 0, hooks.gone() );
		}
	};
	// After the repaint's own callbacks. A repaint that still has the subject is not its landing: either another move's
	// answer (it is still on its way) or a refusal (it is back), and the next frame tells them apart.
	const land = () => {
		held();
		const now = root.querySelector( twin );
		if ( now ) hooks?.place();
		queueMicrotask( () => {
			if ( now && ! done ) return ( subject = now );
			stop();
			const line = made();
			bring( line, 'smooth' );
			try {
				const time = Math.max( start + 700 - performance.now(), 340 );
				veil( root );
				flight.glide( kit, last, root, time, 0, line && pic );
				hooks?.arrive( time, last );
				// The count rolls in as the move lands.
				const count = root.querySelector( '.mizzey-saved__count' );
				if ( count ) flight.play( count, { translate: [ '0 50%', 'none' ], opacity: [ 0, 1 ] }, 240, time - 180, 'ease-out' );
			} catch {
				// No motion here: everything stands where it belongs.
				hooks?.gone();
			}
		} );
	};
	document.addEventListener( 'mizzey-cart-changed', land );
	frame();
	return () => ( done = 1 );
}

/** Any other change (`change` makes it): what it moves glides from where it stood (reduced motion: fades). */
export function ease( root, change ) {
	last = places( root );
	change();
	try {
		if ( still() ) return calm( root );
		veil( root );
		flight.glide( kit, last, root, 340, 0 );
	} catch {}
}

/** Save for later (5.1): the line keeps its place unseen and closes, its ghost (saved-flight.js) carries the picture. */
export function leave( line, root ) {
	// Answered or refused by now: nothing leaves any more.
	if ( ! line.isConnected ) return;
	line.style.setProperty( '--mizzey-saved-height', rect( line ).height + 'px' );
	line.addEventListener( 'animationend', ( event ) => {
		if ( event.target !== line ) return;
		line.hidden = true;
		if ( still() ) calm( root );
	} );
	// No flight (its download failed): this throws, and cart-page.js lets the line just go.
	const hooks = ! still() && flight.ghost( line, root, kit );
	line.classList.add( 'is-saving' );
	fly( line, root, hooks );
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
 * A saved row's action: back to the cart, remove (with Undo), to the wishlist, or an Undo; cart-page.js lends its tools
 * and `back`, which puts the card back with the failure sentence.
 */
export function act( kind, id, keyboard, token, row, tools, back ) {
	const { change, focus, receipt, root, status, words, saved, savedFor } = tools;
	// The token is an Undo's; the other routes take none and pass it by.
	const body = { request: receipt(), token };
	// The Undo of a save: the server puts the line back in its old place.
	if ( kind === 'cart' && token ) body.undo = true;
	const chosen = kind === 'cart' && row?.querySelector( '.mizzey-cart__qty, .mizzey-saved__amount' );
	// The stepper after a refusal, or the no-script field a ?mizzey_fewer page printed.
	if ( chosen ) body.quantity = +( chosen.value || chosen.textContent );
	// The card after this one (the one before when it is the last) takes the focus once it has gone.
	const near = ( row?.nextElementSibling || row?.previousElementSibling )?.dataset.saved;
	const landed = fly( row, root );
	change( 'saved/' + id + '/' + kind, body, ( answer ) => {
		landed?.();
		// Removed, with Undo: from the keyboard focus goes to Undo (16b); a tap moves none.
		if ( kind === 'remove' ) return notice( 'unsaved', answer.message, () => saved( 'undo', id, undefined, answer.token ), keyboard, focus );
		if ( kind === 'wishlist' ) notice( 'moved', answer.message );
		else status.textContent = answer.message || words.changed;
		// An Undo of a removal past the 50: the oldest other save went, said as a save says it.
		if ( answer.note ) notice( 'note', answer.note );
		// An Undo (or the line's Undo, a token) from the keyboard focuses what came back (its first stop); a move from the card,
		// the next card's first action (a partial move: its own Move to cart, the card stays), or the lid when none is left.
		if ( ! token ) focus( savedFor( answer.remaining ? id : near )?.querySelector( '.mizzey-saved__cart, .mizzey-saved__remove' ) || root.querySelector( '.mizzey-saved__summary' ) );
		else if ( keyboard ) focus( root.querySelector( `[data-key="${ answer.key }"], [data-saved="${ id }"]` )?.querySelector( ':is(a, button):not([tabindex])' ) );
	// Refused: saved-refusal.js settles the card (the loader stays until it answers); if it never comes, cart-page.js puts
	// the card back with the failure sentence.
	}, ( ...said ) => import( 'mizzey-theme/saved-refusal' ).then( ( m ) => m.refused( kind, id, keyboard, row, tools, ...said ), back ) );
}
