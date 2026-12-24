/** Cart screens, 072 slices 2 and 3. WooCommerce owns the lines, the server renders all money. */
import 'mizzey-theme/stepper';

const root = document.querySelector( '.mizzey-cart' );
const status = document.querySelector( '[data-cart-status]' );
const words = JSON.parse( status?.dataset.cartStatus || '{}' );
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
let saving, adding, moves, motion;
// Once the cart has been empty, its old suggestions are stale: that rail stays hidden until the next load.
let emptied;
let queue = Promise.resolve();
// Saved for later (specs/076): folded at first below 768, open from 768 and under an empty cart, then as the shopper
// leaves it; "Show all N saved items" stays as the shopper left it too.
let unfolded, all = false;
// A saved action's id for the server's receipt: 36 random hex digits (a page on plain http has no randomUUID).
const receipt = () => [ ...crypto.getRandomValues( new Uint8Array( 36 ) ) ].map( ( n ) => ( n % 16 ).toString( 16 ) ).join( '' );
const savedFor = ( id ) => root.querySelector( `[data-saved="${ id }"]` );

function fold() {
	const section = root.querySelector( '.mizzey-saved' ) || {};
	section.open = unfolded ?? ( matchMedia( '(min-width: 768px)' ).matches || root.classList.contains( 'mizzey-cart--empty' ) || location.hash === '#saved' );
	const more = root.querySelector( '.mizzey-saved__more' );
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
	if ( region && spot && ! region.closest( 'dialog' ) ) spot.append( region );
}

/** While the server answers, every amount on screen stays as it is (A10): the changed line shows its own loader. */
let busy = 0;
function begin() {
	busy++;
	root.setAttribute( 'aria-busy', true );
	status.textContent = '';
}

function end() {
	--busy || root.removeAttribute( 'aria-busy' );
}

function refuse( target, message ) {
	const error = template( 'error' ).firstElementChild;
	const links = target?.querySelector( '.mizzey-cart__links' );
	error.querySelector( 'span' ).textContent = message;
	links ? links.before( error ) : target ? target.append( error ) : root.prepend( error );
}

/**
 * Checkout, pressed while the cart waits, wears the waiting look the held buttons have (its words kept in `was`), on a
 * repaint's new button too, until the page goes. A refused code gives it back (cart-code.js).
 */
function hold() {
	if ( tools.going ) root.querySelectorAll( 'a[class*=__checkout]:not([aria-busy])' ).forEach( ( el ) => {
		el.was = [ ...el.childNodes ];
		el.setAttribute( 'aria-busy', true );
		el.setAttribute( 'aria-disabled', true );
		el.replaceChildren( template( 'updating' ) );
	} );
}

