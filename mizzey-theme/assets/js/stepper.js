/**
 * The quantity steppers' feel (spec 066; the owner, 30 November 2026), one module for every stepper: the product page,
 * the options sheet, the mini cart and WooCommerce's cart page. Imported when one can be used (ui.js once the page has
 * loaded, mini-cart.js, card-extras.js), so it is not in a page's script budget (D-21). The stores keep the number and
 * talk to the server; this only watches and presses.
 *
 * - The number: only the digits that change roll, 12 px in the direction of the change (C1-Motion-Playground), on the
 *   bouncy spring. They are drawn over the number, hidden from assistive technology and left to right in every
 *   language; the number itself is the text under them, so whatever reads it reads the truth.
 * - Press and hold counts, from 420 ms, faster and faster (to 60 ms a step), by pressing the button itself. It stops
 *   at the limits, when the finger or the pointer leaves, and when the page is left. While it counts the stepper
 *   carries data-mizzey-hold and the number is not announced; at its end it is announced once, and the stepper is told
 *   ("mizzey-hold-end"), which is when the cart asks the server. The keyboard has no hold.
 * - The limit: a button the store marks with data-limit does not step: the number nudges 3 px, and the line the page
 *   holds by the stepper (empty, of no height) opens and says the stepper's data-limit-word. It stays until the
 *   quantity goes down, an option changes, or its sheet or window closes. A stepper with no such line only nudges.
 * Reduced motion: the number changes, and the line shows, without moving.
 */

const BUTTON = '.mizzey-buy__step, .mizzey-stepper__button, .wc-block-components-quantity-selector__button';
const ROOT = '.mizzey-buy__stepper, .mizzey-stepper, .wc-block-components-quantity-selector';
const FRAME = '.mizzey-buy__count, .mizzey-stepper__value, .wc-block-components-quantity-selector__input';
const HOLDER = '.mizzey-buy__form, .mizzey-card-picker, .mizzey-minicart__main';
const FIRST = 420;
const FASTER = 0.78;
const FASTEST = 60;
const LIFE = 1800;

const calm = () => window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
const token = ( name ) => getComputedStyle( document.documentElement ).getPropertyValue( name ).trim();
const ms = ( name ) => {
	const raw = token( name );
	return ( raw.endsWith( 'ms' ) ? parseFloat( raw ) : parseFloat( raw ) * 1000 ) || 0;
};
const feel = ( detail ) => document.dispatchEvent( new CustomEvent( 'mizzey-feel', { detail } ) );
const make = ( name, className, text = '' ) => {
	const el = document.createElement( name );
	el.className = className;
	el.textContent = text;
	return el;
};
const read = ( el ) => ( 'INPUT' === el.tagName ? el.value : el.textContent ).trim();

/* ---- The number ------------------------------------------------------------------------------------------------ */

const known = new WeakMap();

function clear( s ) {
	if ( s.box ) {
		s.box.remove();
		s.box = null;
	}
	s.value.classList.remove( 'is-rolling' );
}

/** One digit's place. A zero, unseen, holds the width every digit of the type has. */
function cell( digit ) {
	const el = make( 'span', 'mizzey-digits__place' );
	el.append( make( 'i', '', '0' ), make( 'span', '', digit ) );
	return el;
}

