/**
 * My Account > Saved for later (specs/076 slice 5, C1-Account-Saved), answered in place. The cards, the box, the notices
 * and the server's routes are the cart page's; the page asks for its own list back, never the cart (inc/cart-page.php).
 *
 * Move to cart is the Wishlist's moment (move-moment.js): the picture flies to the cart, the lid, the pill, the menu and
 * the cart's number change as it lands, and 200 ms later the card's place says "Moved to your cart" with View cart. The
 * list does not close up and no notice comes. Remove closes the card's place and offers Undo; Undo opens it again where
 * it was. A refusal is saved-refusal.js's, as on the cart page. Under reduced motion things only fade.
 *
 * Mounted through the in-place navigation (navigation/README.md). Without script every button is its form's own.
 */
const SELECTOR = '[data-mizzey-saved-page]';
const RELOADED = 'mizzey-saved-reloaded';
const page = document.documentElement.dataset;
const still = () => matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
const receipt = () => [ ...crypto.getRandomValues( new Uint8Array( 36 ) ) ].map( ( n ) => ( n % 16 ).toString( 16 ) ).join( '' );
// The page's one queue of cart changes, shared with the product cards and the Wishlist.
const inTurn = ( job ) => ( document.mizzeySaves = ( document.mizzeySaves || Promise.resolve() ).then( job, job ) );

// What was pressed last, wherever: a ring is for the keyboard only.
let pointer = false;
document.addEventListener( 'pointerdown', () => { pointer = true; page.pointer = ''; }, true );
document.addEventListener( 'keydown', () => { pointer = false; delete page.pointer; }, true );

/** The session ended or a nonce went stale: one reload brings fresh ones, never a loop. */
function reloadOnce() {
	try {
		if ( sessionStorage.getItem( RELOADED ) ) return false;
		sessionStorage.setItem( RELOADED, '1' );
	} catch {
		return false;
	}
	location.reload();
	return true;
}

