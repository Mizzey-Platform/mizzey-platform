/**
 * Behaviour of the base components (spec 066, slice 1), on the WordPress Interactivity API and nothing else.
 *
 * Overlays are native modal dialogs: showModal() moves focus in, makes the page behind inert, gives the top layer
 * and the scrim (::backdrop), closes on Escape and returns focus to the opener, so this store adds only what the
 * platform leaves open: a press on the scrim closes (when it also started there). The page behind does not scroll
 * while one is open (components.css). Tabs follow the keyboard pattern of the ARIA practices (arrows mirror in
 * Arabic, Home and End), a tooltip is dismissed with Escape, the switch toggles, and the select is our own list.
 */
import { store, getContext, getElement, withSyncEvent } from '@wordpress/interactivity';

const pressedOnScrim = new WeakMap();

/*
 * An overlay closes by playing its way out (components.css, .is-closing), then closing the dialog, which gives the
 * focus back and lets the page scroll again. Keyframes, not transitions: Safari before 17.5 has no @starting-style
 * and no transition of the top layer, and showed and hid the drawers at once. The close waits for the panel's
 * animation to end, with a fallback in case it never reports, and is immediate when there is no animation to play.
 * Escape takes the same way: the dialog's cancel event is stopped and the overlay closed here.
 */
const ms = ( value ) => Math.max( 0, ...String( value ).split( ',' ).map( ( v ) => ( v.trim().endsWith( 'ms' ) ? parseFloat( v ) : parseFloat( v ) * 1000 ) || 0 ) );

function closeOverlay( dialog ) {
	if ( ! dialog || ! dialog.open || dialog.classList.contains( 'is-closing' ) ) {
		return;
	}
	const panel = dialog.querySelector( '.mizzey-overlay__panel' );
	if ( ! dialog.classList.contains( 'mizzey-overlay' ) || ! panel ) {
		dialog.close();
		return;
	}
	dialog.classList.add( 'is-closing' );
	const style = getComputedStyle( panel );
	const wait = style.animationName === 'none' ? 0 : ms( style.animationDuration ) + ms( style.animationDelay );
	let done = false;
	let timer = 0;
	const finish = () => {
		if ( done ) {
			return;
		}
		done = true;
		panel.removeEventListener( 'animationend', onEnd );
		clearTimeout( timer );
		dialog.close();
		dialog.classList.remove( 'is-closing' );
	};
	const onEnd = ( event ) => event.target === panel && finish();
	if ( wait <= 0 || document.hidden ) {
		finish();
		return;
	}
	panel.addEventListener( 'animationend', onEnd );
	timer = setTimeout( finish, wait + 100 );
}

document.addEventListener(
	'cancel',
	( event ) => {
		const dialog = event.target;
		if ( dialog instanceof HTMLDialogElement && dialog.classList.contains( 'mizzey-overlay' ) && event.cancelable ) {
			event.preventDefault();
			closeOverlay( dialog );
		}
	},
	true
);

const isRtl = ( el ) => getComputedStyle( el ).direction === 'rtl';

/* Rings for the keyboard only (K-5): an overlay opened by a press focuses itself, closed by one it refocuses its
   opener, both without a ring; watched on `open`, so overlays other scripts open follow too. Drag to close and the
   level push are overlay-motion.js, loaded on a press on an opener, an overlay opening or a touch on one (D-21). */
let byPointer = false;
let pressed = null;
let motion = null;
let loading = null;
function loadMotion() {
	loading =
		loading ||
		import( 'mizzey-theme/overlay-motion' )
			// No import map entry (the component preview): beside this file.
			.catch( () => import( new URL( 'overlay-motion.js', import.meta.url ).href ) )
			.then( ( m ) => {
				m.init( closeOverlay );
				return ( motion = m );
			} );
	return loading;
}
document.addEventListener( 'pointerdown', ( event ) => {
	const t = event.target instanceof Element ? event.target : null;
	byPointer = true;
	pressed = t && t.closest( 'a[href], button, [tabindex], input, select, textarea, summary' );
	if ( t && t.closest( '[aria-haspopup="dialog"]' ) ) {
		loadMotion();
	}
	if ( t && 'touch' === event.pointerType && event.isPrimary && t.closest( 'dialog.mizzey-overlay[open] .mizzey-overlay__panel' ) ) {
		( motion ? Promise.resolve( motion ) : loadMotion() ).then( ( m ) => m.start( event ) );
	}
}, true );
document.addEventListener( 'keydown', () => {
	byPointer = false;
}, true );

