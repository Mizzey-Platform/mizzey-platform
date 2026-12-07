/**
 * The phone's section links (specs/069 slice 2): the rail scrolls sideways, so the current pill is brought into view
 * when the page opens, and a pill that takes the keyboard focus while partly hidden is scrolled whole into view.
 * Without script the rail still scrolls by hand.
 */
const rail = document.querySelector( '.mizzey-account-nav__links' );

/** Scroll the rail (only the rail, never the page) so the whole pill shows, with the rail's own padding. */
function reveal( pill, instant ) {
	const box = rail.getBoundingClientRect();
	const its = pill.getBoundingClientRect();
	const pad = parseFloat( getComputedStyle( rail ).scrollPaddingInlineStart ) || 0;
	const left = its.left - box.left - pad;
	const right = its.right - box.right + pad;
	const by = left < 0 ? left : Math.max( right, 0 );
	if ( by ) {
		const still = instant || matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		rail.scrollBy( { left: by, behavior: still ? 'instant' : 'smooth' } );
	}
}

if ( rail && rail.scrollWidth > rail.clientWidth ) {
	const current = rail.querySelector( '[aria-current="page"]' );
	current && reveal( current, true );
}
rail?.addEventListener( 'focusin', ( event ) => event.target.matches( 'a' ) && reveal( event.target, false ) );
