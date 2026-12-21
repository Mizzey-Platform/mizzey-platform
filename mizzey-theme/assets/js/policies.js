/**
 * The terms and the privacy policy in one popup with two tabs (C1-Terms-Popup, the owner's rulings of 13 and 20
 * December 2026), shared by Create an account (account.js imports it) and the checkout's Review step (checkout-page.js
 * imports it on the first press of the consent box or a link, with policies.css). The popup's markup is printed by
 * the page (mizzey-theme/inc/account.php policies_dialog()).
 */

// The last way the shopper used the page: a tap or a click moves the focus with no ring (K-5), keys show it.
let pointer = false;
document.addEventListener( 'pointerdown', () => {
	pointer = true;
}, true );
document.addEventListener( 'keydown', () => {
	pointer = false;
}, true );

// Closes an overlay as Esc does: ui.js plays its way out, or it closes at once when ui.js is not there.
const shut = ( dialog ) => {
	const cancel = new Event( 'cancel', { cancelable: true } );
	dialog.dispatchEvent( cancel );
	if ( ! cancel.defaultPrevented && dialog.open ) {
		dialog.close();
	}
};

// The terms and the privacy policy in one popup with two tabs (the owner's ruling of 13 December 2026, as
// C1-Terms-Popup draws it). The one link and pressing the consent box open it; I agree turns active only once the end
// of both tabs was reached, ticks the box and closes; the close button, Escape and the scrim close without agreeing.
// What was read is remembered while the page is open. The dialog traps the focus (showModal) and gives it back to
// what opened it. Without this script the link opens the terms page and the box is a normal box.
export const policies = ( root, options = {} ) => {
	const box = options.box || root.querySelector( 'input[name="mizzey_terms"]' );
	if ( undefined !== options.pointer ) {
		pointer = options.pointer;
	}
	const dialog = document.getElementById( 'mizzey-policies' );
	if ( ! box || ! dialog || ! window.HTMLDialogElement ) {
		return null;
	}
	let messages = {};
	try {
		messages = JSON.parse( root.dataset.messages || '{}' ).policies || {};
	} catch ( e ) {
		messages = {};
	}
	const wide = window.matchMedia( '(min-width: 1024px)' );
	const tabs = [ ...dialog.querySelectorAll( '[data-mizzey-policy-tab]' ) ];
	const kinds = tabs.map( ( tab ) => tab.dataset.mizzeyPolicyTab );
	const panel = ( kind ) => dialog.querySelector( '[data-mizzey-policy-text="' + kind + '"]' );
	const agree = dialog.querySelector( '[data-mizzey-policy-agree]' );
	const next = dialog.querySelector( '[data-mizzey-policy-next]' );
	const status = dialog.querySelector( '[data-mizzey-policy-status]' );
	const count = dialog.querySelector( '[data-mizzey-policy-count]' );
	const progress = dialog.querySelector( '[data-mizzey-policy-progress]' );
	const close = dialog.querySelector( '.mizzey-overlay__header button' );
	const read = new Set( box.checked ? kinds : [] );
	let current = kinds[ 0 ];
	let back = null;
	const say = () => {
		const done = read.size;
		const all = kinds.every( ( kind ) => read.has( kind ) );
		if ( status ) {
			status.textContent = all ? messages.both || '' : read.has( 'terms' ) ? messages.terms || '' : messages.start || '';
		}
		if ( count ) {
			count.textContent = ( messages.count || [] )[ done ] || '';
		}
		tabs.forEach( ( tab ) => {
			const on = read.has( tab.dataset.mizzeyPolicyTab );
			tab.classList.toggle( 'is-read', on );
			const said = tab.querySelector( '[data-mizzey-policy-read]' );
			if ( said ) {
				said.textContent = on ? ( 'string' === typeof messages.comma ? messages.comma : ', ' ) + ( messages.read || '' ) : '';
			}
		} );
		// I agree is not shown until both are read (C1-Account-Motion-Additions 5.6, C1-Terms-Popup 14 Dec).
		if ( agree ) {
			agree.disabled = ! all;
			agree.hidden = ! all;
		}
		if ( next ) {
			next.hidden = all || ! read.has( current ) || current === kinds[ kinds.length - 1 ];
		}
		dialog.dataset.read = String( done );
	};
	// How far down the open tab the reader is, for the line under the tabs; the end reached marks the tab read.
	const reached = () => {
		const text = panel( current );
		if ( ! text ) {
			return;
		}
		const room = text.scrollHeight - text.clientHeight;
		const share = room <= 2 ? 1 : Math.min( 1, text.scrollTop / room );
		if ( progress ) {
			progress.style.inlineSize = ( share * 100 ).toFixed( 1 ) + '%';
		}
		const end = share >= 1 || room - text.scrollTop <= 2;
		// At the end the fade goes, so the end marker shows whole, 24 above the footer (au-terms-popup).
		text.parentElement.classList.toggle( 'is-end', end );
		if ( end ) {
			if ( ! read.has( current ) ) {
				read.add( current );
				const before = count ? count.textContent : '';
				say();
				fresh( current, before );
			}
		}
	};
	const tokens = () => getComputedStyle( document.documentElement );
	const ms = ( name ) => parseFloat( tokens().getPropertyValue( name ) ) || 0;
	const still = () => window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	// A tab just read (C1-Account-Motion-Additions 5.6): its tick grows from 60% and draws, the count rolls to the new
	// number; with both read, the sentence changes and I agree fades in, Indigo, then lets one soft ring go, once
	// (account.css). Reduced motion: the tick, the sentence and the button fade in together in 200 ms.
	const fresh = ( kind, before ) => {
		const tab = tabs[ kinds.indexOf( kind ) ];
		tab.classList.add( 'is-fresh' );
		if ( count && count.animate && ! still() && before !== count.textContent ) {
			count.animate(
				[ { opacity: 0, transform: 'translateY(var(--mizzey-space-2))' }, { opacity: 1, transform: 'none' } ],
				{ duration: ms( '--mizzey-motion-duration-4' ), easing: tokens().getPropertyValue( '--mizzey-motion-easing-out' ).trim() || 'ease-out' }
			);
		}
		if ( kinds.every( ( one ) => read.has( one ) ) && agree ) {
			agree.classList.add( 'is-ready' );
			if ( status && status.animate ) {
				status.animate( [ { opacity: 0 }, { opacity: 1 } ], still()
					? { duration: ms( '--mizzey-motion-duration-account-fade' ) }
					: { duration: ms( '--mizzey-motion-duration-6' ), delay: ms( '--mizzey-motion-duration-4' ), fill: 'backwards' } );
			}
		}
	};
	// The tab change (C1-Account-Motion-Additions 5.5): the indicator glides to the new tab in 450 ms, stretching to
	// 135% on the way, the label colours cross, the old text fades out in 120 ms and the new one fades in, from the top
	// of its own scroll, by 450 ms. Reduced motion: the indicator is simply under the new tab and the texts cross-fade
	// in 200 ms. A browser that cannot move the indicator lets it jump.
	let turning = null;
	// Each text a tab brings in starts from its top (5.5); a tab read before keeps its tick.
	const showPanel = ( top ) => {
		kinds.forEach( ( one ) => {
			panel( one ).hidden = one !== current;
		} );
		if ( top ) {
			panel( current ).scrollTop = 0;
		}
	};
	const glide = ( from, to ) => {
		const dx = from.getBoundingClientRect().left - to.getBoundingClientRect().left;
		const timing = { duration: ms( '--mizzey-motion-duration-7' ), easing: tokens().getPropertyValue( '--mizzey-motion-easing-out' ).trim() || 'ease-out', pseudoElement: '::after' };
		try {
			to.animate( [ { transform: 'translateX(' + dx + 'px)' }, { transform: 'none' } ], timing );
			to.animate( [ { scale: '1 1' }, { scale: '1.35 1', offset: 0.4 }, { scale: '1 1' } ], { ...timing, easing: 'linear' } );
		} catch ( e ) {
			// The indicator jumps.
		}
	};
	const select = ( kind, focus ) => {
		const before = current;
		current = kind;
		tabs.forEach( ( tab ) => {
			const on = tab.dataset.mizzeyPolicyTab === kind;
			tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			tab.tabIndex = on ? 0 : -1;
		} );
		if ( focus ) {
			tabs[ kinds.indexOf( kind ) ].focus( { focusVisible: ! pointer } );
		}
		say();
		if ( turning ) {
			turning.cancel();
			turning = null;
		}
		const change = dialog.open && before !== kind && panel( before ).animate;
		if ( ! change || still() ) {
			showPanel( before !== kind || panel( kind ).hidden );
			if ( change ) {
				panel( kind ).animate( [ { opacity: 0 }, { opacity: 1 } ], { duration: ms( '--mizzey-motion-duration-account-fade' ) } );
			}
			window.requestAnimationFrame( reached );
			return;
		}
		glide( tabs[ kinds.indexOf( before ) ], tabs[ kinds.indexOf( kind ) ] );
		const out = panel( before ).hidden ? null : panel( before );
		turning = out ? out.animate( [ { opacity: 1 }, { opacity: 0 } ], { duration: ms( '--mizzey-motion-duration-2' ), fill: 'forwards' } ) : null;
		const turned = () => {
			if ( out ) {
				turning = null;
				out.getAnimations().forEach( ( one ) => one.cancel() );
			}
			showPanel( true );
			panel( current ).animate( [ { opacity: 0 }, { opacity: 1 } ], { duration: ms( '--mizzey-motion-duration-4' ), delay: ms( '--mizzey-motion-duration-2' ), fill: 'backwards' } );
			window.requestAnimationFrame( reached );
		};
		if ( turning ) {
			turning.finished.then( turned, () => {} );
		} else {
			turned();
		}
	};
	// The dialog on desktop, the sheet below it; an open popup follows the width (a resize or a rotation), so I agree
	// stays inside the panel.
	const fit = () => {
		dialog.classList.toggle( 'mizzey-overlay--dialog', wide.matches );
		dialog.classList.toggle( 'mizzey-overlay--sheet', ! wide.matches );
		dialog.classList.toggle( 'mizzey-overlay--sheet-full', ! wide.matches );
	};
	wide.addEventListener( 'change', () => {
		if ( dialog.open ) {
			fit();
			window.requestAnimationFrame( reached );
		}
	} );
	const show = ( from ) => {
		if ( dialog.open ) {
			return;
		}
		// A link that names its page (the checkout's two) opens on that page's tab.
		const named = from && from.dataset ? from.dataset.mizzeyPolicies : '';
		if ( kinds.includes( named ) ) {
			current = named;
		}
		fit();
		back = from;
		dialog.showModal();
		select( current, false );
		// Opened again, the text is at its top too.
		panel( current ).scrollTop = 0;
	};
	kinds.forEach( ( kind ) => panel( kind ).addEventListener( 'scroll', reached, { passive: true } ) );
	tabs.forEach( ( tab, i ) => {
		tab.addEventListener( 'click', () => select( tab.dataset.mizzeyPolicyTab, false ) );
		tab.addEventListener( 'keydown', ( event ) => {
			const rtl = 'rtl' === getComputedStyle( tab ).direction;
			const step = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1, Home: -i, End: tabs.length - 1 - i }[ event.key ];
			if ( undefined === step ) {
				return;
			}
			event.preventDefault();
			select( kinds[ ( i + step + kinds.length ) % kinds.length ], true );
		} );
	} );
	if ( next ) {
		next.addEventListener( 'click', () => select( next.dataset.mizzeyPolicyNext, true ) );
	}
	// The page's own close and scrim actions do not reach a card swapped in place, so they are set here too.
	if ( close ) {
		close.addEventListener( 'click', () => shut( dialog ) );
	}
	dialog.addEventListener( 'click', ( event ) => {
		if ( event.target === dialog ) {
			shut( dialog );
		}
	} );
	dialog.addEventListener( 'close', () => {
		// The moments of 5.6 play once: opened again, the popup stands still.
		tabs.forEach( ( tab ) => tab.classList.remove( 'is-fresh' ) );
		if ( agree ) {
			agree.classList.remove( 'is-ready' );
		}
		if ( back ) {
			back.focus( { focusVisible: ! pointer } );
			back = null;
		}
	} );
	if ( agree ) {
		agree.addEventListener( 'click', () => {
			if ( ! kinds.every( ( kind ) => read.has( kind ) ) ) {
				return;
			}
			box.checked = true;
			box.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			back = box;
			shut( dialog );
		} );
	}
	root.querySelectorAll( 'a[data-mizzey-policies]' ).forEach( ( link ) => {
		link.setAttribute( 'aria-haspopup', 'dialog' );
		link.setAttribute( 'aria-controls', 'mizzey-policies' );
		link.addEventListener( 'click', ( event ) => {
			if ( event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
				return;
			}
			event.preventDefault();
			show( link );
		} );
	} );
	// Pressing the box opens the popup; I agree ticks it. A ticked box unticks as a normal box. A signed-in shopper
	// whose consent to these versions is recorded (options.direct, the owner's ruling of 20 December 2026) ticks it
	// directly; the links still open the popup.
	box.addEventListener( 'click', ( event ) => {
		if ( box.checked && ! options.direct ) {
			event.preventDefault();
			show( box );
		}
	} );
	say();
	return { show };
};
