/**
 * The Wishlist page (specs/015-wishlist, the C1-Wishlist board), answered in place.
 *
 * Move to cart (WISH-04): one request, POST mizzey/v1/wishlist/items/{id}/cart (the server checks the stock source and
 * limits the requests, CartLimits). A card with options first opens its own options sheet; the sheet's Move to cart then
 * sends the chosen variation in that same request, so nothing else in the cart is ever taken for the move. On success
 * the card's picture flies to the cart (C1-Motion-Moments 4.8) and the header is told the cart's count from the same
 * answer, with the time it lands ("mizzey-cart-changed", as a product card's add); at 800 ms the card's place holds
 * the confirmation with View cart and the count drops; the mini cart does not open. A refusal says the server's
 * reason, or the drawn "Couldn't move it", above the card's button, and nothing else changes.
 *
 * The heart (WISH-01): the heart empties, the card folds down, the cards after it glide into the gap, the count drops
 * and the notice "Removed from your wishlist" offers Undo, which saves the item again and puts the card back where it
 * was. With reduced motion the card goes at once. Once no card is left, the empty card shows.
 *
 * Mounted through the in-place navigation (navigation/README.md), so it works however the page was reached. Without
 * script the button does nothing and the card's own link still leads to the product.
 */
const SELECTOR = '[data-mizzey-wishlist]';
const RELOADED = 'mizzey-wishlist-reloaded';
// The page's one queue of cart changes (the product card's and the buy box's view.js): each answer is read before the
// next request goes, so the counts come back in the order they were made.
const inTurn = ( job ) => ( document.mizzeySaves = ( document.mizzeySaves || Promise.resolve() ).then( job, job ) );
const toasts = () => import( 'mizzey-theme/toast' ).catch( () => null );

/** The visitor's session ended under the page: reload once, so the page carries a fresh nonce. */
function reloadOnce() {
	if ( sessionStorage.getItem( RELOADED ) ) {
		return false;
	}
	sessionStorage.setItem( RELOADED, '1' );
	location.reload();
	return true;
}

/** A motion token in milliseconds (theme.json), 0 when the visitor asks for less motion. */
function ms( root, token ) {
	if ( window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		return 0;
	}
	const value = getComputedStyle( root ).getPropertyValue( `--mizzey-motion-${ token }` ).trim();
	return value.endsWith( 'ms' ) ? parseFloat( value ) : ( parseFloat( value ) || 0 ) * 1000;
}

function easing( root, name ) {
	return getComputedStyle( root ).getPropertyValue( `--mizzey-motion-easing-${ name }` ).trim() || 'ease';
}

// When the last count told lands, and the timer that takes its bump off: the header outlives this page in place.
let until = 0;
let landed = 0;

/**
 * The header told a move's count at once, to show when its picture lands (`flies` ms from now; 0 with no picture), and
 * never before the count told before it: the header holds it until then, and an older answer cannot replace it. The
 * badge wears is-landed meanwhile, so its bump is the one drawn for a move (page.css), not the card's. Returns when the
 * count lands, in ms.
 */
function tell( count, flies = 0 ) {
	const badges = document.querySelectorAll( '.mizzey-header__cart .mizzey-count' );
	const landing = Math.max( flies, until - performance.now() + 1, 0 );
	badges.forEach( ( badge ) => badge.classList.toggle( 'is-landed', landing > 0 ) );
	document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { source: 'wishlist', count: Number( count ), cart: { items_count: count }, landing } } ) );
	until = performance.now() + landing;
	clearTimeout( landed );
	landed = setTimeout( () => badges.forEach( ( badge ) => badge.classList.remove( 'is-landed' ) ), landing + ms( document.documentElement, 'duration-7' ) + ms( document.documentElement, 'duration-4' ) );
	return landing;
}

