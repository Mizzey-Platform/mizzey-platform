/**
 * The mini cart's behaviour (spec 066, slice 12; CART-12), on the WordPress Interactivity API and WooCommerce's Store
 * API, the cart the cart page reads.
 *
 * - The header's cart control opens it, through header.js, which imports this module on its first press (a modal dialog: showModal() moves focus in, keeps the page behind inert,
 *   closes on Escape and returns focus; the scrim closes it through the base store mizzey/ui) and asks the server for
 *   the cart; the loading rows show until the answer.
 * - A quantity change or a removal is sent to the Store API, one at a time, and the quantities wait. The number pressed
 *   shows at once (C1-Motion-Playground; stepper.js rolls it and counts while a button is held, one request at the
 *   hold's end); from 400 ms the line shows the i-dot loader. A removed line goes at the press, whatever is still with
 *   the server, so several go one after another. The totals stay, dimmed, until the last answer, and the number or
 *   the line comes back when the server refuses. Then the lines, the subtotal and the free-delivery line are
 *   the server's, and the header's count is told the server's count ("mizzey-cart-changed", as the product card does).
 * - Checkout, View cart and the saved list wait for what is still with the server, then go on; a refusal keeps the
 *   shopper here. Their waiting look, and what a page left another way still sends, are mini-cart-leave.js.
 * - Back from the back-forward cache, nothing stays busy and an open mini cart reads the cart again.
 * - Saved for later (specs/076): under an empty cart, the first two saves from mizzey/v1/saved (read only then, before
 *   the cart shows), each with the cart page's own actions on the same routes. A removal's Undo stands in the drawer
 *   for the server's five seconds; any change reads the cart again, which tells the header its count.
 * - Money is written as C1-Mini-Cart writes it ("EGP 5,200", "5,200 ج.م"): the Store API's amount in the store's
 *   currency symbol and separators, a space between symbol and number, and no decimals when they are zero.
 * - The free-delivery line reads what specs/018 puts on the cart (extensions.mizzey.free_shipping), in the board's two
 *   forms: an amount still needed, or reached. The board draws no other form, so the line shows nothing else.
 */
import { store, getContext, getElement } from '@wordpress/interactivity';
import 'mizzey-theme/stepper';

let waiting = 0;
// One request at a time, in the order of the presses: `jobs` are the changes not answered yet, `written` ends with the last
// of them and `queue` with the last read too. The lines removed whose answer is still to come stay out of sight.
let queue = Promise.resolve();
let written = queue;
const jobs = new Set();
const leaving = new Set();
/** The link pressed while changes are with the server (`jobs.going`), or none. */
const hold = ( link ) => {
	jobs.going = link;
	jobs.look?.();
};
const feel = ( detail ) => document.dispatchEvent( new CustomEvent( 'mizzey-feel', { detail } ) );
const busyAfter = () => parseFloat( getComputedStyle( document.documentElement ).getPropertyValue( '--mizzey-motion-delay-busy' ) ) || 400;

const decode = ( text ) => {
	const area = document.createElement( 'textarea' );
	area.innerHTML = String( text || '' );
	return area.value;
};

/** Minor units as the board writes money: symbol, a space, grouped digits, decimals only when not zero; in parts. */
function money( value, c ) {
	const unit = Number( c.currency_minor_unit ) || 0;
	const fixed = ( Number( value ) / Math.pow( 10, unit ) ).toFixed( unit );
	const [ whole, part ] = fixed.split( '.' );
	const grouped = whole.replace( /\B(?=(\d{3})+(?!\d))/g, c.currency_thousand_separator );
	const number = grouped + ( part && /[1-9]/.test( part ) ? c.currency_decimal_separator + part : '' );
	const prefix = String( c.currency_prefix || '' ).trim();
	const suffix = String( c.currency_suffix || '' ).trim();
	// In three parts, so the digits are set in Inter and an Arabic symbol in Tajawal, as the board sets them.
	// The space between the digits and a symbol after them is set with the digits, in Inter, as the board sets it:
	// before them in a right-to-left page (where the symbol stands to their left), after them otherwise.
	const rtl = document.documentElement.dir === 'rtl';
	// An ordinary space, kept by the digits' white-space: pre (at the start of the price's line it would collapse).
	const num = suffix ? ( rtl ? ' ' + number : number + ' ' ) : number;
	return { pre: prefix ? prefix + ' ' : '', num, suf: suffix };
}

