/**
 * The cart's discount code (072, C1 to C4), once the field is open: cart-page.js opens it and asks for this file at the
 * same press. `cart` is what cart-page.js lends. Without this file a press goes the page's own way, as with no script.
 */

/** The field in the state the server would draw, refused with its sentence, the shopper's code still in it. */
function refused( { root, template, focus }, code, message ) {
	const form = root.querySelector( '.mizzey-cart__code-form' );
	if ( ! form ) return;
	const toggle = root.querySelector( '.mizzey-cart__code-toggle' );
	if ( toggle ) toggle.hidden = true;
	form.hidden = false;
	const field = template( 'code-refused' ).firstElementChild;
	field.querySelector( '.mizzey-field__message-text' ).textContent = message;
	form.querySelector( '.mizzey-cart__code-field' ).replaceWith( field );
	if ( code ) form.coupon_code.value = code;
	focus( form.coupon_code );
}

const total = ( root ) => ' ' + root.querySelector( '.mizzey-cart__sum--total' ).innerText;

/** C2 to C4: the code answers in place; the old totals stay until the new ones are back. */
export function apply( cart, form ) {
	const { root, status, words, change, focus, template } = cart;
	const code = form.coupon_code.value.trim();
	const button = form.querySelector( '.mizzey-cart__code-apply' );
	// While a code is checked, Apply keeps focus and ignores presses (aria-disabled, not disabled).
	if ( button.matches( '[aria-disabled]' ) ) return;
	if ( ! code ) {
		status.textContent = words.enterCode;
		return refused( cart, '', words.enterCode );
	}
	const was = button.cloneNode( true );
	button.setAttribute( 'aria-disabled', true );
	button.setAttribute( 'aria-busy', true );
	button.replaceChildren( template( 'applying' ) );
	change( 'apply-coupon', { code }, () => {
		focus( root.querySelector( '.mizzey-cart__code-chip' ) );
		status.textContent = words.applied + total( root );
	}, ( message ) => {
		button.replaceWith( was );
		refused( cart, code, message );
		status.textContent = message;
	} );
}

export function remove( { root, status, words, change, focus, refuse }, link ) {
	change( 'remove-coupon', { code: link.dataset.code }, () => {
		focus( root.querySelector( '.mizzey-cart__code-toggle' ) );
		status.textContent = words.codeRemoved + total( root );
	}, ( message ) => refuse( link.closest( '.mizzey-cart__code' ), message ) );
}

/** The code's sentence goes as soon as the shopper types again; the field is back at rest. */
export function typed( cart, input ) {
	if ( ! input.matches( '[aria-invalid="true"]' ) ) return;
	const box = input.closest( '.mizzey-field' );
	box.classList.remove( 'is-error', 'mizzey-field--status' );
	box.querySelector( '.mizzey-field__status' )?.remove();
	input.removeAttribute( 'aria-invalid' );
	document.getElementById( input.getAttribute( 'aria-describedby' ) )?.replaceChildren();
}
