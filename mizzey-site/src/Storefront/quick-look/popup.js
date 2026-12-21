/**
 * The Quick Look popup (spec 066, slice 11; D-26, a recorded gift), the look the store may choose instead of the
 * side panel (the owner, 21 Dec 2026), loaded by popup-open.js when it is wanted. It shows the
 * product as the server made it and hands it to the product page's own script (product/buy/view.js): the options, the
 * price, the photos, the quantity and the add are that script's. This one opens and closes the window, keeps the heart
 * in step with the card's, and says in the window what the page would say in a toast. Every word is the server's.
 */
import { store } from '@wordpress/interactivity';

// A product fetched while the mouse rested is shown only if it is this fresh, and once; every other opening asks.
const FRESH = 10000;
const PATIENCE = 15000;

const card = () => store( 'mizzey/card' ).state;
const make = ( name, className, text = '' ) => {
	const el = document.createElement( name );
	el.className = className;
	el.textContent = text;
	return el;
};

let data = null;
let dialog = null;
let panel = null;
// The card it was opened from, and the opening: an answer to one that is over changes nothing.
let from = null;
let turn = 0;
let watching = null;

const ready = new Map();
const warmed = new Set();

/* ---- What it needs --------------------------------------------------------------------------------------------- */

async function ask( id ) {
	const gone = new AbortController();
	const timer = setTimeout( () => gone.abort(), PATIENCE );
	try {
		const response = await fetch( data.url.replace( /\/?(\?|$)/, `/${ id }$1` ), { credentials: 'same-origin', signal: gone.signal } );
		if ( ! response.ok ) {
			throw new Error( String( response.status ) );
		}
		return await response.json();
	} finally {
		clearTimeout( timer );
	}
}

let parts = null;

/** The product page's script and stylesheet, and the stepper's feel; asked for again if they did not come. */
function load() {
	parts = parts || Promise.all( [
		import( 'mizzey-product-buy-view-script-module' ),
		new Promise( ( done, failed ) => {
			if ( document.querySelector( '[id^="mizzey-product-buy-style"]' ) ) {
				done();
				return;
			}
			const link = make( 'link', '' );
			link.rel = 'stylesheet';
			link.href = data.buy;
			link.id = 'mizzey-product-buy-style-css';
			link.onload = done;
			link.onerror = () => {
				link.remove();
				failed( new Error( 'style' ) );
			};
			// After the page's and before the window's own, which changes what it needs of it.
			const own = [ ...document.head.querySelectorAll( 'link' ) ].find( ( l ) => l.href === data.css );
			document.head.insertBefore( link, own || null );
		} ),
		import( 'mizzey-theme/stepper' ).catch( () => {} ),
	] ).catch( ( e ) => {
		parts = null;
		throw e;
	} );
	return parts;
}

/** The mouse rests on a card's control: the product and what shows it, once for each product of the page. */
export function warm( at, given ) {
	data = given;
	const id = at.dataset.productId;
	if ( warmed.has( id ) ) {
		return;
	}
	warmed.add( id );
	load().catch( () => {} );
	ready.set( id, { at: performance.now(), answer: ask( id ).catch( () => null ) } );
}

async function product( id ) {
	const kept = ready.get( id );
	ready.delete( id );
	return ( kept && performance.now() - kept.at < FRESH && ( await kept.answer ) ) || ask( id );
}

/* ---- The window ------------------------------------------------------------------------------------------------ */

const shut = () => store( 'mizzey/ui' ).actions.closeOverlay( dialog );

// Where the mouse last was: a look closing under a mouse at rest gives no pointerover, so the card under it is told
// again, and its control is pressable without a move (the owner's report of 21 Dec 2026). Here, not in open.js, which
// every page loads within its budget.
let at;
document.addEventListener( 'pointermove', ( e ) => ( at = e ), true );
document.addEventListener( 'close', () => 'mouse' === at?.pointerType && document.elementFromPoint( at.x, at.y )?.dispatchEvent( new PointerEvent( 'pointerover', { bubbles: true, pointerType: 'mouse' } ) ), true );

const fine = matchMedia( '(hover: hover) and (pointer: fine)' );
/**
 * The magnifier (the owner's ruling of 21 Dec 2026): under a mouse on the shown photo, a lens of its full-size picture
 * at twice the photo's size, the part under the mouse in its middle. None on touch, and no popup.
 */
