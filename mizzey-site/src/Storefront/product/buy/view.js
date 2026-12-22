/**
 * The product page's gallery and buying area (spec 066, slice 9; store "mizzey/buy"). What each part does is written
 * in MizzeySite\Storefront\ProductBuy. Nothing claims success before the server answers; every word shown comes from
 * the server, translated (NFR-04a); no value here is a style.
 */
import { store, getElement, withSyncEvent } from '@wordpress/interactivity';

const DESKTOP = '(min-width: 1024px)';

// How the visitor is working the page: a touch or a mouse press shows no focus ring, the keyboard does (the owner's
// rule of 26 November). Read by the stylesheet on the document's root.
if ( typeof document !== 'undefined' && ! document.documentElement.dataset.mizzeyInput ) {
	const root = document.documentElement;
	root.dataset.mizzeyInput = 'pointer';
	window.addEventListener( 'pointerdown', () => ( root.dataset.mizzeyInput = 'pointer' ), true );
	window.addEventListener( 'keydown', ( event ) => {
		if ( ! event.metaKey && ! event.ctrlKey && ! event.altKey ) {
			root.dataset.mizzeyInput = 'keyboard';
		}
	}, true );
}
const openers = new WeakMap();
// The zoom's gestures, fetched on the first zoom (preloaded when the zoom control or the photo is pressed).
let zoomer = null;
const zoomModule = () => ( zoomer = zoomer || import( state.zoomModule ) );
// The thumbnail's flight to the cart and the share popover's place: after a press, so fetched on the first one.
let mover = null;
const motionModule = () => ( mover = mover || import( state.motionModule ) );
const feel = ( detail ) => document.dispatchEvent( new CustomEvent( 'mizzey-feel', { detail } ) );
const states = new WeakMap();

/** The product's data, copied once from the server's context: the script changes this copy, never a reactive one. */
function data( root ) {
	if ( ! states.has( root ) ) {
		states.set( root, JSON.parse( root.dataset.wpContext ) );
	}
	return states.get( root );
}
const fill = ( text, ...args ) => args.reduce( ( out, arg, i ) => out.replace( `%${ i + 1 }$d`, arg ).replace( `%${ i + 1 }$s`, arg ), text ).replace( '%d', args[ 0 ] ).replace( '%s', args[ 0 ] );
const q = ( root, sel ) => root.querySelector( sel );
const qa = ( root, sel ) => [ ...root.querySelectorAll( sel ) ];
const html = ( el, value ) => {
	if ( el ) {
		el.innerHTML = value;
	}
};

function rootOf() {
	return getElement().ref.closest( '.mizzey-buy' );
}

function fits( variation, chosen, skipEmpty = false ) {
	return Object.entries( chosen ).every( ( [ key, value ] ) => {
		const has = variation.attrs[ key ] || '';
		return has === '' || has === value || ( skipEmpty && value === '' );
	} );
}

function current( ctx ) {
	const chosen = { ...ctx.chosen };
	if ( ! ctx.variable ) {
		return { done: true, variation: ctx.simple };
	}
	if ( Object.values( chosen ).some( ( v ) => v === '' ) ) {
		return { done: false, variation: null };
	}
	return { done: true, variation: ctx.variations.find( ( v ) => fits( v, chosen ) ) || null };
}

/** A value with no Arabic letter in it ("24 oz") keeps its own direction inside a line of an Arabic page. */
const own = ( text ) => ( document.documentElement.dir === 'rtl' && text && ! /\p{Script=Arabic}/u.test( text ) ? `\u2066${ text }\u2069` : text );

/** The values chosen, in words. */
const chosenValues = ( ctx ) => ctx.attributes.map( ( a ) => own( ( a.options.find( ( o ) => o.value === ctx.chosen[ a.key ] ) || {} ).label ) ).filter( Boolean );

function chosenLabel( ctx ) {
	return chosenValues( ctx ).join( state.words.sep );
}

/** A toast (mizzey-theme/toast, with the motion module), in the page's own words. */
function toast( kind, text, undo ) {
	motionModule().then( ( m ) => m.toast( kind, text, undo ) );
}

/** What an add says: Quick Look says it in its own window ("mizzey-said"), the page in a toast. */
const teller = ( root ) => ( kind, text = '' ) => root.dispatchEvent( new CustomEvent( 'mizzey-said', { detail: { kind, text }, cancelable: true } ) ) && toast( kind, text );

function message( body, fallback ) {
	const text = body && typeof body.message === 'string' ? body.message : '';
	return ( text && new DOMParser().parseFromString( text, 'text/html' ).body.textContent.trim() ) || fallback;
}