function plural( forms, n ) {
	let category = 'other';
	try {
		category = new Intl.PluralRules( document.documentElement.lang || 'en' ).select( n );
	} catch ( e ) {
		// The default form stands.
	}
	return ( forms[ category ] || forms.other ).replace( '%d', String( n ) );
}

const { state } = store( 'mizzey/mini-cart', {
	state: {
		waiting: false,
		// The saved link's look is in the saves' stylesheet; the link waits for it.
		savesReady: false,
		fill: 0,
		deliveryShown: false,
		deliveryReached: false,
		deliveryHeld: false,
		deliveryWay: '',
		deliveryBefore: '',
		deliveryAmount: { pre: '', num: '', suf: '' },
		deliveryAfter: '',
		deliveryLabel: '',
		attention: [],
		held: false,
		// D7: the grouped notice for more than one line; a lone line says it on its line only.
		get attentionOn() {
			return state.hasLines && state.attention.length > 1;
		},
		// D8: a line that holds the order holds Checkout, which names the sentence under it. It has no address
		// then, so no press, Enter or opened address leads on; it stays in the keyboard's order, as a link.
		get checkoutHref() {
			return state.held ? null : state.checkoutUrl;
		},
		get checkoutTab() {
			return state.held && state.hasLines ? '0' : state.footTab;
		},
		get checkoutRole() {
			return state.held ? 'link' : null;
		},
		get checkoutOff() {
			return state.footOff || ( state.held ? 'true' : null );
		},
		get heldBy() {
			return state.held ? 'mizzey-mini-cart-held' : null;
		},
		addedKey: '',
		// The last line just removed, with saved items to show under the empty cart: they come with the answer.
		get loading() {
			return state.status === 'loading' || ( state.saved && state.lines.length && state.cleared );
		},
		get cleared() {
			return state.status === 'ready' && ! state.hasLines && ! state.error;
		},
		get hasLines() {
			return state.status === 'ready' && state.lines.some( ( line ) => ! line.gone );
		},
		// The box: its skeleton while the cart loads, when there is a line to expect; then only with lines and a rule.
		get deliveryOn() {
			return state.status === 'loading' ? state.deliveryHeld : state.deliveryShown && state.hasLines;
		},
		// Its way in, on a load's answer only: a later change moves the track, the van and the words alone.
		get deliveryEnter() {
			return state.hasLines && state.deliveryWay !== '';
		},
		get deliveryEnterReached() {
			return state.hasLines && state.deliveryWay === 'reached';
		},
		get empty() {
			return state.cleared && ! state.loading;
		},
		// The saves show under an empty cart only, once their list is read.
		get savesOn() {
			return state.empty && state.savedItems.length > 0;
		},
		// The link to the saved list shows whenever the cards do not: a cart with lines, or a list that could not be read.
		get savedLink() {
			return state.saved !== '' && state.savesReady && ! state.savesOn;
		},
		get savedLock() {
			return state.savedBusy ? 'true' : null;
		},
		// A product no longer sold offers Remove only (C1-Save-For-Later, item states).
		get cardWish() {
			return state.signedIn && getContext().save.wishable;
		},
		get cardBusy() {
			return getContext().save.id === state.savedBusy;
		},
		get locked() {
			return state.busyKey !== '';
		},
		get lockedAttr() {
			return state.locked ? 'true' : null;
		},
		get busy() {
			return state.loading || state.locked ? 'true' : null;
		},
		get footOff() {
			return state.hasLines ? null : 'true';
		},
		get footTab() {
			return state.hasLines ? null : '-1';
		},
		get lineBusy() {
			return getContext().line.key === state.busyKey;
		},
		// Quick Look's Added view (specs/075): the line the add just changed.
		get lineAdded() {
			return state.addedKey !== '' && getContext().line.key === state.addedKey;
		},
		get lineWaiting() {
			return state.lineBusy && state.waiting;
		},
		get lessOff() {
			const { line } = getContext();
			return ! line.editable || line.shown <= line.min;
		},
		get moreOff() {
			const { line } = getContext();
			return ! line.editable || line.state === 'over' || line.state === 'limit' || ( line.max > 0 && line.shown + line.step > line.max );
		},
		get moreLimit() {
			return state.moreOff && ! state.locked ? '1' : null;
		},
		get moreAttr() {
			return state.moreOff || state.locked ? 'true' : null;
		},
	},
	actions: {
		less() {
			change( -1 );
		},
		more() {
			change( 1 );
		},
		/** A held button let go: the server is asked once, for the number it stopped on. */
		held() {
			settle( getContext().line );
		},
		remove() {
			const { line } = getContext();
			leaving.add( line.key );
			line.gone = true;
			document.getElementById( 'mizzey-mini-cart-title' ).focus();
			send( 'cart/remove-item', { key: line.key } );
		},
		savedCart: () => act( 'cart' ),
		savedRemove: () => act( 'remove' ),
		savedWishlist: () => act( 'wishlist' ),
		savedUndo: () => write( ...state.undo ),
		savedHold: stay,
	},
} );

