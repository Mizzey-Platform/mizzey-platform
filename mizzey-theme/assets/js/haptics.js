/**
 * What a phone's motor says (spec 066; the owner, 30 November 2026). ui.js imports this once the page has loaded, on a
 * touch screen only. Nothing is felt on a scroll, a load, a hover, by itself or under reduced motion, and never twice
 * within 80 ms.
 *
 * - Where the browser offers vibration (Android): a tick for an option, for a control that opens something, for a tab
 *   bar item and a step of the quantity; a little more for a star and the heart; a confirmation only once the server
 *   has taken an add; a refusal at a limit or an error. The stores say what happened ("mizzey-feel"); the rest is the
 *   press itself.
 * - On an iPhone, only a finger on one of its own switches is felt. So each control below carries one, over itself and
 *   not to be seen, read, focused or sent with a form. The finger presses the switch, the phone ticks, and the press is
 *   passed on to the control, once. A control that is off, or busy, takes the finger itself. If anything fails, or a
 *   switch keeps a scroll from starting, all of them go for the rest of the visit.
 *
 * window.mizzeyHaptics ({ vibrate, hasSwitch }) stands in for the browser's answers in the tests.
 */

const given = window.mizzeyHaptics || {};
const calm = window.matchMedia( '(prefers-reduced-motion: reduce)' );
const vibrate = 'vibrate' in given ? given.vibrate : navigator.vibrate && ( ( pattern ) => navigator.vibrate( pattern ) );
const hasSwitch = 'hasSwitch' in given ? given.hasSwitch : 'switch' in HTMLInputElement.prototype;

const PATTERNS = { tick: 8, star: 10, heart: 10, done: [ 10, 40, 18 ], no: [ 12, 40, 12 ] };
const APART = 80;
// How long after a touch its answer may still be felt: the press's own at once, the server's a while later.
const SOON = 1500;
const ANSWER = 15000;
const HEART = '.mizzey-card__heart, .mizzey-buy__wish';
const OPTION = '.mizzey-buy__option, .mizzey-option';
const TICKS = '.mizzey-tabbar__item, .mizzey-header__menu, .mizzey-header__cart, [aria-haspopup="dialog"]';

let touched = -1e6;
let down = false;
let last = -1e6;

function feel( kind ) {
	const now = performance.now();
	const late = now - touched > ( 'done' === kind || 'no' === kind ? ANSWER : SOON );
	if ( ! vibrate || ! PATTERNS[ kind ] || calm.matches || document.hidden || now - last < APART || ( late && ! down ) ) {
		return;
	}
	last = now;
	vibrate( PATTERNS[ kind ] );
}

addEventListener( 'pointerdown', ( event ) => {
	down = 'touch' === event.pointerType;
	touched = down ? performance.now() : -1e6;
}, { capture: true, passive: true } );
addEventListener( 'keydown', () => ( touched = -1e6 ), { capture: true, passive: true } );
[ 'pointerup', 'pointercancel' ].forEach( ( name ) => addEventListener( name, () => ( down = false ), { capture: true, passive: true } ) );
document.addEventListener( 'mizzey-feel', ( event ) => feel( event.detail ) );
document.addEventListener( 'click', ( event ) => {
	const at = ( selector ) => event.target.closest?.( selector );
	if ( event.defaultPrevented ) {
		return;
	}
	const heart = at( HEART );
	const option = at( OPTION );
	if ( heart ) {
		feel( 'true' === heart.getAttribute( 'aria-pressed' ) ? '' : 'heart' );
	} else if ( option ? 'true' !== option.getAttribute( 'aria-checked' ) && 'true' !== option.getAttribute( 'aria-disabled' ) : at( TICKS ) ) {
		feel( 'tick' );
	}
}, true );

/* ---- Remove in the cart, under a finger ------------------------------------------------------------------------ */

// The lines close up, or are drawn again, while the finger is down: the browser then clicks another line or nothing. So a
// tap on Remove counts for the line it was put on, as the finger lifts, and the click that may follow is dropped.
// A finger that stops a page on the move is no tap: such a page scrolls frame after frame, one scroll alone is the cart
// page keeping the shopper's place. (Whether a click comes of it is then the browser's to say, as anywhere else.)
const REMOVE = 'a.mizzey-cart__link';
let held = null;
let spent = 0;
let scrolled = 0;
let moving = -999;

