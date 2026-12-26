/**
 * Items put back in stock on the order screen (specs/093-own-stock-sheet-and-returns, FR-019 and FR-022).
 *
 * The refund panel: WooCommerce's restock row is renamed, says how many pieces can go back, and is removed when none
 * can. WooCommerce prints the items box again after each action in it, so the row is dressed again each time.
 * The returned parcel: one button asks to confirm, sends the numbers and shows the answer in place.
 * The server decides both, whatever this page shows.
 */
( function () {
	'use strict';

	function dressRefundRow() {
		var box = document.getElementById( 'restock_refunded_items' );
		var row = box ? box.closest( 'tr' ) : null;
		var says = document.querySelector( '.mizzey-put-back-refund' );
		var hint = document.getElementById( 'mizzey-put-back-hint' );
		if ( ! row ) {
			return;
		}
		if ( ! says || ! ( parseInt( says.getAttribute( 'data-total' ), 10 ) > 0 ) ) {
			if ( hint ) {
				hint.closest( 'tr' ).remove();
			}
			row.remove();
			return;
		}
		if ( ! hint ) {
			row.querySelector( 'label' ).textContent = says.getAttribute( 'data-label' ) + ':';
			hint = document.createElement( 'p' );
			hint.id = 'mizzey-put-back-hint';
			hint.className = 'description';
			// A row of its own: the total's cell is too narrow for a sentence.
			var line = document.createElement( 'tr' );
			var cell = document.createElement( 'td' );
			cell.colSpan = 2;
			cell.appendChild( hint );
			line.appendChild( cell );
			row.insertAdjacentElement( 'afterend', line );
			box.setAttribute( 'aria-describedby', hint.id );
		}
		if ( hint.textContent !== says.getAttribute( 'data-hint' ) ) {
			hint.textContent = says.getAttribute( 'data-hint' );
		}
	}

	var items = document.getElementById( 'woocommerce-order-items' );
	if ( items ) {
		dressRefundRow();
		new MutationObserver( dressRefundRow ).observe( items, { childList: true, subtree: true } );
	}

	var area = document.querySelector( '.mizzey-put-back' );
	var button = area ? area.querySelector( 'button[data-action]' ) : null;
	if ( ! button ) {
		return;
	}
	var fields = Array.prototype.slice.call( area.querySelectorAll( 'input[data-item]' ) );
	var answer = area.querySelector( '.mizzey-put-back-answer' );
	var sending = false;

	// The focus look belongs to the keyboard: after a mouse or touch press the answer shows none.
	function say( text, isError, byKeyboard ) {
		answer.setAttribute( 'role', isError ? 'alert' : 'status' );
		answer.classList.toggle( 'is-error', isError );
		answer.classList.toggle( 'is-keyboard', byKeyboard );
		answer.textContent = text;
		answer.focus();
	}

	function finished( text, html, byKeyboard ) {
		Array.prototype.slice.call( area.children ).forEach( function ( part ) {
			if ( part !== answer && part.id !== 'mizzey-put-back-title' ) {
				part.remove();
			}
		} );
		var says = document.querySelector( '.mizzey-put-back-refund' );
		if ( says && html ) {
			says.outerHTML = html;
		}
		var pointer = document.querySelector( '.mizzey-put-back-pointer' );
		if ( pointer ) {
			pointer.remove();
		}
		say( text, false, byKeyboard );
	}

	function send( byKeyboard ) {
		if ( sending ) {
			return;
		}
		answer.textContent = '';
		var wrong = fields.filter( function ( field ) {
			return ! field.checkValidity() || field.value === '';
		} )[ 0 ];
		if ( wrong ) {
			wrong.reportValidity();
			wrong.focus();
			return;
		}
		if ( fields.every( function ( field ) {
			return ! ( parseInt( field.value, 10 ) > 0 );
		} ) ) {
			say( button.getAttribute( 'data-none' ), true, byKeyboard );
			return;
		}
		if ( ! window.confirm( button.getAttribute( 'data-confirm' ) ) ) {
			return;
		}
		sending = true;
		// Not the disabled attribute, which would drop the keyboard's place on the page while the answer is awaited.
		var label = button.textContent;
		button.setAttribute( 'aria-disabled', 'true' );
		button.classList.add( 'disabled' );
		button.textContent = button.getAttribute( 'data-busy' );
		var body = new FormData();
		body.append( 'action', button.getAttribute( 'data-action' ) );
		body.append( 'order', button.getAttribute( 'data-order' ) );
		body.append( 'nonce', button.getAttribute( 'data-nonce' ) );
		fields.forEach( function ( field ) {
			body.append( 'items[' + field.getAttribute( 'data-item' ) + ']', field.value );
		} );
		window.fetch( button.getAttribute( 'data-url' ), { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				if ( result.success ) {
					finished( result.data.message, result.data.html, byKeyboard );
				} else {
					say( result.data.message, true, byKeyboard );
				}
			} )
			.catch( function () {
				say( button.getAttribute( 'data-failed' ), true, byKeyboard );
			} )
			.then( function () {
				sending = false;
				button.removeAttribute( 'aria-disabled' );
				button.classList.remove( 'disabled' );
				button.textContent = label;
			} );
	}

	button.addEventListener( 'click', function ( event ) {
		send( event.detail === 0 ); // A key press on a button is a click with no pointer count.
	} );
	fields.forEach( function ( field ) {
		field.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
				send( true );
			}
		} );
	} );
}() );