/**
 * Open the mini cart and ask the server for the cart. header.js imports this module on the first press of the cart
 * control (it is named in the import map, not loaded with the page) and calls this.
 */
export function openMiniCart() {
	const dialog = document.getElementById( 'mizzey-mini-cart' );
	if ( ! dialog ) {
		return false;
	}
	if ( ! dialog.open ) {
		viewed = 0;
		form( dialog );
		dialog.showModal();
	}
	load();
	return true;
}

/**
 * Quick Look's Added view (specs/075 FR-007): the same lines, count and subtotal, the added line first and marked.
 * The add's answer is the cart (its caller has it: Quick Look lends the lines only on an answer).
 */
export function showAdded( cart, key ) {
	state.addedKey = key || '';
	loadingNow = null;
	state.error = '';
	apply( cart, true );
}

/** The Added view is left: the mini cart is the header's again. */
export function leaveAdded() {
	state.addedKey = '';
}

/** A bottom sheet, or from 1024 wide the end drawer: slice 1's overlay of that kind, its motion and its drag. */
const DESKTOP = window.matchMedia( '(min-width: 1024px)' );
function form( dialog ) {
	dialog.classList.toggle( 'mizzey-overlay--sheet', ! DESKTOP.matches );
	dialog.classList.toggle( 'mizzey-overlay--drawer-end', DESKTOP.matches );
}
DESKTOP.addEventListener( 'change', () => {
	const dialog = document.getElementById( 'mizzey-mini-cart' );
	if ( dialog ) {
		form( dialog );
	}
} );

/** Whether the last cart of this visit showed the box; before the first one, what the store's shipping says. */
function boxExpected( seen ) {
	try {
		if ( undefined !== seen ) {
			sessionStorage.setItem( 'mizzeyFreeBox', seen ? '1' : '0' );
		}
		const last = sessionStorage.getItem( 'mizzeyFreeBox' );
		return null === last ? state.freeRule : '1' === last;
	} catch ( e ) {
		return state.freeRule;
	}
}

/** Whether the header counts anything in the cart. */
const anything = () => [ ...document.querySelectorAll( '.mizzey-header__cart .mizzey-count' ) ].some( ( badge ) => ! badge.hidden );

