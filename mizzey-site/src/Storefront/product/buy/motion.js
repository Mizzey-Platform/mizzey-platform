/**
 * Motion after a press on the product page (spec 066, slice 9), loaded by view.js on the first press (the page's script
 * budget, D-21): the photo's thumbnail flying to the header's cart after an add, the share popover's place, and the
 * page's toasts (mizzey-theme/toast).
 */
const toasts = import( 'mizzey-theme/toast' ).catch( () => null );

export const toast = ( kind, text, undo ) => toasts.then( ( m ) => m && m.show( 'buy', kind, text, undo ) );

const q = ( root, sel ) => root.querySelector( sel );

/** After the answer, on a desktop: the photo's thumbnail flies to the header's cart (C1-Product-Desktop). */
export function fly( root ) {
	const img = q( root, '.mizzey-gallery__slide.is-current img' );
	const cart = document.querySelector( '.mizzey-header__cart' );
	if ( ! img || ! cart || ! img.getClientRects().length || window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches || ! img.animate ) {
		return;
	}
	const from = img.getBoundingClientRect();
	const to = cart.getBoundingClientRect();
	const ghost = img.cloneNode();
	ghost.removeAttribute( 'srcset' );
	ghost.className = 'mizzey-buy-fly';
	ghost.alt = '';
	// Over an open window (Quick Look), it must be in it.
	( root.closest( 'dialog[open]' ) || document.body ).appendChild( ghost );
	const size = ghost.getBoundingClientRect();
	const at = ( x, y ) => `translate(${ x - size.width / 2 }px, ${ y - size.height / 2 }px)`;
	const css = getComputedStyle( ghost );
	ghost.animate( [
		{ transform: `${ at( from.x + from.width / 2, from.y + from.height / 2 ) } scale(1)`, opacity: 1 },
		{ transform: `${ at( to.x + to.width / 2, to.y + to.height / 2 ) } scale(0.3)`, opacity: 0.4 },
	], { duration: parseFloat( css.getPropertyValue( '--mizzey-buy-fly-time' ) ) || 0, easing: css.getPropertyValue( '--mizzey-buy-fly-easing' ).trim() || 'ease' } ).finished.then( () => ghost.remove(), () => ghost.remove() );
}

/** The share popover under Share, its end edge on Share's; above it when it does not fit below. */
export function placeShare( dialog, button ) {
	// The button is still giving under the press: its place is the one it has at rest, around the same centre.
	const now = button.getBoundingClientRect();
	const r = new DOMRect( now.x - ( button.offsetWidth - now.width ) / 2, now.y - ( button.offsetHeight - now.height ) / 2, button.offsetWidth, button.offsetHeight );
	const rtl = getComputedStyle( button ).direction === 'rtl';
	const panel = q( dialog, '.mizzey-share__panel' );
	const box = panel.getBoundingClientRect();
	const gap = parseFloat( getComputedStyle( panel ).paddingBlockStart ) || 0;
	const below = r.bottom + gap + box.height <= window.innerHeight;
	dialog.style.setProperty( '--mizzey-pop-block', `${ below ? r.bottom : r.top - box.height - gap * 2 }px` );
	dialog.style.setProperty( '--mizzey-pop-inline', `${ rtl ? r.x : window.innerWidth - r.x - r.width }px` );
	dialog.classList.remove( 'is-placing' );
}

/* One save at a time on the page: each reads the list the one before it wrote (a guest's list is a cookie). */
const inTurn = ( job ) => ( document.mizzeySaves = ( document.mizzeySaves || Promise.resolve() ).then( job, job ) );

/** Saves a product to the wishlist or takes it off. The nonce follows the visitor's session, which may have begun after
    the page was made: a refusal carries the one to use, and the request goes once more with it (specs/070, FR-011). */
export function saveWish( state, id, on ) {
	const send = () => fetch( on ? state.wishlistApi : `${ state.wishlistApi }/${ id }`, {
		method: on ? 'POST' : 'DELETE',
		credentials: 'same-origin',
		headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': state.restNonce, 'X-Mizzey-Nonce': state.wishNonce },
		body: on ? JSON.stringify( { id } ) : undefined,
		keepalive: true,
	} );
	return inTurn( () => send().then( ( r ) => {
		const fresh = 403 === r.status && r.headers.get( 'X-Mizzey-Nonce' );
		return fresh ? ( ( state.wishNonce = fresh ), send() ) : r;
	} ) );
}
