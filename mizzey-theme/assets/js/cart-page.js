/** Cart screens, 072 slices 2 and 3. WooCommerce owns the lines, the server renders all money. */
import 'mizzey-theme/stepper';

const root = document.querySelector( '.mizzey-cart' );
const status = document.querySelector( '[data-cart-status]' );
const words = status ? JSON.parse( status.dataset.cartStatus ) : {};
const RELOADED = 'mizzey-cart-reloaded';
// Bidi isolates, so a product name in the other script does not reorder the sentence around it.
const isolate = ( text ) => '\u2068' + text + '\u2069';
const lineFor = ( key ) => root.querySelector( '[data-key="' + key + '"]' );
const template = ( id ) => document.getElementById( 'mizzey-cart-' + id ).content.cloneNode( true );
// A tap or a click moves the focus with no ring (K-5); keys show it.
let pointer = false;
// No ring after a tap (a grouped notice's row brings its line into view), the ring for the keyboard (U4).
const page = document.documentElement.dataset;
document.addEventListener( 'pointerdown', () => { pointer = true; page.pointer = ''; }, true );
document.addEventListener( 'keydown', () => { pointer = false; delete page.pointer; }, true );
const focus = ( el ) => ( el || root.querySelector( 'h1' ) )?.focus( { preventScroll: true, focusVisible: ! pointer } );
const leaving = new Set();
let saving = false;
let adding = null;
// Once the cart has been empty, its old suggestions are stale: that rail stays hidden until the next load.
let emptied = false;
let queue = Promise.resolve();

/** The toast region stands straight after the lines, the next stop from the keyboard (out of a sheet it goes back). */
function home() {
	const region = document.querySelector( '.mizzey-cart-toasts' );
	const spot = root.querySelector( '.mizzey-cart__toasts-spot' );
	if ( region && spot && ( ! region.isConnected || ! region.closest( 'dialog' ) ) ) spot.append( region );
}

/** The header as a fresh load draws it: compact with the tab bar gone while the cart has lines (C1-Cart-Phone 8). */
function header( empty ) {
	const bar = document.querySelector( '.mizzey-header' );
	if ( ! bar || ! /mizzey-header--form-(compact|listing)/.test( bar.className ) ) return;
	bar.classList.toggle( 'mizzey-header--form-compact', ! empty );
	bar.classList.toggle( 'mizzey-header--form-listing', empty );
	const tabbar = document.querySelector( '.mizzey-tabbar' );
	if ( tabbar ) tabbar.hidden = ! empty;
}

/** While the server answers, every amount on screen stays as it is (A10): the changed line shows its own loader. */
function begin() {
	root.setAttribute( 'aria-busy', 'true' );
	status.textContent = '';
}

function end() {
	root.removeAttribute( 'aria-busy' );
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
	const region = document.querySelector( '.mizzey-cart-toasts' );
	// The free delivery box: the fill and the van go on from where they were (C1-Motion-Moments); the tick pops only
	// when the change reaches free delivery.
	const was = {};
	for ( const box of root.querySelectorAll( '.mizzey-cart__delivery' ) ) was[ box.className.match( /--(top|summary)/ )[ 1 ] ] = box;
	const boxes = [ ...fragment.content.querySelectorAll( '.mizzey-cart__delivery' ) ].map( ( box ) => {
		const old = was[ box.className.match( /--(top|summary)/ )[ 1 ] ];
		const to = box.style.getPropertyValue( '--mizzey-minicart-fill' );
		if ( old ) {
			box.style.setProperty( '--mizzey-minicart-fill', old.style.getPropertyValue( '--mizzey-minicart-fill' ) );
			box.classList.toggle( 'is-arrived', box.classList.contains( 'is-reached' ) && ! old.classList.contains( 'is-reached' ) );
		}
		return [ box, to ];
	} );
	root.classList.toggle( 'mizzey-cart--empty', empty );
	for ( const child of [ ...root.children ] ) {
		if ( ! child.matches( '[data-cart-rail]' ) ) child.remove();
	}
	root.prepend( fragment.content );
	for ( const [ box, to ] of boxes ) {
		box.getBoundingClientRect();
		box.style.setProperty( '--mizzey-minicart-fill', to );
	}
	if ( region && ! region.isConnected ) document.body.append( region );
	home();
	header( empty );
	emptied = emptied || empty;
	// A rail the shopper is using stays (the "+" on a Popular now card fills the cart from inside it).
	for ( const rail of root.querySelectorAll( '[data-cart-rail]' ) ) {
		const wanted = rail.dataset.cartRail === 'popular' ? empty : ! empty && ! emptied;
		if ( wanted || ( rail !== adding && ! rail.contains( document.activeElement ) ) ) rail.hidden = ! wanted;
	}
	for ( const id of leaving ) {
		const row = lineFor( id );
		if ( row ) row.hidden = true;
	}
	// At its limit "+" is off (072 D1, D2): the focus goes to minus, then to the line's first link.
	const line = key ? lineFor( key ) : null;
	if ( line ) focus( [ '.' + control, '.mizzey-stepper__button' ].map( ( one ) => line.querySelector( one + ':not(:disabled)' ) ).find( Boolean ) || line.querySelector( '.mizzey-cart__link' ) );
}

