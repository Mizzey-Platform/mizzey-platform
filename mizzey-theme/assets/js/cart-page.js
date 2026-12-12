/** Cart screens, 072 slice 2. WooCommerce owns the lines, the server renders all money. */
import 'mizzey-theme/stepper';

const root = document.querySelector( '.mizzey-cart' );
const status = document.querySelector( '[data-cart-status]' );
const words = JSON.parse( status.dataset.cartStatus );
const delay = parseFloat( getComputedStyle( document.documentElement ).getPropertyValue( '--mizzey-motion-delay-cart' ) );
const rail = root.querySelector( '.mizzey-products' );
const popular = root.classList.contains( 'mizzey-cart--empty' );
const lineFor = ( key ) => root.querySelector( '[data-key="' + key + '"]' );
const template = ( id ) => document.getElementById( 'mizzey-cart-' + id ).content.cloneNode( true );
// A tap or a click moves the focus with no ring (K-5); keys show it.
let pointer = false;
document.addEventListener( 'pointerdown', () => { pointer = true; }, true );
document.addEventListener( 'keydown', () => { pointer = false; }, true );
const focus = ( el ) => ( el || root.querySelector( 'h1' ) )?.focus( { preventScroll: true, focusVisible: ! pointer } );
const leaving = new Set();
let timer;
let saving = false;
let queue = Promise.resolve();

function begin() {
	root.setAttribute( 'aria-busy', 'true' );
	status.textContent = '';
	timer = setTimeout( () => {
		const shapes = template( 'loading' );
		root.querySelector( '.mizzey-cart__summary' )?.append( shapes.querySelector( '.mizzey-cart__pending' ) );
		root.querySelector( '.mizzey-cart__form' )?.append( shapes );
	}, delay );
}

function end() {
	clearTimeout( timer );
	root.removeAttribute( 'aria-busy' );
	root.querySelectorAll( '.mizzey-cart__bones, .mizzey-cart__pending' ).forEach( ( el ) => el.remove() );
}

function refuse( target, message ) {
	const error = template( 'error' ).firstElementChild;
	error.querySelector( 'span' ).textContent = message;
	const links = target?.querySelector( '.mizzey-cart__links' );
	if ( links ) {
		links.before( error );
	} else if ( target ) {
		target.append( error );
	} else {
		root.prepend( error );
	}
}

/** Keep the interactive rail mounted, including the card's tick and any open options sheet. */
function paint( page ) {
	words.cartNonce = page.nonce;
	words.wishlistNonce = page.wishlistNonce;
	const active = document.activeElement;
	const key = active.closest( '[data-key]' )?.dataset.key;
	const control = key && active.classList[ active.classList.length - 1 ];
	const fragment = document.createElement( 'template' );
	fragment.innerHTML = page.html;
	const empty = ! page.count;
	root.classList.toggle( 'mizzey-cart--empty', empty );
	for ( const child of [ ...root.children ] ) {
		if ( child !== rail ) child.remove();
	}
	root.prepend( fragment.content );
	if ( rail ) rail.hidden = empty !== popular;
	for ( const id of leaving ) {
		const row = lineFor( id );
		if ( row ) row.hidden = true;
	}
	if ( key ) focus( lineFor( key )?.querySelector( '.' + control + ':not(:disabled)' ) || lineFor( key )?.querySelector( '.mizzey-cart__more' ) );
}

async function write( action, body ) {
	const store = action === 'update-item' || action === 'remove-item';
	const headers = { 'Content-Type': 'application/json', 'X-Mizzey-Cart': '1', 'X-WP-Nonce': words.restNonce };
	if ( store ) {
		headers.Nonce = words.nonce;
	} else {
		headers[ 'X-Mizzey-Nonce' ] = action === 'wishlist/from-cart' ? words.wishlistNonce : words.cartNonce;
	}
	const url = store ? words.store + action : words.site + action;
	const response = await fetch( url, { method: 'POST', credentials: 'same-origin', headers, body: JSON.stringify( body ) } );
	words.nonce = response.headers.get( 'Nonce' ) || words.nonce;
	const answer = await response.json();
	if ( ! response.ok || ! answer.mizzey_page ) throw new Error( action );
	return answer;
}

/** Serialise session writes. Later removals stay out of sight when an earlier reply arrives. */
function change( action, body, success, failure ) {
	queue = queue.then( async () => {
		begin();
		let answer;
		try {
			answer = await write( action, body );
		} catch {
			failure();
			return;
		} finally {
			end();
		}
		paint( answer.mizzey_page );
		const page = answer.mizzey_page;
		const detail = { source: root, count: page.count, cart: answer.items_count === undefined ? { items_count: page.count, items: page.items } : answer };
		document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail } ) );
		success( answer );
	} );
}