/** The chosen variation in an options sheet: the one in stock that every chosen option fits. */
export function pickVariation( picker, chosen ) {
	const keys = ( picker.attributes || [] ).map( ( a ) => a.key );
	if ( keys.some( ( key ) => ! chosen[ key ] ) ) {
		return null;
	}
	return ( picker.variations || [] ).find( ( v ) => v.in && keys.every( ( key ) => ! v.attrs || ! v.attrs[ key ] || v.attrs[ key ] === chosen[ key ] ) ) || null;
}

/** The sheet's own data (the card's context) and what the visitor chose in it. */
function sheetChoice( dialog ) {
	let picker = {};
	for ( let node = dialog; node; node = node.parentElement ) {
		const raw = node.getAttribute && node.getAttribute( 'data-wp-context' );
		if ( raw && raw.includes( '"picker"' ) ) {
			try {
				picker = JSON.parse( raw ).picker || {};
			} catch ( e ) {
				picker = {};
			}
			break;
		}
	}
	const chosen = {};
	dialog.querySelectorAll( '[role="radio"][aria-checked="true"][data-key]' ).forEach( ( option ) => {
		chosen[ option.dataset.key ] = option.dataset.value || '';
	} );
	return { variation: pickVariation( picker, chosen ), chosen };
}

/**
 * The sheet opened from Move to cart (C1-Wishlist, moved_to_cart step 1): WishlistPage.php prints it with nothing chosen,
 * its button saying Move to cart and off. After each choice the button stays off and the hint names the next option
 * until every option is chosen.
 */
function sheetState( dialog ) {
	const hint = dialog.querySelector( '.mizzey-wishlist__choose' );
	const add = dialog.querySelector( '.mizzey-card-picker__add' );
	if ( ! hint || ! add ) {
		return;
	}
	const missing = [ ...dialog.querySelectorAll( '[role="radiogroup"]' ) ].find( ( group ) => ! group.querySelector( '[aria-checked="true"]' ) );
	hint.hidden = ! missing;
	if ( missing ) {
		add.disabled = true;
		hint.textContent = ( hint.dataset.choose || '' ).replace( '%s', ( missing.getAttribute( 'aria-label' ) || '' ).toLowerCase() );
	}
}

