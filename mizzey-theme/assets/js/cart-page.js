/** Cart screens, 072 slices 2 and 3. WooCommerce owns the lines, the server renders all money. */
import 'mizzey-theme/stepper';

const root = document.querySelector( '.mizzey-cart' );
const status = document.querySelector( '[data-cart-status]' );
const words = status ? JSON.parse( status.dataset.cartStatus ) : {};
const RELOADED = 'mizzey-cart-reloaded';
const lineFor = ( key ) => root.querySelector( `[data-key="${ key }"]` );
const template = ( id ) => document.getElementById( 'mizzey-cart-' + id ).content.cloneNode( true );
// A tap or a click moves the focus with no ring (K-5); keys show it.
let pointer = false;
// No ring after a tap (a grouped notice's row brings its line into view), the ring for the keyboard (U4).
const page = document.documentElement.dataset;
document.addEventListener( 'pointerdown', () => { pointer = true; page.pointer = ''; }, true );
document.addEventListener( 'keydown', () => { pointer = false; delete page.pointer; }, true );
const focus = ( el ) => ( el || root.querySelector( 'h1' ) )?.focus( { preventScroll: true, focusVisible: ! pointer } );
const gone = ( el ) => el.remove();
// A press that opens another tab or window is the browser's.
const aside = ( event ) => event.ctrlKey || event.metaKey || event.shiftKey;
const leaving = new Set();
let saving, adding;
// Once the cart has been empty, its old suggestions are stale: that rail stays hidden until the next load.
let emptied;
let queue = Promise.resolve();
// Saved for later (specs/076): folded at first below 768, open from 768 and under an empty cart, then as the shopper
// leaves it; "Show all N saved items" stays as the shopper left it too.
const phone = matchMedia( '(max-width: 767.98px)' );
let unfolded;
let all = false;
// A saved action's id for the server's receipt: 36 random hex digits (a page on plain http has no randomUUID).
const receipt = () => [ ...crypto.getRandomValues( new Uint8Array( 36 ) ) ].map( ( n ) => ( n % 16 ).toString( 16 ) ).join( '' );
const savedFor = ( id ) => root.querySelector( `[data-saved="${ id }"]` );

function fold() {
	const section = root.querySelector( '.mizzey-saved' );
	if ( ! section ) return;
	section.open = unfolded ?? ( ! phone.matches || root.classList.contains( 'mizzey-cart--empty' ) || location.hash === '#saved' );
	const more = section.querySelector( '.mizzey-saved__more' );
	if ( more ) show_all( more, all );
}

/** "Show all N saved items" opens the rows in place; "Show fewer" folds them back to the first row. */
function show_all( more, open ) {
	all = open;
	more.setAttribute( 'aria-expanded', open );
	more.textContent = open ? more.dataset.fewer : more.dataset.all;
	document.getElementById( more.getAttribute( 'aria-controls' ) )?.classList.toggle( 'mizzey-saved__list--folded', ! open );
}

/** The toast region stands straight after the lines, the next stop from the keyboard (out of a sheet it goes back). */
function home() {
	const region = document.querySelector( '.mizzey-cart-toasts' );
	const spot = root.querySelector( '.mizzey-cart__toasts-spot' );
	if ( region && spot && ( ! region.isConnected || ! region.closest( 'dialog' ) ) ) spot.append( region );
}

/** The header as a fresh load draws it: compact with the tab bar gone while the cart has lines (C1-Cart-Phone 8). */
function header( empty ) {
	const bar = document.querySelector( '.mizzey-header' );
	if ( ! /mizzey-header--form-(compact|listing)/.test( bar?.className ) ) return;
	bar.classList.toggle( 'mizzey-header--form-compact', ! empty );
	bar.classList.toggle( 'mizzey-header--form-listing', empty );
	const tabbar = document.querySelector( '.mizzey-tabbar' );
	if ( tabbar ) tabbar.hidden = ! empty;
}

