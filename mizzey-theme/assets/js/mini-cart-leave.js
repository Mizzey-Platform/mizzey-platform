/**
 * The mini cart while its changes are still with the server (CART-01, CART-12): the waiting look of the link that was
 * pressed, what a page left meanwhile still sends, and a product added again. Loaded by mini-cart.js with the first
 * change, in no page's load; without it a pressed link still waits, only without the look.
 *
 * Two limits, when a page is left while changes wait. The page that opens was built before their batch, so it can show
 * the older cart once. And a request already with the server that ends after the batch can bring lines back, as each
 * saves the whole cart it read (possible, not seen in the natural order).
 */

/**
 * @param {Set}      jobs    The changes not answered yet, in order: { path, body, sent }; `going` is the link that waits, `nonce` the Store API's; `look` and `left` are given to mini-cart.js here.
 * @param {Set}      leaving The lines whose removal is not answered yet.
 * @param {Object}   state   The mini cart's state.
 * @param {Function} load    Reads the cart after the changes.
 */
export function start( jobs, leaving, state, load ) {
	let was;
	/** Checkout or View cart as the cart page holds its own Checkout; when none waits, the last one gets its own look back. */
	jobs.look = () => {
		const link = jobs.going;
		if ( was?.link === link ) return;
		if ( was ) {
			was.link.replaceChildren( ...was.nodes );
			was.link.removeAttribute( 'aria-busy' );
			const off = was.link.matches( '.mizzey-minicart__checkout' ) ? state.checkoutOff : state.footOff;
			off ? was.link.setAttribute( 'aria-disabled', off ) : was.link.removeAttribute( 'aria-disabled' );
		}
		const loader = link?.matches( '.mizzey-button' ) && document.querySelector( '.mizzey-minicart__updating .mizzey-loader' );
		was = loader && { link, nodes: [ ...link.childNodes ] };
		if ( was ) {
			// The button keeps its size, so nothing beside it moves.
			link.replaceChildren( loader.cloneNode( true ) );
			link.setAttribute( 'aria-busy', 'true' );
			link.setAttribute( 'aria-disabled', 'true' );
		}
	};
	jobs.look();

	// A page that is left fails its request here just before it says so (pagehide), and that is no refusal: an error of the
	// browser's own (it has a name, a refusal has none) waits a moment to know.
	jobs.left = ( { name } ) => name && new Promise( ( done ) => setTimeout( done, 60 ) );

	// The drawer closed: its changes go on, but the shopper is not taken anywhere.
	addEventListener( 'close', () => {
		jobs.going = null;
		jobs.look();
	}, true );

	/*
	 * The page is left another way. What is already with the server goes on (keepalive); what waits behind it cannot wait
	 * for that answer any more, so all of it goes in one request, in order, the first one again with it: each of them
	 * says what the cart becomes, so twice changes nothing.
	 */
	addEventListener( 'pagehide', () => {
		const all = [ ...jobs ];
		jobs.clear();
		if ( ! all.some( ( job ) => ! job.sent ) ) return;
		const requests = all.map( ( { path, body } ) => ( { method: 'POST', path: '/wc/store/v1/' + path, headers: { Nonce: jobs.nonce }, body } ) );
		fetch( state.rest + 'batch', { method: 'POST', keepalive: true, credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( { requests } ) } ).catch( () => {} );
	} );

	/*
	 * A product added again (a product card, Quick Look) while its removal waits: only what was there before (`had`, as
	 * the first add found it) goes, so the removal becomes the number that is left, and the line shows. Once that removal
	 * is with the server, the cart is read after it.
	 */
	addEventListener( 'mizzey-cart-changed', ( { detail } ) => {
		let again = false;
		for ( const job of jobs ) {
			const { key, quantity } = job.body;
			const item = ( ! quantity || job.had ) && detail?.cart?.items?.find( ( one ) => one.key === key );
			if ( ! item ) continue;
			if ( job.sent ) {
				again = true;
				continue;
			}
			const line = state.lines.find( ( one ) => one.key === key );
			job.had ||= line?.quantity;
			const left = line && item.quantity - job.had;
			if ( ! ( left > 0 ) ) continue;
			job.path = 'cart/update-item';
			job.body = { key, quantity: left };
			leaving.delete( key );
			line.quantity = line.shown = left;
			line.gone = false;
		}
		again && load( 1 );
	}, true );
}