/** Everything a choice changes, written in place. */
function refresh( root, ctx ) {
	const { done, variation } = current( ctx );
	const words = state.words;
	const out = ! variation || variation.state === 'out';
	// Options: chosen, and sold out with the other choices as they are.
	qa( root, '.mizzey-buy__option' ).forEach( ( button ) => {
		const key = button.dataset.key;
		const want = { ...ctx.chosen, [ key ]: button.dataset.value };
		const available = ctx.variations.some( ( v ) => v.state !== 'out' && fits( v, want, true ) );
		const checked = ctx.chosen[ key ] === button.dataset.value;
		button.setAttribute( 'aria-checked', checked ? 'true' : 'false' );
		button.classList.toggle( 'is-out', ! available );
	} );
	qa( root, '.mizzey-buy__group' ).forEach( ( group ) => {
		const buttons = qa( group, '.mizzey-buy__option' );
		const on = buttons.find( ( b ) => b.getAttribute( 'aria-checked' ) === 'true' ) || buttons[ 0 ];
		buttons.forEach( ( b ) => ( b.tabIndex = b === on ? 0 : -1 ) );
		const key = group.dataset.key;
		const attribute = ctx.attributes.find( ( a ) => a.key === key );
		const option = attribute && attribute.options.find( ( o ) => o.value === ctx.chosen[ key ] );
		q( group, '.mizzey-buy__legend-value' ).textContent = option ? ` ${ option.label }` : '';
		q( group, 'input' ).value = ctx.chosen[ key ] || '';
		const clear = q( group, '.mizzey-buy__clear' );
		if ( clear ) {
			clear.hidden = ! option;
		}
	} );
	const which = chosenLabel( ctx );
	// Price.
	const lead = variation || ( ctx.variable ? null : ctx.simple );
	// No variant (an option missing, or a combination not made): "From" the lowest price, and no sale of any variant.
	const shown = lead || { price: ctx.from, old: '', save: '', saving: '' };
	html( q( root, '.mizzey-buy__price' ), shown.price );
	html( q( root, '.mizzey-buy__old' ), shown.old );
	q( root, '.mizzey-buy__old' ).hidden = ! shown.old;
	q( root, '.mizzey-buy__save' ).textContent = shown.save;
	q( root, '.mizzey-buy__save' ).hidden = ! shown.save;
	html( q( root, '.mizzey-buy__saving-amount' ), shown.saving );
	q( root, '.mizzey-buy__saving' ).classList.toggle( 'is-blank', ! shown.saving );
	const from = q( root, '.mizzey-buy__from' );
	if ( from ) {
		from.hidden = !! lead;
	}
	// Sold out in every variation: nothing to choose toward; the buttons say so and stay off.
	const allOut = ctx.variable && ctx.variations.length > 0 && ctx.variations.every( ( v ) => v.state === 'out' );
	// Stock and the message.
	const stock = q( root, '.mizzey-buy__stock' );
	const line = q( root, '.mizzey-buy__stock-text' );
	if ( stock && line ) {
		const s = lead ? lead.state : '';
		stock.dataset.state = s;
		stock.hidden = ! lead;
		line.textContent = ! lead ? '' : { out: words.out, unknown: words.unknown, low: which ? fill( words.lowWhich, which ) : words.low, in: which ? fill( words.inWhich, which ) : words.in }[ s ] || '';
	}
	// As the boards write it: "24 oz in Chocolate is sold out. Choose another flavour or size."
	let text = '';
	let kind = 'plain';
	const missing = ctx.variable && ! done ? ctx.attributes.find( ( a ) => ! ctx.chosen[ a.key ] ) : null;
	// In another product's place (Quick Look prints a prompt per group) the board draws one sentence, the group's
	// "Choose a … first." after Add, and the button keeps "Add to cart" (C1-Quick-Look-Options).
	const inPlace = !! q( root, '.mizzey-buy__prompt' );
	// A group's "Choose a … first." goes once that group is chosen.
	qa( root, '.mizzey-buy__prompt' ).forEach( ( prompt ) => {
		if ( ctx.chosen[ prompt.closest( '.mizzey-buy__group' ).dataset.key ] ) {
			prompt.hidden = true;
		}
	} );
	if ( allOut ) {
		text = '';
	} else if ( missing && ! inPlace ) {
		text = fill( words.choose, missing.label.toLowerCase() );
	} else if ( missing ) {
		text = '';
	} else if ( ctx.variable && ( ! variation || out ) ) {
		const values = chosenValues( ctx );
		const combo = values.length > 1 ? fill( words.combo, values[ 0 ], values.slice( 1 ).join( words.sep ) ) : values.join( '' );
		const names = ctx.attributes.map( ( a ) => a.label.toLowerCase() ).reverse();
		const others = names.length > 1 ? fill( words.or, names.slice( 0, -1 ).join( words.sep ), names[ names.length - 1 ] ) : names.join( '' );
		text = fill( variation ? words.soldOut : words.notMade, combo, others );
		kind = variation ? 'plain' : 'box';
	}
	const box = q( root, '.mizzey-buy__message' );
	if ( box ) {
		box.hidden = ! text;
		box.dataset.kind = kind;
		q( box, '.mizzey-buy__message-text' ).textContent = text;
	}
	// Add to Cart, the bar, Buy Now, the quantity.
	const blocked = ( done && out ) || allOut;
	const label = allOut ? words.out : ! done ? ( inPlace ? words.add : words.chooseBtn ) : blocked && ! ctx.variable ? words.out : words.add;
	[ q( root, '.mizzey-buy__add' ), q( root, '.mizzey-buy-bar__add' ) ].forEach( ( b ) => {
		if ( b ) {
			b.disabled = blocked;
			q( b, '.mizzey-buy__label' ).textContent = label;
		}
	} );
	const variationInput = q( root, '.mizzey-buy__variation' );
	if ( variationInput ) {
		variationInput.value = variation ? variation.id : 0;
	}
	ctx.max = lead ? lead.max || 1 : 99;
	ctx.qty = Math.max( 1, Math.min( ctx.qty, ctx.max ) );
	quantity( root, ctx );
	const bar = q( root, '.mizzey-buy-bar' );
	if ( bar ) {
		html( q( bar, '.mizzey-buy-bar__price' ), lead ? lead.price : q( root, '.mizzey-buy__price' ).innerHTML );
		// Under the bar's price: the options chosen, or the stock word of a product without options; "Choose a size"
		// while one is missing; "Availability being confirmed" when the stock is not known.
		let note = which || ( q( root, '.mizzey-buy__stock-text' ) || {} ).textContent || '';
		if ( allOut ) {
			note = words.out;
		} else if ( missing ) {
			note = fill( words.chooseShort, missing.label.toLowerCase() );
		} else if ( lead && lead.state === 'unknown' ) {
			note = words.unknownShort;
		} else if ( lead && lead.state === 'out' && ! ctx.variable ) {
			note = words.out;
		}
		q( bar, '.mizzey-buy-bar__note' ).textContent = note;
		bar.classList.toggle( 'has-from', ! done );
	}
	// The gallery follows a variant with its own photo.
	const set = variation && variation.set ? variation.set : '';
	if ( set !== ctx.set ) {
		ctx.set = set;
		ctx.index = 0;
		show( root, ctx );
	}
	const chip = q( root, '.mizzey-gallery__showing' );
	if ( chip ) {
		// The photos' label answers a change of option; a page that opens on an option shows none (the owner, 29 Nov).
		chip.hidden = ! set || ! ctx.changed;
		chip.textContent = set ? fill( words.showing, setName( ctx, set ) ) : '';
	}
	counter( root, ctx );
}

