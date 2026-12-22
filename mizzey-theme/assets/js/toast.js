/**
 * The toasts (spec 066; C1-Notices; the owner's ruling of 30 November 2026), the product card's and the product page's,
 * imported with the first one. The page prints their region and their two or three kinds, in words of its own.
 *
 * - Where: on a phone at the foot, 12 over whatever bar stands there (the tab bar, the buy bar, the cookie bar: the
 *   stylesheet's), or over the foot of an open sheet, which it then stands in, so it can be pressed. From 1024 wide at
 *   the bottom end, hidden under an open overlay. What stands under it coming or going moves it in 200 ms. While a
 *   phone's keyboard is open it is not shown, and waits.
 * - It comes from below and leaves downward; one at a time, except the cart page's, which stack so each removal keeps
 *   its own Undo. Its life (5 s, or the notice's own) counts only while nothing holds it: a pointer, the focus, a finger, the keyboard, an
 *   overlay over it, and, when shown after a keyboard action, until it has had the focus once or been dismissed.
 * - A region with `data-home` (a selector) goes back there, not to where it first stood, when its page redraws.
 * - On a touch screen it can be flicked away, down or sideways (past 35% of its size or 0.5 px per ms); it springs back
 *   otherwise, and gives only a little the other way. Reduced motion: it does not follow, and fades.
 */

const DESKTOP = '(min-width: 1024px)';
const SWIPE_PAST = 0.35;
const FLICK = 0.5;
// No custom gesture starts in the 20 px at each edge (C1-System 06). A pull this long or longer is a drag; a shorter one
// is a tap, and the control under it gets its click.
const EDGE = 20;
const DRAG = 8;
// A keyboard takes at least this much of the screen; the browser's own bars never do.
const KEYBOARD = 150;

const REGIONS = '.mizzey-card-toasts, .mizzey-buy-toasts, .mizzey-cart-toasts, .mizzey-account-toasts';
// The foot of a sheet or a drawer, which a toast stands over.
const FEET = '.mizzey-minicart__foot:not([hidden]), .mizzey-overlay__footer, .mizzey-listing__show';

const phone = () => ! window.matchMedia( DESKTOP ).matches;
const reduced = () => window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
// A notice's own value (its template's `data-life`, read before it stands anywhere), else the token.
const ms = ( name, fallback, notice = null ) => {
	const raw = ( notice?.style.getPropertyValue( name ) || getComputedStyle( document.documentElement ).getPropertyValue( name ) ).trim();
	const value = raw.endsWith( 'ms' ) ? parseFloat( raw ) : parseFloat( raw ) * 1000;
	return Number.isFinite( value ) ? value : fallback;
};

const lives = new WeakMap();

/** A toast's life, counting only while nothing holds it. */
function lifeOf( notice ) {
	const whole = ms( '--mizzey-motion-life-toast', 5000, notice );
	let left = whole;
	let since = 0;
	let timer = 0;
	const holds = new Set();
	const life = {
		run() {
			if ( ! holds.size && notice.isConnected ) {
				since = performance.now();
				timer = setTimeout( () => leave( notice, 'y', 1 ), left );
			}
		},
		hold( why, on ) {
			const was = holds.size;
			if ( on ) {
				holds.add( why );
			} else {
				holds.delete( why );
			}
			notice.classList.toggle( 'is-held', holds.has( 'touch' ) || holds.has( 'keyboard' ) || holds.has( 'unseen' ) );
			if ( ! was && holds.size ) {
				clearTimeout( timer );
				left -= performance.now() - since;
			} else if ( was && ! holds.size ) {
				life.run();
			}
		},
		/** How much of it is behind, for its line when the toast is stood elsewhere. */
		spent: () => whole - left + ( holds.size ? 0 : performance.now() - since ),
		end: () => clearTimeout( timer ),
	};
	return life;
}

const size = ( notice, axis ) => notice.getBoundingClientRect()[ 'y' === axis ? 'height' : 'width' ];

