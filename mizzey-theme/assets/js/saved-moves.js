/**
 * Saved for later (specs/076), loaded once the cart is idle: their motion only. What they say, their Undo and their focus
 * are cart-page.js's, there with or without this module (a refusal is saved-refusal.js's).
 */
import { SEEN, TILE, awake, bare, boxed, known, places, play, rect, roll, still, stop as rest, top, way } from 'mizzey-theme/saved-room';

// Where everything stood in the last frame, and when the last gap is closed.
let last, shut = 0;
// The glides and the ghost; without them (reduced motion, a failed download) things only change place.
const flight = ! still() && await import( 'mizzey-theme/saved-flight' ).catch( () => 0 );

// The line this answer brought, if it did.
const fresh = ( root ) => [ ...root.querySelectorAll( '.mizzey-cart__line' ) ].find( ( el ) => ! last.has( known( el ) ) );

/**
 * The page never scrolls by itself: when a line comes in over the window, what the shopper is looking at keeps its place.
 * At the end of a page that got shorter the browser scrolls up in one frame: that is taken back, and under() closes the
 * room lent for it, so the page comes down with its foot. Returns the summary's own move, when it is sticky: the room
 * given back would carry it past its place, so it leaves the edge it sticks to and goes straight from where it stood to
 * where it will rest.
 */
function hold( root, last ) {
	// (A phone draws no Continue shopping: with the saved box gone too, the lines keep their place.)
	const by = rect( fresh( root ) ).y < 0 && ( boxed( root ) || root.querySelector( '.mizzey-cart__continue' )?.offsetWidth )
		? [ '.mizzey-saved', '.mizzey-cart__continue' ].map( ( one ) => rect( root.querySelector( one ) ).y - last.get( one.slice( 1 ) )?.y ).find( isFinite )
		: last.bare === bare( root ) && last.scroll && top( root ) - last.top;
	if ( ! ( by * by > 1 ) ) return;
	// Room to scroll in until the foot's own move has it.
	root.style.marginBlockEnd = '100vh';
	scrollBy( { top: by, behavior: 'instant' } );
	const far = scrollY;
	root.style.marginBlockEnd = '';
	last.end = places( root );
	last.end.get( 'foot' ).y -= last.back = far - scrollY;
	const side = root.querySelector( '.mizzey-cart__summary' );
	const [ old, rest ] = [ last, last.end ].map( ( one ) => one.get( 'mizzey-cart__summary' )?.y );
	let from;
	if ( old && last.back > 1 && getComputedStyle( side ).position === 'sticky' ) {
		side.style.position = 'static';
		from = rect( side ).y;
		side.style.position = '';
	}
	root.style.marginBlockEnd = '100vh';
	scrollTo( { top: far, behavior: 'instant' } );
	return from && ( ( time ) => {
		// The scroll starts back once the foot has used up what page there was under the window.
		const [ a, b ] = last.end.get( 'foot' ).go;
		const turn = Math.max( 0, 1 - last.back / ( a - b ) );
		play( side, { top: Array( 3 ).fill( '-999vh' ), transform: [ old + last.back, old + ( rest - old ) * turn + last.back, rest ].map( ( y ) => `translateY(${ y - from }px)` ), offset: [ 0, turn ] }, time, 0, getComputedStyle( root ).getPropertyValue( '--mizzey-motion-easing-travel' ) );
	} );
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
	// How they go is cart-only.css's.
	if ( swap ) old.append( ...last.kids.filter( ( el ) => ! el.isConnected ) );
	if ( box ) {
		const at = last.get( 'mizzey-saved' );
		box.style.cssText = `left:${ at.x - last.root.x }px;top:${ at.y - last.root.y }px;width:${ at.width }px`;
		old.append( box );
	}
	// Out of the page's block, whose padding knows an empty cart by its class (cart-page.css).
	document.body.append( old );
	setTimeout( () => old.remove(), 330 );
}

/** Reduced motion: only what is new fades in (200 ms, after an empty cart's or its first line's old page has gone). */
function calm( root ) {
	const wait = document.querySelector( '.mizzey-cart--veil' ) ? 100 : 0;
	const done = [];
	awake( root );
	for ( const el of root.querySelectorAll( SEEN ) ) {
		if ( last.has( known( el ) ) || done.some( ( one ) => one.contains( el ) ) ) continue;
		done.push( el );
		el.animate( { opacity: [ 0, 1 ] }, { duration: 200 - wait, delay: wait, fill: 'backwards' } );
	}
	roll( root, last, 200 );
}

/**
 * All that moves takes one time: the change's own, longer only where a block, or the cart's foot, has so far to go on the
 * screen that it would step over 24 px in a frame (1.9 ms a px keeps the easing's fastest frame, and its rounding, under it).
 * What is new never waits for that: it comes in on the change's own time.
 */
function glide( root, time, delay, pic ) {
	rest();
	const own = time;
	// The lowest thing the cart shows, before and after: the window's edge or a block's end past it.
	let old = innerHeight, now = old;
	for ( const [ key, to ] of last.end ||= places( root ) ) {
		const from = last.get( key );
		let [ a, b ] = way( from?.y, to.y, last.back ? 1e9 : to.height, delay );
		// The foot (last of all) comes in, or goes out, under that, never over it.
		if ( key === 'foot' && a !== b ) {
			a = Math.min( from.y, old );
			b = Math.min( to.y, now );
		}
		old = Math.max( old, a + from?.height || 0 );
		now = Math.max( now, b + to.height );
		to.go = [ a, b ];
		if ( isNaN( key ) && to.width && from?.width ) time = Math.max( time, 1.9 * Math.abs( a - b ) );
	}
	flight.glide( last, root, time, delay, pic, own );
	return time;
}

/** The answer is drawn: all of it goes on from where it stood. An error here never costs the change. */
function go( root, time, pic, hooks ) {
	try {
		rest();
		const side = hold( root, last );
		veil( root, last );
		if ( still() ) return calm( root );
		time = glide( root, time, 0, pic );
		side?.( time );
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
	if ( hooks ) glide( root, 340, 180, hooks.place() );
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
			if ( hooks ) glide( root, 340, 0, hooks.gone() );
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
			// The picture is on its new line now, not in a box that closes; with no such line it fades with its card.
			if ( fresh( root ) ) subject.querySelector( TILE ).style.opacity = 0;
			// The place its card takes over from is its own, not another waiting line's.
			last.set( '0', last.get( '0' + known( subject ) ) );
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
	// Its gap closes at its own pace (as glide()), and after the gap of one saved just before it: two at once would add
	// up their steps.
	const { height } = rect( line );
	const now = performance.now();
	const delay = Math.max( 160, shut - now );
	const time = Math.max( 320, 1.9 * height );
	shut = now + delay + time;
	line.style.cssText = `--mizzey-saved-height:${ height }px;animation-delay:${ delay }ms;animation-duration:${ time }ms`;
	line.addEventListener( 'animationend', ( event ) => {
		line.hidden = event.target === line;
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