/** The option the variant's photo belongs to: the value every variant with that photo shares. */
function setName( ctx, set ) {
	const members = ctx.variations.filter( ( v ) => v.set === set );
	for ( const a of ctx.attributes ) {
		const values = new Set( members.map( ( v ) => v.attrs[ a.key ] ) );
		if ( values.size === 1 ) {
			const option = a.options.find( ( o ) => o.value === [ ...values ][ 0 ] );
			if ( option ) {
				return own( option.label );
			}
		}
	}
	return '';
}

function quantity( root, ctx ) {
	const count = q( root, '.mizzey-buy__count' );
	if ( ! count ) {
		buyNow( root, ctx );
		return;
	}
	count.textContent = String( ctx.qty );
	q( root, '.mizzey-buy__quantity' ).value = ctx.qty;
	const steps = qa( root, '.mizzey-buy__step' );
	steps[ 0 ].disabled = ctx.qty <= 1;
	// At the limit it can be pressed, to say so (mizzey-theme/stepper).
	const limit = ctx.qty >= ctx.max;
	steps[ 1 ].disabled = false;
	steps[ 1 ].setAttribute( 'aria-disabled', limit );
	steps[ 1 ].dataset.limit = limit ? '1' : '';
	buyNow( root, ctx );
}

function buyNow( root, ctx ) {
	const link = q( root, '.mizzey-buy__now' );
	if ( ! link ) {
		return;
	}
	const { done, variation } = current( ctx );
	const ok = done && variation && variation.state !== 'out';
	// Nothing chosen: no Buy Now at all (E4); a chosen variant sold out or not made: shown, and off.
	link.hidden = ctx.variable && ! done;
	const url = new URL( ctx.buyNow, window.location.href );
	url.searchParams.set( 'quantity', String( ctx.qty ) );
	if ( ctx.variable && variation ) {
		url.searchParams.set( 'variation_id', String( variation.id ) );
		Object.entries( ctx.chosen ).forEach( ( [ key, value ] ) => url.searchParams.set( key, value ) );
	}
	if ( ok ) {
		link.setAttribute( 'href', url.toString() );
		link.removeAttribute( 'aria-disabled' );
	} else {
		link.removeAttribute( 'href' );
		link.setAttribute( 'aria-disabled', 'true' );
	}
}

/** The page's address follows the variation chosen (Quick Look's page is not its product's); an add-to-cart address left in it goes. */
function address( ctx ) {
	if ( ctx.quick ) {
		return;
	}
	const url = new URL( window.location.href );
	[ ...url.searchParams.keys() ].filter( ( k ) => /^(attribute_.*|add-to-cart|variation_id|quantity|mizzey_buy_now)$/.test( k ) ).forEach( ( k ) => url.searchParams.delete( k ) );
	if ( current( ctx ).variation ) {
		Object.entries( ctx.chosen ).forEach( ( [ key, value ] ) => url.searchParams.set( key, value ) );
	}
	window.history.replaceState( window.history.state, '', url );
}

/** The list of what the gallery shows now: the set's photos, then the video. */
function list( root, ctx ) {
	const items = [ ...( ctx.sets[ ctx.set ] || ctx.sets[ '' ] || [] ) ].map( String );
	if ( q( root, '.mizzey-gallery__slide--video' ) ) {
		items.push( 'video' );
	}
	return items;
}

function counter( root, ctx ) {
	const items = list( root, ctx );
	// The board counts the video with the photos ("1 / 4": three photos and the video).
	const at = Math.min( ctx.index + 1, items.length );
	qa( root, '.mizzey-gallery-counter, .mizzey-zoom__counter' ).forEach( ( el ) => {
		// The numbers read "1 / 5" in Arabic too.
		const number = document.createElement( 'bdi' );
		number.dir = 'ltr';
		number.textContent = fill( state.words.counter, at, items.length );
		const line = document.createElement( 'span' );
		line.append( number, ctx.set ? fill( state.words.counterOf, setName( ctx, ctx.set ) ) : '' );
		el.replaceChildren( line );
	} );
}

/** A slide's photo, fetched now if it waited (a lazy image sized by the stylesheet may never be seen as on screen). */
function load( slide ) {
	const img = slide ? q( slide, 'img' ) : null;
	if ( img && img.dataset.src ) {
		img.loading = 'eager';
		if ( img.dataset.srcset ) {
			img.srcset = img.dataset.srcset;
		}
		img.src = img.dataset.src;
		delete img.dataset.src;
		delete img.dataset.srcset;
	}
	return img;
}

const slideAt = ( root, key ) => q( root, `.mizzey-gallery__slide[data-index="${ key }"]` );
const phone = () => ! window.matchMedia( DESKTOP ).matches;

