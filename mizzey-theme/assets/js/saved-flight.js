/** Saved for later (specs/076), asked for with saved-moves.js: the glides, the line's ghost and its way into the box. */
import { SEEN, TILE, awake, edge, grow, known, lend, nook, play, put, rect, shelf, sums, under } from 'mizzey-theme/saved-room';

// The picture's corner, as its tile's.
const ROUND = 'round 8px';

/**
 * Everything glides from where it stood in the last frame to where it now stands, and what is new fades in at the end.
 * `pic` is the picture of a card on its way to the cart: its line's picture starts exactly there, at that size.
 */
export function glide( last, root, time, delay, pic, own ) {
	const easing = getComputedStyle( root ).getPropertyValue( '--mizzey-motion-easing-travel' );
	sums( root, last, time, delay, easing );
	// The box's height first: what stands under it is measured, and carried, by it.
	const list = shelf( root );
	if ( list && last.shelf ) play( list, { height: [ last.shelf + 'px', rect( list ).height + 'px' ] }, time, delay, easing );
	const moved = new Map();
	// Every place first, then the moves: a block's glide must not shift what is measured inside it.
	const seen = [ ...root.querySelectorAll( SEEN ) ].map( ( el ) => [ el, last.get( known( el ) ), rect( el ), rect( el.querySelector( TILE ) ) ] );
	for ( const [ el, before, box, tile ] of seen ) {
		// Out of sight (a hidden line, a folded card) before or now: nothing to travel from or to.
		const old = before?.width;
		// (A place kept in the box comes in by itself, then moves over like a card.)
		if ( ! box.width || ! old && el.dataset.saved === '0' ) continue;
		awake( el );
		const from = ! old && pic && el.dataset.key;
		// A saved line's card takes over from the place kept for it.
		const source = old ? before : from ? { x: pic.x - tile.x + box.x, y: pic.y - tile.y + box.y } : el.dataset.saved && last.get( '0' );
		let up = el.parentElement;
		while ( up && ! moved.has( up ) ) up = up.parentElement;
		const [ x, y ] = moved.get( up ) || [ 0, 0 ];
		if ( source ) {
			const to = [ source.x - box.x, source.y - box.y ];
			moved.set( el, to );
			// Carried by a block that moves it keeps its place in it; by itself it goes as far as the window shows. Never a
			// card or a place kept for one: a picture in the air follows it, so it may not step out of sight either.
			const end = last.end.get( known( el ) );
			const go = old && ! ( el.dataset.saved || y | 0 ) ? [ end.go[ 0 ] - box.y, end.go[ 1 ] - end.y ] : [ to[ 1 ] - y, 0 ];
			if ( Math.abs( to[ 0 ] - x ) + Math.abs( go[ 0 ] ) + Math.abs( go[ 1 ] ) > 0.5 ) {
				const move = play( el, { transform: [ `translate(${ to[ 0 ] - x }px,${ go[ 0 ] }px)`, `translate(0px,${ go[ 1 ] }px)` ] }, time, delay, easing );
				// One caught on its way goes on at the size it had.
				const wide = from ? pic.width : el.dataset.key && before.tile.width;
				if ( wide && Math.abs( wide - tile.width ) > 1 ) {
					el.classList.add( 'is-landing' );
					move.onfinish = move.oncancel = () => el.classList.remove( 'is-landing' );
					grow( el.querySelector( TILE ), tile, wide, to[ 1 ], pic?.src, time, easing );
				}
			}
		}
		// A list new with its line stays clear: the picture on its way is in it.
		if ( ! old && ! ( pic && el.querySelector( '.mizzey-cart__line' ) ) ) for ( const one of source ? el.querySelectorAll( `:scope > :not(${ TILE }, .mizzey-saved__lead), .mizzey-saved__prices` ) : [ el ] ) play( one, { opacity: [ 0, 1 ] }, 180, own - 180 );
	}
	under( root, last, time, delay, easing );
}

/**
 * The line lifts, travels and closes around its picture (C1-Account-Motion-Additions 5.1). Into an open box the picture
 * lands on a place kept for its card and stays until the answer's card takes over; at a closed box it slips under the
 * lid. With no box yet, or as the cart's only line, its place is not known before the answer: it lifts and waits in its
 * own gap, then goes there straight. Returns what the move in saved-moves.js calls: to keep the place after another
 * move's repaint, to take everything away after a refusal, and as the answer lands.
 */
