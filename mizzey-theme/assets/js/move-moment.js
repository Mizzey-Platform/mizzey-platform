/**
 * Move to cart's moment (C1-Motion-Moments 4.8), one for the two lists in My Account that move a product to the cart: the
 * Wishlist (wishlist-page.js) and Saved for later (account-saved.js). The picture lifts at the press, flies to the cart
 * once the server says yes, and the numbers change as it lands. The flight's look is page.css's.
 */

/** A motion token in milliseconds (theme.json), 0 when the visitor asks for less motion. */
export function ms( root, token ) {
	if ( window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		return 0;
	}
	const value = getComputedStyle( root ).getPropertyValue( `--mizzey-motion-${ token }` ).trim();
	return value.endsWith( 'ms' ) ? parseFloat( value ) : ( parseFloat( value ) || 0 ) * 1000;
}

export function easing( root, name ) {
	return getComputedStyle( root ).getPropertyValue( `--mizzey-motion-easing-${ name }` ).trim() || 'ease';
}

// When the last count told lands, and the timer that takes its bump off: the header outlives this page in place.
let until = 0;
let landed = 0;

/**
 * The header told a move's count at once, to show when its picture lands (`flies` ms from now; 0 with no picture), and
 * never before the count told before it: the header holds it until then, and an older answer cannot replace it. The
 * badge wears is-landed meanwhile, so its bump is the one drawn for a move (page.css), not the card's. Returns when the
 * count lands, in ms. `source` and `cart` are for a page whose move changes more than the cart's number.
 */
export function tell( count, flies = 0, { source = 'wishlist', cart = { items_count: count } } = {} ) {
	const badges = document.querySelectorAll( '.mizzey-header__cart .mizzey-count' );
	const landing = Math.max( flies, until - performance.now() + 1, 0 );
	badges.forEach( ( badge ) => badge.classList.toggle( 'is-landed', landing > 0 ) );
	document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { source, count: Number( count ), cart, landing } } ) );
	until = performance.now() + landing;
	clearTimeout( landed );
	landed = setTimeout( () => badges.forEach( ( badge ) => badge.classList.remove( 'is-landed' ) ), landing + ms( document.documentElement, 'duration-7' ) + ms( document.documentElement, 'duration-4' ) );
	return landing;
}

/**
 * C1-Motion-Moments 4.8 (D-45, 21 Dec): the picture `img` lifts off its tile `well` at the press (0 to 200 ms, 1.06).
 * Returns { go, settle }, or null under reduced motion, with no picture, a picture that failed to load (ui.js marks
 * it data-failed and its well shows the no-picture tile) or no cart on the screen (then nothing lifts or flies).
 * go(), on the server's yes: flies straight to the cart getting smaller (400 ms after the lift, landing 56 wide),
 * gone as it lands; returns when it lands in ms. settle(), on a refusal: the picture settles back, no flight.
 */
export function lift( root, well, img ) {
	const lifts = ms( root, 'duration-4' );
	const flies = Math.max( 0, ms( root, 'duration-8' ) - lifts );
	const cart = [ ...document.querySelectorAll( '.mizzey-header__cart' ) ].find( ( link ) => link.getClientRects().length );
	if ( ! flies || ! img || ! cart || ! ( img.currentSrc || img.src ) || img.hasAttribute( 'data-failed' ) || well.hasAttribute( 'data-failed' ) ) {
		return 0;
	}
	const from = well.getBoundingClientRect();
	const to = cart.getBoundingClientRect();
	const size = from.height;
	const picture = img.getBoundingClientRect();
	const chip = document.createElement( 'div' );
	chip.className = 'mizzey-wishlist__flight';
	chip.setAttribute( 'aria-hidden', 'true' );
	const copy = document.createElement( 'img' );
	copy.src = img.currentSrc || img.src;
	copy.alt = '';
	chip.append( copy );
	const x0 = from.left + from.width / 2;
	const y0 = from.top + from.height / 2;
	chip.style.setProperty( '--mizzey-flight-size', `${ size }px` );
	chip.style.setProperty( '--mizzey-flight-picture', `${ Math.min( picture.width, picture.height ) || size }px` );
	chip.style.setProperty( '--mizzey-flight-x', `${ x0 - size / 2 }px` );
	chip.style.setProperty( '--mizzey-flight-y', `${ y0 - size / 2 }px` );
	const style = getComputedStyle( root );
	const scale = parseFloat( style.getPropertyValue( '--mizzey-motion-scale-lift' ) ) || 1;
	const up = `translate(0px, 0px) scale(${ scale })`;
	const landing = ( parseFloat( style.getPropertyValue( '--mizzey-control-button-large' ) ) || size ) / size;
	const gone = () => chip.remove();
	document.body.append( chip );
	const pressed = performance.now();
	const rise = chip.animate( [ { transform: 'translate(0px, 0px) scale(1)' }, { transform: up } ], { duration: lifts, easing: easing( root, 'out' ), fill: 'forwards' } );
	return {
		go() {
			const wait = Math.max( 0, Math.round( lifts - ( performance.now() - pressed ) ) );
			chip.animate( [ { transform: up }, { transform: `translate(${ to.left + to.width / 2 - x0 }px, ${ to.top + to.height / 2 - y0 }px) scale(${ landing })` } ], { duration: flies, delay: wait, easing: easing( root, 'travel' ), fill: 'forwards' } ).finished.then( gone, gone );
			return wait + flies;
		},
		settle() {
			// From where the lift has got to (all the way once it has ended).
			const now = 1 + ( scale - 1 ) * ( rise.effect.getComputedTiming().progress ?? 1 );
			rise.cancel();
			chip.animate( [ { transform: `translate(0px, 0px) scale(${ now })` }, { transform: 'translate(0px, 0px) scale(1)' } ], { duration: lifts, easing: easing( root, 'out' ), fill: 'forwards' } ).finished.then( gone, gone );
		},
	};
}