/** On a phone, the photos either side of the shown one, so a swipe never uncovers an empty well. */
function neighbours( root, ctx ) {
	const items = list( root, ctx );
	[ ctx.index - 1, ctx.index + 1 ].filter( ( i ) => i >= 0 && i < items.length ).forEach( ( i ) => {
		const img = load( slideAt( root, items[ i ] ) );
		if ( img ) {
			watch( img, img.closest( '.mizzey-gallery__slide' ) );
		}
	} );
}

/**
 * On a phone the photos are a row the finger scrolls (C1-Motion-Playground, "Image gallery, phone"): bring the shown
 * one into the frame, smoothly unless motion is reduced or the row has just changed.
 */
function align( root, ctx, instant ) {
	const row = q( root, '.mizzey-gallery__slides' );
	const slide = slideAt( root, list( root, ctx )[ ctx.index ] );
	if ( ! row || ! slide || ! phone() ) {
		return;
	}
	const delta = slide.getBoundingClientRect().left - row.getBoundingClientRect().left;
	if ( Math.abs( delta ) > 1 ) {
		// The row glides (its stylesheet's smooth scroll, none under reduced motion), or jumps when it has just changed.
		// A jump of more than one photo may pass the others: each stops a finger's fling, not this scroll.
		row.classList.add( 'is-moving' );
		row.classList.toggle( 'is-jumping', !! instant );
		row.scrollBy( delta, 0 );
		row.classList.remove( 'is-jumping' );
	}
}

/** After the finger's scroll settles: the photo in the frame becomes the shown one, through show(). */
function swiped( root, ctx ) {
	const row = q( root, '.mizzey-gallery__slides' );
	const items = list( root, ctx );
	const start = row.getBoundingClientRect().left;
	let best = null;
	let gap = Infinity;
	qa( row, '.mizzey-gallery__slide' ).filter( ( s ) => items.includes( s.dataset.index ) ).forEach( ( s ) => {
		const d = Math.abs( s.getBoundingClientRect().left - start );
		if ( d < gap ) {
			gap = d;
			best = s.dataset.index;
		}
	} );
	const at = items.indexOf( best );
	if ( at >= 0 && at !== ctx.index ) {
		ctx.index = at;
		show( root, ctx, 'swipe' );
	}
}

/**
 * Show the photo (or the video) at ctx.index of the current list; load it if it has not been. `from` is "swipe" when
 * the finger has already put it in the frame.
 */
function show( root, ctx, from = '' ) {
	const items = list( root, ctx );
	if ( ! items.length ) {
		return;
	}
	ctx.index = ( ctx.index + items.length ) % items.length;
	const key = items[ ctx.index ];
	// Another photo opens whole. Set here, at once: a zoom press made while its module is fetched is kept.
	if ( ctx.shown !== key ) {
		ctx.shown = key;
		ctx.zoom = 100;
	}
	const regrouped = items.join() !== ctx.row;
	ctx.row = items.join();
	qa( root, '.mizzey-gallery__slide' ).forEach( ( slide ) => {
		const on = slide.dataset.index === key;
		slide.classList.toggle( 'is-current', on );
		slide.classList.toggle( 'is-out-of-set', ! items.includes( slide.dataset.index ) );
		if ( on ) {
			slide.removeAttribute( 'aria-hidden' );
		} else {
			slide.setAttribute( 'aria-hidden', 'true' );
			const video = q( slide, 'video' );
			if ( video ) {
				video.pause();
			}
		}
		if ( ! on ) {
			return;
		}
		const img = load( slide );
		if ( img ) {
			watch( img, slide );
		}
		if ( key === 'video' && ! slide.firstElementChild ) {
			const media = document.createElement( slide.dataset.kind === 'file' ? 'video' : 'iframe' );
			media.src = slide.dataset.src;
			media.className = 'mizzey-gallery__video';
			if ( slide.dataset.kind === 'file' ) {
				media.controls = true;
				media.muted = true;
				media.playsInline = true;
				media.preload = 'metadata';
			} else {
				media.allow = 'autoplay; encrypted-media; picture-in-picture';
				media.allowFullscreen = true;
				media.title = q( root, '.mizzey-gallery__thumb.is-video' ).getAttribute( 'aria-label' );
			}
			slide.appendChild( media );
		}
	} );
	qa( root, '.mizzey-gallery__thumb, .mizzey-zoom__thumb' ).forEach( ( thumb ) => {
		const index = thumb.dataset.index;
		thumb.hidden = ! items.includes( index );
		thumb.setAttribute( 'aria-current', index === key ? 'true' : 'false' );
		if ( index !== 'video' && thumb.classList.contains( 'mizzey-gallery__thumb' ) ) {
			const n = items.indexOf( index ) + 1;
			thumb.setAttribute( 'aria-label', fill( index === key ? state.words.photoShown : state.words.photo, n ) );
		}
	} );
	const label = q( root, '.mizzey-gallery__video-label' );
	if ( label ) {
		label.hidden = false;
	}
	counter( root, ctx );
	if ( phone() ) {
		neighbours( root, ctx );
		if ( from !== 'swipe' ) {
			align( root, ctx, regrouped );
		}
	}
	const dialog = q( root, 'dialog.mizzey-zoom' );
	if ( dialog && dialog.open && zoomer ) {
		zoomer.then( ( z ) => z.zoomImage( root, ctx, key ) );
	}
}

/** Another photo in the zoom, which holds photos only (no video): round by the arrows, stopping at the ends by a swipe. */
function turn( root, ctx, by, round ) {
	const count = list( root, ctx ).filter( ( key ) => key !== 'video' ).length;
	const at = ctx.index + by;
	if ( ! round && ( at < 0 || at >= count ) ) {
		return false;
	}
	ctx.index = ( at + count ) % count;
	show( root, ctx );
	return true;
}

