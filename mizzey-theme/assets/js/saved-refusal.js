/** Saved for later (specs/076), loaded by cart-page.js on a refused saved action: the card back, the stepper or the sentence. */
const template = ( id ) => document.getElementById( 'mizzey-cart-' + id ).content.cloneNode( true );

/**
 * The row stays with the server's sentence; an Undo that came too late says so on its own. A move refused for its
 * quantity offers the board's stepper; one where nothing more fits (full) has nothing lower to choose, so only the
 * sentence, and from the keyboard the focus stays on Move to cart.
 */
export function refused( kind, id, keyboard, row, { focus, refuse, root, savedFor }, message, code ) {
	// The server's fresh card when a repaint brought one, else as it was before the press.
	row?.replaceWith( row.spare );
	const here = savedFor( id );
	const stepper = here?.querySelector( '.mizzey-saved__stepper' );
	if ( stepper ) listen( stepper, focus );
	if ( here && kind === 'cart' && code === 'quantity' ) return fewer( here, message, keyboard, focus );
	if ( here ) under( here, message );
	else refuse( root.querySelector( '.mizzey-saved' ), message );
	if ( here && keyboard ) focus( here.querySelector( `[value="${ kind }"]` ) );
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
		listen( stepper, focus );
		step( stepper, 0, focus );
	}
	under( row, message );
	if ( keyboard ) focus( stepper.querySelector( '.mizzey-stepper__button:not(:disabled)' ) );
}

/** Its presses. (A second press's card is a copy of the first, stepper and all, but a copy keeps no listener.) */
function listen( stepper, focus ) {
	stepper.onclick = ( event ) => {
		const button = event.target.closest( 'button:not([aria-disabled="true"])' );
		if ( button ) step( stepper, button.matches( '.mizzey-cart__less' ) ? -1 : 1, focus );
	};
}

/** The refused card's stepper: one to the saved quantity; a button that turns off hands focus to the other. */
function step( stepper, by, focus ) {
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
