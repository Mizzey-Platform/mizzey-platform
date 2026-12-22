/**
 * The product card's motion, loaded on first use by view.js (spec 066, slice 4; D-21 byte budgets): the flight to the
 * cart, the toast, the options sheet's look (sheet or popover) and way out, the rail's
 * arrows.
 *
 * The add, as C1-Motion-Playground plays it once the server has answered: a small copy of the product's image (the
 * disc when it has none; from the card's "+" after the options sheet, which closes first through ui.js) flies along
 * a curve to the header's cart, the header's count bumps and rolls as it lands, the White tick draws and "Added"
 * holds 1500 ms, then the count bubble. Under reduced motion nothing flies.
 *
 * Every word shown comes from the server, translated (NFR-04a). No value here is a style.
 */
import { store } from '@wordpress/interactivity';

const toasts = import( 'mizzey-theme/toast' ).catch( () => null );

const DESKTOP = '(min-width: 1024px)';
const REDUCE = '(prefers-reduced-motion: reduce)';
/* The flight shrinks to 30% as it lands (C1-Motion-Playground, the "fly" keyframes). */
const LANDING_SCALE = 0.3;

const reduced = () => window.matchMedia( REDUCE ).matches;

/** A motion token's time in ms ("600ms" or "0.6s"). */
function ms( name, fallback = 0 ) {
	const raw = getComputedStyle( document.documentElement ).getPropertyValue( name ).trim();
	const value = raw.endsWith( 'ms' ) ? parseFloat( raw ) : parseFloat( raw ) * 1000;
	return Number.isFinite( value ) ? value : fallback;
}

const token = ( name ) => getComputedStyle( document.documentElement ).getPropertyValue( name ).trim();

/** The header's cart control that is on screen (the phone and the desktop header each have one). */
function headerCart() {
	return [ ...document.querySelectorAll( '.mizzey-header__cart' ) ].find( ( a ) => a.getClientRects().length > 0 ) || null;
}

/** Whether a variation fits every option chosen (an empty value on the variation means any). */
function matches( variation, chosen ) {
	return Object.entries( chosen ).every( ( [ key, value ] ) => {
		const has = variation.attrs[ key ] || '';
		return has === '' || has === value;
	} );
}

/** The variation in stock that fits the sheet's choices (view.js adds it). */
export const chosen = ( picker ) => picker.variations.find( ( v ) => v.in && matches( v, picker.chosen ) );

/**
 * Why an add was refused (view.js): in the options sheet while it is open (the page's notices sit under the modal
 * sheet), else in a toast. With no words, the sheet's last reason is hidden, as a new add starts.
 */
export function say( sheet, words ) {
	const said = sheet && sheet.querySelector( '.mizzey-card-picker__error' );
	if ( ! words ) {
		if ( said ) {
			said.hidden = true;
		}
	} else if ( said && sheet.open ) {
		said.textContent = words;
		said.hidden = false;
	} else {
		toast( 'error', words );
	}
}

/** A toast (mizzey-theme/toast), in the card's own words. */
export function toast( kind, text ) {
	toasts.then( ( m ) => m && m.show( 'card', kind, text ) );
}

/**
 * A small copy of the product's image (or the disc, with no image) flies from the card to the header's cart along a
 * curve: across on the travel easing, up on the ease-in, so the path bends (C1-Motion-Playground). Returns the time
 * until it lands, 0 when nothing flies.
 */