/** The digits drawn over the number: where its text is, in its own type. */
function draw( s, text ) {
	const style = getComputedStyle( s.value );
	const frame = s.frame.getBoundingClientRect();
	const root = s.root.getBoundingClientRect();
	const line = parseFloat( style.lineHeight ) || frame.height;
	s.box = make( 'span', 'mizzey-digits' );
	s.box.setAttribute( 'aria-hidden', 'true' );
	s.box.dir = 'ltr';
	Object.assign( s.box.style, {
		left: `${ frame.left - root.left - s.root.clientLeft }px`,
		top: `${ frame.top + ( frame.height - line ) / 2 - root.top - s.root.clientTop }px`,
		width: `${ frame.width }px`,
		height: `${ line }px`,
		color: style.color,
	} );
	[ 'fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'letterSpacing' ].forEach( ( name ) => ( s.box.style[ name ] = style[ name ] ) );
	[ ...text ].forEach( ( digit ) => s.box.append( cell( digit ) ) );
	s.value.classList.add( 'is-rolling' );
	s.root.append( s.box );
}

function roll( s, from, to ) {
	const up = Number( to ) >= Number( from ) ? 1 : -1;
	if ( from === to || ! /^\d+$/.test( from + to ) || calm() || ! s.value.animate || ! s.value.getClientRects().length ) {
		clear( s );
		return;
	}
	if ( ! s.box || ! s.box.isConnected ) {
		draw( s, from );
	}
	const box = s.box;
	while ( box.children.length < to.length ) {
		box.prepend( cell( '' ) );
	}
	while ( box.children.length > to.length ) {
		box.firstChild.remove();
	}
	const far = parseFloat( token( '--mizzey-motion-distance-3' ) ) || 0;
	const away = ( side ) => ( { transform: `translateY(${ side * up * far }px) scale(.8)`, opacity: 0 } );
	const home = { transform: 'none', opacity: 1 };
	[ ...box.children ].forEach( ( el, i ) => {
		const was = el.lastElementChild;
		if ( was.textContent === to[ i ] ) {
			return;
		}
		[ ...el.children ].slice( 1, -1 ).forEach( ( old ) => old.remove() );
		const now = make( 'span', '', to[ i ] );
		el.append( now );
		was.animate( [ home, away( -1 ) ], { duration: ms( '--mizzey-motion-duration-4' ), easing: token( '--mizzey-motion-easing-out' ) || 'ease-out', fill: 'forwards' } )
			.finished.then( () => was.remove(), () => {} );
		now.animate( [ away( 1 ), home ], { duration: ms( '--mizzey-motion-duration-7' ), easing: token( '--mizzey-motion-easing-spring-bouncy' ) || 'ease-out', delay: ( to.length - 1 - i ) * ms( '--mizzey-motion-stagger-grid' ), fill: 'backwards' } );
	} );
	const mine = ( s.turn = ( s.turn || 0 ) + 1 );
	Promise.all( box.getAnimations( { subtree: true } ).map( ( a ) => a.finished.catch( () => {} ) ) ).then( () => mine === s.turn && clear( s ) );
}

/** Every later change of this stepper's number rolls. */
function watch( root ) {
	let s = known.get( root );
	const value = root.querySelector( '.mizzey-minicart__qty, .mizzey-cart__qty' ) || root.querySelector( FRAME );
	if ( ! value || ( s && s.value === value ) ) {
		return s;
	}
	s = { root, value, frame: root.querySelector( FRAME ), text: read( value ) };
	s.changed = () => {
		const to = read( s.value );
		if ( s.value.hidden ) {
			clear( s );
		} else if ( to !== s.text ) {
			roll( s, s.text, to );
			if ( Number( to ) < Number( s.text ) ) {
				forget( root );
			}
		}
		s.text = to;
	};
	new MutationObserver( s.changed ).observe( value, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: [ 'hidden' ] } );
	// Typed in WooCommerce's field: no roll.
	value.addEventListener( 'input', () => ( s.text = read( value ) ) );
	known.set( root, s );
	return s;
}

/* ---- The limit ------------------------------------------------------------------------------------------------- */

const lineOf = ( root ) => root.closest( HOLDER )?.querySelector( '.mizzey-limit' );

function close( line ) {
	line.classList.remove( 'is-shown' );
	clearTimeout( Number( line.dataset.timer ) );
	// The words stay until they have faded.
	line.dataset.timer = String( setTimeout( () => line.querySelector( '.mizzey-limit__text' ).replaceChildren(), ms( '--mizzey-motion-duration-4' ) ) );
}

function forget( root ) {
	const line = lineOf( root );
	if ( line?.classList.contains( 'is-shown' ) ) {
		close( line );
	}
}

const heeded = new WeakSet();

/** Another option is another item: what was said of the last one goes. */
function heed( holder, line ) {
	if ( heeded.has( holder ) ) {
		return;
	}
	heeded.add( holder );
	new MutationObserver( ( changes ) => {
		if ( line.classList.contains( 'is-shown' ) && changes.some( ( { target, oldValue } ) => target.getAttribute( 'aria-checked' ) !== oldValue ) ) {
			close( line );
		}
	} ).observe( holder, { subtree: true, attributeFilter: [ 'aria-checked' ], attributeOldValue: true } );
}

function limit( button ) {
	const root = button.closest( ROOT );
	const s = watch( root );
	const line = lineOf( root );
	if ( line ) {
		heed( root.closest( HOLDER ), line );
		clearTimeout( Number( line.dataset.timer ) );
		// A new element each time, so each press is announced.
		line.querySelector( '.mizzey-limit__text' ).replaceChildren( make( 'span', '', root.dataset.limitWord ) );
		line.classList.add( 'is-shown' );
	}
	if ( s && ! calm() ) {
		clear( s );
		const side = 'rtl' === getComputedStyle( root ).direction ? -1 : 1;
		s.frame.animate( [ { transform: 'none' }, { transform: `translateX(${ 3 * side }px)` }, { transform: 'none' } ], { duration: ms( '--mizzey-motion-duration-4' ), easing: 'ease-in-out' } );
	}
	feel( 'no' );
}

