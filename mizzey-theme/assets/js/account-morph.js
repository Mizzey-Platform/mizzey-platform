/**
 * My Account between the Overview and a section (specs/086 FR-006 to FR-014): the member card and the row of links
 * travel from the places they had to the places they have, together and in straight lines. The new page is there from the
 * first frame, at rest underneath: the row is its own row, drawn at its old place by a transform, so every link can be
 * pressed on its way; the card is a copy with both looks, which goes when it arrives. The navigation layer changes the
 * page, the focus and the scrolling; this only draws.
 *
 * Imported by going.js on the account's pages, after the page has loaded.
 */
const ROW = '.mizzey-account-nav__links';
const MOVING = 'is-morphing';

const page = document.documentElement;
const token = ( name ) => getComputedStyle( page ).getPropertyValue( `--mizzey-motion-${ name }` ).trim();
const ms = ( step ) => parseFloat( token( `duration-${ step }` ) );
const far = ( a, b ) => Math.hypot( a.x - b.x, a.y - b.y );

/** Where the card and the row are: the drawn ones, of the page's two; `x` is the row's own, without its scrolling. */
function places() {
	const row = [ ...document.querySelectorAll( ROW ) ].find( ( one ) => one.getClientRects().length );
	const part = row?.parentElement;
	const card = part?.querySelector( '.mizzey-auth__member' );
	if ( ! card ) { return null; }
	const list = row.firstElementChild;
	const at = list.getBoundingClientRect();
	const drawn = run?.copy || card;
	const box = drawn.getBoundingClientRect();
	const { width, height, borderRadius, boxShadow } = getComputedStyle( drawn );
	return {
		row, part, list, card, box, root: part.closest( '.mizzey-account' ), look: { width, height, borderRadius, boxShadow },
		hub: part.matches( '.mizzey-hub' ),
		scroll: row.scrollLeft,
		x: ( 'rtl' === getComputedStyle( row ).direction ? at.right : at.left ) + row.scrollLeft,
		y: at.top,
		seen: [ at, box ].some( ( one ) => one.bottom > 0 && one.top < innerHeight ),
	};
}

/** The movement on screen: where and how it goes, what plays it (`all`, and `over`: what goes over the new page), its copy. */
let run;
/** What the last page left behind: its places, and the movement it was in. */
let left = {};

const go = ( one ) => 'paused' === one.playState && one.play();

/**
 * The movement starts on a browser at rest: everything it draws is on the page from the landing, standing still at the old
 * places, and a first landing's work (the page's own scripts, and the browser making ready to draw the new kinds of
 * layers, which stops every frame, a transform's too) is done under it. 50 ms of frames in time say so, or the limit.
 */
function still( start ) {
	const limit = performance.now() + ms( 6 );
	let last, calm;
	const frame = ( now ) => {
		calm = 'ready' === page.dataset.navigationState && now - last < 40 ? calm : now;
		last = now;
		now - calm > 50 || now > limit ? start() : requestAnimationFrame( frame );
	};
	requestAnimationFrame( frame );
}

function end() {
	if ( ! run ) { return; }
	const { all, over, copy, root } = run;
	run = null;
	all.forEach( ( one ) => one.cancel() );
	over.forEach( go );
	copy.remove();
	root.classList.remove( MOVING );
}

function leave() {
	const from = places();
	const cut = run && { ...run, now: run.all[ 0 ].currentTime, top: +getComputedStyle( run.copy.lastChild.firstChild ).opacity };
	left = { from, cut };
	end();
}