// The full pictures asked for: true once come. The lens shows only a picture that has come, never a blank disc.
const pics = new Map();
function magnify( e ) {
	const stage = e.target.closest?.( '.mizzey-gallery__stage' );
	const img = stage?.querySelector( '.mizzey-gallery__slide.is-current .mizzey-gallery__image' );
	const old = dialog.querySelector( '.mizzey-look__lens.is-on' );
	const r = img?.getBoundingClientRect();
	const over = r && 'mouse' === e.pointerType && fine.matches && ! e.target.closest( 'button' ) &&
		e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom;
	if ( ! over ) {
		return old?.classList.remove( 'is-on' );
	}
	let lens = stage.querySelector( '.mizzey-look__lens' );
	if ( ! lens ) {
		lens = make( 'span', 'mizzey-look__lens' );
		lens.setAttribute( 'aria-hidden', 'true' );
		stage.append( lens );
	}
	const full = img.closest( '.mizzey-gallery__slide' ).dataset.full || img.currentSrc;
	if ( true !== pics.get( full ) ) {
		if ( ! pics.has( full ) ) {
			const pic = new Image();
			pics.set( full, pic );
			pic.onload = () => pics.set( full, true ) && magnify( at );
			pic.src = full;
		}
		return old?.classList.remove( 'is-on' );
	}
	const s = stage.getBoundingClientRect();
	const half = lens.offsetWidth / 2;
	const inner = lens.clientWidth / 2;
	const rtl = 'rtl' === getComputedStyle( stage ).direction;
	Object.assign( lens.style, {
		backgroundImage: `url("${ full.replace( /"/g, '%22' ) }")`,
		backgroundSize: `${ r.width * 2 }px ${ r.height * 2 }px`,
		backgroundPosition: `${ inner - ( e.clientX - r.left ) * 2 }px ${ inner - ( e.clientY - r.top ) * 2 }px`,
		translate: `${ rtl ? e.clientX - s.right + half : e.clientX - s.left - half }px ${ e.clientY - s.top - half }px`,
	} );
	lens.classList.add( 'is-on' );
}

function build() {
	dialog = make( 'dialog', 'mizzey-overlay mizzey-overlay--dialog mizzey-look' );
	// The browser's Back closes it (mizzey-theme/overlay-motion).
	dialog.dataset.back = '';
	dialog.tabIndex = -1;
	panel = make( 'div', 'mizzey-overlay__panel mizzey-look__panel' );
	const close = make( 'button', 'mizzey-look__close' );
	close.type = 'button';
	close.innerHTML = data.close;
	close.setAttribute( 'aria-label', data.words.close );
	close.addEventListener( 'click', shut );
	panel.append( close, make( 'div', 'mizzey-look__body' ) );
	dialog.append( panel );
	dialog.addEventListener( 'pointermove', magnify, { passive: true } );
	let pressed = false;
	dialog.addEventListener( 'pointerdown', ( e ) => ( pressed = e.target === dialog ) );
	dialog.addEventListener( 'click', ( e ) => {
		if ( e.target !== dialog || ! pressed ) {
			return;
		}
		if ( ! dialog.classList.contains( 'is-closing' ) ) {
			return shut();
		}
		// A press while the popup is on its way out (the owner's report of 21 Dec 2026) was lost: the way out ends
		// now, through the theme's own end, and a press on a card's control opens that card once the popup closed.
		const again = () => {
			const card = ! dialog.open && document.elementFromPoint( e.clientX, e.clientY )?.closest( '.mizzey-card[data-product-id]' );
			const r = card && card.querySelector( '.mizzey-look-open' )?.getBoundingClientRect();
			if ( r && e.clientX >= r.left && e.clientX <= r.right && e.clientY >= r.top && e.clientY <= r.bottom ) {
				open( card, data, false );
			}
		};
		dialog.addEventListener( 'close', again, { once: true } );
		panel.dispatchEvent( new AnimationEvent( 'animationend' ) );
	} );
	dialog.addEventListener( 'close', () => {
		turn++;
		from = null;
		body().replaceChildren();
		if ( watching ) {
			watching.disconnect();
		}
	} );
	// Not drawn under 1024 wide.
	window.matchMedia( '(min-width: 1024px)' ).addEventListener( 'change', ( e ) => ! e.matches && dialog.open && shut() );
	window.addEventListener( 'resize', () => dialog.open && hold( !! body().querySelector( '.mizzey-look__product' ) ) );
	document.body.append( dialog );
}

