/** Saved for later (specs/076), loaded by saved-moves.js on the first Save for later: the line's ghost and its way into the box. */
// The picture's corner, as its tile's.
const ROUND = 'round 8px';

// The moves now playing: a new one starts from where they stand.
let live = [];

export const play = ( el, frames, duration, delay = 0, easing = 'linear' ) => {
	const move = el.animate( frames, { duration, delay, easing, fill: 'backwards' } );
	live.push( move );
	return move;
};

// Safari shows a new lazy picture some frames late: an empty tile on the way.
const awake = ( el ) => {
	for ( const img of el.querySelectorAll( 'img' ) ) img.loading = 'eager';
};

/**
 * Everything glides from where it stood in the last frame to where it now stands, and what is new fades in at the end.
 * `pic` is the picture of a card on its way to the cart: its line's picture starts exactly there, at that size.
 */
export function glide( { SEEN, TILE, known, rect, shelf }, last, root, time, delay, pic ) {
	const easing = getComputedStyle( root ).getPropertyValue( '--mizzey-motion-easing-travel' );
	const words = ( el ) => play( el, { opacity: [ 0, 1 ] }, 180, time - 180 );
	for ( const move of live ) move.cancel();
	live = [];
	// The box's height first: what stands under it is measured, and carried, by it.
	const list = shelf( root );
	if ( list && last.shelf ) play( list, { height: [ last.shelf + 'px', rect( list ).height + 'px' ] }, time, delay, easing );
	const moved = new Map();
	// Every place first, then the moves: a block's glide must not shift what is measured inside it.
	const seen = [ ...root.querySelectorAll( SEEN ) ].map( ( el ) => [ el, last.get( known( el ) ), rect( el ), rect( el.querySelector( TILE ) ) ] );
	for ( const [ el, before, box, tile ] of seen ) {
		// Out of sight (a hidden line, a folded card) before or now: nothing to travel from or to.
		if ( ! box.width || el.dataset.saved === '0' ) continue;
		awake( el );
		const old = before?.width;
		const from = ! old && pic && el.dataset.key;
		// A saved line's card takes over from the place kept for it.
		const source = old ? before : from ? { x: pic.x - tile.x + box.x, y: pic.y - tile.y + box.y } : el.dataset.saved && last.get( '0' );
		let up = el.parentElement;
		while ( up && ! moved.has( up ) ) up = up.parentElement;
		const [ x, y ] = moved.get( up ) || [ 0, 0 ];
		if ( source ) {
			const to = [ source.x - box.x, source.y - box.y ];
			moved.set( el, to );
			if ( Math.abs( to[ 0 ] - x ) + Math.abs( to[ 1 ] - y ) > 0.5 ) {
				const move = play( el, { transform: [ `translate(${ to[ 0 ] - x }px,${ to[ 1 ] - y }px)`, 'none' ] }, time, delay, easing );
				if ( from ) {
					el.classList.add( 'is-landing' );
					move.onfinish = move.oncancel = () => el.classList.remove( 'is-landing' );
					play( el.querySelector( TILE ), { transform: [ `scale(${ pic.width / tile.width })`, 'none' ] }, time, 0, easing );
				}
			}
		}
		// A list new with its line stays clear: the picture on its way is in it.
		if ( ! old && ! ( pic && el.querySelector( '.mizzey-cart__line' ) ) ) for ( const one of source ? el.querySelectorAll( `:scope > :not(${ TILE }, .mizzey-saved__lead), .mizzey-saved__prices` ) : [ el ] ) words( one );
	}
}

/**
 * The line lifts, travels and closes around its picture (C1-Account-Motion-Additions 5.1). Into an open box (or where the
 * first one will open) the picture lands on a place kept for its card and stays until the answer's card takes over; at a
 * closed box it slips under the lid. Returns what the move in saved-moves.js calls: to keep the place after another
 * move's repaint, to take everything away after a refusal, and as the answer lands.
 */
