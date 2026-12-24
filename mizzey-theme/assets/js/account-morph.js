/**
 * My Account between the Overview and a section (specs/086 FR-006 to FR-014): the member card and the row of links
 * travel from the places they had to the places they have, together and in straight lines. The new page is there from the
 * first frame, at rest underneath: the row is its own row, drawn at its old place by a transform, so every link can be
 * pressed on its way; the card is a copy with both looks, which goes when it arrives. The navigation layer changes the
 * page, the focus and the scrolling; this only draws.
 *
 * Imported by going.js on the account's pages, after the page has loaded.
 */
const CARD = '.mizzey-auth__member';
const ROW = '.mizzey-account-nav__links';
const MOVING = 'is-morphing';

const token = ( name ) => getComputedStyle( document.documentElement ).getPropertyValue( `--mizzey-motion-${ name }` ).trim();
const ms = ( step ) => parseFloat( token( `duration-${ step }` ) );
const far = ( a, b ) => Math.hypot( a.x - b.x, a.y - b.y );

/** How long a movement takes that starts on the way: its share of the full time, never too short to be seen. */
export const lasts = ( full, share, least ) => Math.max( least, full * Math.min( share, 1 ) );

/** Where the card and the row are: the drawn ones, of the page's two; `x` is the row's own, without its scrolling. */
function places() {
	const row = [ ...document.querySelectorAll( ROW ) ].find( ( one ) => one.getClientRects().length );
	const list = row?.firstElementChild;
	if ( ! list ) { return null; }
	const hub = ! row.closest( '.mizzey-account-nav' );
	const card = document.querySelector( hub ? `.mizzey-hub__head > ${ CARD }` : `.mizzey-account-nav > ${ CARD }` );
	const at = list.getBoundingClientRect();
	const drawn = run?.copy || card;
	const box = drawn?.getBoundingClientRect();
	const { borderRadius, boxShadow } = drawn ? getComputedStyle( drawn ) : {};
	const inView = ( one ) => one?.bottom > 0 && one.top < innerHeight;
	return {
		hub, row, list, card, box, borderRadius, boxShadow,
		scroll: row.scrollLeft,
		x: ( 'rtl' === getComputedStyle( row ).direction ? at.right : at.left ) + row.scrollLeft,
		y: at.top,
		seen: inView( at ) || inView( box ),
	};
}

/** The movement on screen: { from, way, url, all, copy, root, time, face }. */
let run = null;
/** What the last page left behind: its places, and the movement it was in. */
let left = null;

function end( all = [] ) {
	const { copy, root, card } = run || {};
	run = null;
	all.forEach( ( one ) => one.cancel() );
	copy?.remove();
	card && ( card.style.visibility = '' );
	root?.classList.remove( MOVING );
}

function leave() {
	const from = places();
	const cut = run && { ...run, now: run.all[ 0 ].currentTime, top: run.copy && +getComputedStyle( run.copy.lastChild.firstChild ).opacity };
	left = from && { from, cut };
	end( run?.all );
}