/** While the server answers, every amount on screen stays as it is (A10): the changed line shows its own loader. */
let busy = 0;
function begin() {
	busy++;
	root.setAttribute( 'aria-busy', true );
	status.textContent = '';
}

function end() {
	if ( ! --busy ) root.removeAttribute( 'aria-busy' );
}

function refuse( target, message ) {
	const error = template( 'error' ).firstElementChild;
	error.querySelector( 'span' ).textContent = message;
	const links = target?.querySelector( '.mizzey-cart__links' );
	links ? links.before( error ) : target ? target.append( error ) : root.prepend( error );
}

/** Keep the interactive rail mounted, including the card's tick and any open options sheet. */
function paint( page ) {
	// The shopper's place: what goes from above the lines (a notice) is scrolled away in this same frame, so nothing on
	// screen jumps; at the top of the page there is nothing to hold. saved-moves.js reads where the page stood.
	const lines = () => root.querySelector( '.mizzey-cart__lines' )?.getBoundingClientRect().y;
	const place = ( root.at = scrollY ) ? lines() : NaN;
	words.cartNonce = page.nonce;
	words.wishlistNonce = page.wishlistNonce;
	const active = document.activeElement;
	const key = active.closest( '[data-key]' )?.dataset.key;
	const control = key && [ ...active.classList ].at( -1 );
	const fragment = document.createElement( 'template' );
	fragment.innerHTML = page.html;
	const empty = ! page.count;
	const region = document.querySelector( '.mizzey-cart-toasts' );
	const kept = root.querySelector( '.mizzey-saved' );
	// The free delivery box: the fill and the van go on from where they were (C1-Motion-Moments); the tick pops only
	// when the change reaches free delivery.
	// The third class names the box's place, over the lines or in the summary (cart-page.php's delivery()).
	const was = {};
	for ( const box of root.querySelectorAll( '.mizzey-cart__delivery' ) ) was[ box.classList[ 2 ] ] = box;
	const boxes = [ ...fragment.content.querySelectorAll( '.mizzey-cart__delivery' ) ].map( ( box ) => {
		const old = was[ box.classList[ 2 ] ];
		const to = box.style.getPropertyValue( '--mizzey-minicart-fill' );
		if ( old ) {
			box.style.setProperty( '--mizzey-minicart-fill', old.style.getPropertyValue( '--mizzey-minicart-fill' ) );
			box.classList.toggle( 'is-arrived', box.classList.contains( 'is-reached' ) && ! old.classList.contains( 'is-reached' ) );
		}
		return [ box, to ];
	} );
	// A summary taller than the window keeps header-lazy.js's mark, or it would stick for a frame and glide from there.
	root.querySelector( '.is-too-tall' ) && fragment.content.querySelector( '.mizzey-cart__summary' )?.classList.add( 'is-too-tall' );
	root.classList.toggle( 'mizzey-cart--empty', empty );
	root.querySelectorAll( ':scope > :not([data-cart-rail])' ).forEach( gone );
	root.prepend( fragment.content );
	// A change to the lines answers without the saved list: the one on the page stays as it is.
	root.querySelector( '[data-saved-keep]' )?.replaceWith( kept || '' );
	fold();
	for ( const [ box, to ] of boxes ) {
		box.getBoundingClientRect();
		box.style.setProperty( '--mizzey-minicart-fill', to );
	}
	if ( region && ! region.isConnected ) document.body.append( region );
	home();
	header( empty );
	emptied ||= empty;
	// A rail the shopper is using stays (the "+" on a Popular now card fills the cart from inside it).
	for ( const rail of root.querySelectorAll( '[data-cart-rail]' ) ) {
		const wanted = rail.dataset.cartRail === 'popular' ? empty : ! empty && ! emptied;
		if ( wanted || ( rail !== adding && ! rail.contains( document.activeElement ) ) ) rail.hidden = ! wanted;
	}
	for ( const id of leaving ) {
		const row = lineFor( id );
		if ( row ) row.hidden = true;
	}
	scrollBy( 0, lines() - place || 0 );
	// At its limit "+" is off (072 D1, D2): the focus goes to minus, then to the line's first link.
	const line = key && lineFor( key );
	if ( line ) focus( [ '.' + control, '.mizzey-stepper__button' ].map( ( one ) => line.querySelector( one + ':not(:disabled)' ) ).find( Boolean ) || line.querySelector( '.mizzey-cart__link' ) );
}

