/**
 * The Wishlist's Move to cart (C1-Wishlist; the account fixes, fix 8), answered in place: POST
 * mizzey/v1/wishlist/items/{id}/cart (the server checks the stock source and limits the requests, CartLimits). On success
 * the card's place holds the confirmation with View cart, the count above the grid drops and the header's cart count is
 * told ("mizzey-cart-changed"); the mini cart does not open. A refusal says the server's reason, or the drawn
 * "Couldn't move it", above the card's button, and nothing else changes. A card with options opens the card's own
 * options sheet; once that sheet has added the item to the cart, the item leaves the wishlist the same way.
 * Without script the button does nothing and the card's own link still leads to the product.
 */
const root = document.querySelector( '[data-mizzey-wishlist]' );
const RELOADED = 'mizzey-wishlist-reloaded';

/** The visitor's session ended under the page: reload once, so the page carries a fresh nonce. */
function reloadOnce() {
	if ( sessionStorage.getItem( RELOADED ) ) {
		return false;
	}
	sessionStorage.setItem( RELOADED, '1' );
	location.reload();
	return true;
}

function counts() {
	try {
		return JSON.parse( root.dataset.counts || '[]' );
	} catch ( e ) {
		return [];
	}
}

/** The card's place holds the confirmation; focus moves to it, so the keyboard is not left on a removed button. */
function moved( item ) {
	const template = root.querySelector( 'template[data-mizzey-wishlist-moved]' );
	const name = item.querySelector( '.mizzey-card__name' );
	const done = template.content.firstElementChild.cloneNode( true );
	done.querySelector( '.mizzey-wishlist__moved-name' ).textContent = name ? name.textContent.trim() : '';
	item.replaceChildren( done );
	item.classList.add( 'is-moved' );
	done.focus( { preventScroll: true } );
	const left = root.querySelectorAll( '.mizzey-wishlist__item:not(.is-moved)' ).length;
	const count = root.querySelector( '[data-mizzey-wishlist-count]' );
	const words = counts();
	const total = Math.max( 0, ( Number( root.dataset.total ) || words.length - 1 ) - 1 );
	root.dataset.total = String( total );
	if ( count && words[ total ] !== undefined ) {
		count.textContent = words[ total ];
	}
	root.classList.toggle( 'is-cleared', left === 0 );
	// No count in the detail: the header asks the server for the cart's count.
	document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { source: root } } ) );
}

function say( item, words ) {
	const error = item.querySelector( '.mizzey-wishlist__error' );
	if ( error ) {
		error.querySelector( 'span' ).textContent = words;
		error.hidden = false;
	}
}

async function move( button ) {
	const item = button.closest( '.mizzey-wishlist__item' );
	if ( ! item || button.getAttribute( 'aria-busy' ) ) {
		return;
	}
	button.setAttribute( 'aria-busy', 'true' );
	const error = item.querySelector( '.mizzey-wishlist__error' );
	if ( error ) {
		error.hidden = true;
	}
	try {
		const response = await fetch( `${ root.dataset.mizzeyWishlist }/${ button.dataset.mizzeyWishlistMove }/cart`, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': root.dataset.nonce || '' },
		} );
		const answer = await response.json().catch( () => ( {} ) );
		if ( ( response.status === 401 || response.status === 403 ) && reloadOnce() ) {
			return;
		}
		if ( ! response.ok ) {
			// The server's own reason (out of stock, the cart's refusal, the limit), else the drawn words.
			say( item, response.status !== 500 && answer && typeof answer.message === 'string' && answer.message ? answer.message : root.dataset.failed );
			return;
		}
		sessionStorage.removeItem( RELOADED );
		moved( item );
	} catch ( e ) {
		say( item, root.dataset.failed );
	} finally {
		button.removeAttribute( 'aria-busy' );
	}
}

/**
 * A card with options: its own "+" opens the options sheet (the product card's script). While that sheet is open, the
 * next cart change it makes is this item's move: the item then leaves the wishlist (DELETE) and its place says so.
 */
let choosing = null;
function choose( button ) {
	const item = button.closest( '.mizzey-wishlist__item' );
	const add = item && item.querySelector( '.mizzey-card__add' );
	if ( ! add ) {
		return;
	}
	choosing = { item, id: button.dataset.mizzeyWishlistMove, until: 0 };
	add.click();
	const dialog = item.querySelector( 'dialog' );
	dialog?.addEventListener( 'close', () => {
		// The sheet closes just before the card tells of the change; a short grace keeps the pairing.
		if ( choosing && choosing.item === item ) {
			choosing.until = performance.now() + 2000;
		}
		if ( ! item.classList.contains( 'is-moved' ) && document.activeElement === document.body ) {
			button.focus( { preventScroll: true } );
		}
	}, { once: true } );
}

document.addEventListener( 'mizzey-cart-changed', ( event ) => {
	const pending = choosing;
	if ( ! pending || ( event.detail && event.detail.source === root ) || ! ( event.detail && event.detail.cart ) ) {
		return;
	}
	if ( pending.until && performance.now() > pending.until ) {
		choosing = null;
		return;
	}
	choosing = null;
	moved( pending.item );
	fetch( `${ root.dataset.mizzeyWishlist }/${ pending.id }`, {
		method: 'DELETE',
		credentials: 'same-origin',
		headers: { 'X-WP-Nonce': root.dataset.nonce || '' },
	} ).catch( () => {} );
} );

/**
 * The sheet opened from Move to cart (C1-Wishlist, moved_to_cart step 1): WishlistPage.php prints it with nothing chosen,
 * its button saying Move to cart and off. After each choice (the card's store marks it first, on the option itself) the
 * button stays off and the hint names the next option until every option is chosen.
 */
function sheetState( dialog ) {
	const hint = dialog.querySelector( '.mizzey-wishlist__choose' );
	const add = dialog.querySelector( '.mizzey-card-picker__add' );
	if ( ! hint || ! add ) {
		return;
	}
	const missing = [ ...dialog.querySelectorAll( '[role="radiogroup"]' ) ].find( ( group ) => ! group.querySelector( '[aria-checked="true"]' ) );
	hint.hidden = ! missing;
	if ( missing ) {
		add.disabled = true;
		hint.textContent = ( hint.dataset.choose || '' ).replace( '%s', ( missing.getAttribute( 'aria-label' ) || '' ).toLowerCase() );
	}
}

if ( root ) {
	root.dataset.total = String( Math.max( 0, counts().length - 1 ) );
	root.addEventListener( 'click', ( event ) => {
		const dialog = event.target.closest( 'dialog' );
		if ( dialog && event.target.closest( '[role="radio"]' ) ) {
			sheetState( dialog );
			// The store may mark the choice after this click has passed; the state is read again once it has.
			requestAnimationFrame( () => sheetState( dialog ) );
			return;
		}
		const button = event.target.closest( '[data-mizzey-wishlist-move]' );
		if ( ! button || button.disabled ) {
			return;
		}
		if ( button.dataset.variable ) {
			choose( button );
		} else {
			move( button );
		}
	} );
}