async function write( action, body ) {
	const store = /^(update-item|remove-item|apply-coupon|remove-coupon)$/.test( action );
	const headers = { 'Content-Type': 'application/json', 'X-Mizzey-Cart': '1', 'X-WP-Nonce': words.restNonce };
	if ( store ) {
		headers.Nonce = words.nonce;
	} else {
		headers[ 'X-Mizzey-Nonce' ] = action === 'wishlist/from-cart' ? words.wishlistNonce : words.cartNonce;
	}
	const url = store ? words.store + action : words.site + action;
	const response = await fetch( url, { method: 'POST', credentials: 'same-origin', headers, body: JSON.stringify( body ) } );
	words.nonce = response.headers.get( 'Nonce' ) || words.nonce;
	const answer = await response.json().catch( () => ( {} ) );
	if ( ! response.ok || ! answer.mizzey_page ) {
		throw Object.assign( new Error( action ), { status: response.status, code: answer.code, said: answer.message } );
	}
	return answer;
}

/** The cart as the server has it now, after a write failed: one read, through the same page fragment. */
async function read() {
	try {
		const response = await fetch( words.store, { credentials: 'same-origin', headers: { 'X-Mizzey-Cart': '1', 'X-WP-Nonce': words.restNonce } } );
		const answer = response.ok ? await response.json() : null;
		return answer?.mizzey_page || null;
	} catch {
		return null;
	}
}

function remembered( set ) {
	try {
		return set === undefined ? sessionStorage.getItem( RELOADED ) : set ? sessionStorage.setItem( RELOADED, '1' ) : sessionStorage.removeItem( RELOADED );
	} catch {
		return '1';
	}
}

/** Serialise session writes. Later removals stay out of sight when an earlier reply arrives. */
function change( action, body, success, failure ) {
	queue = queue.then( async () => {
		begin();
		let answer;
		let failed = null;
		try {
			answer = await write( action, body );
		} catch ( error ) {
			failed = error;
		} finally {
			end();
		}
		if ( failed ) {
			// A session that expired or a nonce gone stale: one reload brings fresh ones (never a loop).
			if ( ( failed.status === 401 || failed.status === 403 ) && ! remembered() ) {
				remembered( true );
				window.location.reload();
				return;
			}
			const page = await read();
			if ( page ) {
				paint( page );
				document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { source: root, count: page.count, cart: { items_count: page.count, items: page.items } } } ) );
			}
			failure( /^mizzey_(cart_limit|code_refused)$/.test( failed.code ) && failed.said ? failed.said : words.failed );
			return;
		}
		remembered( false );
		paint( answer.mizzey_page );
		const page = answer.mizzey_page;
		const detail = { source: root, count: page.count, cart: answer.items_count === undefined ? { items_count: page.count, items: page.items } : answer };
		document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail } ) );
		success( answer );
	} ).catch( () => {
		end();
		refuse( null, words.failed );
	} );
}

/** A code that stopped applying after a change is said on the code row (C3), and with the change's own words. */
function dropped() {
	const note = root.querySelector( '.mizzey-cart__code-field.is-error .mizzey-field__message-text' );
	return note ? ' ' + note.textContent : '';
}