/** Show the server's cart; "entering" when it answers a load, so the box comes in. */
/** A value with no Arabic letter in it ("24 oz") keeps its own direction in an Arabic line. */
const own = ( text ) => ( document.documentElement.dir === 'rtl' && text && ! /\p{Script=Arabic}/u.test( text ) ? `\u2066${ text }\u2069` : text );

function apply( cart, entering = false ) {
	const words = state.words;
	state.status = 'ready';
	const items = cart.items || [];
	const mizzey = cart.extensions?.mizzey || {};
	// The lines that need the shopper, as the cart page knows them (072 D1 to D8): a state by line key, never a figure.
	// With what an answer not drawn had to say once (kept), said now.
	const given = mizzey.attention || {};
	const att = { ...given, cut: { ...kept.cut, ...given.cut }, was: { ...given.was } };
	const states = { ...given.lines };
	for ( const key in kept.was ) {
		if ( ! states[ key ] || states[ key ] === 'limit' ) {
			states[ key ] = 'price';
			att.was[ key ] = kept.was[ key ];
		}
	}
	kept = { cut: {}, was: {} };
	const text = ( m ) => m.pre + m.num.trim() + ( m.suf ? ' ' + m.suf : '' );
	// A cart that is empty now says so, whatever was refused before.
	if ( ! items.length ) state.error = '';
	state.lines = items.map( ( item ) => {
		const limits = item.quantity_limits || {};
		const name = decode( item.name );
		const lineState = states[ item.key ] || '';
		const price = money( item.prices.price, item.prices );
		const was = att.was[ item.key ];
		let says = words.says?.[ lineState ] || '';
		if ( lineState === 'price' ) {
			says = was ? says.replace( '%1$s', text( money( was, item.prices ) ) ).replace( '%2$s', text( price ) ) : '';
		}
		// U3: a quantity the store lowered on its own is said once, in F3's words, never with a figure.
		const cut = ! says && att.cut[ item.key ];
		return {
			state: lineState,
			cut: Boolean( cut ),
			saysState: cut ? 'cut' : lineState,
			says: cut ? words.lowered.replace( '%s', name ) : says,
			out: lineState === 'out',
			alert: lineState === 'over' || lineState === 'out' ? 'alert' : null,
			key: item.key,
			gone: leaving.has( item.key ),
			name,
			url: item.permalink || '',
			// The photo whole (any shape, as the board shows it contained): the full image and its sizes, not the
			// square-cropped thumbnail.
			image: item.images?.[ 0 ]?.src || item.images?.[ 0 ]?.thumbnail || '',
			srcset: item.images?.[ 0 ]?.srcset || '',
			option: ( item.variation || [] ).map( ( v ) => own( decode( v.value ) ) ).join( words.listSep ),
			price,
			quantity: Number( item.quantity ),
			shown: Number( item.quantity ),
			min: Number( limits.minimum ) || 1,
			max: Number( limits.maximum ) || 0,
			step: Number( limits.multiple_of ) || 1,
			editable: limits.editable !== false && ! item.sold_individually,
			removeLabel: words.remove.replace( '%s', name ),
		};
	} );
	state.attention = state.lines.filter( ( line ) => words.reasons?.[ line.state ] ).map( ( line ) => ( { key: line.key, name: line.name, url: line.url, reason: words.reasons[ line.state ] } ) );
	state.held = Boolean( att.held );
	// Quick Look's Added view lists the added line first.
	const added = state.lines.findIndex( ( line ) => line.key === state.addedKey );
	if ( added > 0 ) {
		state.lines.unshift( ...state.lines.splice( added, 1 ) );
	}
	const t = cart.totals || {};
	// D3: a line out of stock is left out of the subtotal, as the cart page leaves it out.
	const uncounted = items.filter( ( item ) => states[ item.key ] === 'out' ).reduce( ( sum, item ) => {
		const lt = item.totals || {};
		return sum + Number( lt.line_subtotal || 0 ) + ( state.incTax ? Number( lt.line_subtotal_tax || 0 ) : 0 );
	}, 0 );
	const shown = Number( t.total_items || 0 ) + ( state.incTax ? Number( t.total_items_tax || 0 ) : 0 ) - uncounted;
	state.subtotal = money( shown, t );
	state.count = plural( words.items, Number( cart.items_count ) || 0 );
	// Saved for later (specs/076): the count only, which asks nothing about stock.
	const saved = cart.extensions?.[ 'mizzey-saved' ];
	if ( saved ) {
		// An empty cart points below to the saved items and offers them all; a cart with lines keeps one entry.
		const none = ! Number( cart.items_count );
		total( saved.count, none );
		state.emptyText = none && saved.count ? words.savedBelow : words.emptyText;
		if ( ! saved.count || ! none ) {
			state.savedItems = [];
		}
		if ( saved.count && ! state.savesReady ) {
			savesLook().then( () => ( state.savesReady = 1 ) );
		}
	}

	// Free delivery: what specs/018 says the cart still needs (CART-07), nothing when it says nothing.
	const rule = mizzey.free_shipping || {};
	const unit = Number( t.currency_minor_unit ) || 0;
	let fill = -1;
	state.deliveryReached = false;
	state.deliveryBefore = '';
	state.deliveryAmount = { pre: '', num: '', suf: '' };
	state.deliveryAfter = '';
	if ( items.length && rule.free ) {
		fill = 1;
		state.deliveryReached = true;
		state.deliveryBefore = words.reached;
		state.deliveryLabel = words.reachedAlt;
	} else if ( items.length && rule.amount_needed != null ) {
		const needed = Math.round( Number( rule.amount_needed ) * Math.pow( 10, unit ) );
		// The share of the rule's minimum the cart has, as the cart page draws it (specs/072 B1).
		const least = Math.round( Number( rule.amount_minimum || 0 ) * Math.pow( 10, unit ) );
		const reached = Math.max( 0, shown - Number( t.total_discount || 0 ) - ( state.incTax ? Number( t.total_discount_tax || 0 ) : 0 ) );
		fill = least > 0 ? ( least - needed ) / least : reached / ( reached + needed );
		const [ before, after ] = words.amount.split( '%s' );
		state.deliveryBefore = before || '';
		state.deliveryAmount = money( needed, t );
		state.deliveryAfter = after || '';
	}
	state.deliveryShown = fill >= 0;
	state.fill = Math.max( 0, Math.min( 1, fill ) );
	// The track's filled part and the van on its end follow the server's figure; CSS animates the change.
	const delivery = document.querySelector( '#mizzey-mini-cart .mizzey-minicart__delivery' );
	if ( delivery ) {
		delivery.style.setProperty( '--mizzey-minicart-fill', String( state.fill ) );
		// The box's content waits for the lines' stagger (the first six).
		delivery.style.setProperty( '--mizzey-minicart-steps', String( Math.min( 5, Math.max( 0, items.length - 1 ) ) ) );
	}
	// A change answered while the box is still coming in lets it finish: cut short, its words and its track would jump.
	const coming = ! entering && state.deliveryShown && delivery && delivery.getAnimations( { subtree: true } ).some( ( a ) => /^mizzey-minicart-(fade|fill|van|pop)/.test( a.animationName ) && a.playState === 'running' );
	if ( ! coming ) state.deliveryWay = ! entering || ! state.deliveryShown ? '' : state.deliveryReached ? 'reached' : 'part';
	if ( items.length ) {
		boxExpected( state.deliveryShown );
	}
	if ( ! state.deliveryReached ) {
		state.deliveryLabel = words.percent.replace( '%d', String( Math.min( 99, Math.round( state.fill * 100 ) ) ) );
	}
}