export function ghost( line, root ) {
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
	holder.append( copy );
	awake( copy );
	const wait = ! root.querySelector( '.mizzey-saved' ) || root.querySelectorAll( '.mizzey-cart__line:not([hidden], .is-saving)' ).length < 2;
	// Its gap stays open.
	if ( wait ) line.style.animation = 'none';
	let spot, lid, rise;
	const shut = ( foot, round ) => `inset(${ up }px ${ right }px ${ foot }px ${ left }px ${ round })`;
	// It closes as its words go, ahead of the travel: a picture crosses the page, never a wide empty card.
	const close = ( duration ) => {
		const clip = getComputedStyle( copy ).clipPath;
		copy.animate( { clipPath: [ clip === 'none' ? `inset(0px ${ ROUND })` : clip, shut( down, ROUND ) ] }, { duration, easing: 'ease-in-out', fill: 'forwards' } );
	};
	const keep = () => {
		// Another change's repaint can leave the box, and the place in it, as they were.
		if ( spot?.isConnected ) return;
		const row = shelf( root )?.querySelector( '[data-saved]' );
		// Put back after a repaint it is the same place, as lit as it was.
		if ( row ) row.before( spot ||= nook( row, line ) );
	};
	// Where the picture is going now: the tile of its card (or of the place kept for it), else the lid.
	const goal = () => {
		const tile = rect( spot?.querySelector( TILE ) );
		if ( tile.width ) return [ tile.x, tile.y, tile.width / t.width ];
		const cover = rect( root.querySelector( '.mizzey-saved__picture' ) );
		return [ cover.x + cover.width / 2 - 12, rect( root.querySelector( '.mizzey-saved__summary' ) ).y, 24 / t.width, 1 ];
	};
	const follow = () => {
		if ( ! holder.isConnected ) return;
		put( holder, ...goal() );
		requestAnimationFrame( follow );
	};
	const travel = ( time, lift, by = 0 ) => {
		const now = lift ? t : rect( copy.querySelector( TILE ) );
		const [ x, y, size, under ] = goal();
		const from = ( rise ) => `translate(${ now.x - x }px,${ now.y + by - y - rise }px) scale(${ now.width / t.width })`;
		const all = time + ( under ? 180 : 0 );
		const steps = [ { transform: from( 0 ), easing } ];
		if ( lift ) steps.push( { transform: from( 6 ), offset: 180 / all, easing } );
		steps.push( { transform: `translate(0px,${ under ? -24 : 0 }px) scale(${ size })`, offset: time / all } );
		if ( under ) steps.push( { transform: `translate(0px,0px) scale(${ size })` } );
		lid = under || 0;
		close( lift ? 280 : 120 );
		if ( under ) copy.animate( { clipPath: [ shut( down, ROUND ), shut( a.height - up, 'round 0px' ) ] }, { duration: 180, delay: time, fill: 'forwards' } );
		copy.animate( steps, { duration: all, fill: 'forwards' } ).onfinish = () => ( under || wait ) && holder.remove();
		// Its place out of view: it leaves toward it, gone by the window's edge.
		const seen = edge( now.y + by, y, t.height );
		if ( seen < 1 ) copy.animate( { opacity: [ getComputedStyle( copy ).opacity, 0, 0 ], offset: [ 0, seen ] }, { duration: lift ? time - 180 : time, delay: lift ? 180 : 0, easing, fill: 'forwards' } );
	};
	return {
		wait,
		place() {
			if ( wait ) {
				if ( rise ) return;
				put( holder, t.x, t.y );
				rise = copy.animate( { translate: '0 -6px' }, { duration: 180, easing, fill: 'forwards' } );
				close( 280 );
				return;
			}
			keep();
			if ( lid === undefined ) {
				travel( 520, 1 );
				follow();
			}
		},
		gone() {
			holder.remove();
			line.style.animation = '';
			spot?.remove();
		},
		// The answer's card takes over where the picture stands (or the lid, when its box came closed).
		arrive( time, last ) {
			// A closed box has no card to land on.
			spot = [ ...shelf( root )?.children || [] ].find( ( el ) => ! last.has( el.dataset.saved ) );
			if ( ! holder.isConnected || ( lid && goal()[ 3 ] ) ) return;
			// A scroll by the repaint took the ghost along: it goes on from where it was seen.
			const way = wait ? time : time - 120;
			travel( way, 0, scrollY - last.scroll );
			if ( wait ) {
				rise.cancel();
				follow();
			}
			if ( lid ) return;
			// Its own picture is there from the first frame: the one that travels lands on it.
			lend( spot.querySelector( TILE ), copy.querySelector( 'img' )?.currentSrc );
			if ( ! wait ) copy.animate( { opacity: 0 }, { duration: 120, delay: way, fill: 'forwards' } ).onfinish = () => holder.remove();
		},
	};
}