window.addEventListener( 'close', ( event ) => event.target.querySelectorAll?.( '.mizzey-limit.is-shown' ).forEach( close ), true );

/* ---- Press and hold -------------------------------------------------------------------------------------------- */

let press = null;
let own = false;
// The button a hold ended on: the click that follows the lift is not one more step.
let swallow = null;
// early-taps.js acts on the lift: the browser's own click after it is not another press.
let acted = null;

const off = ( button ) => button.disabled || 'true' === button.getAttribute( 'aria-disabled' );

function end() {
	if ( ! press ) {
		return;
	}
	const { button, root, timer, held, live, say } = press;
	clearTimeout( timer );
	press = null;
	if ( ! held ) {
		return;
	}
	swallow = button;
	delete root.dataset.mizzeyHold;
	const s = known.get( root );
	if ( say && s ) {
		say.textContent = read( s.value );
		setTimeout( () => {
			say.remove();
			live.setAttribute( 'aria-live', 'polite' );
		}, LIFE );
	}
	root.dispatchEvent( new CustomEvent( 'mizzey-hold-end' ) );
}

function step() {
	const { button, root } = press;
	if ( ! press.held ) {
		press.held = true;
		root.dataset.mizzeyHold = '';
		const s = watch( root );
		press.live = s && s.frame.closest( '[aria-live]' );
		if ( press.live ) {
			press.live.setAttribute( 'aria-live', 'off' );
			press.say = make( 'span', 'mizzey-visually-hidden' );
			press.say.setAttribute( 'role', 'status' );
			root.append( press.say );
		}
	}
	if ( ! button.isConnected || button.dataset.limit || off( button ) ) {
		const reached = button.isConnected && button.dataset.limit;
		end();
		if ( reached ) {
			limit( button );
		}
		return;
	}
	own = true;
	button.click();
	own = false;
	if ( press ) {
		press.wait = Math.max( FASTEST, press.wait * FASTER );
		press.timer = setTimeout( step, press.wait );
	}
}

window.addEventListener( 'pointerdown', ( event ) => {
	end();
	swallow = null;
	acted = null;
	const button = event.target.closest?.( BUTTON );
	const root = button && button.closest( ROOT );
	if ( ! root ) {
		return;
	}
	watch( root );
	if ( event.button || ! event.isPrimary || ( off( button ) && ! button.dataset.limit ) ) {
		return;
	}
	press = { button, root, id: event.pointerId, box: button.getBoundingClientRect(), wait: FIRST };
	press.timer = setTimeout( step, FIRST );
}, true );

window.addEventListener( 'pointermove', ( event ) => {
	if ( press && event.pointerId === press.id ) {
		const { left, right, top, bottom } = press.box;
		if ( event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom ) {
			end();
		}
	}
}, { capture: true, passive: true } );

[ 'pointerup', 'pointercancel' ].forEach( ( name ) => window.addEventListener( name, ( event ) => press && event.pointerId === press.id && end(), true ) );
[ 'blur', 'pagehide' ].forEach( ( name ) => window.addEventListener( name, ( event ) => event.target === window || 'pagehide' === name ? end() : 0 ) );
document.addEventListener( 'visibilitychange', end );
window.addEventListener( 'contextmenu', ( event ) => press && event.preventDefault(), true );
[ 'focusin', 'keydown' ].forEach( ( name ) => window.addEventListener( name, ( event ) => {
	const root = event.target.closest?.( ROOT );
	if ( root ) {
		watch( root );
	}
	if ( 'keydown' === name ) {
		swallow = null;
		acted = null;
	}
}, true ) );

window.addEventListener( 'click', ( event ) => {
	const button = event.target.closest?.( BUTTON );
	const root = button && button.closest( ROOT );
	// The phone's tick (haptics.js) passes the press on itself.
	if ( ! root || 'checkbox' === event.target.type || ( event.isTrusted && acted === button ) ) {
		return;
	}
	if ( ! event.isTrusted && ! own ) {
		acted = button;
	}
	if ( swallow === button && ! own ) {
		event.preventDefault();
		event.stopImmediatePropagation();
		return;
	}
	if ( button.dataset.limit ) {
		event.preventDefault();
		event.stopImmediatePropagation();
		limit( button );
		return;
	}
	if ( off( button ) ) {
		return;
	}
	forget( root );
	feel( 'tick' );
	const s = watch( root );
	if ( s && 'INPUT' === s.value.tagName ) {
		requestAnimationFrame( () => requestAnimationFrame( s.changed ) );
	}
}, true );