function undo( keys ) {
	change( 'cart/undo', { keys }, () => {
		status.textContent = words.changed + dropped();
		focus( lineFor( keys[ 0 ] )?.querySelector( '.mizzey-cart__more' ) );
	}, ( message ) => {
		// Shown only when the lines did not come back after all.
		if ( ! lineFor( keys[ 0 ] ) ) refuse( null, message );
	} );
}

function remove( line, move = false ) {
	const keys = line ? [ line.dataset.key ] : [ ...root.querySelectorAll( '[data-key]' ) ].map( ( el ) => el.dataset.key );
	let after = line?.nextElementSibling;
	while ( after && ( after.hidden || leaving.has( after.dataset.key ) ) ) after = after.nextElementSibling;
	const next = after?.querySelector( '.mizzey-cart__more' );
	const name = line?.querySelector( '.mizzey-cart__name' ).textContent;
	const keyboard = ! pointer;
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
		const note = dropped();
		if ( note ) status.textContent = note.trim();
		const { show } = await notices;
		if ( move ) {
			show( 'cart', 'moved', '', null, keyboard );
		} else if ( ! line && Array.isArray( answer.keys ) && ! answer.keys.length ) {
			// A second Remove all that found the cart already empty: nothing to undo, so no toast.
		} else {
			show( 'cart', 'removed', line ? words.removed.replace( '%s', () => isolate( name ) ) : words.cleared, () => undo( answer.keys || keys ), keyboard );
		}
	}, ( message ) => {
		let still = null;
		for ( const key of keys ) {
			leaving.delete( key );
			const row = lineFor( key );
			if ( row ) row.hidden = false;
			still = still || row;
		}
		// Shown only when the line is still in the cart (another tab may have removed it already).
		if ( still ) refuse( still, message );
	} );
}

/** The code form open, with the field in the state the server would draw (C1 to C3). */
function openCode( value = '', message = '' ) {
	const form = root.querySelector( '.mizzey-cart__code-form' );
	const toggle = root.querySelector( '.mizzey-cart__code-toggle' );
	if ( ! form ) return null;
	if ( toggle ) {
		toggle.hidden = true;
		toggle.setAttribute( 'aria-expanded', 'true' );
	}
	form.hidden = false;
	if ( message ) {
		const field = template( 'code-refused' ).firstElementChild;
		field.querySelector( '.mizzey-field__message-text' ).textContent = message;
		form.querySelector( '.mizzey-cart__code-field' ).replaceWith( field );
	}
	const input = form.querySelector( 'input[name="coupon_code"]' );
	if ( value ) input.value = value;
	focus( input );
	return input;
}

/** C2 to C4: the code answers in place; the old totals stay until the new ones are back. */
function applyCode( form ) {
	const input = form.querySelector( 'input[name="coupon_code"]' );
	const code = input.value.trim();
	const apply = form.querySelector( '.mizzey-cart__code-apply' );
	// While a code is checked, Apply keeps focus and ignores presses (aria-disabled, not disabled).
	if ( apply.getAttribute( 'aria-disabled' ) === 'true' ) return;
	if ( ! code ) {
		openCode( '', words.enterCode );
		status.textContent = words.enterCode;
		return;
	}
	const label = apply.innerHTML;
	apply.setAttribute( 'aria-disabled', 'true' );
	apply.setAttribute( 'aria-busy', 'true' );
	apply.replaceChildren( template( 'applying' ) );
	const done = () => {
		apply.removeAttribute( 'aria-disabled' );
		apply.removeAttribute( 'aria-busy' );
		apply.innerHTML = label;
	};
	change( 'apply-coupon', { code }, () => {
		done();
		focus( root.querySelector( '.mizzey-cart__code-chip' ) );
		status.textContent = words.applied + ' ' + root.querySelector( '.mizzey-cart__sum--total' ).innerText;
	}, ( message ) => {
		done();
		openCode( code, message );
		status.textContent = message;
	} );
}

