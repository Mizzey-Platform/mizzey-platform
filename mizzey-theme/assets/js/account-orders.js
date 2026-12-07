/* A tap on a previously keyboard-focused link must also clear its ring (069, K-5).
 * Keep focus in place, so the next Tab continues from that link. Paging stays native.
 */
document.addEventListener( 'pointerdown', ( event ) => {
	const orders = event.target instanceof Element && event.target.closest( '.mizzey-orders' );
	if ( orders ) {
		orders.dataset.mizzeyInput = 'pointer';
	}
}, { passive: true } );
document.addEventListener( 'keydown', () => {
	document.querySelectorAll( '.mizzey-orders[data-mizzey-input]' ).forEach( ( orders ) => delete orders.dataset.mizzeyInput );
} );