function mount( root ) {
	const api = root.dataset.mizzeyWishlist;
	const nonce = () => root.dataset.nonce || '';
	let live = true;
	let words = [];
	try {
		words = JSON.parse( root.dataset.counts || '[]' );
	} catch ( e ) {
		words = [];
	}
	let total = Math.max( 0, words.length - 1 );

	function setTotal( next ) {
		total = Math.max( 0, next );
		const count = root.querySelector( '[data-mizzey-wishlist-count]' );
		if ( count && words[ total ] !== undefined ) {
			count.textContent = words[ total ];
		}
	}

	/**
	 * Once no card is left, the empty card shows below what is left (a moved card's confirmation stays); its title
	 * takes the focus unless `focus` is false (a move gives it to its own confirmation, or leaves it where it is).
	 */
	function cleared( focus = true ) {
		const left = root.querySelectorAll( '.mizzey-wishlist__item:not(.is-moved):not([hidden])' ).length;
		let empty = root.querySelector( ':scope > .mizzey-wishlist__empty' );
		root.classList.toggle( 'is-cleared', left === 0 );
		if ( left > 0 ) {
			empty?.remove();
			return;
		}
		if ( ! empty ) {
			const template = root.querySelector( 'template[data-mizzey-wishlist-empty]' );
			empty = template && template.content.querySelector( '.mizzey-wishlist__empty' )?.cloneNode( true );
			if ( empty ) {
				root.append( empty );
			}
		}
		if ( focus ) {
			empty?.querySelector( '.mizzey-wishlist__empty-title' )?.focus( { preventScroll: true } );
		}
	}

	function request( url, method, body ) {
		const send = () => fetch( url, {
			method,
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce(), 'X-Mizzey-Nonce': root.dataset.wishlistNonce || '' },
			body: body ? JSON.stringify( body ) : undefined,
		} );
		return send().then( ( r ) => {
			// The visitor's session began or changed after the page was made: a refusal carries the nonce to use now, and so
			// does a move to the cart, which may be what began it.
			const fresh = r.headers.get( 'X-Mizzey-Nonce' );
			root.dataset.wishlistNonce = fresh || root.dataset.wishlistNonce || '';
			return fresh && 403 === r.status ? send() : r;
		} ).then( ( r ) => {
			// A page kept by the in-place navigation (spec 071) must not show the list as it was.
			r.ok && document.dispatchEvent( new Event( 'mizzey-wishlist-changed' ) );
			return r;
		} );
	}

	/**
	 * C1-Motion-Moments 4.8 (D-45, 21 Dec): the card's picture lifts off the card at the press (0 to 200 ms, 1.06).
	 * Returns { go, settle }, or null under reduced motion, with no picture, a picture that failed to load (ui.js marks
	 * it data-failed and its well shows the no-picture tile) or no cart on the screen (then nothing lifts or flies).
	 * go(), on the server's yes: flies straight to the cart getting smaller (400 ms after the lift, landing 56 wide),
	 * gone as it lands; returns when it lands in ms. settle(), on a refusal: the picture settles back, no flight.
	 */
	function lift( item ) {
		const lifts = ms( root, 'duration-4' );
		const flies = Math.max( 0, ms( root, 'duration-8' ) - lifts );
		const well = item.querySelector( '.mizzey-card__well' );
		const img = well && well.querySelector( 'img.mizzey-card__image' );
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

	/**
	 * The card stays while its picture flies and lands (C1-Motion-Moments 4.8, frames 1 to 4); the count changes once as
	 * it lands, and 200 ms later the card's place holds the confirmation (frame 5, 800 ms). The grid does not close up
	 * and no notice comes. Focus moves to the confirmation, so the keyboard is not left on a removed button. Under
	 * reduced motion the confirmation and the count come at once.
	 */
	function moved( item, flight, count ) {
		const flies = flight ? flight.go() : 0;
		item.dataset.leaving = '1';
		const confirm = () => {
			if ( ! live || ! item.isConnected ) {
				return;
			}
			const template = root.querySelector( 'template[data-mizzey-wishlist-moved]' );
			const name = item.querySelector( '.mizzey-card__name' );
			const done = template.content.firstElementChild.cloneNode( true );
			done.querySelector( '.mizzey-wishlist__moved-name' ).textContent = name ? name.textContent.trim() : '';
			// The focus follows only when it is still on this card (or nowhere): a shopper who moved on keeps their place.
			const here = ! document.activeElement || document.body === document.activeElement || item.contains( document.activeElement );
			item.replaceChildren( done );
			item.classList.add( 'is-moved' );
			delete item.dataset.leaving;
			setTotal( total - 1 );
			if ( ! root.querySelector( '.mizzey-wishlist__item:not(.is-moved):not([hidden])' ) ) {
				cleared( false );
			}
			if ( here ) {
				done.focus( { preventScroll: true } );
			}
		};
		if ( flies ) {
			setTimeout( confirm, tell( count, flies ) + ms( root, 'duration-4' ) );
		} else {
			confirm();
			tell( count );
		}
	}

	function say( item, text ) {
		const error = item.querySelector( '.mizzey-wishlist__error' );
		if ( error ) {
			error.querySelector( 'span' ).textContent = text;
			error.hidden = false;
		}
	}

	/** One request moves the item; `chosen` is the sheet's variation and options for a card with options. */
	async function move( item, busy, choice ) {
		const button = item.querySelector( '[data-mizzey-wishlist-move]' );
		if ( ! button || busy.getAttribute( 'aria-busy' ) || item.dataset.leaving ) {
			return false;
		}
		busy.setAttribute( 'aria-busy', 'true' );
		const error = item.querySelector( '.mizzey-wishlist__error' );
		if ( error ) {
			error.hidden = true;
		}
		const flight = lift( item );
		const back = () => flight && flight.settle();
		try {
			const [ response, answer ] = await inTurn( async () => {
				const r = await request( `${ api }/${ button.dataset.mizzeyWishlistMove }/cart`, 'POST', choice ? { variation: choice.variation.id, attributes: choice.chosen } : null );
				return [ r, await r.json().catch( () => ( {} ) ) ];
			} );
			// The visitor left the page in place meanwhile: the item is in the cart all the same.
			if ( response.ok && ! live ) {
				tell( answer.count );
			}
			if ( ! live || ( ( response.status === 401 || response.status === 403 ) && reloadOnce() ) ) {
				back();
				return false;
			}
			if ( ! response.ok ) {
				back();
				// The server's own reason (out of stock, the cart's refusal, the limit), else the drawn words.
				say( item, response.status !== 500 && answer && typeof answer.message === 'string' && answer.message ? answer.message : root.dataset.failed );
				return false;
			}
			sessionStorage.removeItem( RELOADED );
			moved( item, flight, answer.count );
			return true;
		} catch ( e ) {
			back();
			if ( live ) {
				say( item, root.dataset.failed );
			}
			return false;
		} finally {
			busy.removeAttribute( 'aria-busy' );
		}
	}

	/** A card with options: its own "+" (kept out of sight) opens the options sheet; closing it returns focus. */
	function choose( button ) {
		const item = button.closest( '.mizzey-wishlist__item' );
		const add = item && item.querySelector( '.mizzey-card__add' );
		if ( ! add ) {
			return;
		}
		add.click();
		item.querySelector( 'dialog' )?.addEventListener( 'close', () => {
			if ( live && ! item.classList.contains( 'is-moved' ) && document.activeElement === document.body ) {
				button.focus( { preventScroll: true } );
			}
		}, { once: true } );
	}

	/** The sheet's Move to cart: the card's own add never runs; the wishlist moves the chosen variation itself. */
	async function moveChosen( add, dialog ) {
		const item = add.closest( '.mizzey-wishlist__item' );
		const choice = sheetChoice( dialog );
		if ( ! item || ! choice.variation ) {
			sheetState( dialog );
			return;
		}
		const pending = move( item, add, choice );
		// The sheet closes as overlays do (the card's own close), else as a plain dialog.
		await import( '@wordpress/interactivity' ).then( ( m ) => m.store( 'mizzey/ui' ).actions.closeOverlay( dialog ) ).catch( () => dialog.open && dialog.close() );
		await pending;
	}

	/** The heart's place in the board's motion: empties, folds down, the next cards glide into the gap. */
	async function remove( item ) {
		const card = item.querySelector( '.mizzey-card' );
		const button = item.querySelector( '[data-mizzey-wishlist-move]' );
		if ( ! card || ! button || item.dataset.leaving ) {
			return;
		}
		item.dataset.leaving = '1';
		const id = button.dataset.mizzeyWishlistMove;
		const list = item.parentElement;
		const empties = ms( root, 'duration-4' );
		const folds = Math.max( 0, ms( root, 'duration-7' ) - empties );
		const glides = ms( root, 'duration-6' );
		card.classList.remove( 'is-wished' );
		const answer = request( `${ api }/${ id }`, 'DELETE' ).then( ( r ) => {
			if ( ( r.status === 401 || r.status === 403 ) && reloadOnce() ) {
				return null;
			}
			return r.ok;
		} ).catch( () => false );
		if ( folds ) {
			await new Promise( ( done ) => setTimeout( done, empties ) );
			// C1-Motion-Moments 4.9: the card folds down from its top edge (200 to 450 ms).
			await item.animate( [ { opacity: 1, transform: 'none', transformOrigin: 'top' }, { opacity: 0, transform: 'scaleY(0)', transformOrigin: 'top' } ], { duration: folds, easing: easing( root, 'in' ), fill: 'forwards' } ).finished.catch( () => {} );
		}
		if ( ! live ) {
			return;
		}
		const after = [ ...list.children ].filter( ( li ) => li !== item && ! li.hidden );
		const before = new Map( after.map( ( li ) => [ li, li.getBoundingClientRect() ] ) );
		item.hidden = true;
		item.getAnimations().forEach( ( a ) => a.cancel() );
		if ( glides ) {
			after.forEach( ( li ) => {
				const was = before.get( li );
				const now = li.getBoundingClientRect();
				if ( was.left !== now.left || was.top !== now.top ) {
					li.animate( [ { transform: `translate(${ was.left - now.left }px, ${ was.top - now.top }px)` }, { transform: 'none' } ], { duration: glides, easing: easing( root, 'travel' ) } );
				}
			} );
		}
		const ok = await answer;
		if ( ok === null || ! live ) {
			return;
		}
		const toast = await toasts();
		if ( ! ok ) {
			back( item, card );
			toast && toast.show( 'card', 'error' );
			return;
		}
		sessionStorage.removeItem( RELOADED );
		setTotal( total - 1 );
		const next = after.find( ( li ) => ! li.classList.contains( 'is-moved' ) );
		cleared();
		if ( next ) {
			next.querySelector( '[data-mizzey-wishlist-move], .mizzey-card__heart' )?.focus( { preventScroll: true } );
		}
		toast && toast.show( 'card', 'removed', '', () => undo( item, card, id ) );
	}

	function back( item, card ) {
		delete item.dataset.leaving;
		item.hidden = false;
		card.classList.add( 'is-wished' );
		cleared();
	}

	/** Undo: saved again, and the card back where it was. */
	async function undo( item, card, id ) {
		if ( ! live ) {
			return;
		}
		back( item, card );
		setTotal( total + 1 );
		item.querySelector( '.mizzey-card__heart' )?.focus( { preventScroll: true } );
		const ok = await request( api, 'POST', { id: Number( id ) } ).then( ( r ) => r.ok ).catch( () => false );
		if ( ! ok && live ) {
			item.hidden = true;
			setTotal( total - 1 );
			cleared();
			( await toasts() )?.show( 'card', 'error' );
		}
	}

	function onClick( event ) {
		const dialog = event.target.closest( 'dialog' );
		const add = dialog && event.target.closest( '.mizzey-card-picker__add' );
		if ( add ) {
			// Before the card's own add (capture): the move is the wishlist's one request.
			event.preventDefault();
			event.stopPropagation();
			if ( ! add.disabled ) {
				moveChosen( add, dialog );
			}
			return;
		}
		const heart = ! dialog && event.target.closest( '.mizzey-card__heart' );
		if ( heart && heart.closest( '.mizzey-wishlist__item' ) ) {
			event.preventDefault();
			event.stopPropagation();
			remove( heart.closest( '.mizzey-wishlist__item' ) );
		}
	}

	function onChoice( event ) {
		const dialog = event.target.closest( 'dialog' );
		if ( dialog && event.target.closest( '[role="radio"]' ) ) {
			sheetState( dialog );
			// The store may mark the choice after this click has passed; the state is read again once it has.
			requestAnimationFrame( () => live && sheetState( dialog ) );
			return;
		}
		const button = event.target.closest( '[data-mizzey-wishlist-move]' );
		if ( ! button || button.disabled ) {
			return;
		}
		if ( button.dataset.variable ) {
			choose( button );
		} else {
			move( button.closest( '.mizzey-wishlist__item' ), button, null );
		}
	}

	root.addEventListener( 'click', onClick, true );
	root.addEventListener( 'click', onChoice );
	return () => {
		live = false;
		root.removeEventListener( 'click', onClick, true );
		root.removeEventListener( 'click', onChoice );
	};
}

( window.inPlaceNavigation = window.inPlaceNavigation || [] ).push( ( navigation ) => navigation.register( 'wishlist-page', {
	selector: SELECTOR,
	mount( scope ) {
		const root = scope.matches && scope.matches( SELECTOR ) ? scope : scope.querySelector( SELECTOR );
		return root ? mount( root ) : undefined;
	},
} ) );
