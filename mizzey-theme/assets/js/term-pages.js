/**
 * "Read more" on a collection or brand page (spec 066, slice 7; C1-Collection and C1-Brand, frames 3 and 4).
 *
 * The page prints the whole text. Here it is clamped to two lines only when it really runs over two at the current
 * width; then "Read more" shows. Opening it shows the whole text and gives it the focus (a ring for the keyboard only),
 * so the focus never stays on the control that goes away. Without this script the text simply stays whole.
 *
 * Register ids: SSC-05, SSC-06. See specs/066-stage-2-shop-front, slice 7.
 *
 * A page script of the in-place navigation (spec 071, FR-005): it starts on every page that has the text, whether
 * loaded in full or reached in place, and its unmount takes its window listener away when the page leaves.
 */

( window.inPlaceNavigation ||= [] ).push( ( navigation ) => navigation.register( 'term-pages', {
	selector: '.mizzey-term__more',
	mount( root ) {
		const text = root.querySelector( '.mizzey-term__text' );
		const more = root.querySelector( '.mizzey-term__more' );
		if ( ! text ) {
			return;
		}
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
		const resize = () => {
			if ( window.innerWidth !== width ) {
				width = window.innerWidth;
				fit();
			}
		};
		window.addEventListener( 'resize', resize, { passive: true } );

		if ( document.fonts && document.fonts.ready ) {
			document.fonts.ready.then( fit );
		}
		fit();
		return () => window.removeEventListener( 'resize', resize );
	},
} ) );