function watch( img, slide ) {
	if ( img.complete && img.naturalWidth ) {
		slide.classList.add( 'is-loaded' );
		return;
	}
	const done = () => slide.classList.add( 'is-loaded' );
	img.addEventListener( 'load', done, { once: true } );
	img.addEventListener( 'error', done, { once: true } );
}

/** "Show full name" only while three lines cut the name: asked again when the fonts arrive and the name's box changes. */
function named( root ) {
	const name = q( root, '.mizzey-buy__name' );
	const more = q( root, '.mizzey-buy__more' );
	const fit = () => {
		const open = name.classList.contains( 'is-open' );
		const room = open ? 3 * parseFloat( getComputedStyle( name ).lineHeight ) : name.clientHeight;
		more.hidden = name.scrollHeight <= room + 1;
		if ( open && more.hidden ) {
			name.classList.remove( 'is-open' );
			more.setAttribute( 'aria-expanded', 'false' );
			more.textContent = state.words.more;
		}
	};
	const sizes = new ResizeObserver( fit );
	sizes.observe( name );
	document.fonts.ready.then( fit );
	return sizes;
}

/** The phone's row of photos: the set's photos only, the shown one in the frame, and the finger's scroll followed. */
function gallery( root, ctx, signal ) {
	const row = q( root, '.mizzey-gallery__slides' );
	if ( ! row ) {
		return;
	}
	const items = list( root, ctx );
	ctx.row = items.join();
	qa( row, '.mizzey-gallery__slide' ).forEach( ( s ) => s.classList.toggle( 'is-out-of-set', ! items.includes( s.dataset.index ) ) );
	// A row that scrolls can be reached by the keyboard too, whose arrows then move it a photo at a time.
	const reach = () => ( phone() ? row.setAttribute( 'tabindex', '0' ) : row.removeAttribute( 'tabindex' ) );
	reach();
	align( root, ctx, true );
	let timer = 0;
	const settle = () => {
		clearTimeout( timer );
		row.classList.remove( 'is-moving' );
		swiped( root, ctx );
	};
	// One swipe, one photo. The stylesheet's scroll-snap-stop says so, but Chromium sometimes lets a flick past it (2 to 4
	// in 100 flicks from a fresh page, with or without this script): past the next photo, the row is put back on it. A row
	// that cannot be scrolled for a moment ends the flick, which would run on over any other scroll.
	let first = null;
	let quiet = 0;
	const step = () => row.clientWidth + ( parseFloat( getComputedStyle( row ).columnGap ) || 0 );
	row.addEventListener( 'touchstart', () => ( first = Math.round( Math.abs( row.scrollLeft ) / step() ) ), { passive: true } );
	row.addEventListener( 'scroll', () => {
		clearTimeout( timer );
		timer = setTimeout( settle, 120 );
		clearTimeout( quiet );
		quiet = setTimeout( () => ( first = null ), 300 );
		if ( first === null || row.classList.contains( 'is-moving' ) ) {
			return;
		}
		const gone = Math.abs( row.scrollLeft ) / step() - first;
		if ( Math.abs( gone ) > 1.05 && list( root, ctx )[ first + 2 * Math.sign( gone ) ] !== undefined ) {
			const to = ( first + Math.sign( gone ) ) * step();
			row.style.overflowX = 'hidden';
			setTimeout( () => ( row.style.overflowX = '' ), 150 );
			row.classList.add( 'is-jumping' );
			row.scrollTo( getComputedStyle( row ).direction === 'rtl' ? -to : to, 0 );
			row.classList.remove( 'is-jumping' );
		}
	}, { passive: true } );
	row.addEventListener( 'scrollend', settle );
	// The next photo is fetched once the page has loaded (after its largest paint), or at the first touch.
	const early = () => phone() && neighbours( root, ctx );
	row.addEventListener( 'pointerdown', early, { passive: true } );
	if ( document.readyState === 'complete' ) {
		early();
	} else {
		window.addEventListener( 'load', early, { once: true, signal } );
	}
	// The direction is read after a few pixels. Sideways at either end there is nothing to move: that pull is held, so
	// the browser does not take it for Back; an upward drag is always the page's.
	let from = null;
	row.addEventListener( 'touchstart', ( e ) => {
		from = e.touches.length === 1 ? { x: e.touches[ 0 ].clientX, y: e.touches[ 0 ].clientY, axis: '' } : null;
	}, { passive: true } );
	row.addEventListener( 'touchmove', ( e ) => {
		if ( ! from || e.touches.length !== 1 || from.axis === 'y' ) {
			return;
		}
		const dx = e.touches[ 0 ].clientX - from.x;
		const dy = e.touches[ 0 ].clientY - from.y;
		if ( ! from.axis ) {
			if ( Math.max( Math.abs( dx ), Math.abs( dy ) ) < 6 ) {
				return;
			}
			from.axis = Math.abs( dx ) > Math.abs( dy ) ? 'x' : 'y';
		}
		if ( from.axis !== 'x' || ! e.cancelable ) {
			return;
		}
		const back = getComputedStyle( row ).direction === 'rtl' ? dx < 0 : dx > 0;
		const at = Math.abs( row.scrollLeft );
		if ( ( back && at <= 1 ) || ( ! back && at >= row.scrollWidth - row.clientWidth - 1 ) ) {
			e.preventDefault();
		}
	}, { passive: false } );
	// Back from the desktop layout (a turned tablet, a resized window): the shown photo goes back in the frame.
	window.matchMedia( DESKTOP ).addEventListener( 'change', () => {
		reach();
		align( root, ctx, true );
	}, { signal } );
}