addEventListener( 'scroll', ( { timeStamp } ) => {
	if ( timeStamp - scrolled < 100 ) moving = timeStamp;
	scrolled = timeStamp;
}, { passive: true } );

addEventListener( 'pointerdown', ( { target, pointerType, clientX, clientY, timeStamp } ) => {
	const line = 'touch' === pointerType && timeStamp - moving > 150 && target.closest?.( REMOVE )?.closest( '[data-key]' );
	held = line && { key: line.dataset.key, x: clientX, y: clientY, at: timeStamp };
	spent = 0;
}, { capture: true, passive: true } );
addEventListener( 'pointercancel', () => ( held = null ), { capture: true, passive: true } );
addEventListener( 'pointerup', ( { clientX, clientY, timeStamp } ) => {
	if ( held && Math.abs( clientX - held.x ) + Math.abs( clientY - held.y ) < MOVED && timeStamp - held.at < 420 ) {
		document.querySelector( `[data-key="${ held.key }"]:not([hidden]) ${ REMOVE }` )?.click();
		spent = timeStamp + 1000;
	}
	held = null;
}, { capture: true, passive: true } );
// The browser's own mousedown comes before that click, on whatever is under the finger by then: it would take the focus
// from where the removal put it.
addEventListener( 'mousedown', ( event ) => event.timeStamp < spent && event.preventDefault(), true );
addEventListener( 'click', ( event ) => {
	if ( event.timeStamp < spent ) {
		event.preventDefault();
		event.stopImmediatePropagation();
	}
	spent = 0;
}, true );

/* ---- The iPhone's switches ------------------------------------------------------------------------------------- */

const SWITCH = 'mizzey-touch-switch';
const CARRIES = '.mizzey-buy__add, .mizzey-buy-bar__add, .mizzey-card-picker__add, .mizzey-buy__step, .mizzey-stepper__button, .mizzey-buy__option, .mizzey-option, .mizzey-card__add, .mizzey-card__heart, .mizzey-buy__wish, .mizzey-tabbar__item, .mizzey-header__menu, .mizzey-header__cart';
const FAILED = 'mizzeyNoSwitch';
const STYLE = [
	`.${ SWITCH }.${ SWITCH }{position:absolute;inset:0;z-index:2;box-sizing:border-box;inline-size:100%;block-size:100%;min-inline-size:0;min-block-size:0;max-inline-size:none;margin:0;padding:0;border:0;opacity:.01;outline:none;touch-action:manipulation;cursor:inherit}`,
	':where(.has-touch-switch){position:relative}',
	`:is(:disabled,[aria-busy="true"])>.${ SWITCH }.${ SWITCH }{display:none}`,
].join( '' );
const MOVED = 10;
const SCROLLS = 28;
const WAIT = 350;

let on = false;
let style = null;
let watcher = null;
let soon = 0;
let tap = null;

function guard( fn ) {
	return ( event ) => {
		try {
			fn( event );
		} catch ( error ) {
			fail();
		}
	};
}

function fail() {
	try {
		sessionStorage.setItem( FAILED, '1' );
	} catch ( error ) {
		// Off for this page at least.
	}
	stop();
}

function place() {
	soon = 0;
	document.querySelectorAll( CARRIES ).forEach( ( control ) => {
		if ( control.querySelector( `:scope > .${ SWITCH }` ) ) {
			return;
		}
		const el = document.createElement( 'input' );
		el.type = 'checkbox';
		el.className = SWITCH;
		el.tabIndex = -1;
		el.autocomplete = 'off';
		el.setAttribute( 'switch', '' );
		el.setAttribute( 'aria-hidden', 'true' );
		// No form's, and no name: it is never sent.
		el.setAttribute( 'form', '' );
		control.classList.add( 'has-touch-switch' );
		control.append( el );
	} );
}

const ofSwitch = ( event ) => ( event.target instanceof Element && event.target.classList.contains( SWITCH ) ? event.target : null );

/** The press, given to the control as the finger's own click would have been. */
function pass( control, event = {} ) {
	if ( 'button' === control.type ) {
		control.focus( { preventScroll: true, focusVisible: false } );
	}
	const { ctrlKey = false, metaKey = false, shiftKey = false, altKey = false, clientX = 0, clientY = 0 } = event;
	control.dispatchEvent( new MouseEvent( 'click', { bubbles: true, cancelable: true, composed: true, view: window, detail: 1, ctrlKey, metaKey, shiftKey, altKey, clientX, clientY } ) );
}

