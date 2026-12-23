/** Saved for later (specs/076), loaded with saved-moves.js, and by cart-page.js for an answer: where all on the cart stands, the room a change leaves or needs, and what an answer says. */
// What a move keeps an eye on, each known by its key or its class: the page's blocks, its lines, Continue shopping and the
// saved cards. Never the lines block itself: a transform there would carry the fixed notice inside it (N1).
export const SEEN = '.mizzey-cart > :not(.mizzey-cart__grid, .mizzey-cart__toasts-spot), .mizzey-cart__grid > :not(.mizzey-cart__lines), .mizzey-cart__lines > :not(.mizzey-cart__toasts-spot), .mizzey-cart__line, [data-saved]';
export const TILE = '[class$="__tile"]';
export const known = ( { dataset: is, classList } ) => is.key || is.place || is.saved || is.cartRail || classList[ 0 ];
export const rect = ( el ) => el?.getBoundingClientRect() || {};
export const still = () => matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
export const shelf = ( root ) => root.querySelector( '.mizzey-saved[open] .mizzey-saved__list' );
export const bare = ( root ) => root.matches( '.mizzey-cart--empty' );
export const boxed = ( root ) => root.querySelector( '.mizzey-saved' );
// Where what the shopper reads begins: the lines, or an empty cart's words.
export const top = ( root ) => rect( root.querySelector( '.mizzey-cart__lines, .mizzey-cart__empty' ) ).y;
const counted = ( root ) => root.querySelector( '.mizzey-saved__count:not([inert])' );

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
	return Object.assign( new Map( [ ...root.querySelectorAll( SEEN ) ].map( ( el ) => [ known( el ), Object.assign( rect( el ), { tile: rect( el.querySelector( TILE ) ) } ) ] ) ).set( 'foot', { y: rect( root ).bottom + parseFloat( getComputedStyle( root ).marginBlockEnd ), width: 1, height: 1e9 } ), {
		kids: [ ...root.children ], bare: bare( root ), root: rect( root ), top: top( root ), box: boxed( root ), count: counted( root ),
		sums: [ ...root.querySelectorAll( '.mizzey-cart__sum:not([inert])' ) ], shelf: rect( shelf( root ) ).height, scroll: scrollY,
	} );
}

/** The count goes from the old number to the new one: one rolls out as the other rolls in (a fade under reduced motion). */
export function roll( root, last, time, delay ) {
	const count = counted( root );
	if ( ! count || ! last.count || count.textContent === last.count.textContent ) return;
	const old = last.count.cloneNode( true );
	old.inert = true;
	old.style.position = 'absolute';
	count.before( old );
	// The title is a flex row, so an absolute child stands at its start: put over the new number, their start edges in one.
	const edge = 'rtl' === document.dir ? 'right' : 'left';
	old.style.transform = `translate(${ rect( count )[ edge ] - rect( old )[ edge ] }px,${ rect( count ).y - rect( old ).y }px)`;
	const to = ( y ) => ( still() ? 'none' : '0 ' + y );
	out( old, { translate: [ 'none', to( '-50%' ) ], opacity: [ 1, 0 ] }, time, delay );
	play( count, { translate: [ to( '50%' ), 'none' ], opacity: [ 0, 1 ] }, time, delay );
}

/** A row of the summary that leaves closes, and a new one opens. */
export function sums( root, last, ...move ) {
	const list = root.querySelector( '.mizzey-cart__sums' );
	if ( ! list || ! last.sums[ 0 ] ) return;
	const now = [ ...list.children ];
	const less = ( all, others ) => all.filter( ( row ) => ! others.some( ( one ) => one.className === row.className ) );
	const steps = ( row ) => [ { height: rect( row ).height + 'px', opacity: 1, overflow: 'hidden' }, { height: '0px', marginBlockEnd: '-' + getComputedStyle( list ).rowGap, opacity: 0, overflow: 'hidden' } ];
	for ( const row of less( now, last.sums ) ) play( row, steps( row ).reverse(), ...move );
	for ( const row of less( last.sums, now ) ) {
		const old = row.cloneNode( true );
		old.inert = true;
		list.insertBefore( old, list.children[ last.sums.indexOf( row ) ] );
		out( old, steps( old ), ...move );
	}
}

/**
 * The way from one place to another as the window shows it: past an edge it takes no time, and what is past the same edge
 * at both ends never comes in (it is where it will be from the first frame). `open`: a line is still closing over it, so
 * its last place is not the window's edge but its own. `high`: how far over the window it is out of view (no end to it
 * while the scroll comes back: what stands over the window comes along with the page).
 */