function place( notice, axis, by ) {
	notice.style.setProperty( 'y' === axis ? '--mizzey-notice-drag-block' : '--mizzey-notice-drag', `${ 'y' === axis && by < 0 ? by / 4 : by }px` );
}

/** Out, the way it is sent; downward by itself. */
function leave( notice, axis, direction ) {
	const life = lives.get( notice );
	if ( life ) {
		life.end();
	}
	if ( ! notice.isConnected || notice.classList.contains( 'is-leaving' ) ) {
		return;
	}
	const done = () => notice.remove();
	if ( reduced() ) {
		notice.classList.add( 'is-fading' );
		setTimeout( done, ms( '--mizzey-motion-duration-2', 120 ) );
		return;
	}
	notice.classList.remove( 'is-dragging', 'is-returning' );
	notice.classList.add( 'is-leaving' );
	place( notice, axis, direction * ( size( notice, axis ) + EDGE ) );
	setTimeout( done, ms( '--mizzey-motion-duration-5', 240 ) );
}

function swipeable( notice, life ) {
	let start = null;
	let moves = [];
	let axis = '';
	// When the last swipe ended: the click an engine may still make of it presses nothing.
	let swiped = -Infinity;
	notice.addEventListener( 'click', ( e ) => {
		if ( e.timeStamp - swiped < 350 ) {
			e.preventDefault();
			e.stopPropagation();
		}
	}, true );
	const along = ( e ) => ( 'y' === axis ? e.clientY - start.y : e.clientX - start.x );
	notice.addEventListener( 'pointerdown', ( e ) => {
		if ( e.pointerType !== 'touch' ) {
			return;
		}
		life.hold( 'touch', true );
		if ( e.clientX < EDGE || e.clientX > window.innerWidth - EDGE ) {
			return;
		}
		start = { x: e.clientX, y: e.clientY, id: e.pointerId, t: e.timeStamp };
		axis = '';
		moves = [];
		swiped = -Infinity;
	} );
	notice.addEventListener( 'pointermove', ( e ) => {
		if ( ! start || e.pointerId !== start.id ) {
			return;
		}
		// Every sample the browser has, the coalesced ones too, each at its own time.
		const all = typeof e.getCoalescedEvents === 'function' ? e.getCoalescedEvents() : [];
		if ( ! axis ) {
			if ( Math.hypot( e.clientX - start.x, e.clientY - start.y ) < DRAG ) {
				return;
			}
			axis = Math.abs( e.clientY - start.y ) > Math.abs( e.clientX - start.x ) ? 'y' : 'x';
			notice.classList.remove( 'is-returning' );
			notice.classList.add( 'is-dragging' );
			try {
				// Only now: a captured pointer's click goes to the toast, and not to the control under the finger.
				notice.setPointerCapture( e.pointerId );
			} catch ( error ) {
				// A pointer the page did not see begin cannot be captured; the moves still reach the toast.
			}
		}
		( all.length ? all : [ e ] ).forEach( ( c ) => moves.push( { at: along( c ), t: c.timeStamp } ) );
		if ( ! reduced() ) {
			place( notice, axis, along( e ) );
		}
	} );
	const end = ( e ) => {
		life.hold( 'touch', false );
		if ( ! start || e.pointerId !== start.id ) {
			return;
		}
		if ( ! axis ) {
			start = null;
			return; // A tap.
		}
		swiped = e.timeStamp;
		const gone = along( e );
		/* The flick: the speed over the last 80 ms, the lift included; when those samples span less than 16 ms (few or
		   coalesced events, a coarse clock), the whole gesture's distance over its time from the press, at least 16 ms.
		   A slow drag that rests before the lift reads slow either way. */
		moves.push( { at: gone, t: e.timeStamp } );
		const recent = [ { at: 0, t: start.t }, ...moves ].filter( ( m ) => e.timeStamp - m.t <= 80 );
		const first = recent[ 0 ];
		const span = first ? e.timeStamp - first.t : 0;
		const whole = gone / Math.max( e.timeStamp - start.t, 16 );
		const late = span >= 16 ? ( gone - first.at ) / span : whole;
		// Either reading fast enough is a flick: the end of the gesture, or the whole of it (a quick short swipe).
		const speed = Math.abs( late ) > Math.abs( whole ) ? late : whole;
		start = null;
		notice.classList.remove( 'is-dragging' );
		const allowed = 'y' !== axis || gone > 0;
		if ( e.type === 'pointerup' && allowed && ( Math.abs( gone ) > size( notice, axis ) * SWIPE_PAST || ( Math.abs( speed ) > FLICK && Math.sign( speed ) === Math.sign( gone ) ) ) ) {
			leave( notice, axis || 'y', Math.sign( gone ) || 1 );
			return;
		}
		notice.classList.add( 'is-returning' );
		place( notice, axis, 0 );
	};
	notice.addEventListener( 'pointerup', end );
	notice.addEventListener( 'pointercancel', end );
}