export function ghost( line, root, { rect, shelf, TILE } ) {
	const a = rect( line );
	const t = rect( line.querySelector( TILE ) );
	// Styled in cart-only.css, in a list of its own after the cart (the repaint leaves it), inert (out of reach and unread).
	root.insertAdjacentHTML( 'afterend', '<ul class="mizzey-cart mizzey-cart--flight" inert></ul>' );
	const holder = root.nextElementSibling;
	const copy = line.cloneNode( true );
	const easing = getComputedStyle( root ).getPropertyValue( '--mizzey-motion-easing-travel' );
	const [ left, up, right, down ] = [ t.x - a.x, t.y - a.y, a.right - t.right, a.bottom - t.bottom ];
	copy.className = 'mizzey-cart__line is-flying';
	copy.style.cssText = `left:${ -left }px;top:${ -up }px;width:${ a.width }px;height:${ a.height }px;transform-origin:${ left }px ${ up }px`;
	awake( copy );
	holder.append( copy );
	let spot, lid;
	const keep = () => {
		// Another change's repaint can leave the box, and the place in it, as they were.
		if ( spot?.isConnected ) return;
		const row = shelf( root )?.querySelector( '[data-saved]' );
		spot = 0;
		if ( row ) {
			spot = row.cloneNode( true );
			spot.dataset.saved = 0;
			spot.inert = true;
			row.before( spot );
		} else if ( ! root.querySelector( '.mizzey-saved' ) ) {
			root.querySelector( '.mizzey-cart__grid' )?.insertAdjacentHTML( 'beforeend', '<div class="mizzey-saved mizzey-saved--place"><div class="mizzey-saved__box"><div class="mizzey-saved__inside"><ul class="mizzey-saved__list"><li class="mizzey-saved__row" data-saved="0"><div class="mizzey-saved__lead"><span class="mizzey-saved__tile"></span></div></li></ul></div></div></div>' );
			spot = root.querySelector( '[data-saved="0"]' );
		}
	};
	// Where the picture is going now: the tile of its card (or of the place kept for it), else the lid.
	const goal = () => {
		const tile = spot && rect( spot.querySelector( TILE ) );
		if ( tile?.width ) return [ tile.x, tile.y, tile.width / t.width ];
		const cover = rect( root.querySelector( '.mizzey-saved__picture' ) );
		return [ cover.x + cover.width / 2 - 12, rect( root.querySelector( '.mizzey-saved__summary' ) ).y, 24 / t.width, 1 ];
	};
	const follow = () => {
		if ( ! holder.isConnected ) return;
		const [ x, y ] = goal();
		const at = rect( holder );
		const by = holder.style.translate.split( ' ' ).map( parseFloat );
		if ( x ) holder.style.translate = `${ ( by[ 0 ] || 0 ) + x - at.x }px ${ ( by[ 1 ] || 0 ) + y - at.y }px`;
		requestAnimationFrame( follow );
	};
	const travel = ( time, lift, by = 0 ) => {
		const now = lift ? t : rect( copy.querySelector( TILE ) );
		const [ x, y, size, under ] = goal();
		const from = ( rise ) => `translate(${ now.x - x }px,${ now.y + by - y - rise }px) scale(${ now.width / t.width })`;
		const clip = getComputedStyle( copy ).clipPath;
		const open = clip === 'none' ? `inset(0px 0px 0px 0px ${ ROUND })` : clip;
		const shut = ( foot, round ) => `inset(${ up }px ${ right }px ${ foot }px ${ left }px ${ round })`;
		const all = time + ( under ? 180 : 0 );
		const steps = [ { transform: from( 0 ), easing } ];
		if ( lift ) steps.push( { transform: from( 6 ), offset: 180 / all, easing } );
		steps.push( { transform: `translate(0px,${ under ? -24 : 0 }px) scale(${ size })`, offset: time / all } );
		if ( under ) steps.push( { transform: `translate(0px,0px) scale(${ size })` } );
		lid = under || 0;
		// It closes as its words go, ahead of the travel: a picture crosses the page, never a wide empty card.
		copy.animate( { clipPath: [ open, shut( down, ROUND ) ] }, { duration: lift ? 280 : 120, easing: 'ease-in-out', fill: 'forwards' } );
		if ( under ) copy.animate( { clipPath: [ shut( down, ROUND ), shut( a.height - up, 'round 0px' ) ] }, { duration: 180, delay: time, fill: 'forwards' } );
		const move = copy.animate( steps, { duration: all, fill: 'forwards' } );
		if ( under ) move.onfinish = () => holder.remove();
	};
	return {
		place() {
			keep();
			if ( lid === undefined ) {
				travel( 520, 1 );
				follow();
			}
		},
		gone() {
			holder.remove();
			if ( spot ) ( spot.closest( '.mizzey-saved--place' ) || spot ).remove();
		},
		// The answer's card takes over where the picture stands (or the lid, when its box came closed).
		arrive( time, last ) {
			// A closed box has no card to land on.
			spot = [ ...shelf( root )?.children || [] ].find( ( el ) => ! last.has( el.dataset.saved ) );
			if ( ! holder.isConnected || ( lid && goal()[ 3 ] ) ) return;
			// The repaint's own scroll took the ghost along: it goes on from where it was seen.
			travel( time - 120, 0, scrollY - root.at );
			if ( lid ) return;
			play( spot.querySelector( TILE ), { opacity: [ 0, 0 ] }, time - 120 );
			copy.animate( { opacity: [ 1, 0 ] }, { duration: 120, delay: time - 120, fill: 'forwards' } ).onfinish = () => holder.remove();
		},
	};
}