/** Keep the interactive rail mounted, including the card's tick and any open options sheet. */
function paint( page ) {
	// The shopper's place: what goes from above the lines (a notice) is scrolled away in this same frame, so nothing on
	// screen jumps; at the top of the page there is nothing to hold.
	const lines = () => root.querySelector( '.mizzey-cart__lines' )?.getBoundingClientRect().y;
	const place = scrollY ? lines() : NaN;
	words.cartNonce = page.nonce;
	words.wishlistNonce = page.wishlistNonce;
	const active = document.activeElement;
	const key = active.closest( '[data-key]' )?.dataset.key;
	const control = key && [ ...active.classList ].at( -1 );
	const fragment = document.createElement( 'template' );
	fragment.innerHTML = page.html;
	const empty = ! page.count;
	// What a refused line says stays over the next answer, until the next press.
	const errors = root.querySelectorAll( '[data-key] .mizzey-cart__error' );
	const region = document.querySelector( '.mizzey-cart-toasts' );
	const kept = root.querySelector( '.mizzey-saved' );
	// The free delivery box: the fill and the van go on from where they were (C1-Motion-Moments); the tick pops only
	// when the change reaches free delivery.
	// The third class names the box's place, over the lines or in the summary (cart-page.php's delivery()).
	const boxes = [ ...fragment.content.querySelectorAll( '.mizzey-cart__delivery' ) ].map( ( box ) => {
		const old = root.querySelector( '.' + box.classList[ 2 ] );
		const to = box.style.getPropertyValue( '--mizzey-minicart-fill' );
		if ( old ) {
			box.style.setProperty( '--mizzey-minicart-fill', old.style.getPropertyValue( '--mizzey-minicart-fill' ) );
			// (Its own look comes with the way there: the van's end is that look's.)
			if ( ! old.classList.contains( 'is-reached' ) ) box.classList.replace( 'is-reached', 'is-arrived' );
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
	hold();
	fold();
	for ( const [ box, to ] of boxes ) {
		box.getBoundingClientRect();
		box.style.setProperty( '--mizzey-minicart-fill', to );
		if ( box.matches( '.is-arrived' ) ) box.classList.add( 'is-reached' );
	}
	if ( region && ! region.isConnected ) document.body.append( region );
	home();
	// The tab bar as a fresh load draws it: gone while the cart has lines (C1-Cart-Phone 8).
	document.querySelector( '.mizzey-tabbar' )?.toggleAttribute( 'hidden', ! empty );
	emptied ||= empty;
	// A rail the shopper is using stays (the "+" on a Popular now card fills the cart from inside it).
	for ( const rail of root.querySelectorAll( '[data-cart-rail]' ) ) {
		const wanted = rail.dataset.cartRail === 'popular' ? empty : ! empty && ! emptied;
		if ( wanted || ( rail !== adding && ! rail.contains( document.activeElement ) ) ) rail.hidden = ! wanted;
	}
	for ( const el of errors ) lineFor( el.closest( '[data-key]' ).dataset.key )?.querySelector( '.mizzey-cart__links' ).before( el );
	for ( const id of leaving ) lineFor( id )?.setAttribute( 'hidden', '' );
	scrollBy( 0, lines() - place || 0 );
	if ( lineFor( key ) ) focus( step( lineFor( key ), control ) );
}

/** One write. `keepalive`: a link followed while it is on its way does not take it back. */
async function write( action, body ) {
	const store = /^(apply|remove|update)-/.test( action );
	const headers = { 'Content-Type': 'application/json', 'X-Mizzey-Cart': '1', 'X-WP-Nonce': words.restNonce };
	headers[ store ? 'Nonce' : 'X-Mizzey-Nonce' ] = store ? words.nonce : action === 'wishlist/from-cart' ? words.wishlistNonce : words.cartNonce;
	const response = await fetch( ( store ? words.store : words.site ) + action, { method: 'POST', credentials: 'same-origin', keepalive: true, headers, body: JSON.stringify( body ) } );
	words.nonce = response.headers.get( 'Nonce' ) || words.nonce;
	const answer = await response.json().catch( () => 0 );
	// A refused code comes as a 200 that says so (code_refused(), inc/cart-page.php), so the console stays clean.
	if ( ! answer.mizzey_page ) throw { status: response.status, code: answer.code, said: answer.message, kept: answer.mizzey_refused };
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
		return sessionStorage.mizzeyCartReloaded = set ?? sessionStorage.mizzeyCartReloaded ?? '';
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
		const answer = await write( action, body ).catch( ( error ) => ( failed = error ) );
		await ready;
		if ( failed ) {
			// A session that expired or a nonce gone stale: one reload brings fresh ones (never a loop).
			if ( /40[13]/.test( failed.status ) && ! remembered() ) {
				remembered( 1 );
				tools.going = 0;
				return location.reload();
			}
			// A code that was not applied changed nothing. (Remove code refused: it may have gone already, so the cart is read.)
			const page = ! ( failed.kept && /^a/.test( action ) ) && await read();
			return gently( () => {
				if ( page ) tell( page );
				// The limit, a refused code and a saved action's refusal are the server's own sentence (it keeps the row).
				failure( /^saved|mizzey_(cart_limit|code_refused)$/.test( action + failed.code ) && failed.said || words.failed, failed.code );
			}, action );
		}
		remembered( '' );
		gently( () => tell( answer.mizzey_page, 'items_count' in answer ? answer : undefined ), action );
		// The 50 newest kept: said first, so an Undo stays the nearest.
		if ( answer.note ) notice( 'note', answer.note );
		success( answer );
	} ).catch( () => refuse( null, words.failed ) ).then( end );
}

/** A code that stopped applying after a change is said on the code row (C3), and with the change's own words. */
function dropped() {
	const note = root.querySelector( '.mizzey-cart__code-field.is-error .mizzey-field__message-text' );
	return note ? ' ' + note.textContent : '';
}

/** Where the focus lands on a line. At its limit "+" is off (072 D1, D2): it goes to minus, then to the first link. */
const step = ( row, control = 'mizzey-cart__more' ) => row?.querySelector( `.${ control }:not(:disabled)` ) || row?.querySelector( 'button:not(:disabled), .mizzey-cart__link' );

/** Undo of Remove all gives the focus back to it (C1-Cart). */
function undo( keys, whole ) {
	change( 'cart/undo', { keys }, () => {
		status.textContent = words.changed + dropped();
		focus( whole ? root.querySelector( '.mizzey-cart__clear' ) : step( lineFor( keys[ 0 ] ) ) );
	}, ( message ) => {
		// Shown only when the lines did not come back after all.
		lineFor( keys[ 0 ] ) || refuse( null, message );
	} );
}

/** Remove a line, move it to the wishlist (`move`) or save it for later (`save`). */
function remove( line, how = '' ) {
	const save = how === 'save';
	const keys = line ? [ line.dataset.key ] : [ ...root.querySelectorAll( '[data-key]' ) ].map( ( el ) => el.dataset.key );
	root.querySelectorAll( '[data-key] .mizzey-cart__error' ).forEach( gone );
	let after = line;
	do {
		after = after?.nextElementSibling;
	} while ( after?.hidden || leaving.has( after?.dataset.key ) );
	const next = step( after );
	const name = line?.querySelector( '.mizzey-cart__name' ).textContent;
	const keyboard = ! pointer;
	import( 'mizzey-theme/toast' );
	const action = how === 'move' ? 'wishlist/from-cart' : save ? 'saved/save' : line ? 'remove-item' : 'cart/remove-all';
	const body = { key: line?.dataset.key, request: save ? receipt() : undefined };
	keys.forEach( leaving.add, leaving );
	// The moment a saved line leaves the cart (C1-Account-Motion-Additions 5.1) is saved-moves.js's. The request goes at
	// once; only its answer waits, a second at most, so it does not land ahead of its motion. No module, or a motion that
	// fails: the line just goes.
	if ( save ) line.classList.add( 'is-moving' );
	const ready = save ? soon( ( all ) => leaving.has( keys[ 0 ] ) && all.leave( line, root ), () => ( line.hidden = leaving.has( keys[ 0 ] ) ) ) : gently( () => keys.forEach( ( key ) => ( lineFor( key ).hidden = true ) ) );
	// A tapped Save for later moves no focus (16b).
	const land = keyboard || ! save;
	if ( land ) focus( next );
	change( action, body, ( answer ) => {
		keys.forEach( leaving.delete, leaving );
		if ( ! next && land ) focus();
		if ( dropped() ) status.textContent = dropped().trim();
		if ( how === 'move' ) {
			notice( 'moved', '', null, keyboard );
		} else if ( save ) {
			// Its Undo brings the line back as a move to the cart (a token marks it); it asks how it was pressed when it is.
			notice( 'saved', answer.message, () => saved( 'cart', answer.id, undefined, 1 ), keyboard );
		} else if ( line || answer.keys?.length !== 0 ) {
			// Not for a second Remove all that found the cart already empty: nothing to undo, so no toast.
			notice( 'removed', line ? words.removed.replace( '%s', () => name ) : words.cleared, () => undo( answer.keys || keys, ! line ), keyboard );
		}
	}, ( message ) => {
		// A save refused: the line is back (saved-moves.js takes its own ghost away).
		keys.forEach( leaving.delete, leaving );
		// Only the lines still in the cart (another tab may have removed one already); the first of them says it.
		keys.map( lineFor ).filter( Boolean ).forEach( ( row, i ) => {
			row.classList.remove( 'is-saving', 'is-moving' );
			row.hidden = false;
			i || refuse( row, message );
		} );
	}, ready );
}

/** A notice; from the keyboard a saved action's takes the focus to its Undo (16b), a tap moves no focus. */
async function notice( kind, text, undo, keyboard ) {
	const { show } = await import( 'mizzey-theme/toast' );
	show( 'cart', kind, text, undo, keyboard );
	if ( keyboard && /saved/.test( kind ) ) focus( document.querySelector( '.mizzey-cart-toasts > :last-child a' ) );
}

// The saved actions' motion, loaded when the page is idle or a pointer or the focus reaches the cart.
// (Never there: 0, so a press goes on without it at once; only the next press asks again.)
const saves = ( event ) => event && moves === 0 || ( moves ||= import( 'mizzey-theme/saved-moves' ).then( ( m ) => ( motion = m ), () => ( moves = 0 ) ) );

/**
 * What a file does for a press already made, waited for a second at most. The motion of a saved action already sent: its
 * answer then lands without it (`none`).
 */
const soon = ( run, none = () => 0, file = saves() ) => new Promise( ( done ) => {
	let late = setTimeout( () => done( late = 0 ), 1000 );
	file.then( ( all ) => late && run( all ) ).catch( none ).then( done );
} );

// The discount code's file, asked for as a pointer or the focus reaches its box (0 as above).
let codes, plain, went;
const code = ( event ) => event && ( codes === 0 || ! event.target.closest( '.mizzey-cart__code' ) ) || ( codes ||= import( 'mizzey-theme/cart-code' ).catch( () => ( codes = 0 ) ) );

/** Copied while the press that sent it is still shown (header.js keeps it 160 ms): the copy starts at rest. */
function copy( el ) {
	const own = el.cloneNode( true );
	for ( const one of [ own, ...own.querySelectorAll( '.is-pressed' ) ] ) one.classList.remove( 'is-pressed' );
	return own;
}

/**
 * Apply or Remove code: the cart is held, and the button waits, from the press. Its file lost or a second late: the same
 * press again, the browser's own way (`plain`), and the cart stays held until the page goes.
 */
function coded( act, el ) {
	const button = el.querySelector( 'button' ) || el;
	if ( button.matches( '[aria-busy]' ) ) return;
	const was = copy( button );
	button.setAttribute( 'aria-busy', true );
	if ( button !== el ) {
		button.setAttribute( 'aria-disabled', true );
		button.replaceChildren( template( 'applying' ) );
	}
	begin();
	let ran;
	soon( ( m ) => ( ran = m ) && m[ act ]( tools, el, was ), undefined, code() ).then( () => {
		if ( ran ) return end();
		plain = true;
		// A repaint meanwhile took the box away; only a form on the page is sent.
		if ( ! el.isConnected ) root.append( el );
		button.click();
	} );
}

/** A saved row's action, in place: the loader shows and the request leaves at the press. */
function saved( kind, id, keyboard = ! pointer, token = '' ) {
	const row = savedFor( id );
	// Its notice's Undo, pressed while the card waits: one request, and the copy kept is the one at rest.
	if ( row?.matches( '.is-moving' ) ) return;
	// Kept as it was, for a refusal; a repaint brings a fresher one (saved-moves.js).
	if ( row ) {
		row.spare = copy( row );
		row.classList.add( 'is-moving' );
		row.querySelectorAll( 'button' ).forEach( ( el ) => el.setAttribute( 'aria-disabled', true ) );
	}
	const button = row?.querySelector( '.mizzey-saved__cart' );
	if ( button && kind === 'cart' ) {
		button.setAttribute( 'aria-busy', true );
		button.replaceChildren( template( 'updating' ) );
	}
	// The token is an Undo's; the other routes take none and pass it by.
	// 1 is the Undo of a save: the server puts the line back in its old place.
	const body = { request: receipt(), token, undo: token === 1 };
	// The stepper after a refusal, or the no-script field a ?mizzey_fewer page printed.
	const chosen = row?.querySelector( '.mizzey-cart__qty, .mizzey-saved__amount' );
	if ( chosen ) body.quantity = +( chosen.value || chosen.textContent );
	let landed;
	change( 'saved/' + id + '/' + kind, body, ( answer ) => {
		landed?.();
		// Removed, with Undo: from the keyboard focus goes to Undo (16b); a tap moves none.
		if ( kind === 'remove' ) return notice( 'unsaved', answer.message, () => saved( 'undo', id, undefined, answer.token ), keyboard );
		// Said here, so a slow or lost file never holds the answer; the file moves the focus. Lost, the heading takes it.
		if ( kind === 'wishlist' ) notice( 'moved', answer.message );
		else status.textContent = answer.message;
		import( 'mizzey-theme/saved-room' ).then( ( m ) => m.answered( id, keyboard, row, tools, answer, token ), () => document.activeElement === document.body && focus() );
	// Refused: saved-refusal.js settles the card (the loader stays until it answers) and its sentence makes room. If it never
	// comes, the card is back as it was, with the sentence. (A row a repaint already took has no parent.)
	}, ( message, code ) => import( 'mizzey-theme/saved-refusal' ).then( ( m ) => gently( () => m.refused( kind, id, keyboard, row, tools, message, code ) ),
		() => refuse( savedFor( id, row?.replaceWith( row.spare ) ), message ) ), soon( ( all ) => ( landed = all.fly( row, root ) ) ) );
}

// What it lends to saved-room.js, saved-refusal.js and cart-code.js. (`going`: a held Checkout was pressed.)
const tools = { focus, refuse, root, savedFor, change, status, template, words };

function quantity( line, button ) {
	const key = line.dataset.key;
	const stepper = button.closest( '.mizzey-stepper' );
	const number = line.querySelector( '.mizzey-cart__qty' );
	const less = line.querySelector( '.mizzey-cart__less' );
	const old = number.textContent;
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
			// (On a line a repaint has already replaced, this shows nowhere.)
			number.hidden = false;
			number.textContent = old;
			less.disabled = old < 2;
			lineFor( key ) && refuse( lineFor( key ), message );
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
	root.addEventListener( 'input', ( { target } ) => target.name === 'coupon_code' && code().then( ( m ) => m.typed?.( target ) ) );
	root.addEventListener( 'submit', ( event ) => {
		const button = event.submitter;
		if ( ! plain && event.target.matches( '.mizzey-cart__code-form' ) ) {
			event.preventDefault();
			return coded( 'apply', event.target );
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
			remove( line, button.matches( '.mizzey-cart__move' ) ? 'move' : button.value );
		}
	} );

	// On the cart page the header's cart goes to the top of the cart, never a new load; instant under reduced motion.
	// The other language's link goes once every change asked for has its answer: that page writes the cart it read (its lines'
	// products in its own language), so asked for meanwhile it would bring a removed line back. With none on its way, the press is the browser's.
	document.addEventListener( 'click', ( event ) => {
		const link = event.target.closest( '.mizzey-header__cart, [hreflang]' );
		if ( ! link || ! root.isConnected || ! busy && link.hreflang || aside( event ) ) return;
		event.preventDefault();
		if ( went = link.hreflang ) return queue.then( () => link.click() );
		scrollTo( { top: 0, behavior: matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'instant' : 'smooth' } );
		focus();
	}, true );

	fold();
	// The motion is there before the press: once the page is idle (there are lines or saved cards), or as a
	// finger or the keyboard reaches the cart.
	root.addEventListener( 'pointerover', saves );
	root.addEventListener( 'focusin', saves );
	root.addEventListener( 'pointerover', code );
	root.addEventListener( 'focusin', code );
	// Back from the browser memory after the code went the browser's own way, or a Checkout or the other language was held or went on: the cart as it is now.
	addEventListener( 'pageshow', ( event ) => event.persisted && ( plain || went || tools.going ) && location.reload() );
	if ( root.querySelector( '.mizzey-cart__link' ) ) ( window.requestIdleCallback || setTimeout )( saves );
	// What the saved list says once on arrival (two lists joined, the 50 newest kept).
	if ( words.note ) notice( 'note', words.note );
	// Toggle does not bubble: the capture keeps the shopper's choice for the next repaint.
	root.addEventListener( 'toggle', ( event ) => {
		if ( event.target.matches?.( '.mizzey-saved' ) ) unfolded = event.target.open;
	}, true );

	root.addEventListener( 'click', ( event ) => {
		const more = event.target.closest( '.mizzey-saved__more' );
		if ( more ) return show_all( more, ! all );
		// Checkout stays Indigo while the totals wait; a press waits, then goes on once the new total is back. A code refused
		// meanwhile keeps the shopper here (cart-code.js puts `going` out).
		const checkout = event.target.closest( 'a[class*=__checkout]' );
		if ( checkout && busy && ! aside( event ) ) {
			event.preventDefault();
			const go = () => {
				if ( plain || ! tools.going ) return;
				if ( busy ) return setTimeout( go, 50 );
				// Stopped on its way (Escape, or the browser's Stop), a later press is a new one.
				tools.going = 0;
				went = 1;
				location = checkout;
			};
			if ( tools.going ) return;
			tools.going = 1;
			hold();
			go();
		}
		// A notice's Close (072 D4, F2, F3), on the page as sent and as repainted: the notice goes, its place closes as the
		// lines' own gaps do, and the heading takes the focus.
		const close = event.target.closest( '.mizzey-cart__notices .mizzey-notice__close' );
		if ( close ) {
			gently( () => {
				close.closest( '.mizzey-notice' ).remove();
				root.querySelector( '.mizzey-cart__notices:empty' )?.remove();
			} );
			return focus();
		}
		const toggle = event.target.closest( '.mizzey-cart__code-toggle' );
		if ( toggle ) {
			toggle.hidden = true;
			toggle.nextElementSibling.hidden = false;
			return focus( toggle.nextElementSibling.coupon_code );
		}
		const off = event.target.closest( 'a.mizzey-cart__code-remove' );
		if ( off && ! plain && ! aside( event ) ) {
			event.preventDefault();
			return coded( 'remove', off );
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
			card.parentElement.querySelectorAll( '.mizzey-cart__error' ).forEach( gone );
			begin();
			return 1;
		},
		failed: ( card ) => refuse( card.parentElement, words.addFailed ),
		end() {
			saving = adding = false;
			end();
		},
		fly() {},
		toast() {},
	};
	document.addEventListener( 'mizzey-cart-changed', ( event ) => {
		const page = event.detail.cart?.mizzey_page;
		if ( page && event.detail.source !== root ) {
			paint( page );
			status.textContent = saving ? words.added : words.changed;
		}
	} );
}
