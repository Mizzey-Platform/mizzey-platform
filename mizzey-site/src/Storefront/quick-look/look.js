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

/* ---- The choices ----------------------------------------------------------------------------------------------- */

// What can be bought, in the store's order (as ProductBuy::firstInStock reads it), and whether one fits the values
// given (a value left empty, or a variation's "any", fits every value).
const stocked = ( ctx ) => ctx.variations.filter( ( v ) => v.state !== 'out' && false !== v.buyable );
const fits = ( v, want ) => Object.entries( want ).every( ( [ key, value ] ) => ! value || ! v.attrs[ key ] || v.attrs[ key ] === value );

/**
 * The combination in stock with the values wanted: of those that have them, the one that keeps most of the choices
 * already made, the store's first on a tie; an option the variation leaves open keeps its choice, or takes its first.
 */
function aim( ctx, want, keep = {} ) {
	const all = stocked( ctx ).filter( ( v ) => fits( v, want ) );
	if ( ! all.length ) {
		return null;
	}
	const kept = ( v ) => Object.entries( keep ).filter( ( [ key, value ] ) => value && ( ! v.attrs[ key ] || v.attrs[ key ] === value ) ).length;
	const best = all.reduce( ( a, v ) => ( kept( v ) > kept( a ) ? v : a ), all[ 0 ] );
	return Object.fromEntries( ctx.attributes.map( ( a ) => [ a.key, want[ a.key ] || best.attrs[ a.key ] || keep[ a.key ] || a.options[ 0 ]?.value || '' ] ) );
}

/**
 * The choices of a product with options, as Quick Look offers them (spec 075, slice 2): a value is sold out, and cannot
 * be chosen, only when no variation in stock has it; another is pressed and takes the other choices to the first
 * combination in stock that has it. It opens on a combination in stock: the store's default, or the first.
 */
function choices( el ) {
	const ctx = JSON.parse( el.dataset.wpContext || '{}' );
	if ( ! ctx.variable || ! ctx.variations?.length ) {
		return () => {};
	}
	const chosen = ctx.chosen || {};
	const set = ctx.attributes.every( ( a ) => chosen[ a.key ] );
	const now = set && ctx.variations.find( ( v ) => fits( v, chosen ) );
	// Sold out in every variation: the choices stay, and every chip is drawn gone (R1).
	if ( set && stocked( ctx ).length && ( ! now || 'out' === now.state || false === now.buyable ) ) {
		ctx.chosen = aim( ctx, {} );
		el.dataset.wpContext = JSON.stringify( ctx );
	}
	const gone = ( chip ) => ! stocked( ctx ).some( ( v ) => ! v.attrs[ chip.dataset.key ] || v.attrs[ chip.dataset.key ] === chip.dataset.value );
	const current = () => Object.fromEntries( [ ...el.querySelectorAll( '.mizzey-buy__group' ) ].map( ( g ) => [ g.dataset.key, g.querySelector( 'input' ).value ] ) );
	let moving = false;
	el.addEventListener( 'click', ( e ) => {
		const chip = e.target.closest( '.mizzey-buy__option' );
		if ( ! chip || moving ) {
			return;
		}
		if ( gone( chip ) ) {
			e.preventDefault();
			e.stopPropagation();
			return;
		}
		const { key, value } = chip.dataset;
		const have = current();
		if ( stocked( ctx ).some( ( v ) => fits( v, { ...have, [ key ]: value } ) ) ) {
			return;
		}
		const to = aim( ctx, { [ key ]: value }, have );
		moving = true;
		Object.entries( to ).filter( ( [ k, v ] ) => k !== key && v !== have[ k ] ).forEach( ( [ k, v ] ) => {
			[ ...el.querySelectorAll( '.mizzey-buy__option' ) ].find( ( o ) => o.dataset.key === k && o.dataset.value === v )?.click();
		} );
		moving = false;
	}, true );
	// What the product page's script marks against the other choices is drawn sold out only when it is gone.
	return () => el.querySelectorAll( '.mizzey-buy__option' ).forEach( ( o ) => {
		const out = gone( o );
		if ( o.classList.contains( 'is-out' ) !== out ) {
			o.classList.toggle( 'is-out', out );
		}
		o.setAttribute( 'aria-disabled', String( out ) );
	} );
}

/* ---- The window ------------------------------------------------------------------------------------------------ */

const shut = () => store( 'mizzey/ui' ).actions.closeOverlay( dialog );
const desktop = window.matchMedia( '(min-width: 1024px)' );

