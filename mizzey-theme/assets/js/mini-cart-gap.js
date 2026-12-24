/** Saved for later in the drawer (specs/076): a card's actions, and how Remove and its Undo move; loaded by mini-cart.js on the first one, in no page's load. */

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

const receipt = () => [ ...crypto.getRandomValues( new Uint8Array( 36 ) ) ].map( ( n ) => ( n % 16 ).toString( 16 ) ).join( '' );

/**
 * One saved action on the cart page's route, its checks and limits; then the cart is read again, quietly: only the card
 * changed waits, and Undo answers from the moment it shows.
 */
export async function write( [ id, kind, token ], { state, load, total, say, refused, nonce } ) {
	// The click cannot tell a key from a tap: a tap is answered by a script's click (early-taps.js), without a pointer count.
	const keyed = document.querySelector( ':focus-visible' );
	const move = 'cart' === kind ? import( 'mizzey-theme/mini-cart-saves' ).catch( () => {} ) : { leave };
	let answer;
	try {
		const response = await fetch( state.site + 'saved/' + id + '/' + kind, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': state.restNonce, 'X-Mizzey-Nonce': nonce },
			body: JSON.stringify( { token, request: receipt() } ),
		} );
		answer = await response.json();
		if ( ! response.ok ) {
			throw 0;
		}
		const read = load( 1 );
		// The card is on its way while the cart is read, so its line arrives as it goes; a read that fails brings it back.
		// Its own catch: a picture that cannot be drawn is no refusal.
		try {
			( await move ).leave();
		} catch {}
		if ( /cart|undo/.test( kind ) ) {
			await read;
		} else {
			state.savedItems = state.savedItems.filter( ( item ) => item.id !== id );
			total( state.savedCount - 1, true );
		}
		// Plain text, as the server sends its sentences; past the 50 an Undo says what a save says.
		say( answer.note || answer.message, answer.token && [ id, 'undo', answer.token ] );
	} catch {
		// The server's sentence for a refusal; ours when nothing readable came back.
		refused( answer?.message );
	}
	state.savedBusy = 0;
	// Where the focused control has gone (once drawn), focus goes on: from the keyboard to Undo after a removal, else to
	// the next save; else to the title. Never to the page behind.
	await new Promise( ( done ) => setTimeout( done, 60 ) );
	const there = ( selector ) => [ ...document.querySelectorAll( '#mizzey-mini-cart :not([inert] *)' + selector ) ].find( ( el ) => el.offsetParent );
	if ( ! there( ':focus' ) ) {
		( keyed && ( there( '.mizzey-minicart__undo' ) || there( '.mizzey-minicart__card-cart' ) ) || document.getElementById( 'mizzey-mini-cart-title' ) ).focus( { focusVisible: keyed } );
	}
}