function bar( root, signal ) {
	const el = q( root, '.mizzey-buy-bar' );
	const add = q( root, '.mizzey-buy__add' );
	if ( ! el || ! add ) {
		return;
	}
	// Up once Add to Cart is above the window's top (a jump past it counts too, so the position is read on scroll).
	let queued = false;
	const update = () => {
		queued = false;
		const up = add.getBoundingClientRect().bottom < 0 && ! window.matchMedia( DESKTOP ).matches;
		if ( up === el.classList.contains( 'is-shown' ) ) {
			return;
		}
		el.classList.toggle( 'is-shown', up );
		el.inert = ! up;
		el.setAttribute( 'aria-hidden', up ? 'false' : 'true' );
		document.body.classList.toggle( 'has-buy-bar', up );
	};
	const ask = () => {
		if ( ! queued ) {
			queued = true;
			requestAnimationFrame( update );
		}
	};
	window.addEventListener( 'scroll', ask, { passive: true, signal } );
	window.addEventListener( 'resize', ask, { signal } );
	update();
}

/** Post one add to the Store API from a button; the button shows the loader, then the tick, only after the answer. */
async function send( root, ctx, button ) {
	const { done, variation } = current( ctx );
	const toast = teller( root );
	if ( ctx.busy || ! button || button.disabled ) {
		return;
	}
	if ( ! done ) {
		const first = qa( root, '.mizzey-buy__group' ).find( ( g ) => ! q( g, 'input' ).value );
		const option = first && q( first, '.mizzey-buy__option' );
		// Where the fields are shown in another product's place (they print the prompt only there), the sentence sits
		// under the first missing group and names it, from the attribute's own label ("Choose a flavour first.",
		// C1-Quick-Look-Options); the product page has no prompt and keeps its drawn message.
		const prompt = first && q( first, '.mizzey-buy__prompt' );
		if ( prompt ) {
			q( prompt, '.mizzey-buy__prompt-text' ).textContent = fill( state.words.chooseFirst, first.dataset.label.toLowerCase() );
			prompt.hidden = false;
		}
		if ( option ) {
			option.scrollIntoView( { block: 'center', behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' } );
			// After the press: a tap focuses the pressed button after its handlers.
			setTimeout( () => option.focus( { preventScroll: true } ), 0 );
		}
		return;
	}
	if ( ! variation || variation.state === 'out' ) {
		return;
	}
	const body = { id: ctx.variable ? variation.id : ctx.id, quantity: ctx.qty };
	if ( ctx.variable ) {
		body.variation = ctx.attributes.map( ( a ) => ( { attribute: a.name, value: ctx.chosen[ a.key ] } ) );
	}
	ctx.busy = true;
	button.style.minInlineSize = `${ button.getBoundingClientRect().width }px`;
	button.setAttribute( 'aria-busy', 'true' );
	button.classList.remove( 'is-done' );
	const finish = () => {
		ctx.busy = false;
		button.removeAttribute( 'aria-busy' );
	};
	try {
		const post = async () => {
			const response = await fetch( state.cartApi, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', Nonce: state.storeNonce },
				body: JSON.stringify( body ),
			} );
			state.storeNonce = response.headers.get( 'Nonce' ) || state.storeNonce;
			return [ response, await response.json().catch( () => ( {} ) ) ];
		};
		let [ response, answer ] = await post();
		// A page open longer than its nonce lives: nothing was added, and the answer brought a new one.
		if ( /_nonce$/.test( answer.code ) ) {
			[ response, answer ] = await post();
		}
		finish();
		if ( ! response.ok ) {
			button.style.minInlineSize = '';
			toast( 'error', message( answer, state.words.failed ) );
			feel( 'no' );
			return;
		}
		button.classList.add( 'is-done' );
		feel( 'done' );
		const cartLink = q( root, '.mizzey-buy-bar__cart' );
		if ( cartLink ) {
			cartLink.hidden = false;
		}
		// The answer names the form it came from (the Quick Look panel takes only its own). From an open Quick Look the
		// header count lands at 600 ms, as the panel becomes the cart (FR-009); at once under reduced motion, or when the
		// panel closed before the answer (its form is gone). Nothing flies from Quick Look.
		const detail = { count: Number( answer.items_count ), cart: answer, source: root };
		if ( ctx.quick && root.isConnected && ! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
			detail.landing = 600;
		}
		document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail } ) );
		document.body.dispatchEvent( new CustomEvent( 'wc-blocks_added_to_cart', { bubbles: true } ) );
		if ( window.matchMedia( DESKTOP ).matches ) {
			if ( ! ctx.quick ) {
				motionModule().then( ( m ) => m.fly( root ) );
			}
			toast( 'added' );
		}
		setTimeout( () => {
			button.classList.remove( 'is-done' );
			button.style.minInlineSize = '';
		}, 5000 );
	} catch ( e ) {
		finish();
		button.style.minInlineSize = '';
		toast( 'error', state.words.failed );
		feel( 'no' );
	}
}

async function wishlist( ctx, root, on ) {
	const button = q( root, '.mizzey-buy__wish' );
	const set = ( value ) => {
		ctx.wished = value;
		button.setAttribute( 'aria-pressed', value ? 'true' : 'false' );
		q( button, '.mizzey-buy__wish-label' ).textContent = value ? state.words.wished : state.words.wish;
	};
	set( on );
	try {
		const m = await motionModule();
		const response = await m.saveWish( state, ctx.id, on );
		if ( ! response.ok ) {
			throw new Error( String( response.status ) );
		}
		document.dispatchEvent( new Event( 'mizzey-wishlist-changed' ) );
		if ( ! on ) {
			toast( 'removed', '', () => wishlist( ctx, root, true ) );
		}
	} catch ( e ) {
		set( ! on );
		toast( 'error', state.words.wishFailed );
		feel( 'no' );
	}
}