const body = () => panel.lastElementChild;

/** Another content. The panel is laid out anew, so its new height is not a jump of what was there; the focus stays. */
function fill( ...nodes ) {
	const inside = panel.contains( document.activeElement );
	// The focus is not taken from the close control (the keyboard's): what holds it stays laid out.
	if ( inside ) {
		body().style.display = 'none';
	} else {
		dialog.focus( { preventScroll: true, focusVisible: false } );
		panel.style.display = 'none';
	}
	void dialog.offsetHeight;
	body().replaceChildren( ...nodes );
	body().scrollTop = 0;
	hold( false );
	panel.style.display = '';
	body().style.display = '';
}

/** The product's window stays where it opened: a line that comes or goes moves its foot, never its controls. */
function hold( on ) {
	dialog.classList.remove( 'is-held' );
	if ( on ) {
		dialog.style.setProperty( '--mizzey-look-top', `${ panel.offsetTop - parseFloat( getComputedStyle( dialog ).paddingBlockStart ) }px` );
		dialog.classList.add( 'is-held' );
	}
}

// How it was opened: the keyboard's rings show from the start.
let how = 'pointer';

/** C1-Category-Desktop D9: the window at once, with the photo's well and the lines, and the words beside the dots. */
function waiting() {
	const row = make( 'div', 'mizzey-look__wait' );
	const well = make( 'span', 'mizzey-look__well' );
	well.innerHTML = data.zz;
	const lines = make( 'div', 'mizzey-look__lines' );
	[ 'brand', 'name', 'name-end', 'rating', 'price', 'stock' ].forEach( ( n ) => lines.append( make( 'span', `mizzey-skeleton mizzey-look__line mizzey-look__line--${ n }` ) ) );
	const say = make( 'p', 'mizzey-look__loading' );
	say.setAttribute( 'role', 'status' );
	const dots = make( 'span', 'mizzey-look__dots' );
	dots.setAttribute( 'aria-hidden', 'true' );
	dots.innerHTML = data.dots;
	say.append( dots, make( 'span', '', data.words.loading ) );
	[ well, ...lines.children ].forEach( ( el ) => el.setAttribute( 'aria-hidden', 'true' ) );
	lines.append( say );
	row.append( well, lines );
	return row;
}

/** It did not come: the reason, another try, and the product's page. */
function failed() {
	const row = make( 'div', 'mizzey-look__failed' );
	const words = make( 'p', 'mizzey-look__failed-words', data.words.failed );
	words.setAttribute( 'role', 'alert' );
	const again = make( 'button', 'mizzey-button mizzey-button--primary', data.words.again );
	again.type = 'button';
	again.addEventListener( 'click', () => {
		dialog.focus( { preventScroll: true, focusVisible: false } );
		show();
	} );
	const link = make( 'a', 'mizzey-look__link mizzey-look__details', data.words.details );
	link.href = from.querySelector( '.mizzey-card__name a' ).href;
	row.append( words, again, link );
	return row;
}

/** The directives of the server's markup, which came after the page: each control calls the store's own action. */
function wire( el ) {
	const { actions } = store( 'mizzey/buy' );
	[ el, ...el.querySelectorAll( '*' ) ].forEach( ( node ) => [ ...node.attributes ].forEach( ( { name, value } ) => {
		const event = name.startsWith( 'data-wp-on--' ) && value.startsWith( 'actions.' ) ? name.slice( 12 ) : '';
		if ( event ) {
			node.addEventListener( event, ( e ) => actions[ value.slice( 8 ) ]( e ) );
		}
	} ) );
}

/** The heart is the card's: it is pressed there, and here shows what the card shows. */
function heart( el ) {
	const button = el.querySelector( '.mizzey-look__heart' );
	const theirs = from.querySelector( '.mizzey-card__heart' );
	const pressed = ( b ) => 'true' === b.getAttribute( 'aria-pressed' );
	let wanted = null;
	const step = () => {
		const label = theirs.getAttribute( 'aria-label' );
		button.setAttribute( 'aria-pressed', theirs.getAttribute( 'aria-pressed' ) );
		button.setAttribute( 'aria-label', label );
		button.nextElementSibling.textContent = label;
		if ( null !== wanted && pressed( theirs ) !== wanted ) {
			// The server refused it and the card put it back: said here, where it can be seen.
			wanted = null;
			say( el, card().words.wishFailed );
		}
	};
	step();
	watching = new MutationObserver( step );
	watching.observe( theirs, { attributes: true, attributeFilter: [ 'aria-pressed' ] } );
	button.addEventListener( 'click', () => {
		wanted = ! pressed( theirs );
		button.classList.toggle( 'is-popping', wanted );
		theirs.click();
	} );
}

