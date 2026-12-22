/** Saved for later (specs/076), loaded with saved-moves.js: where all on the cart stands, and the room a change leaves or needs. */
// What a move keeps an eye on, each known by its key or its class: the page's blocks, its lines, Continue shopping and the
// saved cards. Never the lines block itself: a transform there would carry the fixed notice inside it (N1).
export const SEEN = '.mizzey-cart > :not(.mizzey-cart__grid, .mizzey-cart__toasts-spot), .mizzey-cart__grid > :not(.mizzey-cart__lines), .mizzey-cart__lines > :not(.mizzey-cart__toasts-spot), .mizzey-cart__line, [data-saved]';
export const TILE = '[class$="__tile"]';
export const known = ( el ) => el.dataset.key || el.dataset.saved || el.dataset.cartRail || el.classList[ 0 ];
export const rect = ( el ) => el?.getBoundingClientRect() || {};
export const still = () => matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
export const shelf = ( root ) => root.querySelector( '.mizzey-saved[open] .mizzey-saved__list' );
const bare = ( root ) => root.matches( '.mizzey-cart--empty' );
const boxed = ( root ) => root.querySelector( '.mizzey-saved' );
const counted = ( root ) => root.querySelector( '.mizzey-saved__count:not([inert])' );
const foot = ( root ) => rect( root ).bottom + parseFloat( getComputedStyle( root ).marginBlockEnd );

// The moves now playing: a new one starts from where they stand.
let live = [];

export const play = ( el, frames, duration, delay = 0, easing = 'linear' ) => {
	const move = el.animate( frames, { duration, delay, easing, fill: 'backwards' } );
	live.push( move );
	return move;
};

// One that plays out on a copy, which goes with it.
const out = ( el, ...move ) => {
	const goes = play( el, ...move );
	goes.onfinish = goes.oncancel = () => el.remove();
};

export const stop = () => {
	for ( const move of live ) move.cancel();
	live = [];
};

export function places( root ) {
	return Object.assign( new Map( [ ...root.querySelectorAll( SEEN ) ].map( ( el ) => [ known( el ), Object.assign( rect( el ), { tile: rect( el.querySelector( TILE ) ) } ) ] ) ), {
		kids: [ ...root.children ], bare: bare( root ), root: rect( root ), foot: foot( root ), box: boxed( root ), count: counted( root ),
		sums: [ ...root.querySelectorAll( '.mizzey-cart__sum:not([inert])' ) ], shelf: rect( shelf( root ) ).height, scroll: scrollY,
	} );
}

/** The page never scrolls by itself: when a line comes in over the window, what the shopper is looking at keeps its place. */
export function hold( root, last ) {
	const line = [ ...root.querySelectorAll( '.mizzey-cart__line' ) ].find( ( el ) => ! last.has( known( el ) ) );
	if ( ! ( rect( line ).y < 0 ) ) return;
	const by = [ '.mizzey-saved', '.mizzey-cart__continue' ].map( ( one ) => rect( root.querySelector( one ) ).y - last.get( one.slice( 1 ) )?.y ).find( isFinite );
	// Room to scroll in until the foot's own move has it.
	root.style.marginBlockEnd = '100vh';
	scrollBy( { top: by || 0, behavior: 'instant' } );
}

/** To or from an empty cart, what leaves fades where it stood; a saved section with nothing left closes there (320 ms). */
export function veil( root, last ) {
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

/** The count goes from the old number to the new one: one rolls out as the other rolls in (a fade under reduced motion). */
export function roll( root, last, time, delay ) {
	const count = counted( root );
	if ( ! count || ! last.count || count.textContent === last.count.textContent ) return;
	const old = last.count.cloneNode( true );
	old.inert = true;
	old.style.position = 'absolute';
	count.before( old );
	const to = ( y ) => ( still() ? 'none' : '0 ' + y );
	out( old, { translate: [ 'none', to( '-50%' ) ], opacity: [ 1, 0 ] }, time, delay );
	play( count, { translate: [ to( '50%' ), 'none' ], opacity: [ 0, 1 ] }, time, delay );
}

/** A row of the summary that leaves closes, and a new one opens. */
export function sums( root, last, ...move ) {
	const list = root.querySelector( '.mizzey-cart__sums' );
	const now = [ ...list?.children || [] ];
	if ( ! now[ 0 ] || ! last.sums[ 0 ] ) return;
	const less = ( all, others ) => all.filter( ( one ) => ! others.some( ( other ) => other.className === one.className ) );
	const steps = ( row ) => [ { height: rect( row ).height + 'px', marginBlockEnd: '0px', opacity: 1, overflow: 'hidden' }, { height: '0px', marginBlockEnd: '-' + getComputedStyle( list ).rowGap, opacity: 0, overflow: 'hidden' } ];
	for ( const row of less( now, last.sums ) ) play( row, steps( row ).reverse(), ...move );
	for ( const row of less( last.sums, now ) ) {
		const old = row.cloneNode( true );
		old.inert = true;
		list.insertBefore( old, list.children[ last.sums.indexOf( row ) ] );
		out( old, steps( old ), ...move );
	}
}

/** What stands under the cart follows its foot, never in one frame. */
export function under( root, last, ...move ) {
	const by = last.foot - rect( root ).bottom;
	if ( Math.abs( by ) > 1 ) play( root, { marginBlockEnd: [ by + 'px', '0px' ] }, ...move );
	root.style.marginBlockEnd = '';
}

// Its own place in the window, whatever stands around it.
export const put = ( el, x, y ) => {
	const at = rect( el );
	const by = el.style.translate.split( ' ' ).map( parseFloat );
	if ( x ) el.style.translate = `${ ( by[ 0 ] || 0 ) + x - at.x }px ${ ( by[ 1 ] || 0 ) + y - at.y }px`;
};

/** How much of its way a picture goes in the window: 1 all of it, less when its place is out of view and it fades by the edge. */
export const edge = ( from, to, high ) => {
	const at = to < 0 ? 60 : to > innerHeight - 40 ? innerHeight - high : to;
	return at === to ? 1 : Math.min( 1, Math.max( 0.05, ( at - from ) / ( to - from ) ) );
};

// Safari shows a new lazy picture some frames late: an empty tile on the way.
export const awake = ( el ) => {
	for ( const img of el.querySelectorAll( 'img' ) ) img.loading = 'eager';
};

// The picture on its way to its line: from its card's size, gone by the window's edge when its line is out of view.
export const grow = ( own, { y, width, height }, wide, far, src, time, easing ) => {
	play( own, { transform: [ `scale(${ wide / width })`, 'none' ] }, time, 0, easing );
	const seen = edge( y + far, y, height );
	if ( seen < 1 ) play( own, { opacity: [ 1, 0, 0 ], offset: [ 0, seen, 1 ] }, time, 0, easing );
	lend( own, src );
};

// A picture not there yet: the one that travels stands in for it, never a blank square.
export const lend = ( tile, src ) => {
	const own = tile?.querySelector( 'img' );
	if ( ! own || ! src || own.complete ) return;
	const held = own.cloneNode();
	held.removeAttribute( 'srcset' );
	held.src = src;
	own.replaceWith( held );
	own.decode().catch( () => 0 ).then( () => held.replaceWith( own ) );
};