export const way = ( from, to, high, open ) => {
	const at = ( y ) => Math.max( Math.min( y, innerHeight ), -high );
	return at( from ) === at( to ) ? [ to, to ] : [ at( from ), open ? to : at( to ) ];
};

/** What stands under the cart follows its foot, never in one frame: with the page itself (hold() lent it room). */
export function under( root, last, ...move ) {
	const { y, go } = last.end.get( 'foot' );
	play( root, { marginBlockEnd: [ go[ 0 ] - rect( root ).bottom + 'px', go[ 1 ] - y + 'px' ] }, ...move );
}

// The place kept in the box for a line's card, known by its line, with the line's own picture (loaded, so never a blank
// square, whatever becomes of the one that travels); its fade is its own, so no repaint plays it again.
export const nook = ( row, line ) => {
	const el = row.cloneNode( true );
	// (Made from a card that cannot be bought, it is not one: its picture is the line's.)
	el.className = 'mizzey-saved__row';
	el.dataset.saved = 0;
	el.dataset.place = '0' + known( line );
	el.inert = true;
	const [ to, from ] = [ el, line ].map( ( one ) => one.querySelector( TILE + ' img' ) );
	if ( to && from ) Object.assign( to, { srcset: '', src: from.currentSrc, loading: 'eager' } );
	el.animate( { opacity: [ 0, 1 ] }, { duration: 320, delay: 160, fill: 'backwards' } );
	return el;
};

// Its own place in the window, whatever stands around it.
export const put = ( el, x, y ) => {
	const at = rect( el );
	const [ a, b ] = el.style.translate.split( ' ' );
	if ( x ) el.style.translate = `${ ( parseFloat( a ) || 0 ) + x - at.x }px ${ ( parseFloat( b ) || 0 ) + y - at.y }px`;
};

/** How much of its way a picture goes in the window: 1 all of it, less when its place is out of view and it fades by the edge. */
export const edge = ( from, to, high ) => {
	const at = to < 0 ? 60 : to > innerHeight - 40 ? innerHeight - high : to;
	return at === to ? 1 : Math.max( 0.05, Math.min( 1, ( at - from ) / ( to - from ) ) );
};

// Safari shows a new lazy picture some frames late: an empty tile on the way. (One with no width is out of sight: it waits.)
export const awake = ( el ) => {
	for ( const img of el.querySelectorAll( 'img' ) ) if ( rect( img ).width ) img.loading = 'eager';
};

// The picture on its way to its line: from its card's size, gone by the window's edge when its line is out of view.
export const grow = ( own, { y, width, height }, wide, far, src, time, easing ) => {
	play( own, { transform: [ `scale(${ wide / width })`, 'none' ] }, time, 0, easing );
	const seen = edge( y + far, y, height );
	if ( seen < 1 ) play( own, { opacity: [ 1, 0, 0 ], offset: [ 0, seen ] }, time, 0, easing );
	lend( own, src );
};

// A picture not there yet: the one that travels stands in for it, never a blank square.
export const lend = ( tile, src ) => {
	const own = tile?.querySelector( 'img' );
	if ( ! own || ! src || own.complete ) return;
	const held = own.cloneNode();
	Object.assign( held, { srcset: '', src } );
	own.replaceWith( held );
	own.decode().catch( () => 0 ).then( () => held.replaceWith( own ) );
};

/** Where the focus goes after a saved action's answer, with its motion or without (cart-page.js said the words and lends its tools). */
export function answered( id, keyboard, row, { focus, root, savedFor }, answer, token ) {
	// This file came late and the shopper has gone on: the focus stays with them.
	if ( document.activeElement !== document.body ) return;
	// An Undo (or the line's Undo, a token) from the keyboard focuses what came back (its first stop); a move from the card,
	// the next card's first action (the one before when it was the last; a partial move: its own Move to cart, the card
	// stays), or the lid when none is left.
	const near = ( row?.nextElementSibling ?? row?.previousElementSibling )?.dataset.saved;
	const to = token ? root.querySelector( `[data-key="${ answer.key }"], [data-saved="${ id }"]` )?.querySelector( ':is(a, button):not([tabindex])' )
		: ( savedFor( answer.remaining ? id : near ) || root ).querySelector( '.mizzey-saved__summary, .mizzey-saved__cart, .mizzey-saved__remove' );
	if ( keyboard || ! token ) focus( to );
	// Out of the window it comes into view by the least way, once all stands; a tap moves nothing.
	if ( keyboard ) setTimeout( () => document.activeElement === to && to.scrollIntoView( { block: 'nearest', behavior: still() ? 'instant' : 'smooth' } ), still() ? 0 : 720 );
}