export function fly( card, origin = null ) {
	const cart = headerCart();
	const well = card && card.querySelector( '.mizzey-card__well' );
	// From the image, or from the element given (the card's "+", after the options sheet has closed).
	const source = origin || well;
	if ( reduced() || ! cart || ! well ) {
		return 0;
	}
	const from = source.getBoundingClientRect();
	const to = cart.getBoundingClientRect();
	const flight = document.createElement( 'div' );
	flight.className = 'mizzey-card-flight';
	flight.setAttribute( 'aria-hidden', 'true' );
	const item = document.createElement( 'div' );
	const img = well.querySelector( 'img.mizzey-card__image' );
	if ( img && ( img.currentSrc || img.src ) ) {
		item.className = 'mizzey-card-flight__item';
		const copy = document.createElement( 'img' );
		copy.src = img.currentSrc || img.src;
		copy.alt = '';
		copy.className = 'mizzey-card-flight__image';
		item.appendChild( copy );
	} else {
		item.className = 'mizzey-card-flight__item mizzey-card-flight__item--disc';
	}
	flight.appendChild( item );
	document.body.appendChild( flight );
	const size = item.getBoundingClientRect();
	const x0 = from.left + from.width / 2;
	const y0 = from.top + from.height / 2;
	// The cart where it is now; scrolled off the top, where the sticky header row puts it (the row at the top of the
	// screen, the cart in its top end corner), never off the screen.
	const x1 = to.left + to.width / 2;
	let y1 = to.top + to.height / 2;
	if ( to.bottom <= 0 ) {
		const row = cart.closest( '.mizzey-header__bar' ) || cart.closest( '.mizzey-header' );
		y1 = row ? to.top - row.getBoundingClientRect().top + to.height / 2 : to.height / 2;
	}
	flight.style.setProperty( '--mizzey-flight-x', `${ x0 - size.width / 2 }px` );
	flight.style.setProperty( '--mizzey-flight-y', `${ y0 - size.height / 2 }px` );
	const duration = ms( '--mizzey-motion-duration-8', 600 );
	const options = { duration, fill: 'forwards' };
	flight.animate( [ { transform: 'translateX(0)' }, { transform: `translateX(${ x1 - x0 }px)` } ], { ...options, easing: token( '--mizzey-motion-easing-travel' ) || 'ease' } );
	item.animate( [ { transform: 'translateY(0) scale(1)' }, { transform: `translateY(${ y1 - y0 }px) scale(${ LANDING_SCALE })` } ], { ...options, easing: token( '--mizzey-motion-easing-in' ) || 'ease-in' } );
	const fade = item.animate( [ { opacity: 0 }, { opacity: 1, offset: 0.1 }, { opacity: 1, offset: 0.8 }, { opacity: 0 } ], options );
	fade.finished.then( () => flight.remove(), () => flight.remove() );
	return duration;
}

/**
 * An overlay's way out, as ui.js plays it (main, #573): `.is-closing` runs the panel's keyframes down, then the dialog
 * closes (focus goes back, the page scrolls again). Waits for the panel's animation, with a fallback; at once when
 * there is none (reduced motion).
 */
export function closeSheet( dialog ) {
	// The overlays' own way out (mizzey/ui, theme ui.js): this only waits for the dialog to report it has closed, so
	// the product flies once the sheet is gone. A fallback resolves if no close is ever reported.
	return new Promise( ( resolve ) => {
		if ( ! dialog || ! dialog.open ) {
			resolve();
			return;
		}
		let timer = 0;
		const done = () => {
			clearTimeout( timer );
			dialog.removeEventListener( 'close', done );
			resolve();
		};
		dialog.addEventListener( 'close', done );
		timer = setTimeout( done, 1500 );
		store( 'mizzey/ui' ).actions.closeOverlay( dialog );
	} );
}

/** The options' marks after a choice: checked, sold out, the chosen value's name and the price. */
export function refresh( dialog, picker ) {
	if ( ! dialog ) {
		return;
	}
	dialog.querySelectorAll( '[role="radio"]' ).forEach( ( button ) => {
		const key = button.dataset.key;
		const value = button.dataset.value;
		const want = { ...picker.chosen, [ key ]: value };
		const available = picker.variations.some( ( v ) => v.in && matches( v, want ) );
		button.setAttribute( 'aria-checked', picker.chosen[ key ] === value ? 'true' : 'false' );
		button.setAttribute( 'aria-disabled', available ? 'false' : 'true' );
	} );
	dialog.querySelectorAll( '.mizzey-card-picker__chosen' ).forEach( ( el ) => {
		const attribute = picker.attributes.find( ( a ) => a.key === el.dataset.key );
		const option = attribute && attribute.options.find( ( o ) => o.value === picker.chosen[ attribute.key ] );
		el.textContent = option ? option.label : '';
	} );
	const variation = picker.variations.find( ( v ) => matches( v, picker.chosen ) );
	const price = dialog.querySelector( '.mizzey-card-picker__price' );
	if ( price && variation ) {
		price.innerHTML = variation.price;
	}
	count( dialog, picker );
	const add = dialog.querySelector( '.mizzey-card-picker__add' );
	if ( add ) {
		add.disabled = ! picker.variations.some( ( v ) => v.in && matches( v, picker.chosen ) );
	}
}

