/** Saved for later (specs/076), loaded on the first saved action: their motion and notices (a refusal is saved-refusal.js's). */
// What a move keeps an eye on: the cart's blocks, its lines, Continue shopping and the saved cards, each known by its key or
// its class. Never the lines block itself: a transform there would carry the fixed notice inside it (N1).
const SEEN = '.mizzey-cart__grid > :not(.mizzey-cart__lines), .mizzey-cart__lines > :not(.mizzey-cart__toasts-spot), [data-key], [data-saved]';
const known = ( el ) => el.dataset.key || el.dataset.saved || el.className;
const still = () => matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
const places = ( root ) => new Map( [ ...root.querySelectorAll( SEEN ) ].map( ( el ) => [ known( el ), el.getBoundingClientRect() ] ) );
let last;

/** Reduced motion: what moved or is new fades in where it now stands, 200 ms; never a jump, never a gap. */
function calm( root ) {
	const done = [];
	const now = places( root );
	for ( const el of [ root.querySelector( '.mizzey-saved__count' ), ...root.querySelectorAll( SEEN ) ] ) {
		const a = last.get( el && known( el ) );
		const b = el?.getBoundingClientRect();
		if ( ! b?.width || ( a && Math.abs( a.x - b.x ) + Math.abs( a.y - b.y ) < 1 ) || done.some( ( up ) => up.contains( el ) ) ) continue;
		done.push( el );
		el.animate( { opacity: [ 0, 1 ] }, 200 );
	}
	last = now;
}

/**
 * A saved move in flight (C1-Account-Motion-Additions 5.1, 5.2). While the server answers, the cart notes where each
 * block, line and card stood in the last frame; when the answer repaints the cart each glides from there to its new
 * place (never a one-frame jump), a line out of the box travels up from its card, and what is new fades in as the move
 * lands while the count rolls. A repaint that still hides the subject answers another move (it waits on); one that shows
 * it again is a refusal: it reopens in place and its own ghost (holder) goes, unless the move's own answer says it
 * landed (a partial move: the card stays). A subject put back outside a repaint ends the watch. Reduced motion: in place.
 * Returns what the move's answer calls as it lands.
 */
function fly( subject, root, holder ) {
	if ( still() ) {
		last = places( root );
		document.addEventListener( 'mizzey-cart-changed', () => queueMicrotask( () => calm( root ) ), { once: true } );
	}
	if ( still() || ! subject ) return;
	const start = performance.now();
	const easing = getComputedStyle( root ).getPropertyValue( '--mizzey-motion-easing-travel' );
	const twin = `[data-${ subject.dataset.key ? 'key' : 'saved' }="${ known( subject ) }"]`;
	let on = 1, done;
	const stop = () => document.removeEventListener( 'mizzey-cart-changed', land, on = 0 );
	const frame = () => {
		if ( ! on ) return;
		if ( subject.isConnected && subject.matches( '[hidden], .is-saving, .is-moving' ) ) {
			last = places( root );
			requestAnimationFrame( frame );
		} else {
			// Refused: the line is back in place, so its own ghost goes; a card stays where it was.
			stop( holder?.remove() );
		}
	};
	// After the repaint's own callbacks. A repaint that still has the subject is not its landing: either another move's
	// answer (it is still on its way) or a refusal (it is back), and the next frame tells them apart.
	const land = () => queueMicrotask( () => {
		const now = root.querySelector( twin );
		if ( now && ! done ) return ( subject = now );
		stop();
		const wait = Math.max( start + 520 - performance.now(), 0 );
		const from = subject.dataset.saved && last.get( known( subject ) );
		const moved = new Map();
		// Every place first, then the moves: a block's glide must not shift what is measured inside it.
		const seen = [ ...root.querySelectorAll( SEEN ) ].map( ( el ) => [ el, last.get( known( el ) ), el.getBoundingClientRect() ] );
		for ( const [ el, before, box ] of seen ) {
			// Out of sight (a hidden line) before or now: nothing to travel from or to.
			if ( ! box.width ) continue;
			const source = before?.width ? before : el.dataset.key && from;
			let up = el.parentElement;
			while ( up && ! moved.has( up ) ) up = up.parentElement;
			const [ x, y ] = moved.get( up ) || [ 0, 0 ];
			if ( source ) {
				moved.set( el, [ source.x - box.x, source.y - box.y ] );
				el.animate( { transform: [ `translate(${ source.x - box.x - x }px,${ source.y - box.y - y }px)`, 'none' ] }, { duration: wait + 180, easing } );
			}
			// New: the line out of the box shows its quantity and links as it lands, anything else fades in.
			if ( ! before?.width ) ( source ? el.querySelector( '.mizzey-cart__links' ) : el )?.animate( { opacity: [ 0, 1 ] }, { delay: wait, duration: 180, fill: 'backwards' } );
		}
		// The count rolls in as the move lands.
		root.querySelector( '.mizzey-saved__count' )?.animate( { transform: [ 'translateY(50%)', 'none' ], opacity: [ 0, 1 ] }, { delay: wait, duration: 240, easing, fill: 'backwards' } );
	} );
	document.addEventListener( 'mizzey-cart-changed', land );
	frame();
	return () => ( done = 1 );
}

