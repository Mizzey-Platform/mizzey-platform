/**
 * The cart's discount code (072, C1 to C4). cart-page.js opens the field, asks for this file as the code box is reached,
 * and at a press holds the cart and puts the button in its waiting look (`was` is the button before it). `cart` is what
 * cart-page.js lends. Without this file a press goes the page's own way, as with no script.
 */

/**
 * The field in the state the server would draw, refused with its sentence, the shopper's code still in it. A Checkout
 * pressed meanwhile does not go on: it is at rest again, and the shopper is at the code.
 */
function refused( cart, code, message ) {
	const { root, template, focus } = cart;
	cart.going = 0;
	for ( const el of root.querySelectorAll( 'a[aria-busy]' ) ) if ( el.was ) {
		el.replaceChildren( ...el.was );
		el.removeAttribute( 'aria-busy' );
		el.removeAttribute( 'aria-disabled' );
	}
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
export function apply( cart, form, was ) {
	const { root, status, words, change, focus } = cart;
	const code = form.coupon_code.value.trim();
	const button = form.querySelector( '.mizzey-cart__code-apply' );
	if ( ! code ) {
		button.replaceWith( was );
		status.textContent = words.enterCode;
		return refused( cart, '', words.enterCode );
	}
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
	}, ( message ) => {
		// The box as it is now: the answer's repaint may have brought a new one.
		link.removeAttribute( 'aria-busy' );
		refuse( root.querySelector( '.mizzey-cart__code' ), message );
	} );
}

/** The code's sentence goes as soon as the shopper types again; the field is back at rest. */
export function typed( input ) {
	if ( ! input.matches( '[aria-invalid="true"]' ) ) return;
	const box = input.closest( '.mizzey-field' );
	box.classList.remove( 'is-error', 'mizzey-field--status' );
	box.querySelector( '.mizzey-field__status' )?.remove();
	input.removeAttribute( 'aria-invalid' );
	document.getElementById( input.getAttribute( 'aria-describedby' ) )?.replaceChildren();
}