function land( url ) {
	const { from, cut } = left || {};
	left = null;
	const to = from && places();
	if ( ! to || document.hidden || matchMedia( '(prefers-reduced-motion: reduce)' ).matches || ( ! cut && ( from.hub === to.hub || ! from.seen ) ) ) { return; }
	// A refresh or another section on the way: the same movement goes on, on the new page.
	const on = cut && from.hub === to.hub;
	const start = on ? cut.from : from;
	const way = cut ? cut.way : far( from, to );
	if ( ! far( start, to ) && ! ( start.box && to.box && start.box.width !== to.box.width ) ) { return; }
	const full = ms( innerWidth < 1024 ? 7 : 8 );
	const duration = on ? cut.duration : cut ? lasts( full, far( from, to ) / ( way || 1 ), ms( 5 ) ) : full;
	const travel = { duration, easing: token( 'easing-travel' ), fill: 'backwards' };
	const root = to.row.closest( '.mizzey-account' );
	const all = [];
	const play = ( el, frames, how ) => { const one = el.animate( frames, how ); one.currentTime = on ? cut.now : 0; all.push( one ); return one; };
	const fade = ( els, step, delay = 0, more = {} ) => [ ...els ].map( ( el ) => play( el, { opacity: [ 0, 1 ] }, { duration: ms( step ), delay, easing: token( 'easing-out' ), fill: 'backwards', ...more } ) );
	const by = ( x, y ) => ( { transform: [ `translate(${ x }px, ${ y }px)`, 'none' ] } );

	// The layer drew the new page in; what is under the way comes in after the links have passed instead.
	root.getAnimations( { subtree: true } ).forEach( ( one ) => one.constructor === Animation && one.cancel() );
	root.classList.add( MOVING );
	const row = play( to.row, by( start.x - to.x, start.y - to.y ), travel );
	start.scroll === to.scroll || play( to.list, by( to.scroll - start.scroll, 0 ), travel );

	let copy;
	if ( start.box && to.box ) {
		copy = document.createElement( 'div' );
		copy.className = 'mizzey-account mizzey-account-morph';
		copy.ariaHidden = 'true';
		// The new look, and over it the old one, which goes.
		for ( const one of [ to, on ? cut.start : from ] ) {
			const look = document.createElement( 'div' );
			look.className = one.hub ? 'mizzey-hub' : 'mizzey-account-nav';
			look.style.display = 'contents';
			look.append( one.card.cloneNode( true ) );
			look.querySelectorAll( '[id]' ).forEach( ( el ) => el.removeAttribute( 'id' ) );
			look.firstChild.style.visibility = '';
			copy.append( look );
		}
		const { left: x, top: y, width, height } = to.box;
		Object.assign( copy.style, { left: `${ x + scrollX }px`, top: `${ y + scrollY }px`, width: `${ width }px`, height: `${ height }px`, borderRadius: to.borderRadius, boxShadow: to.boxShadow } );
		document.body.append( copy );
		to.card.style.visibility = 'hidden';
		const px = ( one ) => [ `${ start.box[ one ] }px`, `${ to.box[ one ] }px` ];
		play( copy, { ...by( start.box.left - x, start.box.top - y ), width: px( 'width' ), height: px( 'height' ), borderRadius: [ start.borderRadius, to.borderRadius ], boxShadow: [ start.boxShadow, to.boxShadow ] }, travel );
		const top = on ? cut.first : cut?.copy ? 1 - cut.top : 1;
		play( copy.lastChild.firstChild, { opacity: [ top, 0 ] }, { duration: ms( 4 ), fill: 'forwards' } );
		run = { first: top };
	}
	if ( to.hub ) {
		fade( root.querySelectorAll( `.mizzey-hub > :not(.mizzey-hub__head, ${ ROW })` ), 6 );
		fade( root.querySelectorAll( '.mizzey-hub__greeting' ), 4, duration - ms( 4 ) );
	} else {
		innerWidth < 1024 || fade( [ to.row.parentElement ], 6, 0, { pseudoElement: '::before' } );
		// The content, from early on (its title once the row is off it); until then the placeholder that stood here (navigation/swap.js) stays.
		const under = 0.15 * duration;
		// Another section's content was never in.
		const now = on ? ( url === cut.url ? cut.now : Math.min( cut.now, under ) ) : 0;
		fade( root.querySelectorAll( ':scope > :not(.mizzey-account-nav)' ), 6, under ).forEach( ( one, i ) => { one.currentTime = now - ( i ? 0 : 0.1 * duration ); } );
		document.querySelector( 'body > .mizzey-nav-skeleton' )?.getAnimations().forEach( ( one ) => one.effect.updateTiming( { delay: under - now } ) );
	}
	run = { ...run, from: start, start: on ? cut.start : from, way, url, duration, all, copy, root, card: to.card };
	const mine = run;
	row.finished.then( () => mine === run && end(), () => {} );
}

document.addEventListener( 'navigation:before-leave', leave );
// After the row's own script has put it in its place (account-hub.js), and before anything is drawn.
document.addEventListener( 'navigation:swapped', ( { detail } ) => queueMicrotask( () => land( detail.url ) ) );
let wide = innerWidth;
addEventListener( 'resize', () => {
	wide === innerWidth || end( run?.all );
	wide = innerWidth;
} );
