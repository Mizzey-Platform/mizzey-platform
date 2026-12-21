/**
 * The Quick Look panel (spec 075, sf-quick-look; D-26, a recorded gift), loaded by open.js when it is wanted: a drawer
 * at the inline end from 1024 wide, a sheet from the bottom under it. It shows the product as the server made it and
 * hands it to the product page's own script (product/buy/view.js): the options, the price, the photos, the quantity and
 * the add are that script's. This one opens and closes the panel, keeps the heart in step with the card's, and says in
 * the panel what the page would say in a toast. Every word is the server's.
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
const desktop = window.matchMedia( '(min-width: 1024px)' );

/** The drawer from 1024 wide, the sheet under it: the theme's overlay draws both, and drags the sheet by its handle. */
const form = () => {
	dialog.classList.toggle( 'mizzey-overlay--drawer-end', desktop.matches );
	dialog.classList.toggle( 'mizzey-overlay--sheet', ! desktop.matches );
};

function build() {
	dialog = make( 'dialog', 'mizzey-overlay mizzey-look' );
	// The browser's Back closes it (mizzey-theme/overlay-motion).
	dialog.dataset.back = '';
	dialog.tabIndex = -1;
	dialog.setAttribute( 'aria-labelledby', 'mizzey-look-title' );
	form();
	desktop.addEventListener( 'change', form );
	panel = make( 'div', 'mizzey-overlay__panel mizzey-look__panel' );
	const handle = make( 'span', 'mizzey-overlay__handle mizzey-look__handle' );
	handle.setAttribute( 'aria-hidden', 'true' );
	const head = make( 'div', 'mizzey-overlay__header mizzey-look__head' );
	const title = make( 'h2', 'mizzey-overlay__title', data.words.open );
	title.id = 'mizzey-look-title';
	const close = make( 'button', 'mizzey-look__close' );
	close.type = 'button';
	close.innerHTML = data.close;
	close.setAttribute( 'aria-label', data.words.close );
	close.addEventListener( 'click', shut );
	head.append( title, close );
	panel.append( handle, head, make( 'div', 'mizzey-look__content' ) );
	dialog.append( panel );
	let pressed = false;
	dialog.addEventListener( 'pointerdown', ( e ) => ( pressed = e.target === dialog ) );
	dialog.addEventListener( 'click', ( e ) => e.target === dialog && pressed && shut() );
	dialog.addEventListener( 'close', () => {
		turn++;
		// WebKit gives the focus back to the page, not to the control a click did not focus (AC-8).
		const at = document.activeElement;
		if ( ( ! at || at === document.body || dialog.contains( at ) ) && from?.isConnected ) {
			from.querySelector( '.mizzey-look-open' ).focus( { preventScroll: true, focusVisible: false } );
		}
		from = null;
		body().replaceChildren();
		if ( watching ) {
			watching.disconnect();
		}
	} );
	document.body.append( dialog );
}

const body = () => panel.lastElementChild;

/** Another content: the body and the footer under the header. The focus stays where it is. */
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
	panel.style.display = '';
	body().style.display = '';
}

// How it was opened: the keyboard's rings show from the start.
let how = 'pointer';

/** The loading frame: the panel at once, its close control working, and the skeleton of what comes (sf-quick-look). */
function waiting() {
	const wait = make( 'div', 'mizzey-overlay__body mizzey-look__body mizzey-look__wait' );
	wait.setAttribute( 'role', 'status' );
	const bones = ( where, names ) => names.forEach( ( n ) => {
		const bone = make( 'span', `mizzey-skeleton mizzey-look__bone mizzey-look__bone--${ n }` );
		bone.setAttribute( 'aria-hidden', 'true' );
		where.append( bone );
	} );
	wait.append( make( 'span', 'mizzey-visually-hidden', data.words.loading ) );
	bones( wait, [ 'well', 'name', 'name-end', 'price', 'qty', 'trust' ] );
	const foot = make( 'div', 'mizzey-overlay__footer mizzey-look__foot' );
	bones( foot, [ 'add' ] );
	return [ wait, foot ];
}

/** It did not come: the reason, another try, and the product's page. */
function failed() {
	const row = make( 'div', 'mizzey-overlay__body mizzey-look__body mizzey-look__failed' );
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
	// The last of the body: on a short screen it comes into view.
	const scroller = el.querySelector( '.mizzey-look__body' );
	scroller.scrollTop = scroller.scrollHeight;
}

async function show() {
	const mine = ++turn;
	const opened = from;
	// The server's answer may be here already (the mouse rested on the control); then nothing is drawn for it.
	const wait = setTimeout( () => mine === turn && fill( ...waiting() ), 0 );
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
	// A sold-out choice is drawn unavailable and cannot be chosen (AC-3): stopped before the product page's action.
	el.addEventListener( 'click', ( e ) => {
		if ( e.target.closest( '.mizzey-buy__option.is-out' ) ) {
			e.preventDefault();
			e.stopPropagation();
		}
	}, true );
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
	// What the product page's script marks sold out is said unavailable, as the choices change.
	const sold = () => el.querySelectorAll( '.mizzey-buy__option' ).forEach( ( o ) => o.setAttribute( 'aria-disabled', String( o.classList.contains( 'is-out' ) ) ) );
	sold();
	new MutationObserver( sold ).observe( el, { subtree: true, attributeFilter: [ 'class' ] } );
	details( el );
}

/** The way to the product's page keeps what is chosen. */
function details( el ) {
	const link = el.querySelector( '.mizzey-look__details' );
	const url = new URL( link.href );
	el.querySelectorAll( '.mizzey-buy__group input' ).forEach( ( i ) => ( i.value ? url.searchParams.set( i.name, i.value ) : url.searchParams.delete( i.name ) ) );
	link.href = url;
}

/** Open it on a card. From the keyboard the focus goes to the close control; after a press, to the panel itself, so
 * WebKit draws no ring on the close control the dialog would otherwise focus (AC-8). */
export function open( at, given, byKey ) {
	data = given;
	if ( ! dialog ) {
		build();
	}
	if ( dialog.open ) {
		return;
	}
	from = at;
	how = byKey ? 'keyboard' : 'pointer';
	dialog.showModal();
	if ( byKey ) {
		panel.querySelector( '.mizzey-look__close' ).focus( { focusVisible: true } );
	} else {
		dialog.focus( { focusVisible: false } );
	}
	show();
}