/* The phone's feel (haptics.js, touch only) and the steppers' (stepper.js, on a page that has one), once the page has
   loaded, with the toasts of a page that adds to the cart: none is in the page's script budget (D-21). The console
   warning (the site plugin's mizzey-site/console, specs/085) comes at the same moment, on every page. */
function loadFeel() {
	import( 'mizzey-site/console' ).catch( () => {} );
	if ( matchMedia( '(any-pointer: coarse)' ).matches || navigator.maxTouchPoints > 0 ) {
		import( 'mizzey-theme/haptics' ).catch( () => {} );
		// There before the first sheet opens: the browser's Back must close it.
		loadMotion().catch( () => {} );
	}
	if ( document.querySelector( STEPS ) ) {
		steppers();
	}
}

/* A refusal is said at once, whatever the network. */
const STEPS = '.mizzey-buy__stepper, .wp-block-woocommerce-cart';
function steppers() {
	import( 'mizzey-theme/stepper' ).catch( () => {} );
	import( 'mizzey-theme/toast' ).catch( () => {} );
}
/* A page with steppers reached in place (spec 071) has their scripts at once; a page loaded in full, after loading. */
( window.inPlaceNavigation ||= [] ).push( ( n ) => n.register( 'steppers', { selector: STEPS, mount: ( root, at ) => at.first || steppers() } ) );

const openers = new WeakMap();

// The mousedown sent after a touch (which already acted) does not move focus in an overlay.
let touchUp = -1e4;
document.addEventListener( 'pointerup', ( event ) => {
	if ( 'touch' === event.pointerType ) {
		touchUp = event.timeStamp;
	}
}, true );
document.addEventListener( 'mousedown', ( event ) => {
	const t = event.target;
	if ( event.timeStamp - touchUp < 1000 && t instanceof Element && t.closest( 'dialog.mizzey-overlay[open]' ) && ! t.closest( 'input, textarea, select, [contenteditable]' ) ) {
		event.preventDefault();
	}
}, true );

const quietFocus = ( el ) => el.focus( { preventScroll: true, focusVisible: false } );

new MutationObserver( ( records ) => {
	for ( const { target: dialog } of records ) {
		if ( ! ( dialog instanceof HTMLDialogElement ) ) {
			continue;
		}
		// The browser's Back closes it, on a phone (overlay-motion.js).
		if ( dialog.open ) {
			loadMotion().then( ( m ) => m.shown( dialog ) );
		} else if ( motion ) {
			motion.hidden( dialog );
		}
		if ( ! dialog.classList.contains( 'mizzey-overlay' ) ) {
			continue;
		}
		if ( dialog.open ) {
			loadMotion().then( ( m ) => m.release( dialog ) );
			const opener = pressed && ! dialog.contains( pressed ) ? pressed : null;
			if ( opener ) {
				openers.set( dialog, opener );
			}
			if ( byPointer ) {
				if ( ! dialog.hasAttribute( 'tabindex' ) ) {
					dialog.tabIndex = -1;
				}
				quietFocus( dialog );
			}
		} else if ( byPointer ) {
			// Only where the platform's return misses the opener (WebKit) or rings.
			const opener = openers.get( dialog );
			const active = document.activeElement;
			if ( opener && opener.isConnected && ( active !== opener || opener.matches( ':focus-visible' ) ) ) {
				if ( active === opener ) {
					opener.blur();
				}
				quietFocus( opener );
			}
		}
	}
} ).observe( document.documentElement, { subtree: true, attributes: true, attributeFilter: [ 'open' ] } );

function activateTab( tab ) {
	const list = tab.closest( '[role="tablist"]' );
	const tabs = [ ...list.querySelectorAll( '[role="tab"]' ) ];
	tabs.forEach( ( item ) => {
		const selected = item === tab;
		item.setAttribute( 'aria-selected', selected );
		item.tabIndex = selected ? 0 : -1;
		const panel = document.getElementById( item.getAttribute( 'aria-controls' ) );
		if ( panel ) {
			panel.hidden = ! selected;
		}
	} );
	list.style.setProperty( '--mizzey-tab-index', tabs.indexOf( tab ) );
}

function selectParts( el ) {
	const root = el.closest( '.mizzey-select' );
	return {
		root,
		button: root.querySelector( '.mizzey-select__button' ),
		list: root.querySelector( '[role="listbox"]' ),
		options: [ ...root.querySelectorAll( '[role="option"]' ) ],
		input: root.querySelector( 'input[type="hidden"]' ),
		value: root.querySelector( '.mizzey-select__value' ),
	};
}