/** One write. `keepalive`: a link followed while it is on its way does not take it back. */
async function write( action, body ) {
	const store = /^(update-item|remove-item|apply-coupon|remove-coupon)$/.test( action );
	const headers = { 'Content-Type': 'application/json', 'X-Mizzey-Cart': '1', 'X-WP-Nonce': words.restNonce };
	if ( store ) {
		headers.Nonce = words.nonce;
	} else {
		headers[ 'X-Mizzey-Nonce' ] = action === 'wishlist/from-cart' ? words.wishlistNonce : words.cartNonce;
	}
	const response = await fetch( ( store ? words.store : words.site ) + action, { method: 'POST', credentials: 'same-origin', keepalive: true, headers, body: JSON.stringify( body ) } );
	words.nonce = response.headers.get( 'Nonce' ) || words.nonce;
	const answer = await response.json().catch( () => 0 );
	if ( ! response.ok || ! answer.mizzey_page ) {
		throw { status: response.status, code: answer.code, said: answer.message };
	}
	return answer;
}

/** The cart as the server has it now, after a write failed: one read, through the same page fragment. */
async function read() {
	try {
		const response = await fetch( words.store, { credentials: 'same-origin', headers: { 'X-Mizzey-Cart': '1', 'X-WP-Nonce': words.restNonce } } );
		return response.ok && ( await response.json() ).mizzey_page;
	} catch {}
}

/** The page as the server has it now, drawn and told to the header and the mini cart (its saved count is "Saved for later (N)"). */
function tell( page, cart = { items_count: page.count, items: page.items, extensions: { 'mizzey-saved': { count: page.saved || 0 } } } ) {
	paint( page );
	document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { source: root, count: page.count, cart } } ) );
}

function remembered( set ) {
	try {
		return set === undefined ? sessionStorage[ RELOADED ] : ( sessionStorage[ RELOADED ] = set );
	} catch {
		return 1;
	}
}

/**
 * The gap a change leaves or needs closes and opens gently (saved-moves.js, once it is there); the change never waits on
 * it. A saved move, but not its Undo, has its own way across the page.
 */
const gently = ( fn, action ) => ( motion && ! /^saved.*[^o]$/.test( action ) ? motion.ease( root, fn ) : fn() );

/**
 * Serialise session writes. Later removals stay out of sight when an earlier reply arrives. The cart is held from the
 * press, not from its turn; the answer lands once `ready`, the start of its motion.
 */