/** Save for later (5.1): the line keeps its place unseen and closes while its ghost lifts and travels onto the box. */
export function leave( line, root ) {
	line.classList.add( 'is-saving' );
	line.addEventListener( 'animationend', ( event ) => {
		if ( event.target !== line ) return;
		line.hidden = true;
		if ( still() ) calm( root );
	} );
	if ( still() ) fly( line, root );
	if ( still() || ! line.isConnected ) return;
	const { x, y, width, height } = line.getBoundingClientRect();
	// Down to the lid, as the line above it closes (with no box, down and away).
	const lid = root.querySelector( '.mizzey-saved__summary' )?.getBoundingClientRect().y;
	const ghost = line.cloneNode( true );
	// Styled as a cart line that lifts 6, travels and slips under the lid (cart-only.css), in a list of its own after the
	// cart (out of the cart's reach, so the repaint leaves it), inert (out of reach and unread).
	ghost.className = 'mizzey-cart__line is-flying';
	ghost.style.cssText = `left:${ x }px;top:${ y }px;width:${ width }px;height:${ height }px;--mizzey-saved-to:${ lid > y ? lid - y - height : 48 }px`;
	line.style.setProperty( '--mizzey-saved-height', height + 'px' );
	root.insertAdjacentHTML( 'afterend', '<ul class="mizzey-cart mizzey-cart--flight" inert></ul>' );
	const holder = root.nextElementSibling;
	holder.append( ghost );
	ghost.addEventListener( 'animationend', ( event ) => event.target === ghost && holder.remove() );
	fly( line, root, holder );
}

/** A notice; from the keyboard the focus goes to its Undo (16b), a tap moves no focus. */
export async function notice( kind, text, undo, keyboard, focus, note ) {
	const { show } = await import( 'mizzey-theme/toast' );
	// The 50 newest kept: said first, so the Undo stays the nearest.
	if ( note ) show( 'cart', 'note', note );
	show( 'cart', kind, text, undo, keyboard );
	if ( keyboard && undo ) focus( document.querySelector( '.mizzey-cart-toasts > :last-child a' ) );
}

/** The refused card's stepper (saved-refusal.js, there by the time a stepper is). */
export const step = ( ...said ) => import( 'mizzey-theme/saved-refusal' ).then( ( m ) => m.step( ...said ) );

/**
 * A saved row's action: back to the cart, remove (with Undo), to the wishlist, or an Undo; cart-page.js lends its tools
 * and `back`, which puts the card back with the failure sentence.
 */
export function act( kind, id, keyboard, token, row, tools, back ) {
	const { change, focus, receipt, root, status, words, saved, savedFor } = tools;
	const body = kind === 'undo' ? { token, request: receipt() } : { request: receipt() };
	// The Undo of a save: the server puts the line back in its old place.
	if ( kind === 'cart' && token ) body.undo = true;
	const chosen = kind === 'cart' && row?.querySelector( '.mizzey-saved__stepper .mizzey-cart__qty, .mizzey-saved__amount' );
	// The stepper after a refusal, or the no-script field a ?mizzey_fewer page printed.
	if ( chosen ) body.quantity = Number( chosen.value || chosen.textContent );
	// The card after this one (the one before when it is the last) takes the focus once it has gone.
	const near = ( row?.nextElementSibling || row?.previousElementSibling )?.dataset.saved;
	const landed = fly( row, root );
	change( 'saved/' + id + '/' + kind, body, ( answer ) => {
		landed?.();
		// Removed, with Undo: from the keyboard focus goes to Undo (16b); a tap moves none.
		if ( kind === 'remove' ) return notice( 'unsaved', answer.message, () => saved( 'undo', id, void 0, answer.token ), keyboard, focus );
		if ( kind === 'wishlist' ) notice( 'moved', answer.message, null );
		else status.textContent = answer.message || words.changed;
		// An Undo of a removal past the 50: the oldest other save went, said as a save says it.
		if ( answer.note ) notice( 'note', answer.note );
		// An Undo (or the line's Undo, a token) from the keyboard focuses what came back (its first stop); a move from the card,
		// the next card's first action (a partial move: its own Move to cart, the card stays), or the lid when none is left.
		if ( ! token ) focus( savedFor( answer.remaining ? id : near )?.querySelector( '.mizzey-saved__cart, .mizzey-saved__remove' ) || root.querySelector( '.mizzey-saved__summary' ) );
		else if ( keyboard ) focus( ( kind === 'cart' ? root.querySelector( `[data-key="${ answer.key }"]` ) : savedFor( id ) )?.querySelector( ':is(a, button):not([tabindex])' ) );
	// Refused: saved-refusal.js settles the card (the loader stays until it answers); if it never comes, cart-page.js puts
	// the card back with the failure sentence.
	}, ( ...said ) => import( 'mizzey-theme/saved-refusal' ).then( ( m ) => m.refused( kind, id, keyboard, row, tools, ...said ), back ) );
}