/** The header's count follows the server's count (store mizzey/header listens, as for the product card). */
function tell( cart ) {
	document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { count: Number( cart.items_count ) || 0 } } ) );
}

async function ask( path, options = {} ) {
	// The mini cart's own reads (X-Mizzey-Mini): a lowered quantity or a changed price is said here once (U3, C9).
	const headers = { 'Content-Type': 'application/json', 'X-Mizzey-Mini': '1' };
	if ( jobs.nonce ) headers.Nonce = jobs.nonce;
	const response = await fetch( state.rest + path, { credentials: 'same-origin', cache: 'no-store', ...options, headers } );
	jobs.nonce = response.headers.get( 'Nonce' ) || jobs.nonce;
	const body = await response.json().catch( () => null );
	if ( ! response.ok || ! body ) {
		// A refusal for a conflict carries the cart the server read (and spent its one-time words on).
		throw { said: body?.message, cart: body?.data?.cart };
	}
	return body;
}

/** The attention look (072 D1 to D8, mini-cart-attention.css), in no page's load: added once; settles when loaded or failed. */
let attentionSheet = null;
function attentionLook() {
	if ( ! attentionSheet ) {
		// C8: the lines wait at most 3 s, then show; the link stays and may still arrive. Only a failed look is taken
		// out, and only if it is still this attempt, so the next cart asks again.
		const link = document.createElement( 'link' );
		let timer = 0;
		const attempt = new Promise( ( done ) => {
			link.rel = 'stylesheet';
			link.href = state.attentionStyle;
			link.id = 'mizzey-mini-cart-attention-css';
			link.onload = () => {
				clearTimeout( timer );
				done( true );
			};
			link.onerror = () => {
				clearTimeout( timer );
				link.remove();
				if ( attentionSheet === attempt ) {
					attentionSheet = null;
				}
				done( false );
			};
			document.head.appendChild( link );
			timer = setTimeout( () => done( false ), 3000 );
		} );
		attentionSheet = attempt;
	}
	return attentionSheet;
}

