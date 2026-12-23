/**
 * The phone's section links (specs/069 slice 2): the rail scrolls sideways, so the current pill is brought into view
 * when the page opens, and a pill that takes the keyboard focus while partly hidden is scrolled whole into view.
 * Without script the rail still scrolls by hand. Reached in place (specs/071 FR-025) the layer puts the new page's rail
 * where the last one was scrolled to, with its current pill in view, before it is drawn (navigation/swap.js).
 */
const RAIL = '.mizzey-account-nav__links';

/** Scroll the rail (only the rail, never the page) so the whole pill shows, with the rail's own padding. */
function reveal( pill, instant ) {
	const rail = pill.closest( RAIL );
	const box = rail.getBoundingClientRect();
	const its = pill.getBoundingClientRect();
	const pad = parseFloat( getComputedStyle( rail ).scrollPaddingInlineStart ) || 0;
	const left = its.left - box.left - pad;
	const right = its.right - box.right + pad;
	const by = left < 0 ? left : Math.max( right, 0 );
	if ( Math.abs( by ) >= 1 ) {
		const still = instant || matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		rail.scrollBy( { left: by, behavior: still ? 'instant' : 'smooth' } );
	}
}

function mount() {
	const rail = document.querySelector( RAIL );
	const stop = new AbortController();
	if ( rail.scrollWidth > rail.clientWidth ) {
		const current = rail.querySelector( '[aria-current="page"]' );
		current && reveal( current, true );
	}
	// On the document: Profile's own answer in place (account.js) puts a new rail on the page.
	document.addEventListener( 'focusin', ( event ) => event.target.matches( RAIL + ' a' ) && reveal( event.target, false ), { signal: stop.signal } );
	return () => stop.abort();
}
( window.inPlaceNavigation = window.inPlaceNavigation || [] ).push( ( navigation ) => navigation.register( 'account-hub', { selector: RAIL, mount } ) );