/** A bottom sheet on a phone; from 1024 wide a popover by the card. */
export function mode( dialog ) {
	const desktop = window.matchMedia( DESKTOP ).matches;
	dialog.classList.toggle( 'is-popover', desktop );
	dialog.classList.toggle( 'mizzey-overlay--sheet', ! desktop );
}

/** The popover above the card when there is room, below it otherwise, its start edge on the card's, kept on screen. */
export function place( dialog, card ) {
	if ( ! dialog.classList.contains( 'is-popover' ) || ! card ) {
		return;
	}
	const panel = dialog.querySelector( '.mizzey-overlay__panel' );
	// The gap is the panel's own padding (a token), so no size is written here.
	const gap = parseFloat( getComputedStyle( panel ).paddingInlineStart ) || 0;
	const rect = card.getBoundingClientRect();
	const size = panel.getBoundingClientRect();
	const rtl = getComputedStyle( card ).direction === 'rtl';
	const start = rtl ? window.innerWidth - ( rect.x + rect.width ) : rect.x;
	const above = rect.top - size.height - gap;
	const top = above >= gap ? above : Math.min( rect.bottom + gap, window.innerHeight - size.height - gap );
	const inline = Math.max( gap, Math.min( start, window.innerWidth - size.width - gap ) );
	dialog.classList.toggle( 'is-below', above < gap );
	// Over the card, or near the window's foot, it grows upwards: what is pressed stays under the pointer.
	dialog.classList.toggle( 'is-upward', above >= gap || Math.max( gap, top ) + size.height > window.innerHeight - gap * 3 );
	dialog.style.setProperty( '--mizzey-pop-end', `${ Math.max( 0, window.innerHeight - Math.max( gap, top ) - size.height ) }px` );
	dialog.style.setProperty( '--mizzey-pop-block', `${ Math.max( gap, top ) }px` );
	dialog.style.setProperty( '--mizzey-pop-inline', `${ inline }px` );
}

/** The rail's arrows: by whole cards, in the reading direction. */
export function scrollRail( button ) {
	const list = document.getElementById( button.getAttribute( 'aria-controls' ) );
	if ( ! list ) {
		return;
	}
	// By whole cards, in the reading direction: the first card past the visible ones (or a page back) is
	// brought to the start edge, so Arabic scrolls the mirrored way with no sum of its own.
	const rtl = getComputedStyle( list ).direction === 'rtl';
	const box = list.getBoundingClientRect();
	const along = ( el ) => {
		const r = el.getBoundingClientRect();
		return rtl ? box.x + box.width - ( r.x + r.width ) : r.x - box.x;
	};
	const items = [ ...list.children ];
	const page = list.clientWidth;
	const target = Number( button.dataset.step ) > 0
		? items.find( ( el ) => along( el ) >= page - 1 )
		: [ ...items ].reverse().find( ( el ) => along( el ) <= -page + 1 ) || items[ 0 ];
	const reduce = window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	if ( target ) {
		target.scrollIntoView( { behavior: reduce ? 'auto' : 'smooth', block: 'nearest', inline: 'start' } );
	}
}

const openers = new WeakMap();

/**
 * The options open: a sheet on a phone, a popover by the card from 1024 wide. From the keyboard the focus goes to the
 * chosen option; after a touch or a click to the sheet itself, so Safari draws no ring. Focus returns to the "+".
 */
export function openSheet( dialog, ref, card, byKey, picker ) {
	count( dialog, picker );
	openers.set( dialog, ref );
	mode( dialog );
	dialog.showModal();
	place( dialog, card );
	import( 'mizzey-theme/stepper' ).catch( () => {} );
	if ( byKey ) {
		const first = dialog.querySelector( '[role="radio"][aria-checked="true"]' ) || dialog.querySelector( 'button' );
		if ( first ) {
			first.focus();
		}
	} else {
		// Opened by a touch or a click: the focus is in the sheet (its panel), with no ring anywhere.
		const panel = dialog.querySelector( '.mizzey-overlay__panel' );
		if ( panel ) {
			panel.setAttribute( 'tabindex', '-1' );
			panel.focus( { preventScroll: true } );
		}
	}
	dialog.addEventListener( 'close', () => {
		const opener = openers.get( dialog );
		openers.delete( dialog );
		if ( opener && opener.isConnected ) {
			opener.focus();
		}
	}, { once: true } );
}