/* ---- Where it stands ------------------------------------------------------------------------------------------- */

const homes = new WeakMap();

/** The sheet or the drawer in front, if a toast may stand in it. */
function front() {
	const open = [ ...document.querySelectorAll( 'dialog.mizzey-overlay[open]:not(.is-closing)' ) ];
	return phone() ? open.pop() || null : null;
}

/** In the sheet in front, over its foot, or back on the page; moved without a jump, its line going on. */
function stand( region ) {
	const notice = region.querySelector( '.mizzey-notice:not(.is-leaving, .is-fading)' );
	const home = ( region.dataset.home && document.querySelector( region.dataset.home ) ) || homes.get( region );
	const dialog = front();
	const where = dialog || home;
	const before = notice && notice.getClientRects().length ? notice.getBoundingClientRect().top : null;
	if ( region.parentElement !== where && ( notice || where === home ) ) {
		if ( notice ) {
			notice.classList.add( 'is-settled' );
			const line = notice.querySelector( '.mizzey-notice__life' );
			if ( line ) {
				line.style.animationDelay = `${ -lives.get( notice ).spent() }ms`;
			}
		}
		where.append( region );
	}
	if ( dialog && resized ) {
		// Its foot comes, goes and grows with what the sheet holds.
		[ dialog.querySelector( '.mizzey-overlay__panel' ), ...dialog.querySelectorAll( FEET ) ].filter( Boolean ).forEach( ( el ) => resized.observe( el ) );
	}
	const foot = dialog && [ ...dialog.querySelectorAll( FEET ) ].find( ( el ) => el.getClientRects().length );
	const panel = dialog && dialog.querySelector( '.mizzey-overlay__panel' );
	if ( foot && panel ) {
		// By what is laid out, not by where a finger or the way in has the panel now.
		const block = panel.offsetHeight;
		let top = foot.offsetTop;
		for ( let el = foot.offsetParent; el && el !== panel; el = el.offsetParent ) {
			top += el.offsetTop;
		}
		region.style.setProperty( '--mizzey-toast-foot', `${ Math.max( 0, Math.round( block - top ) ) }px` );
	} else if ( dialog ) {
		region.style.setProperty( '--mizzey-toast-foot', 'env(safe-area-inset-bottom, 0px)' );
	} else {
		region.style.removeProperty( '--mizzey-toast-foot' );
	}
	if ( null === before || ! notice.getClientRects().length || reduced() ) {
		return;
	}
	const moved = before - notice.getBoundingClientRect().top;
	if ( Math.abs( moved ) > 1 && ! notice.classList.contains( 'is-dragging' ) ) {
		notice.animate( [ { transform: `translateY(${ moved }px)` }, { transform: 'none' } ], { duration: ms( '--mizzey-motion-duration-4', 200 ), easing: 'ease-out' } );
	}
}

/** Not shown while the keyboard is open, nor, from 1024 wide, under an overlay: its life waits. */
function wait( region ) {
	const view = window.visualViewport;
	const keyboard = !! view && phone() && Math.abs( view.scale - 1 ) < 0.01 && window.innerHeight - view.height > KEYBOARD;
	region.classList.toggle( 'is-under-keyboard', keyboard );
	region.querySelectorAll( '.mizzey-notice' ).forEach( ( notice ) => {
		const life = lives.get( notice );
		if ( life ) {
			life.hold( 'keyboard', keyboard );
			life.hold( 'overlay', ! front() && !! document.querySelector( 'dialog[open]:not(.is-closing)' ) );
		}
	} );
}