const attentionOf = ( cart ) => cart?.extensions?.mizzey?.attention || {};

/*
 * What the server says once (U3, C9): a quantity it lowered and a changed price, both spent when it answers. An answer
 * not drawn (a load replaced by a newer one, a refused change) keeps them for the next cart drawn.
 */
let kept = { cut: {}, was: {} };
function keep( cart ) {
	const att = attentionOf( cart );
	Object.assign( kept.cut, att.cut );
	for ( const key in att.lines ) {
		if ( att.lines[ key ] === 'price' && att.was && att.was[ key ] ) {
			kept.was[ key ] = att.was[ key ];
		}
	}
}

/** A cart with a line that needs the shopper waits for that look, so nothing shows unstyled. */
const looked = ( cart ) => {
	const att = attentionOf( cart );
	return att.held || Object.keys( { ...att.lines, ...kept.was } ).length ? attentionLook().then( () => cart ) : cart;
};

let loadingNow = null;
/** Reads the cart, after the changes on their way; the next change waits for all of it. `quiet` (after a saved action) leaves what is on screen until the answer replaces it. */
function load( quiet ) {
	state.deliveryHeld = anything() && boxExpected();
	state.deliveryWay = '';
	if ( ! quiet ) {
		state.status = 'loading';
	}
	state.error = '';
	const before = queue;
	const read = () => ask( 'cart' ).then( looked );
	const mine = ( loadingNow = jobs.size ? written.then( read ) : read() );
	return ( queue = mine
		.then( async ( cart ) => {
			// The saves are read before the cart shows, so the empty cart does not move when they arrive.
			await ( ! Number( cart.items_count ) && cart.extensions?.[ 'mizzey-saved' ]?.count && listSaves() );
			if ( mine === loadingNow ) {
				apply( cart, true );
				// The header's count is told the server's count too: an add made elsewhere may not have reached it.
				tell( cart );
			} else {
				keep( cart );
			}
		} )
		.catch( () => {
			// Only the newest load speaks: a replaced one that fails late leaves the newer answer alone.
			if ( mine === loadingNow ) {
				state.lines = [];
				state.error = state.words.error;
				state.status = 'ready';
			}
		} )
		.then( () => before ) );
}

