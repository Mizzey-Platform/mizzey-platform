/** Saved for later in the drawer (specs/076): Move to cart, loaded by mini-cart.js on the first one, in no page's load. */
const rect = ( el ) => el.getBoundingClientRect();
const TRAVEL = 'cubic-bezier(0.3, 0.1, 0.2, 1)';
// Where a first line's picture stands under the free delivery box, from the top of the empty cart's body.
const LINE = 141;

/**
 * The move is answered and the cart is being read. What the drawer shows stays, as a picture over it: the card is no longer
 * grey and is already on its way up. When the line is in, the picture fades off the new parts and the product goes on to
 * its line, so nothing stands still and nothing is blank. Reduced motion: the fade only.
 */
export function leave() {
	const drawer = document.getElementById( 'mizzey-mini-cart' );
	const body = drawer.querySelector( '.mizzey-minicart__body' );
	const list = body.querySelector( '.mizzey-minicart__list' );
	// The cart was read first and the line already stands, or the drawer was closed meanwhile.
	if ( ! drawer.open || ! list.hidden || ! body.querySelector( '.mizzey-minicart__card.is-busy' ) ) return;
	const still = matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	const old = body.cloneNode( true );
	const card = old.querySelector( '.is-busy' );
	const photo = card.querySelector( 'img:not([hidden])' );
	old.inert = true;
	// Only what shows, and no second element with the same id.
	old.querySelectorAll( '[hidden]' ).forEach( ( el ) => el.remove() );
	old.querySelectorAll( '[id]' ).forEach( ( el ) => el.removeAttribute( 'id' ) );
	old.classList.add( 'mizzey-minicart__old' );
	old.style.cssText = `left:${ body.offsetLeft }px;top:${ body.offsetTop }px;width:${ body.offsetWidth }px;height:${ body.offsetHeight }px`;
	body.after( old );
	old.scrollTop = body.scrollTop;
	card.classList.replace( 'is-busy', 'is-going' );
	const box = drawer.querySelector( '.mizzey-minicart__delivery' )?.style;
	const end = () => {
		watch.disconnect();
		old.remove();
		// Its motion is over by then, so the usual times change nothing on screen.
		setTimeout( () => [ 'lines-in', 'drive' ].forEach( ( name ) => box?.removeProperty( '--mizzey-minicart-' + name ) ), 2500 );
	};
	// A motion that cannot be drawn takes its picture with it: what is under it is the real drawer.
	const drawn = ( fn ) => {
		try {
			fn();
		} catch {
			end();
		}
	};
	const land = () => {
		// Closed in the last frames: nothing is measured on a drawer that is not there.
		if ( ! old.isConnected ) return;
		const to = ! still && photo && list.querySelector( '.mizzey-minicart__line img' );
		if ( to ) {
			// Its line's own rise is covered: the product goes to where the line stands.
			to.closest( 'li' ).getAnimations().forEach( ( a ) => a.finish() );
			const a = rect( photo ), b = rect( to ), at = rect( body );
			const ghost = photo.cloneNode();
			ghost.className = 'mizzey-minicart__old';
			ghost.style.cssText = `left:${ a.x - at.x + body.offsetLeft }px;top:${ a.y - at.y + body.offsetTop }px;width:${ a.width }px;height:${ a.height }px`;
			const there = () => {
				to.style.opacity = '';
				ghost.remove();
			};
			const going = ghost.animate( { transform: [ 'none', `translate(${ b.x - a.x }px, ${ b.y - a.y }px) scale(${ b.width / a.width })` ] }, { duration: 340, easing: TRAVEL, fill: 'forwards' } );
			// Hidden only once the picture is on its way.
			old.after( ghost );
			photo.style.opacity = to.style.opacity = 0;
			going.finished.then( () => to.decode() ).then( there, there );
		}
		// The old words go first and the new come after them, so two texts are never read through each other.
		for ( const part of old.children ) part.animate( { opacity: [ 1, 0 ] }, { duration: 120, fill: 'forwards' } );
		old.animate( { opacity: [ 1, 0 ] }, { duration: 180, delay: 90, fill: 'forwards' } ).onfinish = end;
	};
	const watch = new MutationObserver( () => {
		if ( list.hidden && body.querySelector( '.mizzey-minicart__error' ).hidden ) return;
		watch.disconnect();
		// Once every new part is drawn under the picture, so the line is measured where it will stand.
		requestAnimationFrame( () => requestAnimationFrame( () => drawn( land ) ) );
	} );
	drawer.addEventListener( 'close', end, { once: true } );
	drawn( () => {
		if ( ! still ) {
			for ( const part of card.children ) part.animate( { opacity: [ 0.6, 1 ] }, 200 );
			card.animate( { translate: [ '0 0', `0 ${ rect( body ).y + LINE - rect( photo || card ).y }px` ] }, { duration: 1100, easing: TRAVEL, fill: 'forwards' } );
		}
		// The free delivery box comes with its words, not after its skeleton; its track fills from there.
		box?.setProperty( '--mizzey-minicart-lines-in', '-1s' );
		box?.setProperty( '--mizzey-minicart-drive', '200ms' );
		watch.observe( body, { attributeFilter: [ 'hidden' ], subtree: true } );
	} );
}
