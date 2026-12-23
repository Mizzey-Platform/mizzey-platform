/** Saved for later in the drawer (specs/076): Move to cart, loaded by mini-cart.js on the first one, in no page's load. */
const rect = ( el ) => el.getBoundingClientRect();
const TRAVEL = 'cubic-bezier(0.3, 0.1, 0.2, 1)';
const FADE = { opacity: [ 1, 0 ] };

/**
 * The move is answered and the cart is being read. What the drawer shows stays, as a picture over it: the card is no longer
 * grey and is already on its way up. When the line is in, the picture fades off the new parts and the product goes on to
 * its line, so nothing stands still and nothing is blank. Reduced motion: the fade only.
 */
export function leave() {
	const drawer = document.getElementById( 'mizzey-mini-cart' );
	const body = drawer.querySelector( '.mizzey-minicart__body' );
	const list = body.querySelector( '.mizzey-minicart__list' );
	const still = matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	// The cart was read first and the line already stands, or the drawer was closed meanwhile.
	if ( ! drawer.open || ! list.hidden || ! body.querySelector( '.is-busy' ) ) return;
	// A picture over the drawer, `x` and `y` from the body's corner.
	const over = ( el, x, y, width, height ) => {
		el.style.cssText = `left:${ x + body.offsetLeft }px;top:${ y + body.offsetTop }px;width:${ width }px;height:${ height }px`;
		el.classList.add( 'mizzey-minicart__old' );
		body.after( el );
		return el;
	};
	const old = over( body.cloneNode( true ), 0, 0, body.offsetWidth, body.offsetHeight );
	const card = old.querySelector( '.is-busy' );
	old.inert = true;
	// Only what shows, and no second element with the same id.
	old.querySelectorAll( '[hidden]' ).forEach( ( el ) => el.remove() );
	const photo = card.querySelector( 'img' );
	old.querySelectorAll( '[id]' ).forEach( ( el ) => el.removeAttribute( 'id' ) );
	old.scrollTop = body.scrollTop;
	card.classList.replace( 'is-busy', 'is-going' );
	// When the free delivery box's words come and its track fills.
	const times = ( ...at ) => [ 'lines-in', 'drive' ].forEach( ( name, i ) => drawer.querySelector( '.mizzey-minicart__delivery' )?.style.setProperty( '--mizzey-minicart-' + name, at[ i ] ) );
	const end = () => {
		watch.disconnect();
		old.remove();
		// Its motion is over by then, so the usual times change nothing on screen.
		setTimeout( times, 2500, '', '' );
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
		// The line's own rise and the foot's are covered: both stand as the picture fades.
		drawer.querySelectorAll( '.mizzey-minicart__line, .mizzey-minicart__foot' ).forEach( ( el ) => el.getAnimations().forEach( ( a ) => a.finish() ) );
		const to = ! still && photo && list.querySelector( '.mizzey-minicart__line img' );
		if ( to ) {
			const a = rect( photo ), b = rect( to ), at = rect( body );
			const ghost = over( photo.cloneNode(), a.x - at.x, a.y - at.y, a.width, a.height );
			const there = () => {
				to.style.opacity = '';
				ghost.remove();
			};
			const going = ghost.animate( { transform: [ 'none', `translate(${ b.x - a.x }px, ${ b.y - a.y }px) scale(${ b.width / a.width })` ] }, { duration: 340, easing: TRAVEL, fill: 'forwards' } );
			photo.style.opacity = to.style.opacity = 0;
			going.finished.then( () => to.decode() ).then( there, there );
		}
		// The old words go first and the new come after them, so two texts are never read through each other.
		for ( const part of old.children ) part.animate( FADE, { duration: 120, fill: 'forwards' } );
		old.animate( FADE, { duration: 180, delay: 90, fill: 'forwards' } ).onfinish = end;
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
			// 141: where a first line's picture stands under the free delivery box, from the top of the empty cart's body.
			card.animate( { translate: [ '0 0', `0 ${ rect( body ).y + 141 - rect( photo || card ).y }px` ] }, { duration: 1100, easing: TRAVEL, fill: 'forwards' } );
		}
		// The free delivery box comes with its words, not after its skeleton; its track fills from there.
		times( '-1s', '200ms' );
		watch.observe( body, { attributeFilter: [ 'hidden' ], subtree: true } );
	} );
}