/** One step on the number shown; sent at once, or when the hold that makes it ends. */
function change( by ) {
	const { line } = getContext();
	const next = line.shown + by * line.step;
	if ( state.busyKey || ! line.editable || next < line.min || ( line.max > 0 && next > line.max ) ) {
		return;
	}
	line.shown = next;
	if ( ! ( 'mizzeyHold' in getElement().ref.closest( '.mizzey-stepper' ).dataset ) ) {
		settle( line );
	}
}

function settle( line ) {
	if ( line.shown !== line.quantity ) {
		send( 'cart/update-item', { key: line.key, quantity: line.shown } );
	}
}

/** The lines as the server has them: the number, and a line whose removal is not (or no longer) on its way. */
const back = () => state.lines.forEach( ( line ) => {
	line.shown = line.quantity;
	line.gone = leaving.has( line.key );
} );

/** Sends one change after those before it. */
function send( path, body ) {
	const { key } = body;
	const job = { path, body };
	jobs.add( job );
	jobs.late ||= import( 'mizzey-theme/mini-cart-leave' ).then( ( late ) => late.start( jobs, leaving, state, load ) ).catch( () => {} );
	state.busyKey = key;
	state.error = '';
	clearTimeout( waiting );
	state.waiting = false;
	waiting = setTimeout( () => ( state.waiting = true ), busyAfter() );
	written = queue = queue.then( async () => {
		if ( ! jobs.has( job ) ) return;
		job.sent = 1;
		// Left, and back: what was on its way then is not this page's any more. And only a removal's own answer ends it.
		const ours = () => jobs.has( job ) && ( job.body.quantity || leaving.delete( key ), true );
		try {
			const cart = await looked( await ask( job.path, { method: 'POST', body: JSON.stringify( job.body ), keepalive: true } ) );
			if ( ! ours() ) return;
			apply( cart );
			tell( cart );
		} catch ( error ) {
			await jobs.left?.( error );
			if ( ! ours() ) return;
			keep( error.cart );
			state.error = decode( error.said || state.words.error );
			back();
			hold();
			feel( 'no' );
		}
		jobs.delete( job );
		if ( ! jobs.size ) {
			state.busyKey = '';
			const link = jobs.going;
			hold();
			// Once the answer is drawn: an empty cart, or one that holds the order, does not go on.
			setTimeout( () => link?.offsetParent && ( state.hasLines || link.matches( '.mizzey-minicart__saved' ) ) && link.click(), 60 );
		}
	} );
}

window.addEventListener( 'click', ( event ) => {
	const link = jobs.size && ! ( event.ctrlKey || event.metaKey || event.shiftKey ) && event.target.closest( '.mizzey-minicart__actions [href], .mizzey-minicart__saved' );
	if ( link ) {
		event.preventDefault();
		hold( link );
	}
}, true );

/** The first two saves, as the cart page's rows say them: the price now, the options, the server's word, no stock figure. */
async function listSaves() {
	const mine = ++reading;
	try {
		const look = savesLook();
		const response = await fetch( state.site + 'saved', { cache: 'no-store', headers: { 'X-WP-Nonce': state.restNonce, 'X-Mizzey-Mini': viewed ? '1' : 'open' } } );
		const body = await response.json();
		if ( ! response.ok ) {
			throw 0;
		}
		// One view a drawer open, counted by the first read that succeeds.
		viewed = 1;
		// Nothing shows unstyled: the saves wait for their stylesheet.
		await look;
		savedNonce = body.nonce || savedNonce;
		// An older read never replaces a newer one.
		if ( mine !== reading ) {
			return;
		}
		state.savedItems = ( body.items || [] ).slice( 0, 2 ).map( ( item ) => {
			const options = item.options.map( ( o ) => own( decode( state.words.pair.replace( '%1$s', o.label ).replace( '%2$s', () => o.value ) ) ) );
			if ( item.quantity > 1 ) {
				options.push( state.words.qty.replace( '%d', item.quantity ) );
			}
			return {
				id: item.id,
				nameId: 'mizzey-minicart-save-' + item.id,
				name: decode( item.name ),
				url: item.url || '',
				image: item.image || '',
				srcset: item.srcset || '',
				price: item.price || '',
				options: options.join( ' · ' ),
				note: item.price_note || item.label || '',
				alert: ! item.price_note && item.availability === 'unconfirmed',
				// 'no_longer_sold' and 'not_available' cannot move; only the first cannot be wished for.
				movable: ! /^no/.test( item.availability ),
				wishable: ! /^no_/.test( item.availability ),
			};
		} );
	} catch ( e ) {
		// The empty cart still says the saves are below, and See all leads to them.
		state.savedItems = [];
	}
}