function setActive( parts, index ) {
	const count = parts.options.length;
	const next = ( ( index % count ) + count ) % count;
	parts.options.forEach( ( option, i ) => option.classList.toggle( 'is-active', i === next ) );
	parts.button.setAttribute( 'aria-activedescendant', parts.options[ next ].id );
	parts.options[ next ].scrollIntoView( { block: 'nearest' } );
	return next;
}

function openList( parts, open ) {
	parts.list.hidden = ! open;
	parts.button.setAttribute( 'aria-expanded', open );
	if ( open ) {
		const selected = parts.options.findIndex( ( o ) => o.getAttribute( 'aria-selected' ) === 'true' );
		setActive( parts, Math.max( 0, selected ) );
	} else {
		parts.button.removeAttribute( 'aria-activedescendant' );
	}
}

function choose( parts, option ) {
	parts.options.forEach( ( o ) => o.setAttribute( 'aria-selected', o === option ) );
	parts.value.textContent = option.dataset.label || option.textContent.trim();
	if ( parts.input ) {
		parts.input.value = option.dataset.value || '';
		parts.input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}
	openList( parts, false );
	parts.button.focus();
}

/*
 * A picture that fails to load in one of the drawn frames (FRAMES, the same list as components.css): it and its
 * frame are marked data-failed, and the stylesheets of the places the page
 * boards draw (the card, the gallery and its thumbnails, the cart, the mini cart, the order summary, the review photo,
 * the viewer, Order confirmed and the account's thumbnails) paint the no-picture tile from the marked frame. The
 * picture is named "Picture not available" unless it sits in a link, which keeps its own name; the cart's and the mini
 * cart's tile, a link hidden beside the line's name, is then shown as that one picture and read out. The capture phase covers every page and the content in-place
 * navigation puts in later; a picture that failed before this module ran is found at the end of it. A picture that
 * then loads (the viewer's next photo) loses the mark.
 */
const FRAMES = '.mizzey-card__well, .mizzey-gallery__slide, .mizzey-gallery__thumb, .mizzey-reviews__photo, .mizzey-photo-viewer__panel, .mizzey-cart__tile, .mizzey-minicart__tile, .mizzey-checkout__line-tile, .mizzey-received__item-image, .mizzey-hub__thumb';

function picture( { target: img, type } ) {
	const failed = 'error' === type && !! img.currentSrc;
	const frame = img.parentElement;
	// Only the drawn frames: a picture in written content, a banner or the page itself is left as it is, and a
	// place whose data-failed is a message keeps it. A new picture that loads in a marked frame clears the frame.
	if ( 'IMG' === img.tagName && frame && frame.matches( FRAMES ) && ( failed || img.hasAttribute( 'data-failed' ) || frame.hasAttribute( 'data-failed' ) ) ) {
		img.toggleAttribute( 'data-failed', failed );
		frame.toggleAttribute( 'data-failed', failed );
		img.ariaLabel = failed && ! img.closest( 'a' ) ? state.pictureGone : null;
		if ( frame.matches( '.mizzey-cart__tile, .mizzey-minicart__tile' ) ) {
			frame.ariaHidden = failed ? null : 'true';
			frame.role = failed ? 'img' : null;
			frame.ariaLabel = failed ? state.pictureGone : null;
		}
	}
}

addEventListener( 'error', picture, true );
document.addEventListener( 'load', picture, true );