function land( url ) {
	const { from, cut } = left;
	left = {};
	const to = from && places();
	if ( ! to || document.hidden || matchMedia( '(prefers-reduced-motion: reduce)' ).matches || ( ! cut && ( from.hub === to.hub || ! from.seen ) ) ) { return; }
	// A refresh or another section on the way: the same movement goes on, on the new page.
	const on = cut && from.hub === to.hub;
	const start = on ? cut.from : from;
	const way = cut ? cut.way : far( from, to );
	if ( ! far( start, to ) && start.look.width === to.look.width ) { return; }
	const full = ms( innerWidth < 1024 ? 7 : 8 );
	// Its share of the full time when it starts on the way, never too short to be seen.
	const duration = on ? cut.duration : Math.max( ms( 5 ), full * Math.min( far( from, to ) / way || 1, 1 ) );
	const travel = { duration, easing: token( 'easing-travel' ), fill: 'both' };
	const { root } = to;
	const all = [];
	const play = ( el, frames, how ) => { const one = el.animate( frames, how ); one.currentTime = on ? cut.now : 0; all.push( one ); return one; };
	// What comes in later is not pressed before it is seen.
	const fade = ( query, step, delay = 0, pseudoElement ) => [ ...root.querySelectorAll( query ) ].map( ( el ) => [ { opacity: [ 0, 1 ] }, { pointerEvents: [ 'none', 'none' ] } ].map( ( frames, i ) => play( el, frames, { duration: i ? 20 : ms( step ), delay, easing: token( 'easing-out' ), fill: 'backwards', pseudoElement } ) ) );
	const by = ( x, y ) => ( { transform: [ `translate(${ x }px, ${ y }px)`, 'none' ] } );

	// The layer drew the new page in; what is under the way comes in after the links have passed instead.
	root.getAnimations( { subtree: true } ).forEach( ( one ) => one.constructor === Animation && one.cancel() );
	root.classList.add( MOVING );
	const row = play( to.row, by( start.x - to.x, start.y - to.y ), travel );
	start.scroll === to.scroll || play( to.list, by( to.scroll - start.scroll, 0 ), travel );

	// What stood here (the placeholder, or the page left; navigation/swap.js) stays over the new page until it comes in.
	const over = [ ...document.querySelectorAll( 'body > [data-navigation-left]' ) ].at( -1 )?.getAnimations() || [];
	const copy = document.createElement( 'div' );
	copy.className = 'mizzey-account mizzey-account-morph';
	copy.ariaHidden = 'true';
	// The new look, and over it the old one, which goes. Neither clips its card: a clip with round corners round a layer that
	// moves is one more kind the browser makes ready on the way.
	for ( const one of [ to, on ? cut.start : from ] ) {
		const look = one.part.cloneNode();
		look.style.display = 'contents';
		look.append( one.card.cloneNode( true ) );
		copy.append( look );
	}
	copy.style.left = `${ to.box.left + scrollX }px`;
	copy.style.top = `${ to.box.top + scrollY }px`;
	document.body.append( copy );
	play( copy, by( start.box.left - to.box.left, start.box.top - to.box.top ), travel );
	play( copy, [ start.look, to.look ], travel );
	const top = on ? cut.first : 1 - ( cut?.top || 0 );
	play( copy.lastChild.firstChild, { opacity: [ top, 0 ] }, { duration: ms( 4 ), fill: 'forwards' } );
	if ( to.hub ) {
		fade( `.mizzey-hub > :not(.mizzey-hub__head, ${ ROW })`, 6 );
		fade( '.mizzey-hub__greeting', 4, duration - ms( 4 ) );
	} else {
		innerWidth < 1024 || fade( '.mizzey-account-nav', 6, 0, '::before' );
		// The content, from early on (its title once the row is off it); until then what stood here stays.
		const under = 0.15 * duration;
		// Another section's content was never in.
		const now = on ? ( url === cut.url ? cut.now : Math.min( cut.now, under ) ) : 0;
		fade( ':scope > :not(.mizzey-account-nav)', 6, under ).forEach( ( both, i ) => both.forEach( ( one ) => { one.currentTime = now - ( i ? 0 : 0.1 * duration ); } ) );
		over.forEach( ( one ) => one.effect.updateTiming( { delay: under - now } ) );
	}
	const mine = run = { first: top, from: start, start: on ? cut.start : from, way, url, duration, all, over, copy, root };
	const held = [ ...all, ...over ].map( ( one ) => {
		one.pause();
		const now = one.currentTime;
		one.currentTime = Math.max( now, one.effect.getTiming().delay + 1 );
		// In this order: play() starts a part again that stands before its beginning, or at its end.
		return () => { go( one ); one.currentTime = now; };
	} );
	still( () => mine === run && held.forEach( ( one ) => one() ) );
	row.finished.then( () => mine === run && end(), () => {} );
}

document.addEventListener( 'navigation:before-leave', leave );
// After the row's own script has put it in its place (account-hub.js), and before anything is drawn.
document.addEventListener( 'navigation:swapped', ( { detail } ) => queueMicrotask( () => land( detail.url ) ) );
let wide = innerWidth;
addEventListener( 'resize', () => {
	wide === innerWidth || end();
	wide = innerWidth;
} );
