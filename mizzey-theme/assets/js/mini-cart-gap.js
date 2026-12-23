/** Saved for later in the drawer (specs/076): Remove and its Undo, loaded by mini-cart.js on the first one, in no page's load. */

/**
 * The answer is in. The list changes at once, and again when the cart's answer brings the next save: each time its cards go
 * from where they are seen to their new places, one that comes in fades, and the list's height follows.
 */
export function leave() {
	const list = document.querySelector( '.mizzey-minicart__saves-list' );
	if ( matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) return;
	const places = () => new Map( [ list, ...list.children ].map( ( el ) => [ el, el.getBoundingClientRect() ] ) );
	let seen, frames = 180;
	const watch = new MutationObserver( () => {
		for ( const el of seen.keys() ) el.getAnimations().forEach( ( a ) => a.cancel() );
		places().forEach( ( to, el ) => {
			const from = seen.get( el );
			let way = { opacity: [ 0, 1 ] };
			if ( el === list ) way = { height: [ from.height + 'px', to.height + 'px' ], overflow: [ 'clip', 'clip' ] };
			else if ( from ) way = { translate: [ `0 ${ from.y - to.y }px`, '0 0' ] };
			el.animate( way, { duration: 320, easing: 'cubic-bezier(0.3, 0.1, 0.2, 1)' } );
		} );
		// The next change can come in this same frame: it goes on from where they are seen, not from where they will stand.
		seen = places();
	} );
	const look = () => {
		seen = places();
		if ( frames-- && list.offsetParent ) requestAnimationFrame( look );
		else watch.disconnect();
	};
	look();
	watch.observe( list, { childList: true } );
}