/** The drawer from 1024 wide, the sheet under it: the theme's overlay draws both, and drags the sheet by its handle. */
const form = () => {
	dialog.classList.toggle( 'mizzey-overlay--drawer-end', desktop.matches );
	dialog.classList.toggle( 'mizzey-overlay--sheet', ! desktop.matches );
};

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
		// A press while the panel is on its way out (the owner's report of 21 Dec 2026) was lost: the way out ends
		// now, through the theme's own end, and a press on a card's control opens that card once the panel closed.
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
		// WebKit gives the focus back to the page, not to the control a click did not focus (AC-8).
		const at = document.activeElement;
		if ( ( ! at || at === document.body || dialog.contains( at ) ) && from?.isConnected ) {
			from.querySelector( '.mizzey-look-open' ).focus( { preventScroll: true, focusVisible: false } );
		}
		from = null;
		home();
		body().replaceChildren();
		if ( watching ) {
			watching.disconnect();
		}
	} );
	document.body.append( dialog );
}

const body = () => panel.lastElementChild;

/*
 * Added (FR-007): the header's own mini cart, its list, count, subtotal and footer, lent to this panel in place, the
 * added line first and marked. The same nodes, the same store: nothing is drawn twice. They go home on close.
 */
let lent = [];
async function becomeCart( cart, id, picked, from ) {
	const mini = document.getElementById( 'mizzey-mini-cart' );
	const parts = mini && [ '.mizzey-minicart__body', '.mizzey-minicart__foot', '.mizzey-minicart__count' ].map( ( s ) => mini.querySelector( s ) );
	if ( ! parts || parts.includes( null ) ) {
		return false;
	}
	const now = turn;
	let module;
	try {
		module = await import( 'mizzey-theme/mini-cart' );
	} catch ( e ) {
		return false;
	}
	// Closed, or closing, before the script came: nothing is lent to it.
	if ( now !== turn || ! dialog.open || dialog.classList.contains( 'is-closing' ) ) {
		return true;
	}
	// One variation can be two lines (an option it leaves open): the line with the options chosen at the add.
	const same = ( cart.items || [] ).filter( ( i ) => Number( i.id ) === id );
	const item = same.find( ( i ) => ( i.variation || [] ).every( ( v ) => picked.some( ( p ) => ( ! v.raw_attribute || v.raw_attribute === p.key ) && [ p.value, p.label ].includes( String( v.value ).trim() ) ) ) ) || same[ 0 ];
	const digits = () => parts[ 1 ].querySelector( '.mizzey-minicart__subtotal .mizzey-minicart__money-digits' );
	module.showAdded( cart, item ? item.key : '' );
	countUp( digits, from, cart.totals || {} );
	lent = parts.map( ( node ) => [ node, node.parentNode, node.nextSibling ] );
	const title = panel.querySelector( '#mizzey-look-title' );
	const words = mini.querySelector( '#mizzey-mini-cart-title' ).firstChild.textContent.trim();
	dialog.classList.add( 'is-cart', 'mizzey-minicart' );
	fill( parts[ 0 ], parts[ 1 ] );
	title.replaceChildren( words, ' ', parts[ 2 ] );
	title.tabIndex = -1;
	// The new heading is said: the focus goes to it, with no ring after a tap.
	title.focus( { preventScroll: true, focusVisible: false } );
	return true;
}

/*
 * The subtotal counts up from what it was (nothing for an empty cart) to what it is, from 200 to 600 ms after the cart comes (FR-009), in the
 * store's own separators and places. Reduced motion shows the end at once; a new render of the subtotal (an
 * update, the panel going home) stops it where the store put it.
 */
function countUp( digits, from, totals ) {
	if ( window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		return;
	}
	const group = totals.currency_thousand_separator ?? ',';
	const point = totals.currency_decimal_separator ?? '.';
	const read = ( text ) => Number( String( text ).split( group ).join( '' ).replace( point, '.' ).replace( /[^\d.]/g, '' ) );
	let places = 0;
	const write = ( value ) => {
		const [ whole, part ] = value.toFixed( places ).split( '.' );
		return whole.replace( /\B(?=(\d{3})+(?!\d))/g, group ) + ( part ? point + part : '' );
	};
	const start = performance.now();
	requestAnimationFrame( () => {
		const node = digits();
		const end = node ? node.textContent : '';
		// The places the store shows: none for a whole amount, its minor units otherwise.
		places = point && end.includes( point ) ? Number( totals.currency_minor_unit ) || 0 : 0;
		const a = read( from );
		const b = read( end );
		if ( ! node || ! Number.isFinite( a ) || ! Number.isFinite( b ) || a >= b || write( b ) !== end ) {
			return;
		}
		let shown = write( a );
		node.textContent = shown;
		const step = ( now ) => {
			if ( ! node.isConnected || node.textContent !== shown ) {
				return;
			}
			const t = Math.min( 1, Math.max( 0, ( now - start - 200 ) / 400 ) );
			shown = 1 === t ? end : write( a + ( b - a ) * ( 1 - Math.pow( 1 - t, 3 ) ) );
			node.textContent = shown;
			if ( t < 1 ) {
				requestAnimationFrame( step );
			}
		};
		requestAnimationFrame( step );
	} );
}