function change( action, body, success, failure, ready ) {
	begin();
	queue = queue.then( async () => {
		let failed;
		const answer = await write( action, body ).catch( ( error ) => {
			failed = error;
		} );
		await ready;
		if ( failed ) {
			// A session that expired or a nonce gone stale: one reload brings fresh ones (never a loop).
			if ( ( failed.status === 401 || failed.status === 403 ) && ! remembered() ) {
				remembered( 1 );
				return location.reload();
			}
			const page = await read();
			return gently( () => {
				if ( page ) tell( page );
				// The limit, a refused code and a saved action's refusal are the server's own sentence (it keeps the row).
				failure( /^saved|mizzey_(cart_limit|code_refused)$/.test( action + failed.code ) && failed.said || words.failed, failed.code );
			}, action );
		}
		remembered( '' );
		gently( () => tell( answer.mizzey_page, 'items_count' in answer ? answer : undefined ), action );
		success( answer );
	} ).catch( () => refuse( null, words.failed ) ).then( end );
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

/** Remove a line, move it to the wishlist (`move`) or save it for later (`save`). */
function remove( line, how = '' ) {
	const move = how === 'move';
	const keys = line ? [ line.dataset.key ] : [ ...root.querySelectorAll( '[data-key]' ) ].map( ( el ) => el.dataset.key );
	let after = line?.nextElementSibling;
	while ( after?.hidden || leaving.has( after?.dataset.key ) ) after = after.nextElementSibling;
	const next = after?.querySelector( '.mizzey-cart__more' );
	const name = line?.querySelector( '.mizzey-cart__name' ).textContent;
	const keyboard = ! pointer;
	const notices = import( 'mizzey-theme/toast' );
	const save = how === 'save';
	const action = move ? 'wishlist/from-cart' : save ? 'saved/save' : line ? 'remove-item' : 'cart/remove-all';
	const body = save ? { key: keys[ 0 ], request: receipt() } : line ? { key: keys[ 0 ] } : {};
	keys.forEach( leaving.add, leaving );
	// The moment a saved line leaves the cart (C1-Account-Motion-Additions 5.1) is saved-moves.js's. The request goes at
	// once; only its answer waits, a second at most, so it does not land ahead of its motion. No module, or a motion that
	// fails: the line just goes.
	let ready;
	if ( save ) {
		ready = new Promise( ( done ) => {
			setTimeout( done, 1000 );
			saves().then( ( { leave } ) => leaving.has( keys[ 0 ] ) && leave( line, root ) ).catch( () => {
				line.hidden = true;
				document.querySelectorAll( '.mizzey-cart--flight, .mizzey-saved--place, [data-saved="0"]' ).forEach( gone );
			} ).then( done );
		} );
	} else gently( () => keys.forEach( ( key ) => ( lineFor( key ).hidden = true ) ) );
	// A tapped Save for later moves no focus (16b).
	const land = keyboard || ! save;
	if ( land ) focus( next );
	change( action, body, async ( answer ) => {
		keys.forEach( leaving.delete, leaving );
		if ( ! next && land ) focus();
		const note = dropped();
		if ( note ) status.textContent = note.trim();
		const { show } = await notices;
		if ( move ) {
			show( 'cart', 'moved', '', null, keyboard );
		} else if ( save ) {
			// Its Undo brings the line back as a move to the cart (a token marks it); from the keyboard focus goes to Undo.
			// The Undo asks how it was pressed when it is pressed. Without saved-moves.js, the plain notice.
			const back = () => saved( 'cart', answer.id, undefined, 1 );
			( await saves() )?.notice( 'saved', answer.message, back, keyboard, focus, answer.note ) || show( 'cart', 'saved', answer.message, back, keyboard );
		} else if ( line || answer.keys?.length !== 0 ) {
			// Not for a second Remove all that found the cart already empty: nothing to undo, so no toast.
			show( 'cart', 'removed', line ? words.removed.replace( '%s', () => name ) : words.cleared, () => undo( answer.keys || keys ), keyboard );
		}
	}, ( message ) => {
		// A save refused: the line is back (saved-moves.js takes its own ghost away).
		let still;
		for ( const key of keys ) {
			leaving.delete( key );
			const row = lineFor( key );
			still ||= row;
			if ( ! row ) continue;
			row.classList.remove( 'is-saving' );
			row.hidden = false;
		}
		// Shown only when the line is still in the cart (another tab may have removed it already).
		if ( still ) refuse( still, message );
	}, ready );
}

/** The code form open, with the field in the state the server would draw (C1 to C3). */
function openCode( value = '', message = '' ) {
	const form = root.querySelector( '.mizzey-cart__code-form' );
	const toggle = root.querySelector( '.mizzey-cart__code-toggle' );
	if ( ! form ) return;
	if ( toggle ) {
		toggle.hidden = true;
		toggle.setAttribute( 'aria-expanded', true );
	}
	form.hidden = false;
	if ( message ) {
		const field = template( 'code-refused' ).firstElementChild;
		field.querySelector( '.mizzey-field__message-text' ).textContent = message;
		form.querySelector( '.mizzey-cart__code-field' ).replaceWith( field );
	}
	const input = form.coupon_code;
	if ( value ) input.value = value;
	focus( input );
}

/** C2 to C4: the code answers in place; the old totals stay until the new ones are back. */
function applyCode( form ) {
	const input = form.coupon_code;
	const code = input.value.trim();
	const apply = form.querySelector( '.mizzey-cart__code-apply' );
	// While a code is checked, Apply keeps focus and ignores presses (aria-disabled, not disabled).
	if ( apply.matches( '[aria-disabled]' ) ) return;
	if ( ! code ) return openCode( '', status.textContent = words.enterCode );
	const label = apply.innerHTML;
	apply.setAttribute( 'aria-disabled', true );
	apply.setAttribute( 'aria-busy', true );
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

// A saved row's action, in place (saved-moves.js, loaded on the first one): the loader shows at once, before it settles.
// Its flight is asked for at the same time.
// (Never there: null, so what asked for it fails and its own catch answers; the next press asks again.)
let moves, motion;
const saves = () => ( moves ||= import( 'mizzey-theme/saved-flight' ).catch( () => 0 ) && import( 'mizzey-theme/saved-moves' ).then( ( m ) => ( motion = m ), () => ( moves = null ) ) );

function saved( kind, id, keyboard = ! pointer, token = '' ) {
	const row = savedFor( id );
	// Kept as it was, for a saved-moves.js that never came.
	const was = row?.cloneNode( true );
	row?.classList.add( 'is-moving' );
	row?.querySelectorAll( '.mizzey-saved__cart, .mizzey-cart__link, .mizzey-saved__stepper button' ).forEach( ( el ) => el.setAttribute( 'aria-disabled', true ) );
	const button = kind === 'cart' && row?.querySelector( '.mizzey-saved__cart' );
	if ( button ) {
		button.dataset.label = button.textContent;
		button.setAttribute( 'aria-busy', true );
		button.replaceChildren( template( 'updating' ) );
	}
	// The card back as it was, with the failure sentence: saved-moves.js never came, or its refusal module did not.
	// (A row a repaint already took has no parent, so only the server's fresh card is told.)
	const back = () => refuse( savedFor( id, row?.replaceWith( was ) ), words.failed );
	begin();
	saves().then( ( { act } ) => act( kind, id, keyboard, token, row, { change, focus, refuse, receipt, root, status, words, saved, savedFor }, back ) ).catch( back ).finally( end );
}

function quantity( line, button ) {
	const key = line.dataset.key;
	const number = line.querySelector( '.mizzey-cart__qty' );
	const old = number.textContent;
	const less = line.querySelector( '.mizzey-cart__less' );
	const stepper = button.closest( '.mizzey-stepper' );
	const update = () => {
		delete stepper.dataset.pending;
		const quantity = +number.textContent;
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
				less.disabled = old < 2;
			}
			refuse( row, message );
		} );
	};
	number.textContent = +number.textContent + ( button === less ? -1 : 1 );
	less.disabled = number.textContent < 2;
	if ( ! ( 'mizzeyHold' in stepper.dataset ) ) return update();
	if ( stepper.dataset.pending ) return;
	stepper.dataset.pending = 1;
	stepper.addEventListener( 'mizzey-hold-end', update, { once: true } );
}