function undo( keys ) {
	change( 'cart/undo', { keys }, () => {
		status.textContent = words.changed;
		focus( lineFor( keys[ 0 ] )?.querySelector( '.mizzey-cart__more' ) );
	}, () => refuse( null, words.failed ) );
}

function remove( line, move = false ) {
	const keys = line ? [ line.dataset.key ] : [ ...root.querySelectorAll( '[data-key]' ) ].map( ( el ) => el.dataset.key );
	const next = line?.nextElementSibling?.querySelector( '.mizzey-cart__more' );
	const name = line?.querySelector( '.mizzey-cart__name' ).textContent;
	const notices = import( 'mizzey-theme/toast' );
	const action = move ? 'wishlist/from-cart' : line ? 'remove-item' : 'cart/remove-all';
	for ( const key of keys ) {
		leaving.add( key );
		lineFor( key ).hidden = true;
	}
	focus( next );
	change( action, line ? { key: keys[ 0 ] } : {}, async ( answer ) => {
		keys.forEach( ( key ) => leaving.delete( key ) );
		if ( ! next ) focus();
		const { show } = await notices;
		if ( move ) {
			show( 'cart', 'moved' );
		} else {
			show( 'cart', 'removed', line ? words.removed.replace( '%s', () => name ) : words.cleared, () => undo( answer.keys || keys ) );
		}
	}, () => {
		for ( const key of keys ) {
			leaving.delete( key );
			const row = lineFor( key );
			if ( row ) row.hidden = false;
		}
		refuse( lineFor( keys[ 0 ] ), words.failed );
	} );
}

function quantity( line, button ) {
	const key = line.dataset.key;
	const number = line.querySelector( '.mizzey-cart__qty' );
	const old = number.textContent;
	const less = line.querySelector( '.mizzey-cart__less' );
	const stepper = button.closest( '.mizzey-stepper' );
	const update = () => {
		delete stepper.dataset.pending;
		const quantity = Number( number.textContent );
		saving = true;
		number.hidden = true;
		change( 'update-item', { key, quantity }, () => {
			saving = false;
			status.textContent = words.changed + ' ' + root.querySelector( '.mizzey-cart__sum--total' ).innerText;
		}, () => {
			saving = false;
			number.hidden = false;
			number.textContent = old;
			less.disabled = old === '1';
			refuse( line, words.failed );
		} );
	};
	number.textContent = String( Number( number.textContent ) + ( button === less ? -1 : 1 ) );
	less.disabled = number.textContent === '1';
	if ( 'mizzeyHold' in stepper.dataset ) {
		if ( stepper.dataset.pending ) return;
		stepper.dataset.pending = '1';
		stepper.addEventListener( 'mizzey-hold-end', update, { once: true } );
	} else {
		update();
	}
}

root.addEventListener( 'submit', ( event ) => {
	if ( ! event.target.matches( '.mizzey-cart__form' ) ) return;
	event.preventDefault();
	const button = event.submitter;
	if ( ! button || saving || leaving.size ) return;
	root.querySelectorAll( '.mizzey-cart__error' ).forEach( ( el ) => el.remove() );
	const line = button.closest( '[data-key]' );
	if ( button.matches( '.mizzey-stepper__button' ) ) {
		quantity( line, button );
	} else {
		remove( line, button.matches( '.mizzey-cart__move' ) );
	}
} );

root.addEventListener( 'click', ( event ) => {
	const link = event.target.closest( 'a.mizzey-cart__link' );
	if ( ! link || event.ctrlKey || event.metaKey || event.shiftKey ) return;
	event.preventDefault();
	if ( ! saving ) remove( link.closest( '[data-key]' ) );
} );

root.addEventListener( 'mizzey-add-start', ( event ) => {
	if ( saving || root.hasAttribute( 'aria-busy' ) ) return event.preventDefault();
	saving = true;
	event.target.parentElement.querySelector( '.mizzey-cart__error' )?.remove();
	begin();
} );
root.addEventListener( 'mizzey-add-failed', ( event ) => refuse( event.target.parentElement, words.addFailed ) );
root.addEventListener( 'mizzey-add-end', () => {
	saving = false;
	end();
} );
document.addEventListener( 'mizzey-cart-changed', ( event ) => {
	const page = event.detail.cart?.mizzey_page;
	if ( page && event.detail.source !== root ) {
		paint( page );
		status.textContent = saving ? words.added : words.changed;
	}
} );