/** Fixed to the screen (the bars, the sticky header): a pull on it is not always the page's. */
function fixed( el ) {
	for ( let at = el; at && at !== document.body; at = at.parentElement ) {
		if ( /fixed|sticky/.test( getComputedStyle( at ).position ) ) {
			return true;
		}
	}
	return false;
}

/** The finger pulls the page and the page does not follow: the switch keeps the scroll. */
function stuck( event, dy ) {
	const root = document.scrollingElement;
	const room = dy < 0 ? root.scrollHeight - root.clientHeight - tap.scroll : tap.scroll;
	return 'touch' === event.pointerType && Math.abs( dy ) > SCROLLS && room > SCROLLS && scrollY === tap.scroll && event.timeStamp - tap.at > 2 * APART && ! tap.el.closest( 'dialog' ) && ! fixed( tap.el );
}

const listeners = [
	[ 'pointerdown', ( event ) => {
		const el = ofSwitch( event );
		tap = el && event.isPrimary && 'mouse' !== event.pointerType ? { el, id: event.pointerId, x: event.clientX, y: event.clientY, at: event.timeStamp, scroll: scrollY } : null;
	} ],
	[ 'pointermove', ( event ) => {
		if ( ! tap || event.pointerId !== tap.id || tap.off === 'cancel' ) {
			return;
		}
		const dy = event.clientY - tap.y;
		if ( Math.abs( event.clientX - tap.x ) + Math.abs( dy ) >= MOVED ) {
			tap.off = 'moved';
		}
		if ( stuck( event, dy ) ) {
			fail();
		}
	} ],
	[ 'pointercancel', () => {
		if ( tap ) {
			tap.off = 'cancel';
		}
	} ],
	[ 'pointerup', ( event ) => {
		if ( ! tap || event.pointerId !== tap.id || tap.off || event.timeStamp - tap.at >= 420 ) {
			return;
		}
		// A click the phone does not send is not a lost press.
		const mine = tap;
		mine.timer = setTimeout( guard( () => {
			if ( ! mine.done && mine.el.isConnected ) {
				mine.done = true;
				pass( mine.el.parentElement );
			}
		} ), WAIT );
	} ],
	[ 'mousedown', ( event ) => ofSwitch( event ) && event.preventDefault() ],
	[ 'click', ( event ) => {
		const el = ofSwitch( event );
		if ( ! el ) {
			return;
		}
		// Not prevented: the tick is the switch turning. Only the press goes on, to the control.
		event.stopImmediatePropagation();
		const mine = tap && tap.el === el ? tap : null;
		if ( mine ) {
			clearTimeout( mine.timer );
			if ( mine.done || mine.off ) {
				return;
			}
			mine.done = true;
		}
		pass( el.parentElement, event );
	} ],
	[ 'input', ( event ) => ofSwitch( event ) && event.stopImmediatePropagation() ],
	[ 'change', ( event ) => ofSwitch( event ) && event.stopImmediatePropagation() ],
].map( ( [ name, fn ] ) => [ name, guard( fn ) ] );

function start() {
	let failed = false;
	try {
		failed = '1' === sessionStorage.getItem( FAILED );
	} catch ( error ) {
		// Nothing is remembered: it starts again.
	}
	if ( on || failed || calm.matches ) {
		return;
	}
	on = true;
	style = document.createElement( 'style' );
	style.textContent = STYLE;
	document.head.append( style );
	listeners.forEach( ( [ name, fn ] ) => window.addEventListener( name, fn, true ) );
	watcher = new MutationObserver( () => ( soon = soon || setTimeout( guard( place ), APART ) ) );
	watcher.observe( document.body, { childList: true, subtree: true } );
	guard( place )();
}

function stop() {
	on = false;
	tap = null;
	clearTimeout( soon );
	soon = 0;
	listeners.forEach( ( [ name, fn ] ) => window.removeEventListener( name, fn, true ) );
	if ( watcher ) {
		watcher.disconnect();
		style.remove();
	}
	document.querySelectorAll( `.${ SWITCH }` ).forEach( ( el ) => {
		el.parentElement.classList.remove( 'has-touch-switch' );
		el.remove();
	} );
}

if ( ! vibrate && hasSwitch ) {
	// The iPhone's switches: without this line there are none.
	start();
	calm.addEventListener( 'change', () => ( calm.matches ? stop() : start() ) );
}