/** The gallery and the buying area as they open, on the product page and in Quick Look (over when its window closes). */
export function start( root, ctx = data( root ), signal ) {
	if ( ! signal ) {
		const stop = new AbortController();
		root.closest( 'dialog' ).addEventListener( 'close', () => stop.abort(), { once: true } );
		signal = stop.signal;
	}
	magnifier( root, signal );
	qa( root, '.mizzey-gallery__slide.is-current img' ).forEach( ( img ) => watch( img, img.closest( '.mizzey-gallery__slide' ) ) );
	refresh( root, ctx );
	if ( ctx.set ) {
		show( root, ctx );
	}
}

/** The magnifier over the photo (lens.js), fetched as a mouse first moves over it: a touch screen never asks for it. */
function magnifier( root, signal ) {
	const stage = q( root, '.mizzey-gallery__stage' );
	let at = null;
	let asked = false;
	stage?.addEventListener( 'pointermove', ( event ) => {
		if ( event.pointerType === 'mouse' && window.matchMedia( '(hover: hover) and (pointer: fine)' ).matches ) {
			at = event;
			if ( ! asked ) {
				asked = true;
				import( state.lensModule ).then( ( m ) => m.lens( stage, signal, at ), () => {} );
			}
		}
	}, { signal, passive: true } );
	// Gone before the file came: no glass where no mouse is.
	stage?.addEventListener( 'pointerleave', () => ( at = null ), { signal, passive: true } );
}

function openDialog( dialog, opener ) {
	openers.set( dialog, opener );
	dialog.showModal();
}