function removeCode( link ) {
	change( 'remove-coupon', { code: link.dataset.code }, () => {
		focus( root.querySelector( '.mizzey-cart__code-toggle' ) );
		status.textContent = words.codeRemoved + ' ' + root.querySelector( '.mizzey-cart__sum--total' ).innerText;
	}, ( message ) => refuse( link.closest( '.mizzey-cart__code' ), message ) );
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
			status.textContent = words.changed + ' ' + root.querySelector( '.mizzey-cart__sum--total' ).innerText + dropped();
		}, ( message ) => {
			saving = false;
			const row = lineFor( key );
			if ( ! row ) return;
			if ( row === line ) {
				number.hidden = false;
				number.textContent = old;
				less.disabled = old === '1';
			}
			refuse( row, message );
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

if ( root && status ) {
	home();
	// The code's sentence goes as soon as the shopper types again; the field is back at rest.
	root.addEventListener( 'input', ( event ) => {
		const input = event.target;
		if ( ! input.matches?.( '.mizzey-cart__code-form input[name="coupon_code"][aria-invalid="true"]' ) ) return;
		const box = input.closest( '.mizzey-field' );
		box.classList.remove( 'is-error', 'mizzey-field--status' );
		box.querySelector( '.mizzey-field__status' )?.remove();
		input.removeAttribute( 'aria-invalid' );
		document.getElementById( input.getAttribute( 'aria-describedby' ) )?.replaceChildren();
	} );
	root.addEventListener( 'submit', ( event ) => {
		const button = event.submitter;
		if ( event.target.matches( '.mizzey-cart__code-form' ) ) {
			event.preventDefault();
			applyCode( event.target );
			return;
		}
		// Without SubmitEvent.submitter the browser sends the form itself, as with no script.
		if ( ! event.target.matches( '.mizzey-cart__form' ) || ! button ) return;
		event.preventDefault();
		// A press while another change saves waits its turn in the queue rather than being lost.
		root.querySelectorAll( '.mizzey-cart__error' ).forEach( ( el ) => el.remove() );
		const line = button.closest( '[data-key]' );
		if ( button.matches( '.mizzey-stepper__button' ) ) {
			quantity( line, button );
		} else {
			remove( line, button.matches( '.mizzey-cart__move' ) );
		}
	} );

	// On the cart page the header's cart goes to the top of the cart, never a new load; instant under reduced motion.
	document.addEventListener( 'click', ( event ) => {
		if ( ! event.target.closest?.( '.mizzey-header__cart' ) || ! root.isConnected || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ) return;
		event.preventDefault();
		scrollTo( { top: 0, behavior: matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'instant' : 'smooth' } );
		focus();
	}, true );

	root.addEventListener( 'click', ( event ) => {
		// A notice's Close (072 D4, F2, F3), on the page as sent and as repainted: the notice goes, the heading takes the focus.
		const close = event.target.closest( '.mizzey-cart__notices .mizzey-notice__close' );
		if ( close ) {
			const notices = close.closest( '.mizzey-cart__notices' );
			close.closest( '.mizzey-notice' ).remove();
			if ( ! notices.children.length ) notices.remove();
			focus();
			return;
		}
		if ( event.target.closest( '.mizzey-cart__code-toggle' ) ) {
			openCode();
			return;
		}
		const code = event.target.closest( 'a.mizzey-cart__code-remove' );
		if ( code && ! event.ctrlKey && ! event.metaKey && ! event.shiftKey ) {
			event.preventDefault();
			removeCode( code );
			return;
		}
		const link = event.target.closest( 'a.mizzey-cart__link' );
		if ( ! link || event.ctrlKey || event.metaKey || event.shiftKey ) return;
		event.preventDefault();
		remove( link.closest( '[data-key]' ) );
	} );

	// The page hosts a suggested card's add (product-card/view.js): it may refuse it, asks for the page's lines with the
	// answer, is told of a refusal and of the end, and has no flight and no toast.
	root.mizzeyAdd = {
		headers: { 'X-Mizzey-Cart': '1' },
		start( card ) {
			if ( saving || root.hasAttribute( 'aria-busy' ) ) return false;
			saving = true;
			adding = card.closest( '[data-cart-rail]' );
			card.parentElement.querySelector( '.mizzey-cart__error' )?.remove();
			begin();
			return true;
		},
		failed: ( card ) => refuse( card.parentElement, words.addFailed ),
		end: () => {
			saving = false;
			adding = null;
			end();
		},
		fly: () => 0,
		toast: () => {},
	};
	document.addEventListener( 'mizzey-cart-changed', ( event ) => {
		const page = event.detail.cart?.mizzey_page;
		if ( page && event.detail.source !== root ) {
			paint( page );
			status.textContent = saving ? words.added : words.changed;
		}
	} );
}
