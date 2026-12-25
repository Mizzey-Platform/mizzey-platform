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
		if ( ! row ) {
			return;
		}
		if ( ! says || ! ( parseInt( says.getAttribute( 'data-total' ), 10 ) > 0 ) ) {
			row.remove();
			return;
		}
		var hint = document.getElementById( 'mizzey-put-back-hint' );
		if ( ! hint ) {
			row.querySelector( 'label' ).textContent = says.getAttribute( 'data-label' ) + ':';
			hint = document.createElement( 'p' );
			hint.id = 'mizzey-put-back-hint';
			hint.className = 'description';
			box.insertAdjacentElement( 'afterend', hint );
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

	function say( text ) {
		answer.textContent = text;
		answer.focus();
	}

	function finished( text, html ) {
		Array.prototype.slice.call( area.children ).forEach( function ( part ) {
			if ( part !== answer && part.id !== 'mizzey-put-back-title' ) {
				part.remove();
			}
		} );
		var says = document.querySelector( '.mizzey-put-back-refund' );
		if ( says && html ) {
			says.outerHTML = html;
		}
		say( text );
	}

	function send() {
		var wrong = fields.filter( function ( field ) {
			return ! field.checkValidity() || field.value === '';
		} )[ 0 ];
		if ( wrong ) {
			wrong.reportValidity();
			wrong.focus();
			return;
		}
		if ( sending || ! window.confirm( button.getAttribute( 'data-confirm' ) ) ) {
			return;
		}
		sending = true;
		button.setAttribute( 'aria-disabled', 'true' );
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
					finished( result.data.message, result.data.html );
				} else {
					say( result.data.message );
				}
			} )
			.catch( function () {
				say( button.getAttribute( 'data-failed' ) );
			} )
			.then( function () {
				sending = false;
				button.removeAttribute( 'aria-disabled' );
			} );
	}

	button.addEventListener( 'click', send );
	fields.forEach( function ( field ) {
		field.addEventListener( 'keydown', function ( event ) {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
				send();
			}
		} );
	} );
}() );
