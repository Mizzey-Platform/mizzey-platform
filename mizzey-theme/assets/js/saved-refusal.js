/** Saved for later (specs/076), loaded by saved-moves.js on a refused saved action: the card back, the stepper or the sentence. */
const template = ( id ) => document.getElementById( 'mizzey-cart-' + id ).content.cloneNode( true );

/**
 * The row stays with the server's sentence; an Undo that came too late says so on its own. A move refused for its
 * quantity offers the board's stepper; one where nothing more fits (full) has nothing lower to choose, so only the
 * sentence, and from the keyboard the focus stays on Move to cart.
 */
export function refused( kind, id, keyboard, row, { focus, refuse, root, savedFor }, message, code ) {
	if ( row ) settle( row );
	const here = savedFor( id );
	const cart = kind === 'cart' && here?.querySelector( '.mizzey-saved__cart' );
	if ( cart && code === 'quantity' ) return fewer( here, message, keyboard, focus );
	if ( here ) under( here, message );
	else refuse( root.querySelector( '.mizzey-saved' ), message );
	if ( cart && keyboard ) focus( cart );
}

/** The sentence under the card's links, in place of an earlier one. */
function under( row, message ) {
	const error = template( 'error' ).firstElementChild;
	error.querySelector( 'span' ).textContent = message;
	row.querySelector( '.mizzey-cart__links + .mizzey-cart__error' )?.remove();
	row.querySelector( '.mizzey-cart__links' ).after( error );
}

/** A refused move (C1-Save-For-Later 9.1.2): the card's quantity becomes the stepper, the sentence goes under its links. */
function fewer( row, message, keyboard, focus ) {
	let stepper = row.querySelector( '.mizzey-saved__stepper' );
	if ( ! stepper ) {
		stepper = template( 'saved-stepper' ).firstElementChild;
		stepper.setAttribute( 'aria-label', stepper.dataset.label.replace( '%s', row.querySelector( '.mizzey-saved__name' ).textContent ) );
		stepper.querySelector( '.mizzey-cart__qty' ).textContent = row.dataset.quantity || '1';
		const options = row.querySelector( '.mizzey-saved__options' );
		row.querySelector( '.mizzey-saved__qty' )?.remove();
		if ( options && ! options.textContent.trim() ) options.remove();
		row.querySelector( '.mizzey-saved__main' ).append( stepper );
		step( stepper, 0, focus );
	}
	under( row, message );
	if ( keyboard ) focus( stepper.querySelector( '.mizzey-stepper__button:not(:disabled)' ) );
}

/** The refused card's stepper: one to the saved quantity; a button that turns off hands focus to the other. */
export function step( stepper, by, focus ) {
	const number = stepper.querySelector( '.mizzey-cart__qty' );
	const most = Number( stepper.closest( '[data-saved]' ).dataset.quantity ) || 1;
	const to = Math.min( most, Math.max( 1, Number( number.textContent ) + by ) );
	number.textContent = String( to );
	const [ less, more ] = stepper.querySelectorAll( '.mizzey-stepper__button' );
	const had = stepper.contains( document.activeElement ) ? document.activeElement : null;
	less.disabled = to <= 1;
	more.disabled = to >= most;
	if ( had?.disabled ) focus( had === less ? more : less );
}

/** The card back from the server: its links on again, Move to cart's own words in place of the loader. */
function settle( row ) {
	row.classList.remove( 'is-moving' );
	for ( const el of row.querySelectorAll( '.mizzey-saved__cart, .mizzey-cart__link, .mizzey-saved__stepper button' ) ) el.removeAttribute( 'aria-disabled' );
	const button = row.querySelector( '.mizzey-saved__cart' );
	if ( button && 'label' in button.dataset ) {
		button.removeAttribute( 'aria-busy' );
		button.textContent = button.dataset.label;
		delete button.dataset.label;
	}
}