/** The saves' own stylesheet (in no page's load), added once; settles when it has loaded, or failed. */
let savesSheet;
// The first read of the saves after the drawer opens is the view the analytics count (specs/076 FR-009).
let viewed = 0, reading = 0;
function savesLook() {
	if ( ! savesSheet ) {
		savesSheet = new Promise( ( done ) => {
			const link = document.createElement( 'link' );
			link.rel = 'stylesheet';
			link.href = state.savesStyle;
			link.id = 'mizzey-mini-cart-saves-css';
			link.onload = link.onerror = () => done();
			document.head.appendChild( link );
		} );
	}
	return savesSheet;
}

let savedNonce = '';
let noteTimer;

/** How many are saved, wherever the drawer says it; "See all" only where there is more than one. */
function total( count, none ) {
	state.saved = count ? ( none && count > 1 ? state.words.savedAll : state.words.saved ).replace( '%d', count ) : '';
	state.savedCount = count || '';
}

/** What the drawer says after a saved action, for 5 seconds (C1-Save-For-Later 6). */
function say( text, undo ) {
	state.note = text;
	state.said = 1;
	state.undo = undo;
	stay();
}

/** The note holds while the pointer or the focus is on it, as the page's notices do; a tap leaves :hover behind, so only where the device hovers. */
function stay() {
	clearTimeout( noteTimer );
	if ( ! document.querySelector( `.mizzey-minicart__note-box:is(${ matchMedia( '(hover: hover)' ).matches ? ':hover, ' : '' }:focus-within)` ) ) {
		noteTimer = setTimeout( () => {
			// The words stay in the box while it closes.
			state.said = 0;
		}, 5e3 );
	}
}

const act = ( kind ) => write( getContext().save.id, kind );

/** One saved action, in mini-cart-gap.js, loaded on the first one: the card pressed waits from the press on. */
function write( ...action ) {
	if ( state.savedBusy ) {
		return;
	}
	state.savedBusy = action[ 0 ];
	const refused = ( words ) => {
		state.savedBusy = 0;
		say( words || state.words.error );
		feel( 'no' );
	};
	import( 'mizzey-theme/mini-cart-gap' ).then( ( late ) => late.write( action, { state, load, total, say, refused, nonce: savedNonce } ) ).catch( () => refused() );
}

/*
 * Back to this page from the back-forward cache (the browser's Back, iOS Safari included): a request that was with
 * the server when the shopper left will not answer into this page, so nothing may stay busy; and the cart may have
 * changed elsewhere. Every busy state is cleared, and an open mini cart reads the cart again, once. (The header's own
 * count is asked again by store mizzey/header on the same event.)
 */
window.addEventListener( 'pageshow', ( event ) => {
	if ( ! event.persisted ) {
		return;
	}
	state.busyKey = '';
	state.savedBusy = 0;
	queue = written = Promise.resolve();
	jobs.clear();
	hold();
	leaving.clear();
	back();
	loadingNow = null;
	const dialog = document.getElementById( 'mizzey-mini-cart' );
	if ( dialog?.open ) {
		load();
	} else if ( state.status === 'loading' ) {
		state.status = 'idle';
	}
} );
