/**
 * The next-step buttons on the order screen (specs/084-orders-admin-tidy, FR-004 to FR-006).
 *
 * Cancel order needs the cancellation reason before it submits (an error on the field until one is typed), then a
 * confirmation that names the order. Delivery failed asks for a confirmation too. Forward steps submit at once. Refund
 * submits nothing: it opens WooCommerce's own refund panel in the items box and scrolls to it. The server rules do not
 * depend on this script: without it, a cancellation without a reason is still refused.
 */
( function () {
	'use strict';

	// The error line under the reason field, printed empty when the page loads so the line is already there and
	// nothing below moves when it fills.
	function errorLine( field ) {
		var line = document.getElementById( 'mizzey-next-steps-reason' );
		if ( ! line ) {
			line = document.createElement( 'span' );
			line.id = 'mizzey-next-steps-reason';
			line.className = 'mizzey-next-steps-error';
			field.insertAdjacentElement( 'afterend', line );
		}
		return line;
	}

	function showError( field, text ) {
		errorLine( field ).textContent = text;
		field.parentNode.classList.add( 'form-invalid' );
		field.setAttribute( 'aria-invalid', 'true' );
		field.setAttribute( 'aria-describedby', 'mizzey-next-steps-reason' );
	}

	function clearError( field ) {
		errorLine( field ).textContent = '';
		field.parentNode.classList.remove( 'form-invalid' );
		field.removeAttribute( 'aria-invalid' );
		field.removeAttribute( 'aria-describedby' );
	}

	var reason = document.getElementById( 'mizzey_cancellation_reason' );
	if ( reason && document.querySelector( '.mizzey-next-steps button[data-mizzey-needs-reason]' ) ) {
		errorLine( reason );
		reason.addEventListener( 'input', function () {
			if ( reason.value.trim() !== '' ) {
				clearError( reason );
			}
		} );
	}

	function openRefund( event ) {
		event.preventDefault();
		var open = document.querySelector( 'button.refund-items' );
		if ( open ) {
			open.click();
		}
		var panel = document.querySelector( '.wc-order-refund-items' ) || open;
		if ( panel ) {
			panel.scrollIntoView( { block: 'center' } );
		}
		var amount = document.getElementById( 'refund_amount' );
		if ( amount ) {
			amount.focus( { preventScroll: true } );
		}
	}

	// Set once a press is let through, so a second press cannot post the form twice. The button is never disabled:
	// a disabled submitter drops its name and value from the post.
	var submitted = false;

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '.mizzey-next-steps button' ) : null;
		if ( ! button ) {
			return;
		}
		if ( button.classList.contains( 'mizzey-next-refund' ) ) {
			openRefund( event );
			return;
		}
		if ( submitted ) {
			event.preventDefault();
			return;
		}
		var needsReason = button.getAttribute( 'data-mizzey-needs-reason' );
		if ( needsReason ) {
			var field = document.getElementById( 'mizzey_cancellation_reason' );
			if ( field && field.value.trim() === '' ) {
				event.preventDefault();
				showError( field, needsReason );
				field.focus();
				return;
			}
		}
		var question = button.getAttribute( 'data-mizzey-confirm' );
		if ( question && ! window.confirm( question ) ) {
			event.preventDefault();
			return;
		}
		submitted = true;
	} );
}() );