function mount( root ) {
	const hold = root.querySelector( '.mizzey-account-saved__page' );
	const status = root.querySelector( '[data-cart-status]' );
	const words = JSON.parse( status.dataset.cartStatus );
	const part = ( id ) => document.getElementById( 'mizzey-cart-' + id ).content.cloneNode( true );
	const list = () => hold.querySelector( '.mizzey-saved__list' );
	const savedFor = ( id ) => hold.querySelector( `[data-saved="${ id }"]:not(.is-moved)` );
	const moment = import( 'mizzey-theme/move-moment' ).catch( () => null );
	let live = true;
	let open = false;
	// Which answer the numbers on screen are from: one that lands later never puts an older number back.
	let asked = 0;
	let shown = 0;

	const focus = ( el ) => ( el || hold.querySelector( 'h1, .mizzey-wishlist__empty-title' ) )?.focus( { preventScroll: true, focusVisible: ! pointer } );
	const lost = ( row ) => ! document.activeElement || document.activeElement === document.body || row?.contains( document.activeElement );

	function refuse( target, message ) {
		const error = part( 'error' ).firstElementChild;
		error.querySelector( 'span' ).textContent = message;
		target ? target.append( error ) : hold.prepend( error );
	}

	async function notice( kind, text, undo, keyboard ) {
		const toast = await import( 'mizzey-theme/toast' ).catch( () => 0 );
		if ( ! toast || ! live ) return;
		toast.show( 'cart', kind, text, undo, keyboard );
		if ( keyboard && undo ) focus( document.querySelector( '.mizzey-cart-toasts > :last-child a' ) );
	}

	const fade = ( rows, from ) => Promise.all( rows.map( ( row ) => row.animate( { opacity: [ from, 1 - from ] }, { duration: 200, easing: 'ease-out' } ).finished.catch( () => {} ) ) );

	/** Changes the list; what goes fades where it stood while the others glide and the box follows (320 ms). */
	async function ease( going, coming, change ) {
		const ul = list();
		if ( still() ) {
			await fade( going, 1 );
			change();
			fade( coming, 0 );
			return;
		}
		const { ms, easing } = ( await moment ) || {};
		const time = ms ? ms( root, 'duration-6' ) : 0;
		if ( ! time || ! ( going.length || coming.length ) ) return change();
		const box = ul.getBoundingClientRect();
		const was = new Map( [ ...ul.children ].map( ( row ) => [ row, row.getBoundingClientRect() ] ) );
		going.forEach( ( row ) => {
			const at = was.get( row );
			row.classList.add( 'is-leaving' );
			row.style.cssText = `display: ${ getComputedStyle( row ).display }; inset: ${ at.top - box.top }px auto auto ${ at.left - box.left }px; inline-size: ${ at.width }px; block-size: ${ at.height }px`;
		} );
		change();
		// Gone to every reader and to an Undo that comes at once: only its picture is still here, over the list.
		going.forEach( ( row ) => {
			row.removeAttribute( 'data-saved' );
			row.inert = true;
			ul.append( row );
			row.animate( { opacity: [ 1, 0 ] }, { duration: time / 2, easing: 'linear', fill: 'forwards' } ).finished.catch( () => {} ).then( () => row.remove() );
		} );
		const curve = { duration: time, easing: easing( root, 'travel' ) };
		ul.animate( { blockSize: [ `${ box.height }px`, `${ ul.getBoundingClientRect().height }px` ] }, curve );
		for ( const row of ul.children ) {
			const from = was.get( row );
			const to = row.getBoundingClientRect();
			if ( going.includes( row ) || ! to.width ) continue;
			if ( ! from?.width ) row.animate( { opacity: [ 0, 1 ] }, curve );
			else if ( from.left !== to.left || from.top !== to.top ) row.animate( { transform: [ `translate(${ from.left - to.left }px, ${ from.top - to.top }px)`, 'none' ] }, curve );
		}
	}

	/** The lid's number (none once nothing is saved), from the answer `turn`. */
	function number( fresh, turn ) {
		if ( turn < shown ) return;
		shown = turn;
		const lid = hold.querySelector( '.mizzey-saved' );
		const to = fresh.querySelector( '.mizzey-saved' );
		if ( ! lid ) return;
		lid.dataset.savedCount = to?.dataset.savedCount || '0';
		const old = lid.querySelector( '.mizzey-saved__count' );
		const now = to?.querySelector( '.mizzey-saved__count' ).cloneNode( true );
		if ( now ) old ? old.replaceWith( now ) : lid.querySelector( '.mizzey-saved__title' ).append( ' ', now );
		else old?.remove();
	}

	function unfold( more, all ) {
		open = all;
		more.setAttribute( 'aria-expanded', all );
		more.textContent = all ? more.dataset.fewer : more.dataset.all;
		list().classList.toggle( 'mizzey-saved__list--folded', ! all );
	}

	/** Show all and the line under the box, as the fresh list has them. */
	function foot( fresh ) {
		const lid = hold.querySelector( '.mizzey-saved' );
		const kept = lid.querySelector( '.mizzey-saved__kept' );
		const now = fresh.querySelector( '.mizzey-saved__more' );
		let more = lid.querySelector( '.mizzey-saved__more' );
		if ( ! now ) {
			const had = more?.contains( document.activeElement );
			more?.remove();
			list().classList.remove( 'mizzey-saved__list--folded' );
			had && focus();
		} else {
			if ( more ) Object.assign( more.dataset, { all: now.dataset.all, fewer: now.dataset.fewer } );
			else kept.before( more = now.cloneNode( true ) );
			unfold( more, open );
		}
		kept.hidden = ! fresh.querySelector( '.mizzey-saved' );
	}

	/** Nothing left to move: the empty card alone, or under the places that say what moved. */
	function nothing( fresh ) {
		const card = fresh.querySelector( '.mizzey-wishlist' );
		const had = hold.contains( document.activeElement ) && ! document.activeElement.closest( '.is-moved' );
		if ( ! hold.querySelector( '.is-moved, .is-moving, .is-flown' ) ) hold.replaceChildren( card );
		else if ( ! hold.querySelector( ':scope > .mizzey-wishlist' ) ) {
			// The page's title is still the lid.
			const title = card.querySelector( 'h1' );
			const second = document.createElement( 'h2' );
			for ( const { name, value } of title.attributes ) second.setAttribute( name, value );
			second.append( ...title.childNodes );
			title.replaceWith( second );
			hold.append( card );
		}
		card.isConnected && still() && fade( [ card ], 0 );
		had && focus();
	}

	/**
	 * The list as the server has it now, whatever changed it: rows gone close up, rows new or back open in the server's
	 * order, a changed one is drawn again. A place that says what moved stays, and so does a card still waiting.
	 */
	async function sync( state, turn, held = null ) {
		words.cartNonce = state.nonce;
		const fresh = document.createElement( 'template' );
		fresh.innerHTML = state.html;
		const content = fresh.content;
		const wanted = [ ...content.querySelectorAll( '[data-saved]' ) ];
		const ul = list();
		if ( ! ul ) {
			shown = turn;
			if ( wanted.length ) hold.replaceChildren( content );
			return;
		}
		const busy = '.is-moved, .is-flown, .is-moving';
		const rows = [ ...ul.children ].filter( ( row ) => row !== held && row.dataset.saved && ! row.matches( busy ) );
		const ids = wanted.map( ( row ) => row.dataset.saved );
		const going = rows.filter( ( row ) => ! ids.includes( row.dataset.saved ) );
		const coming = wanted.filter( ( row ) => ! savedFor( row.dataset.saved ) );
		held || number( content, turn );
		const left = wanted.length || hold.querySelector( busy ) || held;
		if ( ! left ) {
			// The last one: its card fades, then the empty card is here.
			await fade( going, 1 );
			return nothing( content );
		}
		hold.querySelector( ':scope > .mizzey-wishlist' )?.remove();
		await ease( going, coming, () => {
			going.forEach( ( row ) => row.remove() );
			let after = null;
			for ( const row of wanted.reverse() ) {
				const here = savedFor( row.dataset.saved );
				if ( ! here ) ul.insertBefore( row, after );
				else if ( ! here.matches( busy ) && ! here.contains( document.activeElement ) && ( here.dataset.quantity !== row.dataset.quantity || ( ! here.querySelector( '.mizzey-cart__error' ) && here.textContent.trim() !== row.textContent.trim() ) ) ) here.replaceWith( row );
				after = here?.isConnected ? here : row;
			}
			foot( content );
		} );
		if ( ! wanted.length && ! held ) nothing( content );
	}

	/** The card's place once its picture has landed: what moved, and View cart. */
	function moved( row, fresh ) {
		if ( ! live || ! row.isConnected ) return;
		const place = root.querySelector( 'template[data-mizzey-saved-moved]' ).content.firstElementChild.cloneNode( true );
		place.querySelector( '.mizzey-wishlist__moved-name' ).textContent = row.querySelector( '.mizzey-saved__name' ).textContent.trim();
		// The focus follows only from this card (or from nowhere): a shopper who moved on keeps their place.
		const here = lost( row );
		row.classList.remove( 'is-moving', 'is-flown' );
		row.classList.add( 'is-moved' );
		row.replaceChildren( place );
		still() && fade( [ place ], 0 );
		here && focus( place );
		savedLeft() || nothing( fresh );
	}

	const savedLeft = () => [ ...hold.querySelectorAll( '[data-saved]' ) ].some( ( row ) => ! row.matches( '.is-moved' ) );

	/** One request on the cart page's route, in its turn; what it answers carries this page's list. */
	async function write( path, body ) {
		const response = await fetch( words.site + path, {
			method: 'POST', credentials: 'same-origin', keepalive: true, body: JSON.stringify( body ),
			headers: { 'Content-Type': 'application/json', 'X-Mizzey-Cart': 'account', 'X-WP-Nonce': words.restNonce, 'X-Mizzey-Nonce': words.cartNonce },
		} );
		const answer = await response.json().catch( () => 0 );
		if ( ! response.ok || ! answer.mizzey_page ) throw { status: response.status, code: answer.code, said: response.status < 500 && answer.message };
		return answer;
	}

	/** The saved list as the server has it now. */
	async function read() {
		try {
			const response = await fetch( words.site + 'saved', { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Mizzey-Cart': 'account', 'X-Mizzey-Mini': '1', 'X-WP-Nonce': words.restNonce } } );
			return response.ok && ( await response.json() ).mizzey_page;
		} catch {}
	}

	/** The header, the menu, the pill and the mini cart, told once: now, or as the picture lands. */
	const told = ( tools, answer, flies = 0 ) => {
		const state = answer.mizzey_page;
		const cart = 'items_count' in answer ? answer : { items_count: state.count, items: state.items, extensions: { 'mizzey-saved': { count: state.saved || 0 } } };
		document.dispatchEvent( new CustomEvent( 'mizzey-wished', { detail: state.wished } ) );
		if ( tools ) return tools.tell( state.count, flies, { source: 'account-saved', cart } );
		document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { source: 'account-saved', count: state.count, cart } } ) );
		return 0;
	};

	/** A card's action: the loader shows at the press, the request goes in its turn. */
	async function act( kind, id, keyboard = ! pointer, token = '' ) {
		let row = savedFor( id );
		if ( row?.matches( '.is-moving, .is-flown' ) ) return;
		const body = { request: receipt(), token, undo: false };
		const chosen = row?.querySelector( '.mizzey-cart__qty, .mizzey-saved__amount' );
		if ( chosen ) body.quantity = +( chosen.value || chosen.textContent );
		const tools = await Promise.race( [ moment, new Promise( ( done ) => setTimeout( done, 1000, null ) ) ] );
		if ( ! live || row?.matches( '.is-moving, .is-flown' ) ) return;
		let flight = 0;
		if ( row ) {
			row.spare = row.cloneNode( true );
			// The press is over by the time a refusal puts the copy back, and only the original is let go (header.js).
			row.spare.querySelectorAll( '.is-pressed' ).forEach( ( el ) => el.classList.remove( 'is-pressed' ) );
			row.classList.add( 'is-moving' );
			row.querySelectorAll( 'button' ).forEach( ( el ) => el.setAttribute( 'aria-disabled', true ) );
			if ( kind === 'cart' ) {
				const button = row.querySelector( '.mizzey-saved__cart' );
				button.setAttribute( 'aria-busy', true );
				button.replaceChildren( part( 'updating' ) );
				flight = tools?.lift( root, row.querySelector( '.mizzey-saved__tile' ), row.querySelector( 'img.mizzey-saved__image' ) );
			}
		}
		await inTurn( async () => {
			const turn = ++asked;
			let answer;
			try {
				answer = await write( 'saved/' + id + '/' + kind, body );
			} catch ( failed ) {
				flight && flight.settle();
				if ( ! live || ( /^40[13]$/.test( failed.status ) && reloadOnce() ) ) return;
				if ( failed.status === 404 && row ) {
					// Gone already (another tab, another device): the list as it is, with the sentence over it.
					const now = await read();
					if ( now && live ) {
						row.classList.remove( 'is-moving' );
						await sync( now, turn );
						row = savedFor( id ) === row ? row : null;
					}
				}
				const message = failed.said || words.failed;
				const lend = { focus, root: hold, savedFor, refuse: ( target, text ) => refuse( target, text ) };
				return import( 'mizzey-theme/saved-refusal' ).then( ( m ) => m.refused( kind, id, keyboard, row, lend, message, failed.code ), () => {
					row?.replaceWith( row.spare );
					refuse( savedFor( id ) || hold.querySelector( '.mizzey-saved' ), message );
				} );
			}
			try {
				sessionStorage.removeItem( RELOADED );
			} catch {}
			if ( ! live ) return told( tools, answer );
			const state = answer.mizzey_page;
			if ( kind === 'cart' ) return landed( tools, answer, state, turn, id, keyboard, row, flight );
			const near = ( row?.nextElementSibling ?? row?.previousElementSibling )?.dataset.saved;
			row?.classList.remove( 'is-moving' );
			told( tools, answer );
			if ( kind === 'wishlist' ) document.dispatchEvent( new Event( 'mizzey-wishlist-changed' ) );
			const free = lost( row );
			await sync( state, turn );
			if ( answer.note ) notice( 'note', answer.note );
			if ( kind === 'undo' ) {
				status.textContent = answer.message || '';
				if ( keyboard ) focus( savedFor( id )?.querySelector( ':is(a, button):not([tabindex])' ) );
				return;
			}
			if ( kind === 'remove' ) notice( 'unsaved', answer.message, () => act( 'undo', id, undefined, answer.token ), keyboard );
			else notice( 'moved', answer.message );
			if ( free && ! ( kind === 'remove' && keyboard ) ) focus( savedFor( near )?.querySelector( '.mizzey-saved__cart, .mizzey-saved__remove' ) );
		} );
	}

	/** The server moved it. All of it: the flight, the numbers, then the place. Part of it: the card is what is left. */
	async function landed( tools, answer, state, turn, id, keyboard, row, flight ) {
		const flies = flight ? flight.go() : 0;
		const fresh = document.createElement( 'template' );
		fresh.innerHTML = state.html;
		const rest = fresh.content.querySelector( `[data-saved="${ id }"]` );
		const lands = told( tools, answer, flies );
		if ( answer.note ) notice( 'note', answer.note );
		if ( rest ) {
			const free = lost( row );
			row.replaceWith( rest );
			status.textContent = answer.message || '';
			free && focus( rest.querySelector( '.mizzey-saved__cart' ) );
			return sync( state, turn );
		}
		row.classList.add( 'is-flown' );
		const done = () => moved( row, fresh.content );
		if ( lands ) {
			setTimeout( () => live && number( fresh.content, turn ), lands );
			setTimeout( done, lands + tools.ms( root, 'duration-4' ) );
		} else {
			number( fresh.content, turn );
			done();
		}
		await sync( state, turn, row );
	}

	function submitted( event ) {
		const button = event.submitter;
		if ( ! button || ! event.target.matches( '.mizzey-saved__form' ) ) return;
		event.preventDefault();
		if ( button.closest( '.is-moving, .is-flown' ) ) return;
		hold.querySelectorAll( '.mizzey-cart__error' ).forEach( ( error ) => error.remove() );
		act( button.value, button.closest( '[data-saved]' ).dataset.saved );
	}

	function clicked( event ) {
		const more = event.target.closest( '.mizzey-saved__more' );
		more && unfold( more, ! open );
	}

	// The mini cart over this page changed the cart or the list: the list is read again, once for a run of changes.
	let soon;
	function changed( event ) {
		if ( event.detail?.source === 'account-saved' ) return;
		clearTimeout( soon );
		soon = setTimeout( () => inTurn( async () => {
			const turn = ++asked;
			const state = live && await read();
			state && live && await sync( state, turn );
		} ), 150 );
	}

	root.addEventListener( 'submit', submitted );
	root.addEventListener( 'click', clicked );
	document.addEventListener( 'mizzey-cart-changed', changed );
	// What the list says once on arrival (two lists joined, the 50 newest kept).
	if ( words.note ) notice( 'note', words.note );
	return () => {
		live = false;
		clearTimeout( soon );
		root.removeEventListener( 'submit', submitted );
		root.removeEventListener( 'click', clicked );
		document.removeEventListener( 'mizzey-cart-changed', changed );
	};
}

( window.inPlaceNavigation = window.inPlaceNavigation || [] ).push( ( navigation ) => navigation.register( 'account-saved', {
	selector: SELECTOR,
	mount( scope ) {
		const root = scope.matches && scope.matches( SELECTOR ) ? scope : scope.querySelector( SELECTOR );
		return root ? mount( root ) : undefined;
	},
} ) );
