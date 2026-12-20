/**
 * Offers Quick Look on a product card (spec 075, sf-quick-look; D-26, a recorded gift): all of it a page loads. When
 * the mouse is on a card or the keyboard is in it, the control is put on the card's photo; on a touch screen, with no
 * hover, it is on every card's photo (AC-1). The panel's script (look.js) and stylesheet come then; the product, and
 * the product page's script and stylesheet, when the control is used or the mouse has rested on it 150 ms, once for
 * each product. The words, the icons and the addresses are MizzeySite\Storefront\ProductQuickLook's.
 */
const REST = 150;
const json = document.getElementById( 'wp-script-module-data-mizzey-site/quick-look-open' );
const data = json ? JSON.parse( json.textContent ) : null;
const touch = matchMedia( '(hover: none)' );
const root = document.documentElement;
const load = () => import( 'mizzey-site/quick-look' );

// The card the mouse is on and the one the keyboard is in; what the hand last was.
let under = null;
let within = null;
let key = false;
let style = null;
let timer = 0;

/** The stylesheet, before the first control shows; and the window's script, so the first press opens it at once. */
function dressed() {
	style = style || new Promise( ( done ) => {
		load().catch( () => {} );
		const link = document.createElement( 'link' );
		link.rel = 'stylesheet';
		link.href = data.css;
		link.onload = link.onerror = done;
		document.head.append( link );
	} );
	return style;
}

const cardOf = ( el ) => ( el instanceof Element ? el.closest( '.mizzey-card[data-product-id]:not(dialog *)' ) : null );
const control = ( card ) => card.querySelector( '.mizzey-look-open' );

function warm( card ) {
	load().then( ( m ) => m.warm( card, data ) ).catch( () => {} );
}

/** The mouse, or the keyboard, rests on the control: the product is fetched, so it is there at the press. */
function rest( card ) {
	clearTimeout( timer );
	timer = setTimeout( () => warm( card ), REST );
}

function made( card ) {
	const name = card.querySelector( '.mizzey-card__name' ).textContent.trim();
	const button = document.createElement( 'button' );
	button.type = 'button';
	button.className = 'mizzey-look-open';
	button.setAttribute( 'aria-haspopup', 'dialog' );
	button.setAttribute( 'aria-label', data.words.openOf.replace( '%s', name ) );
	button.innerHTML = data.eye;
	button.append( data.words.open );
	button.addEventListener( 'pointerenter', ( e ) => 'mouse' === e.pointerType && rest( card ) );
	button.addEventListener( 'pointerleave', () => clearTimeout( timer ) );
	button.addEventListener( 'focus', () => key && rest( card ) );
	button.addEventListener( 'blur', () => clearTimeout( timer ) );
	button.addEventListener( 'click', () => {
		clearTimeout( timer );
		load().then( ( m ) => m.open( card, data, key ) ).catch( () => card.querySelector( '.mizzey-card__name a' ).click() );
	} );
	card.querySelector( '.mizzey-card__well' ).append( button );
	return button;
}

function paint() {
	const wanted = () => ( touch.matches ? [ ...document.querySelectorAll( '.mizzey-card[data-product-id]:not(dialog *)' ) ] : [ under, within ] );
	document.querySelectorAll( '.mizzey-look-open.is-shown' ).forEach( ( b ) => b.classList.toggle( 'is-shown', wanted().includes( b.closest( '.mizzey-card' ) ) ) );
	// The page's own controls come first: none is added to a card its script has not taken yet.
	wanted().filter( ( card ) => card && 'mizzeyReady' in root.dataset ).forEach( ( card ) => dressed().then( () => {
		if ( wanted().includes( card ) ) {
			const button = control( card ) || made( card );
			// Laid out hidden first, so it fades in.
			void button.offsetWidth;
			button.classList.add( 'is-shown' );
		}
	} ) );
}

// Registered with the in-place navigation (spec 071, README.md there): the listeners serve a page with cards and end
// with it; the card the mouse was on, the keyboard's and the waiting rest are forgotten.
if ( data ) {
	document.addEventListener( 'pointerover', ( e ) => {
		const card = 'mouse' === e.pointerType ? cardOf( e.target ) : null;
		if ( card !== under ) {
			under = card;
			paint();
		}
	} );
	document.addEventListener( 'pointerdown', ( e ) => {
		key = false;
		within = null;
		under = 'mouse' === e.pointerType ? under : null;
		paint();
	}, true );
	document.addEventListener( 'keydown', ( e ) => ( key = ! ( e.metaKey || e.ctrlKey || e.altKey ) || key ), true );
	document.addEventListener( 'mizzey:ready', paint );
	// The page may be ready before this comes.
	paint();
	root.addEventListener( 'pointerleave', () => {
		under = null;
		paint();
	} );
	document.addEventListener( 'focusin', ( e ) => {
		within = key ? cardOf( e.target ) : null;
		paint();
	} );
	// Registered with the in-place navigation (spec 071, its README): the listeners above are the document's, added
	// once, and serve every page's cards; as a page with cards leaves, its cards are forgotten.
	( window.inPlaceNavigation ||= [] ).push( ( navigation ) => navigation.register( 'quick-look-open', {
		selector: '.mizzey-card',
		mount: () => ( paint(), () => {
			clearTimeout( timer );
			under = within = null;
		} ),
	} ) );
}
