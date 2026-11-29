/**
 * "Read more" on a collection or brand page (spec 066, slice 7; C1-Collection and C1-Brand, frames 3 and 4).
 *
 * The page prints the whole text. Here it is clamped to two lines only when it really runs over two at the current
 * width; then "Read more" shows. Opening it shows the whole text and gives it the focus (a ring for the keyboard only),
 * so the focus never stays on the control that goes away. Without this script the text simply stays whole.
 *
 * Register ids: SSC-05, SSC-06. See specs/066-stage-2-shop-front, slice 7.
 */

const text = document.querySelector( '.mizzey-term__text' );
const more = document.querySelector( '.mizzey-term__more' );

if ( text && more ) {
	let opened = false;

	/** Clamp, and keep the clamp only when the text runs over its two lines. */
	const fit = () => {
		if ( opened ) {
			return;
		}
		text.classList.add( 'is-clamped' );
		const over = text.scrollHeight > text.clientHeight + 1;
		text.classList.toggle( 'is-clamped', over );
		more.hidden = ! over;
	};

	more.addEventListener( 'click', ( event ) => {
		opened = true;
		text.classList.remove( 'is-clamped' );
		more.setAttribute( 'aria-expanded', 'true' );
		more.hidden = true;
		// A press shows no ring; a key (a click with no pointer, detail 0) keeps the keyboard's ring.
		text.focus( { focusVisible: 0 === event.detail, preventScroll: true } );
	} );

	let width = window.innerWidth;
	window.addEventListener( 'resize', () => {
		if ( window.innerWidth !== width ) {
			width = window.innerWidth;
			fit();
		}
	}, { passive: true } );

	if ( document.fonts && document.fonts.ready ) {
		document.fonts.ready.then( fit );
	}
	fit();
}