if ( root && status ) {
	home();
	// The code's sentence goes as soon as the shopper types again; the field is back at rest.
	root.addEventListener( 'input', ( event ) => {
		const input = event.target;
		if ( ! input.matches?.( '.mizzey-cart__code-form input[aria-invalid="true"]' ) ) return;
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
			return applyCode( event.target );
		}
		// Without SubmitEvent.submitter the browser sends the form itself, as with no script.
		if ( ! event.target.matches( '.mizzey-cart__form, .mizzey-saved__form' ) || ! button ) return;
		event.preventDefault();
		// A press while another change saves waits its turn in the queue rather than being lost.
		root.querySelectorAll( '.mizzey-cart__error' ).forEach( gone );
		const line = button.closest( '[data-key]' );
		// A saved card whose action is with the server takes no other press.
		if ( button.closest( '.is-moving' ) ) return;
		if ( button.matches( '.mizzey-stepper__button' ) ) {
			quantity( line, button );
		} else if ( event.target.matches( '.mizzey-saved__form' ) && button.value !== 'save' ) {
			saved( button.value, button.closest( '[data-saved]' ).dataset.saved );
		} else {
			remove( line, button.matches( '.mizzey-cart__move' ) ? 'move' : button.value === 'save' ? 'save' : '' );
		}
	} );

	// On the cart page the header's cart goes to the top of the cart, never a new load; instant under reduced motion.
	document.addEventListener( 'click', ( event ) => {
		if ( ! event.target.closest?.( '.mizzey-header__cart' ) || ! root.isConnected || event.button || event.altKey || aside( event ) ) return;
		event.preventDefault();
		scrollTo( { top: 0, behavior: matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'instant' : 'smooth' } );
		focus();
	}, true );

	fold();
	// The motion is there before the press: once the page is idle (there are lines or saved cards), or as a
	// finger or the keyboard reaches the cart.
	root.addEventListener( 'pointerdown', saves );
	root.addEventListener( 'focusin', saves );
	if ( root.querySelector( '.mizzey-cart__link' ) ) ( window.requestIdleCallback || setTimeout )( saves );
	// What the saved list says once on arrival (two lists joined, the 50 newest kept).
	if ( words.note ) saves().then( ( m ) => m?.notice( 'note', words.note ) );
	// Toggle does not bubble: the capture keeps the shopper's choice for the next repaint.
	root.addEventListener( 'toggle', ( event ) => {
		if ( event.target.matches?.( '.mizzey-saved' ) ) unfolded = event.target.open;
	}, true );

	root.addEventListener( 'click', ( event ) => {
		const stepper = event.target.closest( '.mizzey-saved__stepper' );
		const button = stepper && event.target.closest( 'button:not([aria-disabled="true"])' );
		// The refused card's stepper: saved-refusal.js is there by the time a stepper is.
		if ( button ) return import( 'mizzey-theme/saved-refusal' ).then( ( { step } ) => step( stepper, button.matches( '.mizzey-cart__less' ) ? -1 : 1, focus ) );
		const more = event.target.closest( '.mizzey-saved__more' );
		if ( more ) return show_all( more, ! all );
		// Checkout stays Indigo while the totals wait; a press goes on once the new total is back.
		const checkout = event.target.closest( 'a:is(.mizzey-cart__checkout, .mizzey-cart-bar__checkout)' );
		if ( checkout && busy && ! aside( event ) ) {
			event.preventDefault();
			const go = () => ( busy ? setTimeout( go, 50 ) : location.assign( root.querySelector( 'a.mizzey-cart__checkout' )?.href || checkout.href ) );
			return go();
		}
		// A notice's Close (072 D4, F2, F3), on the page as sent and as repainted: the notice goes, the heading takes the focus.
		const close = event.target.closest( '.mizzey-cart__notices .mizzey-notice__close' );
		if ( close ) {
			const notices = close.closest( '.mizzey-cart__notices' );
			close.closest( '.mizzey-notice' ).remove();
			if ( ! notices.children.length ) notices.remove();
			return focus();
		}
		if ( event.target.closest( '.mizzey-cart__code-toggle' ) ) return openCode();
		const code = event.target.closest( 'a.mizzey-cart__code-remove' );
		if ( code && ! aside( event ) ) {
			event.preventDefault();
			return removeCode( code );
		}
		const link = event.target.closest( 'a.mizzey-cart__link' );
		if ( ! link || aside( event ) ) return;
		event.preventDefault();
		remove( link.closest( '[data-key]' ) );
	} );

	// The page hosts a suggested card's add (product-card/view.js): it may refuse it, asks for the page's lines with the
	// answer, is told of a refusal and of the end, and has no flight and no toast.
	root.mizzeyAdd = {
		headers: { 'X-Mizzey-Cart': '1' },
		start( card ) {
			if ( saving || busy ) return false;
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