/** The status line: what the page would say in a toast. */
function say( el, text ) {
	const line = el.querySelector( '.mizzey-look__said' );
	const added = el.querySelector( '.mizzey-look__added' );
	line.classList.toggle( 'is-error', !! text );
	line.replaceChildren( ...( text ? [ make( 'span', '', text ) ] : [ added.content.cloneNode( true ) ] ) );
	// The last of the column: on a short screen it comes into view.
	body().scrollTop = body().scrollHeight;
}

async function show() {
	const mine = ++turn;
	const opened = from;
	// The server's answer may be here already (the mouse rested on the control); then nothing is drawn for it.
	const wait = setTimeout( () => mine === turn && fill( waiting() ), 0 );
	let answer;
	let view;
	try {
		[ answer, [ view ] ] = await Promise.all( [ product( opened.dataset.productId ), load() ] );
	} catch ( e ) {
		clearTimeout( wait );
		if ( mine === turn ) {
			fill( failed() );
		}
		return;
	}
	clearTimeout( wait );
	if ( mine !== turn ) {
		return;
	}
	const { state } = store( 'mizzey/buy' );
	Object.entries( answer.state ).forEach( ( [ name, value ] ) => ( state[ name ] = value ) );
	state.storeNonce = state.storeNonce || card().storeNonce;
	const shell = make( 'div', '' );
	shell.innerHTML = answer.html;
	const el = shell.firstElementChild;
	document.documentElement.dataset.mizzeyInput = how;
	wire( el );
	heart( el );
	el.addEventListener( 'submit', () => el.querySelector( '.mizzey-look__said' ).replaceChildren() );
	el.addEventListener( 'click', ( e ) => {
		if ( e.target.closest( '.mizzey-buy__option, .mizzey-buy__clear' ) ) {
			el.querySelector( '.mizzey-look__said' ).replaceChildren();
			details( el );
		}
	} );
	el.addEventListener( 'mizzey-said', ( e ) => {
		e.preventDefault();
		card().storeNonce = state.storeNonce;
		const { kind, text } = e.detail;
		if ( dialog.open && mine === turn && ! dialog.classList.contains( 'is-closing' ) ) {
			say( el, 'error' === kind ? text : '' );
		} else {
			// Closed before the server answered: the page says it.
			import( 'mizzey-theme/toast' ).then( ( m ) => m.show( 'card', kind, text ) ).catch( () => {} );
		}
	} );
	fill( el );
	view.start( el );
	hold( true );
}

/** The way to the product's page keeps what is chosen. */
function details( el ) {
	const link = el.querySelector( '.mizzey-look__details' );
	const url = new URL( link.href );
	el.querySelectorAll( '.mizzey-buy__group input' ).forEach( ( i ) => ( i.value ? url.searchParams.set( i.name, i.value ) : url.searchParams.delete( i.name ) ) );
	link.href = url;
}

/** Open it on a card. From the keyboard the focus goes to the close control; after a press, to the window (ui.js). */
let stepped = null;
export function open( at, given, byKey, late ) {
	data = given;
	if ( ! dialog ) {
		build();
	}
	if ( dialog.open ) {
		return;
	}
	// A look just closed has asked the history for its step back (mizzey-theme/overlay-motion); opened before that step
	// lands, the step would close this one. It opens once the step has landed, or after 600 ms.
	if ( ( history.state || {} ).mizzeyOverlay && ! late ) {
		stepped ||= new Promise( ( done ) => {
			addEventListener( 'popstate', () => setTimeout( done ), { once: true } );
			setTimeout( done, 600 );
		} ).then( () => ( stepped = null ) );
		return stepped.then( () => open( at, given, byKey, true ) );
	}
	from = at;
	how = byKey ? 'keyboard' : 'pointer';
	dialog.setAttribute( 'aria-label', at.querySelector( '.mizzey-card__name' ).textContent.trim() );
	dialog.showModal();
	if ( byKey ) {
		panel.firstElementChild.focus( { focusVisible: true } );
	}
	show();
}