/** An option chosen in the sheet: its marks, the chosen value's name and the price follow. */
export function chooseOption( event, context ) {
	const button = event.currentTarget;
	const key = button.dataset.key;
	const value = button.dataset.value;
	let chosen = { ...context.picker.chosen, [ key ]: value };
	if ( button.getAttribute( 'aria-disabled' ) === 'true' ) {
		// Sold out with the other options as chosen: taken only when some variation with it is in stock, and
		// then the other options move to that variation (Red from Blue/L moves to Red/M). Sold out everywhere,
		// it cannot be chosen.
		const other = context.picker.variations.find( ( v ) => v.in && ( v.attrs[ key ] || '' ) === value );
		if ( ! other ) {
			event.preventDefault();
			return;
		}
		chosen = Object.fromEntries( Object.entries( chosen ).map( ( [ k, current ] ) => [ k, other.attrs[ k ] || current ] ) );
	}
	context.picker.chosen = chosen;
	refresh( button.closest( 'dialog' ), context.picker );
}

/** The sheet's quantity: one more or one less, never under one nor over what the chosen variation has. */
export function stepQty( event, context ) {
	context.picker.qty += Number( event.currentTarget.dataset.step );
	count( event.currentTarget.closest( 'dialog' ), context.picker );
}

/** The quantity as it may be, in the sheet; at its limit the "+" says so when pressed (mizzey-theme/stepper). */
function count( dialog, picker ) {
	const value = dialog.querySelector( '.mizzey-stepper__value' );
	if ( ! value ) {
		return;
	}
	const variation = chosen( picker );
	const max = variation ? variation.max || 1 : 99;
	picker.qty = Math.max( 1, Math.min( max, picker.qty ) );
	value.textContent = String( picker.qty );
	const [ less, more ] = dialog.querySelectorAll( '.mizzey-stepper__button' );
	less.disabled = picker.qty <= 1;
	more.setAttribute( 'aria-disabled', picker.qty >= max );
	more.dataset.limit = picker.qty >= max ? '1' : '';
}

/** The server's refusal in plain words (its message may carry markup), or the card's own. */
export function message( body, fallback ) {
	const text = body && typeof body.message === 'string' ? body.message : '';
	const plain = text ? new DOMParser().parseFromString( text, 'text/html' ).body.textContent.trim() : '';
	return plain || fallback;
}

/** The heart pressed on: it grows 0.8 to 1 with one ring, only when pressed (not when a page opens with it saved). */
export function popHeart( ref ) {
	clearTimeout( Number( ref.dataset.popping || 0 ) );
	ref.classList.remove( 'is-popping' );
	void ref.offsetWidth;
	ref.classList.add( 'is-popping' );
	ref.dataset.popping = String( setTimeout( () => ref.classList.remove( 'is-popping' ), ms( '--mizzey-motion-duration-7', 450 ) ) );
}

/* One save at a time on the page: each reads the list the one before it wrote (a guest's list is a cookie). */
const inTurn = ( job ) => ( document.mizzeySaves = ( document.mizzeySaves || Promise.resolve() ).then( job, job ) );

/** Saves a product to the wishlist or takes it off. The nonce follows the visitor's session, which may have begun after
    the page was made: a refusal carries the one to use, and the request goes once more with it (specs/070, FR-011). */
export function saveWish( state, id, on ) {
	const send = () => fetch( on ? state.wishlistApi : `${ state.wishlistApi }/${ id }`, {
		method: on ? 'POST' : 'DELETE',
		credentials: 'same-origin',
		headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': state.restNonce, 'X-Mizzey-Nonce': state.wishNonce },
		body: on ? JSON.stringify( { id } ) : undefined,
		keepalive: true,
	} );
	return inTurn( () => send().then( ( r ) => {
		const fresh = 403 === r.status && r.headers.get( 'X-Mizzey-Nonce' );
		return fresh ? ( ( state.wishNonce = fresh ), send() ) : r;
	} ) );
}