const { state } = store( 'mizzey/buy', {
	actions: {
		choose: withSyncEvent( ( event ) => {
			const button = event.currentTarget;
			const ctx = data( button.closest( '.mizzey-buy' ) );
			const { key, value } = button.dataset;
			// The chosen value pressed again stays chosen: "Clear" clears it.
			ctx.changed = ctx.changed || ctx.chosen[ key ] !== value;
			ctx.chosen = { ...ctx.chosen, [ key ]: value };
			refresh( button.closest( '.mizzey-buy' ), ctx );
			address( ctx );
		} ),
		clear: withSyncEvent( ( event ) => {
			const button = event.currentTarget;
			const root = button.closest( '.mizzey-buy' );
			const ctx = data( root );
			ctx.chosen = { ...ctx.chosen, [ button.dataset.key ]: '' };
			refresh( root, ctx );
			address( ctx );
			// The button has gone: the keyboard goes on from the option's first value.
			q( button.closest( '.mizzey-buy__group' ), '.mizzey-buy__option' ).focus( { preventScroll: true } );
		} ),
		arrows: withSyncEvent( ( event ) => {
			const keys = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 };
			if ( ! keys[ event.key ] ) {
				return;
			}
			event.preventDefault();
			const button = event.currentTarget;
			const rtl = getComputedStyle( button ).direction === 'rtl' && event.key.startsWith( 'Arrow' ) && ! /Up|Down/.test( event.key );
			const buttons = qa( button.parentElement, '.mizzey-buy__option' );
			const next = buttons[ ( buttons.indexOf( button ) + keys[ event.key ] * ( rtl ? -1 : 1 ) + buttons.length ) % buttons.length ];
			if ( next === button ) {
				return;
			}
			next.focus();
			next.click();
		} ),
		qty: withSyncEvent( ( event ) => {
			const ctx = data( event.currentTarget.closest( '.mizzey-buy' ) );
			ctx.qty = Math.max( 1, Math.min( ctx.max, ctx.qty + Number( event.currentTarget.dataset.step ) ) );
			quantity( event.currentTarget.closest( '.mizzey-buy' ), ctx );
		} ),
		submit: withSyncEvent( ( event ) => {
			event.preventDefault();
			const root = event.currentTarget.closest( '.mizzey-buy' );
			send( root, data( root ), q( root, '.mizzey-buy__add' ) );
		} ),
		barAdd: withSyncEvent( ( event ) => {
			const root = event.currentTarget.closest( '.mizzey-buy' );
			send( root, data( root ), event.currentTarget );
		} ),
		buyNow: withSyncEvent( ( event ) => {
			const link = event.currentTarget;
			if ( link.getAttribute( 'aria-disabled' ) === 'true' || ! link.getAttribute( 'href' ) ) {
				event.preventDefault();
				return;
			}
			link.style.minInlineSize = `${ link.getBoundingClientRect().width }px`;
			link.setAttribute( 'aria-busy', 'true' );
		} ),
		wish: () => {
			const root = rootOf();
			const ctx = data( root );
			wishlist( ctx, root, ! ctx.wished );
		},
		more: withSyncEvent( ( event ) => {
			const button = event.currentTarget;
			const open = button.getAttribute( 'aria-expanded' ) !== 'true';
			button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			button.textContent = open ? state.words.less : state.words.more;
			button.closest( '.mizzey-buy' ).querySelector( '.mizzey-buy__name' ).classList.toggle( 'is-open', open );
		} ),
		step: withSyncEvent( ( event ) => {
			event.stopPropagation();
			const ctx = data( event.currentTarget.closest( '.mizzey-buy' ) );
			const root = event.currentTarget.closest( '.mizzey-buy' );
			const by = Number( event.currentTarget.dataset.step );
			if ( event.currentTarget.closest( 'dialog' ) ) {
				turn( root, ctx, by, true );
				return;
			}
			ctx.index += by;
			show( root, ctx );
		} ),
		show: withSyncEvent( ( event ) => {
			const root = event.currentTarget.closest( '.mizzey-buy' );
			const ctx = data( root );
			ctx.index = Math.max( 0, list( root, ctx ).indexOf( event.currentTarget.dataset.index ) );
			show( root, ctx );
		} ),
		zoomOpen: withSyncEvent( ( event ) => {
			const root = event.currentTarget.closest( '.mizzey-buy' );
			const ctx = data( root );
			// A video, or a picture that failed to load (marked by ui.js), offers no zoom (C1-Product-Desktop).
			if ( list( root, ctx )[ ctx.index ] === 'video' || q( root, '.is-current[data-failed]' ) ) {
				return;
			}
			const dialog = q( root, 'dialog.mizzey-zoom' );
			ctx.zoom = 100;
			ctx.panX = 0;
			ctx.panY = 0;
			openDialog( dialog, q( root, '.mizzey-gallery__zoom' ) );
			q( dialog, '.mizzey-zoom__close' ).focus();
			zoomModule().then( ( z ) => {
				if ( ! ctx.panning ) {
					ctx.panning = true;
					z.pan( root, ctx, ( by ) => turn( root, ctx, by, false ) );
				}
				show( root, ctx );
			} );
		} ),
		zoomClose: withSyncEvent( ( event ) => event.currentTarget.closest( 'dialog' ).close() ),
		zoomBackdrop: withSyncEvent( ( event ) => {
			if ( event.target === event.currentTarget ) {
				event.currentTarget.close();
			}
		} ),
		zoomClosed: withSyncEvent( ( event ) => {
			const opener = openers.get( event.currentTarget );
			if ( opener && opener.isConnected ) {
				opener.focus();
			}
		} ),
		level: withSyncEvent( ( event ) => {
			const ctx = data( event.currentTarget.closest( '.mizzey-buy' ) );
			const dialog = event.currentTarget.closest( 'dialog' );
			const by = Number( event.currentTarget.dataset.level );
			// The level is read when the module has come, so two quick presses make two steps.
			zoomModule().then( ( z ) => z.zoomAt( dialog, ctx, Math.round( ( ctx.zoom + by ) / 10 ) * 10 ) );
		} ),
		share: withSyncEvent( ( event ) => {
			const button = event.currentTarget;
			const root = button.closest( '.mizzey-buy' );
			const copy = q( root, '.mizzey-share__copy' );
			if ( ! window.matchMedia( DESKTOP ).matches && navigator.share ) {
				navigator.share( { title: q( root, '.mizzey-buy__name' ).textContent, text: copy.dataset.text, url: copy.dataset.url } ).catch( () => {} );
				return;
			}
			const dialog = q( root, 'dialog.mizzey-share' );
			openDialog( dialog, button );
			if ( ! window.matchMedia( DESKTOP ).matches ) {
				copy.focus();
				return;
			}
			// Placed by Share once its place is known (the motion module, preloaded on the press), then focused.
			dialog.classList.add( 'is-placing' );
			motionModule().then( ( m ) => {
				m.placeShare( dialog, button );
				copy.focus();
			} );
		} ),
		shareClose: withSyncEvent( ( event ) => event.currentTarget.closest( 'dialog' ).close() ),
		shareBackdrop: withSyncEvent( ( event ) => {
			if ( event.target === event.currentTarget ) {
				event.currentTarget.close();
			}
		} ),
		shareClosed: withSyncEvent( ( event ) => {
			const opener = openers.get( event.currentTarget );
			if ( opener && opener.isConnected ) {
				opener.focus();
			}
		} ),
		copy: withSyncEvent( ( event ) => {
			const button = event.currentTarget;
			const label = q( button, '.mizzey-share__copy-label' );
			const say = ( word ) => () => {
				label.textContent = state.words[ word ];
				setTimeout( () => ( label.textContent = state.words.copy ), 2000 );
			};
			// Refused, or no clipboard at all: never "copied".
			const { text, url } = button.dataset;
			( navigator.clipboard?.writeText( text + '\n' + url ) || Promise.reject() ).then( say( 'copied' ), say( 'uncopied' ) );
		} ),
	},
	callbacks: {
		init() {
			const root = getElement().ref;
			const ctx = data( root );
			// Its unmount when the page is left in place (spec 071, FR-005): the window's and the screen's listeners go,
			// with the name's observer and the bar's mark on the body.
			const stop = new AbortController();
			const { signal } = stop;
			start( root, ctx, signal );
			bar( root, signal );
			gallery( root, ctx, signal );
			const sizes = named( root );
			qa( root, '.mizzey-gallery__zoom, .mizzey-gallery__slides' ).forEach( ( el ) => el.addEventListener( 'pointerdown', () => zoomModule(), { once: true } ) );
			root.addEventListener( 'pointerdown', () => motionModule(), { once: true } );
			root.addEventListener( 'keydown', () => motionModule(), { once: true } );
			// A page put in the browser's back-forward cache comes back as it truly is: no button left in its loader
			// or its tick (the header reads the cart's count again on the same event).
			const settle = () => {
				ctx.busy = false;
				qa( root, '.mizzey-buy__add, .mizzey-buy-bar__add, .mizzey-buy__now' ).forEach( ( button ) => {
					button.removeAttribute( 'aria-busy' );
					button.classList.remove( 'is-done' );
					button.style.minInlineSize = '';
				} );
				refresh( root, ctx );
			};
			window.addEventListener( 'pagehide', settle, { signal } );
			window.addEventListener( 'pageshow', ( event ) => {
				if ( event.persisted ) {
					settle();
				}
			}, { signal } );
			return () => {
				stop.abort();
				sizes.disconnect();
				document.body.classList.remove( 'has-buy-bar' );
			};
		},
	},
} );