const { state } = store( 'mizzey/ui', {
	actions: {
		/* Overlays. showModal() does the rest: it moves focus in, makes the page behind inert and gives focus back to
		   the control that opened it; closeOverlay() plays the way out first, on Escape too. */
		open: withSyncEvent( ( event ) => {
			const { target } = getContext();
			const dialog = document.getElementById( target );
			if ( ! dialog || dialog.open ) {
				return;
			}
			event.preventDefault();
			dialog.showModal();
		} ),
		/* For the other stores (the product card's picker, the cookie preferences):
		   store( 'mizzey/ui' ).actions.closeOverlay( dialog ). */
		closeOverlay,
		close() {
			closeOverlay( getElement().ref.closest( 'dialog' ) );
		},
		/* A press on the scrim closes, only when it starts there too: a text selection dragged out of a field onto
		   the scrim ends with a click on the dialog, and must not close it. */
		scrimDown: withSyncEvent( ( event ) => {
			const { ref } = getElement();
			pressedOnScrim.set( ref, event.target === ref );
		} ),
		backdrop: withSyncEvent( ( event ) => {
			const { ref } = getElement();
			const started = pressedOnScrim.get( ref );
			pressedOnScrim.delete( ref );
			if ( event.target === ref && started ) {
				closeOverlay( ref );
			}
		} ),

		/* Notices: the close control removes its notice. */
		dismiss() {
			getElement().ref.closest( '.mizzey-notice, .mizzey-sitewide' )?.remove();
		},

		/* Tabs. */
		selectTab: withSyncEvent( ( event ) => {
			activateTab( event.currentTarget );
		} ),
		tabKey: withSyncEvent( ( event ) => {
			const tab = event.currentTarget;
			const tabs = [ ...tab.closest( '[role="tablist"]' ).querySelectorAll( '[role="tab"]' ) ];
			const index = tabs.indexOf( tab );
			const rtl = isRtl( tab );
			const moves = {
				[ rtl ? 'ArrowLeft' : 'ArrowRight' ]: index + 1,
				[ rtl ? 'ArrowRight' : 'ArrowLeft' ]: index - 1,
				Home: 0,
				End: tabs.length - 1,
			};
			if ( ! ( event.key in moves ) ) {
				return;
			}
			event.preventDefault();
			const next = tabs[ ( moves[ event.key ] + tabs.length ) % tabs.length ];
			activateTab( next );
			next.focus();
		} ),

		/* Tooltips: Escape hides the tooltip without moving focus; leaving the control resets it. */
		tipKey: withSyncEvent( ( event ) => {
			if ( event.key === 'Escape' ) {
				getElement().ref.classList.add( 'is-dismissed' );
			}
		} ),
		tipReset() {
			getElement().ref.classList.remove( 'is-dismissed' );
		},

		/* Switch. */
		toggle() {
			const { ref } = getElement();
			ref.setAttribute( 'aria-checked', ref.getAttribute( 'aria-checked' ) !== 'true' );
		},

		/* Select: our own list, the select-only combobox pattern. */
		selectToggle() {
			const parts = selectParts( getElement().ref );
			openList( parts, parts.list.hidden );
		},
		selectKey: withSyncEvent( ( event ) => {
			const parts = selectParts( event.currentTarget );
			const open = ! parts.list.hidden;
			const active = parts.options.findIndex( ( o ) => o.classList.contains( 'is-active' ) );
			switch ( event.key ) {
				case 'ArrowDown':
				case 'ArrowUp':
					event.preventDefault();
					if ( ! open ) {
						openList( parts, true );
					} else {
						setActive( parts, active + ( event.key === 'ArrowDown' ? 1 : -1 ) );
					}
					break;
				case 'Home':
				case 'End':
					if ( open ) {
						event.preventDefault();
						setActive( parts, event.key === 'Home' ? 0 : parts.options.length - 1 );
					}
					break;
				case 'Enter':
				case ' ':
					event.preventDefault();
					if ( open && active >= 0 ) {
						choose( parts, parts.options[ active ] );
					} else {
						openList( parts, true );
					}
					break;
				case 'Escape':
					if ( open ) {
						event.preventDefault();
						event.stopPropagation();
						openList( parts, false );
					}
					break;
				case 'Tab':
					openList( parts, false );
					break;
			}
		} ),
		selectChoose: withSyncEvent( ( event ) => {
			const option = event.target.closest( '[role="option"]' );
			if ( option ) {
				choose( selectParts( option ), option );
			}
		} ),
		selectOutside: withSyncEvent( ( event ) => {
			const { ref } = getElement();
			if ( ! ref.contains( event.target ) ) {
				const parts = selectParts( ref.querySelector( '.mizzey-select__button' ) );
				if ( ! parts.list.hidden ) {
					openList( parts, false );
				}
			}
		} ),
	},
	callbacks: {
		/* The last region on the page (inc/performance.php prints it at the end of the body) has hydrated, so every
		   control before it has too: taps held by early-taps.js are replayed now. */
		ready() {
			document.documentElement.setAttribute( 'data-mizzey-ready', '' );
			document.dispatchEvent( new Event( 'mizzey:ready' ) );
			if ( 'complete' === document.readyState ) {
				setTimeout( loadFeel );
			} else {
				addEventListener( 'load', () => setTimeout( loadFeel ), { once: true } );
			}
		},
	},
} );

[ ...document.images ].forEach( ( img ) => img.complete && ! img.naturalWidth && picture( { target: img, type: 'error' } ) );