/** The mini cart's parts go back where they were, in the header's dialog. */
function home() {
	if ( ! lent.length ) {
		return;
	}
	lent.reverse().forEach( ( [ node, parent, next ] ) => parent.insertBefore( node, next && next.parentNode === parent ? next : null ) );
	lent = [];
	dialog.classList.remove( 'is-cart', 'mizzey-minicart' );
	const title = panel.querySelector( '#mizzey-look-title' );
	title.replaceChildren( data.words.open );
	title.removeAttribute( 'tabindex' );
	import( 'mizzey-theme/mini-cart' ).then( ( m ) => m.leaveAdded() ).catch( () => {} );
}

/** Another content: the body and the footer under the header. The focus stays where it is. */
function fill( ...nodes ) {
	// The focus is not taken from the close control (the keyboard's); from anything else it goes to the dialog, so
	// it is never lost with what leaves. Nothing is hidden on the way: the panel's entry runs once (FR-009).
	if ( ! panel.contains( document.activeElement ) ) {
		dialog.focus( { preventScroll: true, focusVisible: false } );
	}
	body().replaceChildren( ...nodes );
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
	const sold = choices( el );
	wire( el );
	heart( el );
	let adding = 0;
	let picked = [];
	let before = '';
	el.addEventListener( 'submit', () => {
		el.querySelector( '.mizzey-look__said' ).replaceChildren();
		adding = Number( el.querySelector( '.mizzey-buy__variation' )?.value ) || Number( el.querySelector( '[name=add-to-cart]' )?.value ) || -1;
		picked = [ ...el.querySelectorAll( '.mizzey-buy__group' ) ].map( ( g ) => {
			const value = g.querySelector( 'input' ).value;
			const chip = [ ...g.querySelectorAll( '.mizzey-buy__option' ) ].find( ( o ) => o.dataset.value === value );
			return { key: g.dataset.key, value, label: ( chip?.querySelector( '.mizzey-buy__option-label' ) || chip )?.textContent.trim() || value };
		} );
		// The subtotal before the add, which the cart's answer replaces at once: the count up starts from it.
		before = document.querySelector( '#mizzey-mini-cart .mizzey-minicart__subtotal .mizzey-minicart__money-digits' )?.textContent || '';
		// Asked for early only where there is a mini cart to lend (none on the cart and checkout pages).
		if ( document.getElementById( 'mizzey-mini-cart' ) ) {
			import( 'mizzey-theme/mini-cart' ).catch( () => {} );
		}
	} );
	// The add's answer: the panel becomes the cart (closed before it came, the page's toast says it).
	const added = ( e ) => {
		const cart = e.detail && e.detail.cart;
		// Only this panel's own add: another panel's, or a card's, is not its answer.
		if ( ! adding || ! cart || e.detail.source !== el || mine !== turn || ! dialog.open || dialog.classList.contains( 'is-closing' ) ) {
			return;
		}
		const id = adding;
		adding = 0;
		document.removeEventListener( 'mizzey-cart-changed', added );
		becomeCart( cart, id, picked, before ).then( ( done ) => done || say( el, '' ) );
	};
	document.addEventListener( 'mizzey-cart-changed', added );
	dialog.addEventListener( 'close', () => document.removeEventListener( 'mizzey-cart-changed', added ), { once: true } );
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
			// Added is answered by the cart's own event (added, above): the cart, or the line where there is none. A
			// refused add sends no cart event with this form as its source, and the next submit sets what is added.
			if ( 'error' === kind ) {
				say( el, text );
			}
		} else {
			// Closed before the server answered: the page says it.
			import( 'mizzey-theme/toast' ).then( ( m ) => m.show( 'card', kind, text ) ).catch( () => {} );
		}
	} );
	fill( el );
	view.start( el );
	// Sold out is drawn, and said unavailable, as the choices change.
	sold();
	new MutationObserver( sold ).observe( el, { subtree: true, attributeFilter: [ 'class' ] } );
	few( el );
	details( el );
}

/** "Only a few left" is said once when a change of choice comes to a variant with few left, not again for the same. */
function few( el ) {
	const line = el.querySelector( '.mizzey-look__few' );
	const stock = el.querySelector( '.mizzey-buy__stock' );
	if ( ! line || ! stock ) {
		return;
	}
	const words = line.textContent;
	let was = stock.dataset.state;
	new MutationObserver( () => {
		const now = stock.dataset.state;
		if ( now !== was ) {
			was = now;
			line.textContent = 'low' === now ? words : '';
		}
	} ).observe( stock, { attributeFilter: [ 'data-state' ] } );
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
	dialog.showModal();
	if ( byKey ) {
		panel.querySelector( '.mizzey-look__close' ).focus( { focusVisible: true } );
	} else {
		dialog.focus( { focusVisible: false } );
	}
	show();
}