function all() {
	document.querySelectorAll( REGIONS ).forEach( ( region ) => {
		if ( region.firstElementChild || ( homes.has( region ) && region.parentElement !== homes.get( region ) ) ) {
			stand( region );
			wait( region );
		}
	} );
}

const resized = window.ResizeObserver ? new ResizeObserver( all ) : null;
let watching = false;

function watchPage() {
	if ( watching ) {
		return;
	}
	watching = true;
	new MutationObserver( ( list ) => list.some( ( m ) => m.target instanceof HTMLDialogElement ) && all() ).observe( document.documentElement, { subtree: true, attributes: true, attributeFilter: [ 'open', 'class' ] } );
	window.addEventListener( 'resize', all );
	if ( window.visualViewport ) {
		window.visualViewport.addEventListener( 'resize', all );
	}
}

/** Show one of the page's toasts: `name` is its region's ("card", "buy"), `undo` what its action does, if it does. */
export function show( name, kind, text = '', undo = null, keep = false ) {
	const region = document.querySelector( `.mizzey-${ name }-toasts` );
	const template = document.getElementById( `mizzey-${ name }-toast-${ kind }` );
	if ( ! region || ! template ) {
		return;
	}
	if ( ! homes.has( region ) ) {
		homes.set( region, region.parentElement );
	}
	region.querySelectorAll( ':scope:not(.mizzey-cart-toasts) > .mizzey-notice' ).forEach( ( n ) => {
		const life = lives.get( n );
		if ( life ) {
			life.end();
		}
		n.remove();
	} );
	const notice = template.content.firstElementChild.cloneNode( true );
	if ( template.dataset.life ) {
		notice.style.setProperty( '--mizzey-motion-life-toast', template.dataset.life );
	}
	if ( text ) {
		notice.querySelector( '.mizzey-notice__text' ).textContent = text;
	}
	const close = notice.querySelector( '.mizzey-notice__close' );
	if ( close ) {
		close.addEventListener( 'click', () => leave( notice, 'y', 1 ) );
	}
	const action = notice.querySelector( '.mizzey-notice__action' );
	if ( action && undo ) {
		action.addEventListener( 'click', ( e ) => {
			e.preventDefault();
			notice.remove();
			undo();
		} );
	}
	notice.classList.add( 'is-swipeable' );
	const life = lifeOf( notice );
	lives.set( notice, life );
	stand( region );
	region.appendChild( notice );
	stand( region );
	// A finger does not hover: after a tap the browser keeps the notice hovered, and it would never go.
	notice.addEventListener( 'pointerenter', ( e ) => life.hold( 'hover', e.pointerType !== 'touch' ) );
	notice.addEventListener( 'pointerleave', () => life.hold( 'hover', false ) );
	notice.addEventListener( 'focusin', () => {
		life.hold( 'focus', true );
		life.hold( 'unseen', false );
	} );
	notice.addEventListener( 'focusout', ( e ) => ! notice.contains( e.relatedTarget ) && life.hold( 'focus', false ) );
	swipeable( notice, life );
	watchPage();
	life.run();
	if ( keep ) {
		life.hold( 'unseen', true );
	}
	wait( region );
}

/* Save and continue's answer, printed by the server on the page it leads to (mizzey-site's CompleteProfile): taken up as
   the toast it is, with its life, its close control and its swipe. */
document.querySelectorAll( '.mizzey-account-toasts[data-static]' ).forEach( ( region ) => {
	const printed = region.querySelector( '.mizzey-notice__text' );
	const text = printed ? printed.textContent : '';
	region.removeAttribute( 'data-static' );
	region.replaceChildren();
	if ( text ) {
		show( 'account', 'said', text );
	}
} );
