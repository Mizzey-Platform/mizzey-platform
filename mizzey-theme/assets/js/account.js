/**
 * The sign-in card (specs/068, slice 3): tabs that switch in place, show or hide the password, the name on the
 * member card, and the drawn field errors. Without this script both forms still work: the tabs are links and the
 * browser checks the required fields. The code step (slice 4) and the card's forms answer in place (see the end).
 */

// Each part of the page is set up by its own function over the part of the page given, so a card swapped in place
// (below) is set up the same way as the page the browser opened.

// What a part does when the browser shows this page again from its memory (Back): set up again with each swap.
const shownAgain = new Set();
window.addEventListener( 'pageshow', ( event ) => {
	if ( event.persisted ) {
		shownAgain.forEach( ( again ) => again() );
	}
} );

// A screen that ends a step (password changed, a link that can't be used, sign-in required): its heading takes the
// focus, as the boards note, so a screen reader starts there. No ring shows: the heading is not a control.
const heading = ( scope ) => {
	const title = scope.querySelector( '[data-mizzey-focus]' );
	if ( title ) {
		title.focus( { preventScroll: true } );
	}
};

// One dot of the i-dot loader (components.php loader()).
const idot = () => {
	const svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
	svg.setAttribute( 'class', 'mizzey-loader__dot' );
	svg.setAttribute( 'viewBox', '680 406.75 73.5 63.25' );
	svg.setAttribute( 'fill', 'currentColor' );
	svg.setAttribute( 'focusable', 'false' );
	svg.setAttribute( 'aria-hidden', 'true' );
	const path = document.createElementNS( 'http://www.w3.org/2000/svg', 'path' );
	path.setAttribute( 'd', 'M692.62,406.81h48.33c8.47,0,14.5,8.22,11.96,16.3l-11.92,38c-1.64,5.23-6.49,8.79-11.97,8.79h-24.75c-5.52,0-10.38-3.6-12-8.87l-11.65-38C678.15,414.97,684.18,406.81,692.62,406.81Z' );
	svg.append( path );
	return svg;
};

// A button with `data-mizzey-busy` while its form waits for the server (C1-Sign-Up-Flow "au-register, ready, then
// waiting"; C1-Account-Motion-Additions 5.4): its words give way to the i-dot loader alone, named by the busy word, and
// it keeps its width. Gives back a function that puts the words back.
const waiting = ( button ) => {
	if ( ! button || undefined === button.dataset.mizzeyBusy || 'true' === button.getAttribute( 'aria-busy' ) ) {
		return () => {};
	}
	const resting = [ ...button.childNodes ];
	// The layout width, not the drawn one: a mouse press scales the button down while it is held.
	const width = parseFloat( window.getComputedStyle( button ).inlineSize );
	button.style.minInlineSize = ( width > 0 ? width : button.offsetWidth ) + 'px';
	const loader = document.createElement( 'span' );
	loader.className = 'mizzey-loader';
	loader.setAttribute( 'role', 'img' );
	loader.setAttribute( 'aria-label', button.dataset.mizzeyBusy );
	loader.append( idot(), idot(), idot() );
	button.replaceChildren( loader );
	button.setAttribute( 'aria-busy', 'true' );
	return () => {
		button.replaceChildren( ...resting );
		button.removeAttribute( 'aria-busy' );
		button.style.minInlineSize = '';
	};
};

// The password meter (the owner's ruling of 13 December 2026, as C1-Sign-Up-Flow draws it): four segments, the level
// word and one hint line. WordPress's own zxcvbn script loads on the field's first focus, never with the page, and
// scores the password with the words the server counts against it (PasswordRules.php): "mizzey", the account's email,
// name and phone, and on Create an account the email typed. Shorter than the minimum is Weak whatever the score.
let zxcvbnLoading = null;
const loadZxcvbn = ( src ) => {
	if ( window.zxcvbn ) {
		return Promise.resolve( window.zxcvbn );
	}
	if ( ! zxcvbnLoading ) {
		zxcvbnLoading = new Promise( ( resolve, reject ) => {
			const script = document.createElement( 'script' );
			script.src = src;
			script.async = true;
			script.onload = () => ( window.zxcvbn ? resolve( window.zxcvbn ) : reject( new Error( 'zxcvbn' ) ) );
			script.onerror = () => {
				zxcvbnLoading = null;
				reject( new Error( 'zxcvbn' ) );
			};
			document.head.appendChild( script );
		} );
	}
	return zxcvbnLoading;
};
// The words of one typed value, split as PasswordRules::words() splits them: the whole value; for an email its local
// part and the local part's pieces around a + - or _; the parts of the whole value between letters and digits (3 bytes
// or more, as PHP's strlen counts); and its digits when there are 6 or more. The meter only guides: the server's score
// decides.
const bytes = ( text ) => new TextEncoder().encode( text ).length;
const inputWords = ( value ) => {
	const input = String( value || '' ).trim().toLowerCase();
	if ( '' === input ) {
		return [];
	}
	const long = ( part ) => bytes( part ) >= 3;
	const found = [ input ];
	if ( input.includes( '@' ) ) {
		const local = input.split( '@' )[ 0 ];
		found.push( local, ...local.split( /[+\-_]+/ ).filter( long ) );
	}
	found.push( ...input.split( /[^\p{L}\p{Nd}]+/u ).filter( long ) );
	const digits = input.replace( /\D+/g, '' );
	if ( digits.length >= 6 ) {
		found.push( digits );
	}
	return found;
};
const emailWords = ( value ) => ( String( value || '' ).includes( '@' ) ? inputWords( value ) : [] );
// The server scores only the first 40 characters (PasswordRules::JUDGED); so does the meter.
const JUDGED = 40;
const LEVELS = [ 'weak', 'weak', 'fair', 'good', 'strong' ];
const level = ( score, value, min ) => ( [ ...value ].length < min ? 'weak' : LEVELS[ Math.max( 0, Math.min( 4, score ) ) ] );
const strength = ( box, messages ) => {
	const input = document.getElementById( box.dataset.mizzeyStrength );
	if ( ! input ) {
		return;
	}
	let words = [];
	try {
		words = JSON.parse( box.dataset.words || '[]' );
	} catch ( e ) {
		words = [];
	}
	const min = parseInt( box.dataset.min || '10', 10 );
	const form = input.form;
	const typedEmail = form ? form.querySelector( 'input[type="email"], input[name="email"]' ) : null;
	// Profile and Create an account: the names typed in the same form count too, as PasswordRules::details() and
	// PasswordRules::registration() count them.
	const typedNames = form ? [ ...form.querySelectorAll( 'input[name="account_first_name"], input[name="account_last_name"], input[name="mizzey_first_name"], input[name="mizzey_last_name"]' ) ] : [];
	const bar = box.querySelector( '[data-mizzey-strength-bar]' );
	const word = box.querySelector( '[data-mizzey-strength-level]' );
	const hint = box.querySelector( '[data-mizzey-strength-hint]' );
	const segments = [ ...box.querySelectorAll( '.mizzey-strength__segment' ) ];
	const described = ( input.getAttribute( 'aria-describedby' ) || '' ).split( /\s+/ ).filter( Boolean );
	if ( ! described.includes( box.id ) ) {
		input.setAttribute( 'aria-describedby', [ ...described, box.id ].join( ' ' ) );
	}
	// Create an account and the Profile's password card draw the meter before a key is typed (C1-Sign-Up-Flow,
	// C1-Profile-Reorganised): four empty segments and the field's helper as its words, in place of the helper line
	// under the field (CSS hides that line while the meter shows).
	const helper = box.closest( '[data-mizzey-auth-form="register"], .mizzey-profile' ) && input.closest( '.mizzey-field' ) ? input.closest( '.mizzey-field' ).querySelector( '.mizzey-field__helper' ) : null;
	const idle = helper ? helper.textContent.trim() : '';
	if ( idle ) {
		box.dataset.ready = '';
	}
	let score = null;
	const update = () => {
		const value = input.value;
		if ( null === score && window.zxcvbn ) {
			score = window.zxcvbn;
		}
		if ( '' === value || null === score ) {
			box.hidden = ! idle || 'true' === input.getAttribute( 'aria-invalid' );
			box.dataset.level = '';
			segments.forEach( ( segment ) => segment.classList.remove( 'is-on' ) );
			if ( bar ) {
				bar.setAttribute( 'aria-label', '' );
			}
			if ( word ) {
				word.textContent = '';
			}
			if ( hint ) {
				// The field's own helper already describes the input: the copy is for the eye only.
				hint.textContent = idle;
				hint.setAttribute( 'aria-hidden', 'true' );
			}
			return;
		}
		const names = typedNames.map( ( field ) => field.value.trim() ).filter( Boolean );
		const typed = [ ...( typedEmail ? emailWords( typedEmail.value ) : [] ), ...names.flatMap( inputWords ), ...( names.length > 1 ? inputWords( names.join( '' ).replace( /\s+/gu, '' ) ) : [] ) ];
		const now = level( score( [ ...value ].slice( 0, JUDGED ).join( '' ), [ ...words, ...typed ] ).score, value, min );
		const filled = { weak: 1, fair: 2, good: 3, strong: 4 }[ now ];
		// In the error state the field's error line speaks alone (C1-Sign-Up-Flow): the meter hides, its level still
		// kept for the form's own check.
		box.hidden = 'true' === input.getAttribute( 'aria-invalid' );
		box.dataset.level = now;
		segments.forEach( ( segment, i ) => segment.classList.toggle( 'is-on', i < filled ) );
		const name = ( messages.strength || {} )[ now ] || '';
		if ( bar ) {
			bar.setAttribute( 'aria-label', ( messages.bar || '%s' ).replace( '%s', name ) );
		}
		if ( word ) {
			word.textContent = name;
		}
		if ( hint ) {
			// From 40 characters on, more characters change nothing (only the first 40 are judged): no "add characters".
			const long = 'weak' === now && [ ...value ].length >= JUDGED;
			hint.textContent = long ? '' : ( messages.hints || {} )[ now ] || '';
			hint.removeAttribute( 'aria-hidden' );
		}
	};
	input.addEventListener(
		'focus',
		() => {
			loadZxcvbn( box.dataset.script )
				.then( ( zxcvbn ) => {
					score = zxcvbn;
					update();
				} )
				.catch( () => {} );
		},
		{ once: true }
	);
	input.addEventListener( 'input', update );
	if ( typedEmail ) {
		typedEmail.addEventListener( 'input', update );
	}
	typedNames.forEach( ( field ) => field.addEventListener( 'input', update ) );
	// Marked or cleared by any path (the form's own check, an answer in place): the meter follows at once.
	if ( window.MutationObserver ) {
		new MutationObserver( update ).observe( input, { attributes: true, attributeFilter: [ 'aria-invalid' ] } );
	}
	// A form answered in place gets back the new password the shopper typed: once zxcvbn is loaded, the meter scores
	// it straight away instead of waiting for another focus.
	if ( '' !== input.value || idle ) {
		update();
	}
};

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
const policies = ( root ) => {
	const box = root.querySelector( 'input[name="mizzey_terms"]' );
	const dialog = document.getElementById( 'mizzey-policies' );
	if ( ! box || ! dialog || ! window.HTMLDialogElement ) {
		return;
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
	// Pressing the box opens the popup; I agree ticks it. A ticked box unticks as a normal box.
	box.addEventListener( 'click', ( event ) => {
		if ( box.checked ) {
			event.preventDefault();
			show( box );
		}
	} );
	say();
};

const card = ( root ) => {
	let messages = {};
	try {
		messages = JSON.parse( root.dataset.messages || '{}' );
	} catch ( e ) {
		messages = {};
	}

	// Tabs: switch the panel in place and keep the address, so a reload opens the same tab.
	const tabs = [ ...root.querySelectorAll( '[data-mizzey-auth-tab]' ) ];
	const list = root.querySelector( '.mizzey-tabs__list' );
	const open = ( name, focus ) => {
		tabs.forEach( ( tab, index ) => {
			const on = tab.dataset.mizzeyAuthTab === name;
			const panel = document.getElementById( tab.getAttribute( 'aria-controls' ) );
			if ( on ) {
				tab.setAttribute( 'aria-current', 'page' );
				if ( list ) {
					list.style.setProperty( '--mizzey-tab-index', String( index ) );
				}
			} else {
				tab.removeAttribute( 'aria-current' );
			}
			if ( panel ) {
				panel.hidden = ! on;
			}
		} );
		say( '' );
		const url = new URL( window.location.href );
		url.searchParams.set( 'tab', name );
		window.history.replaceState( null, '', url );
		here = place( url.href );
		if ( focus ) {
			const first = document.querySelector( '#mizzey-auth-' + name + ' input:not([type="hidden"])' );
			if ( first ) {
				first.focus( { preventScroll: true } );
			}
		}
	};
	tabs.forEach( ( tab ) => {
		tab.addEventListener( 'click', ( event ) => {
			if ( event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
				return;
			}
			event.preventDefault();
			open( tab.dataset.mizzeyAuthTab, false );
		} );
	} );

	// Show or hide the password.
	root.querySelectorAll( '[data-mizzey-auth-show]' ).forEach( ( button ) => {
		const field = button.closest( '.mizzey-field' );
		const input = field && field.querySelector( 'input' );
		if ( ! input ) {
			return;
		}
		const show = button.textContent;
		button.hidden = false;
		button.addEventListener( 'click', () => {
			const visible = 'password' === input.type;
			input.type = visible ? 'text' : 'password';
			button.textContent = visible ? button.dataset.hide : show;
			button.setAttribute( 'aria-pressed', visible ? 'true' : 'false' );
		} );
	} );

	// One polite announcement of how many fields need attention, after a submit that found problems (the owner's
	// ruling of 7 December 2026: no summary above the form). Emptied first so the same count is said again.
	const attention = root.querySelector( '[data-mizzey-auth-attention]' );
	function say( text ) {
		if ( ! attention ) {
			return;
		}
		attention.textContent = '';
		if ( text ) {
			window.setTimeout( () => {
				attention.textContent = text;
			}, 50 );
		}
	}
	const count = ( n ) => ( messages.attention || {} )[ String( Math.min( n, 9 ) ) ] || '';

	// Field errors as drawn, in place of the browser's bubbles: the error icon and the words, in the error colour.
	const statusIcon = root.querySelector( 'template[data-mizzey-auth-status]' );
	const words = ( message ) => {
		const icon = document.createElement( 'span' );
		icon.className = 'mizzey-field__message-icon';
		icon.setAttribute( 'aria-hidden', 'true' );
		const svg = statusIcon && statusIcon.content.querySelector( 'svg' );
		if ( svg ) {
			icon.append( svg.cloneNode( true ) );
		}
		const text = document.createElement( 'span' );
		text.className = 'mizzey-field__message-text';
		text.textContent = message;
		return [ icon, text ];
	};
	const mark = ( input, message ) => {
		const field = input.closest( '.mizzey-field' );
		const holder = field || input.closest( '.mizzey-auth__terms' );
		const line = holder && holder.querySelector( '.mizzey-field__message, .mizzey-field__helper' );
		if ( field ) {
			field.classList.toggle( 'is-error', '' !== message );
			// The alert icon inside the field, as the server draws it (field() in components.php).
			let status = field.querySelector( '.mizzey-field__status' );
			if ( message && ! status && statusIcon ) {
				status = statusIcon.content.firstElementChild.cloneNode( true );
				input.after( status );
			} else if ( ! message && status ) {
				status.remove();
			}
			field.classList.toggle( 'mizzey-field--status', '' !== message );
		}
		input.setAttribute( 'aria-invalid', '' !== message ? 'true' : 'false' );
		if ( line ) {
			// A helper line gives way to the error and comes back when it is fixed.
			if ( undefined === line.dataset.helper ) {
				line.dataset.helper = line.classList.contains( 'mizzey-field__helper' ) ? line.textContent : '';
			}
			if ( message ) {
				line.replaceChildren( ...words( message ) );
			} else {
				line.textContent = line.dataset.helper;
			}
			line.classList.toggle( 'is-error', '' !== message );
		}
	};
	const problem = ( input, form ) => {
		if ( 'checkbox' === input.type ) {
			return input.required && ! input.checked ? messages.terms : '';
		}
		const value = input.value.trim();
		if ( 'email' === input.type ) {
			// Create an account words it as C1-Sign-Up-Flow draws it; the sign-in card keeps its own sentence.
			return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( value ) ? '' : ( 'register' === form.dataset.mizzeyAuthForm && messages.signupEmail ? messages.signupEmail : messages.email );
		}
		// Create an account asks for both names (the owner's ruling of 19 December 2026), each with its own sentence.
		if ( 'mizzey_first_name' === input.name || 'mizzey_last_name' === input.name ) {
			return '' === value ? messages[ 'mizzey_first_name' === input.name ? 'first' : 'last' ] || messages.login : '';
		}
		if ( 'username' === input.name && 'sign-in' === form.dataset.mizzeyAuthForm ) {
			return '' === value ? messages.login : '';
		}
		// A new password meets the rules the server applies (PasswordRules.php).
		// Short is said at once. Create an account blocks only on length: its meter shows the level, but the meter and
		// the server's scorer can differ, so the server decides and its refusal comes back in place under the field.
		// The reset form also blocks a password the meter has scored weaker than Good (account.js loads zxcvbn on focus).
		const short = ( value ) => ( [ ...value ].length < 10 ? messages.short || '' : '' );
		const weak = ( value ) => {
			if ( [ ...value ].length < 10 ) {
				return messages.short || '';
			}
			const meter = document.getElementById( input.id + '-strength' );
			return meter && [ 'weak', 'fair' ].includes( meter.dataset.level ) ? messages.weak || '' : '';
		};
		if ( 'password' === input.name ) {
			if ( '' !== input.value ) {
				return 'register' === form.dataset.mizzeyAuthForm ? short( input.value ) : '';
			}
			return 'register' === form.dataset.mizzeyAuthForm ? messages.choose : messages.password;
		}
		if ( 'password_1' === input.name ) {
			return '' === input.value ? messages.choose : weak( input.value );
		}
		return input.required && '' === value ? messages.login : '';
	};
	root.querySelectorAll( '[data-mizzey-auth-form]' ).forEach( ( form ) => {
		form.noValidate = true;
		const inputs = 'profile' === form.dataset.mizzeyAuthForm ? [] : [ ...form.querySelectorAll( 'input[required]' ) ];
		inputs.forEach( ( input ) => {
			input.addEventListener( 'change', () => {
				if ( 'true' === input.getAttribute( 'aria-invalid' ) ) {
					mark( input, problem( input, form ) || '' );
				}
			} );
			// After a refused submit, a value that now passes clears the red border, aria-invalid and the message as it
			// is typed; a new error waits for the next change or submit.
			input.addEventListener( 'input', () => {
				if ( 'true' === input.getAttribute( 'aria-invalid' ) && '' === ( problem( input, form ) || '' ) ) {
					mark( input, '' );
				}
			} );
		} );
		form.addEventListener( 'submit', ( event ) => {
			const found = [];
			inputs.forEach( ( input ) => {
				const message = problem( input, form ) || '';
				mark( input, message );
				if ( message ) {
					found.push( { input, message } );
				}
			} );
			if ( found.length ) {
				event.preventDefault();
				found[ 0 ].input.focus();
				say( count( found.length ) );
				return;
			}
			// A reset request or a new password really sent: one press only, as WooCommerce's own script did (it is
			// not loaded on the card). Disabled after the browser has read the form, so the button's value still goes.
			const send = form.classList.contains( 'lost_reset_password' ) && ( event.submitter || form.querySelector( 'button[type="submit"]' ) );
			if ( send && ! event.defaultPrevented ) {
				window.setTimeout( () => {
					send.disabled = true;
				} );
			}
		} );
	} );

	root.querySelectorAll( '[data-mizzey-strength]' ).forEach( ( box ) => strength( box, messages ) );
	policies( root );

	// Back to a page the browser kept: the button pressed before leaving works again.
	shownAgain.add( () => {
		root.querySelectorAll( 'form.lost_reset_password button[type="submit"]' ).forEach( ( send ) => {
			send.disabled = false;
		} );
	} );

	// The email typed on the sign-in form goes with the shopper to "Forgot your password?" and to the sign-in link
	// request, kept by this browser for this tab only and used once.
	const key = 'mizzey-auth-email';
	const looksLikeEmail = ( value ) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( value );
	const typed = root.querySelector( '[data-mizzey-auth-form="sign-in"] input[name="username"]' );
	if ( typed ) {
		root.querySelectorAll( '.mizzey-auth__forgot a, .mizzey-auth__link-entry' ).forEach( ( link ) => {
			link.addEventListener( 'click', () => {
				const value = typed.value.trim();
				try {
					if ( looksLikeEmail( value ) ) {
						window.sessionStorage.setItem( key, value );
					} else {
						window.sessionStorage.removeItem( key );
					}
				} catch ( e ) {
					// Storage refused (a private window): the next form starts empty.
				}
			} );
		} );
	}
	const target = root.querySelector( '[data-mizzey-auth-form="lost"] input[name="user_login"], [data-mizzey-auth-form="link"] input[name="mizzey_link_email"]' );
	if ( target ) {
		let carried = '';
		try {
			carried = window.sessionStorage.getItem( key ) || '';
			window.sessionStorage.removeItem( key );
		} catch ( e ) {
			carried = '';
		}
		if ( '' === target.value && looksLikeEmail( carried ) ) {
			target.value = carried;
		}
	}
};

// The registration code step (specs/068, slice 4): the six boxes are drawn over one real field, so a screen reader
// meets one field. Typing fills them one digit at a time, a paste fills them only when it holds one six-digit code, and
// the sixth digit sends the code. The wait for a new code and the lock count down; at the end of the wait Send a new
// code appears. Without this script the field is a plain field (the boxes show only once the form is marked enhanced
// here), the wait is the time the page was made, and Send a new code shows after a reload.
const step = ( code ) => {
	const input = code.querySelector( '.mizzey-code__input' );
	const boxes = [ ...code.querySelectorAll( '.mizzey-code__box' ) ];
	const confirm = code.querySelector( 'button[value="confirm"]' );
	const size = boxes.length;
	let sent = false;
	if ( input && size > 0 ) {
		code.setAttribute( 'data-mizzey-code-enhanced', '' );
		// The full row's ring is the keyboard's only (K-5): marked as a key brings the focus, gone on a tap. The row has
		// its own mark: header.js marks any form a focus is in (data-mizzey-key), which would ring it after a tap too.
		input.addEventListener( 'focus', () => code.toggleAttribute( 'data-mizzey-code-key', ! pointer && 'Tab' === lastKey ) );
		input.addEventListener( 'pointerdown', () => code.removeAttribute( 'data-mizzey-code-key' ) );
		// Typing is not moving the focus: once a digit is typed the row's ring goes, so a wrong code kept in the row
		// (and focused again by the answer) shows the red boxes only. Tab back in rings it again.
		input.addEventListener( 'keydown', ( event ) => {
			if ( 'Tab' !== event.key && ! event.shiftKey ) {
				code.removeAttribute( 'data-mizzey-code-key' );
			}
		} );
	}

	// Arabic-Indic and Eastern Arabic-Indic digits read as the same digits, as the server reads them.
	const western = ( text ) => String( text )
		.replace( /[\u0660-\u0669]/g, ( digit ) => String( digit.charCodeAt( 0 ) - 0x0660 ) )
		.replace( /[\u06F0-\u06F9]/g, ( digit ) => String( digit.charCodeAt( 0 ) - 0x06F0 ) );
	const separators = /(\d)[\s\u00A0\u200E\u200F-]+(?=\d)/g;
	// The code in a pasted text, as EmailCode::normalise reads it: groups split by spaces or hyphens are joined, then
	// the one run of exactly six digits is the code. None, two, or a longer run give nothing.
	const read = ( text ) => {
		const runs = western( text ).replace( separators, '$1' ).match( /\d+/g ) || [];
		if ( runs.some( ( run ) => run.length > size ) ) {
			return '';
		}
		const six = runs.filter( ( run ) => run.length === size );
		return 1 === six.length ? six[ 0 ] : '';
	};
	let previous = input ? western( input.value ).replace( /\D/g, '' ).slice( 0, size ) : '';
	// The code the server refused, kept in the row: it is never sent again (it would cost a try), and the next digit
	// typed starts a new code from the first box, wherever the click or the tap left the caret.
	let refused = code.classList.contains( 'mizzey-code--wrong' ) && size === previous.length ? previous : '';

	// The boxes show the code's digits; `shown` holds back the last ones while a pasted code fills in.
	let filling = [];
	const draw = ( shown = input.value.length ) => {
		const digits = input.value;
		boxes.forEach( ( box, index ) => {
			box.textContent = index < shown ? digits.charAt( index ) : '';
			box.classList.toggle( 'is-active', digits.length < size && index === digits.length );
		} );
	};
	const fill = ( digits, pasted = false ) => {
		filling.forEach( ( timer ) => clearTimeout( timer ) );
		filling = [];
		input.value = digits;
		previous = digits;
		// The red of a wrong code goes once the shopper types again, and stays on the refused code itself.
		const again = '' !== refused && digits === refused;
		if ( again ) {
			code.classList.add( 'mizzey-code--wrong' );
			input.setAttribute( 'aria-invalid', 'true' );
		} else if ( code.classList.contains( 'mizzey-code--wrong' ) ) {
			code.classList.remove( 'mizzey-code--wrong' );
			input.removeAttribute( 'aria-invalid' );
		}
		const go = () => {
			if ( size === digits.length && ! again && ! sent && confirm && ! confirm.disabled ) {
				if ( 'function' === typeof code.requestSubmit ) {
					code.requestSubmit( confirm );
				} else {
					confirm.click();
				}
			}
		};
		// A pasted code fills the boxes from the first to the last, 40 ms apart, and goes once the last is shown
		// (C1-Motion-Moments 4.11). The stagger token is 0 under reduced motion: all at once.
		const gap = pasted ? parseFloat( getComputedStyle( code ).getPropertyValue( '--mizzey-motion-stagger-list' ) ) || 0 : 0;
		if ( gap > 0 && digits.length > 1 ) {
			draw( 1 );
			for ( let shown = 2; shown <= digits.length; shown++ ) {
				filling.push( setTimeout( () => {
					draw( shown );
					if ( shown === digits.length ) {
						go();
					}
				}, ( shown - 1 ) * gap ) );
			}
			return;
		}
		draw();
		go();
	};
	// Typed digits are taken one at a time; what is not only digits (a text the browser put in) is read as a paste,
	// and the field stays as it was when it holds no code.
	const typed = () => {
		const text = western( input.value );
		if ( /^[\d\s\u00A0\u200E\u200F-]*$/.test( text ) ) {
			const digits = text.replace( /\D/g, '' );
			// Typed into the refused code: what was added (before the caret) is the start of the new code.
			if ( '' !== refused && previous === refused && digits.length > size ) {
				const added = text.length - refused.length;
				const end = null === input.selectionEnd ? text.length : input.selectionEnd;
				const fresh = text.slice( Math.max( 0, end - added ), end ).replace( /\D/g, '' );
				if ( '' !== fresh && fresh.length < size ) {
					fill( fresh );
					input.setSelectionRange( fresh.length, fresh.length );
					return;
				}
			}
			if ( digits.length <= size ) {
				fill( digits );
				return;
			}
		}
		const found = read( text );
		fill( '' !== found ? found : previous );
	};

	if ( input && ! input.disabled ) {
		input.addEventListener( 'input', typed );
		input.addEventListener( 'paste', ( event ) => {
			if ( ! event.clipboardData ) {
				return;
			}
			event.preventDefault();
			const found = read( event.clipboardData.getData( 'text' ) );
			if ( '' !== found ) {
				fill( found, true );
			}
		} );
		// A full row (a wrong code kept on the page) is replaced by the next digits typed.
		input.addEventListener( 'focus', () => {
			const end = input.value.length;
			if ( size === end ) {
				input.select();
			} else {
				input.setSelectionRange( end, end );
			}
		} );
		input.addEventListener( 'click', () => {
			const end = input.value.length;
			if ( size !== end ) {
				input.setSelectionRange( end, end );
			}
		} );
	}
	draw();

	// Checking: Confirm shows the i-dots and the busy word once the browser has read the form.
	const resting = confirm ? [ ...confirm.childNodes ].map( ( node ) => node.cloneNode( true ) ) : [];
	code.addEventListener( 'submit', ( event ) => {
		if ( ! confirm || ( event.submitter && event.submitter !== confirm ) || sent ) {
			return;
		}
		sent = true;
		const loader = document.createElement( 'span' );
		loader.className = 'mizzey-loader';
		loader.setAttribute( 'aria-hidden', 'true' );
		loader.append( idot(), idot(), idot() );
		const label = document.createElement( 'span' );
		label.className = 'mizzey-button__label';
		label.textContent = confirm.dataset.mizzeyCodeBusy || confirm.textContent;
		window.setTimeout( () => {
			confirm.replaceChildren( loader, label );
			confirm.setAttribute( 'aria-busy', 'true' );
			confirm.disabled = true;
			input.readOnly = true;
			code.classList.add( 'is-checking' );
		} );
	} );
	// Back to a page the browser kept: the step is as it was before Confirm.
	shownAgain.add( () => {
		if ( sent && confirm ) {
			sent = false;
			confirm.replaceChildren( ...resting.map( ( node ) => node.cloneNode( true ) ) );
			confirm.removeAttribute( 'aria-busy' );
			confirm.disabled = false;
			input.readOnly = false;
			code.classList.remove( 'is-checking' );
		}
	} );

	// The wait and the lock count down from the seconds the page was made with, against the clock, not the timer.
	const clock = ( seconds ) => {
		const left = Math.max( 0, seconds );
		const hours = Math.floor( left / 3600 );
		const minutes = Math.floor( ( left % 3600 ) / 60 );
		const rest = String( left % 60 ).padStart( 2, '0' );
		return hours > 0 ? hours + ':' + String( minutes ).padStart( 2, '0' ) + ':' + rest : minutes + ':' + rest;
	};
	const countdown = ( span, seconds, done ) => {
		const end = Date.now() + seconds * 1000;
		const tick = () => {
			if ( ! span.isConnected ) {
				return;
			}
			const left = Math.ceil( ( end - Date.now() ) / 1000 );
			span.textContent = clock( left );
			if ( left <= 0 ) {
				done();
				return;
			}
			window.setTimeout( tick, Math.min( 1000, end - Date.now() - ( left - 1 ) * 1000 ) );
		};
		tick();
	};
	const wait = code.querySelector( '[data-mizzey-wait]' );
	const resend = code.querySelector( 'button[value="resend"]' );
	if ( wait && resend ) {
		countdown( wait, parseInt( wait.dataset.mizzeyWait, 10 ) || 0, () => {
			const line = wait.closest( '.mizzey-code__wait' );
			if ( line ) {
				line.hidden = true;
			}
			resend.hidden = false;
		} );
	}
	// The lock ends: the step is asked for again, in place, and the server shows it as it now stands.
	const lock = code.closest( '.woocommerce, body' ).querySelector( '[data-mizzey-lock]' );
	if ( lock ) {
		countdown( lock, parseInt( lock.dataset.mizzeyLock, 10 ) || 0, () => again( window.location.href ) );
	}
};

// The motion tokens: a duration or a length as a number (ms, px), an easing as written.
const token = ( name ) => window.getComputedStyle( document.documentElement ).getPropertyValue( name ).trim();
const tokenMs = ( name ) => parseFloat( token( name ) ) || 0;
const tokenPx = ( name ) => {
	const value = token( name );
	return ( parseFloat( value ) || 0 ) * ( value.endsWith( 'rem' ) ? parseFloat( window.getComputedStyle( document.documentElement ).fontSize ) || 16 : 1 );
};
const moving = () => ! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
const shown = ( element ) => {
	const box = element.getBoundingClientRect();
	return box.width > 0 && box.height > 0;
};

// The member card itself (never a copy) carried into the account entry shown, the header's account icon or the tab
// bar's Account item on a phone (C1-Motion-Moments 4.4b and 4.4c, C1-Account-Motion-Additions 5.3 f7): it leaves its
// place (an empty box of its size keeps the page still), rides above the page in the top layer so no edge or header
// hides it, and lands drawn 110 by 69 and turned 14 degrees on the entry, in 600 ms after `delay`. Gives back
// { done, undo }, or null where it cannot fly (no entry, an old browser): the moment then simply goes on.
const carry = ( card, delay = 0 ) => {
	const entry = [ ...document.querySelectorAll( '.mizzey-header__account, .mizzey-tabbar__account' ) ].find( shown );
	if ( ! card || ! entry || ! card.animate || ! card.showPopover || ! window.DOMMatrixReadOnly ) {
		return null;
	}
	const box = card.getBoundingClientRect();
	const width = card.offsetWidth;
	const height = card.offsetHeight;
	const style = window.getComputedStyle( card );
	const matrix = style.transform && 'none' !== style.transform ? new DOMMatrixReadOnly( style.transform ) : null;
	const turned = matrix ? Math.atan2( matrix.b, matrix.a ) * 180 / Math.PI : 0;
	const room = document.createElement( 'div' );
	room.className = 'mizzey-carried-room';
	room.setAttribute( 'aria-hidden', 'true' );
	Object.assign( room.style, {
		width: width + 'px',
		height: height + 'px',
		marginTop: style.marginTop,
		marginRight: style.marginRight,
		marginBottom: style.marginBottom,
		marginLeft: style.marginLeft,
		flex: 'none',
		alignSelf: style.alignSelf,
	} );
	const before = card.getAttribute( 'style' );
	card.before( room );
	card.popover = 'manual';
	Object.assign( card.style, {
		position: 'fixed',
		inset: 'auto',
		left: box.left + box.width / 2 - width / 2 + 'px',
		top: box.top + box.height / 2 - height / 2 + 'px',
		width: width + 'px',
		height: height + 'px',
		minWidth: '0',
		maxWidth: 'none',
		minHeight: '0',
		boxSizing: 'border-box',
		margin: '0',
		borderStyle: style.borderTopStyle,
		borderWidth: style.borderTopWidth,
		borderColor: style.borderTopColor,
		overflow: 'hidden',
		animation: 'none',
		translate: 'none',
		transform: 'rotate(' + turned + 'deg)',
		pointerEvents: 'none',
	} );
	card.showPopover();
	const to = entry.getBoundingClientRect();
	const dx = to.left + to.width / 2 - ( box.left + box.width / 2 );
	const dy = to.top + to.height / 2 - ( box.top + box.height / 2 );
	const scale = ( tokenPx( '--mizzey-control-account-card-landed-inline' ) || 110 ) / Math.max( width, 1 );
	const landed = 'translate(' + dx + 'px, ' + dy + 'px) rotate(14deg) scale(' + scale + ')';
	const flight = card.animate(
		[
			{ transform: 'translate(0px, 0px) rotate(' + turned + 'deg) scale(1)' },
			{ transform: landed },
		],
		{ duration: tokenMs( '--mizzey-motion-duration-8' ), delay, easing: token( '--mizzey-motion-easing-travel' ) || 'ease', fill: 'both' }
	);
	// Landed, the card goes into the account entry: it shrinks and fades away there and the entry answers with one
	// small bump, so nothing is left hanging over the header while the next page loads (the owner, 19 December 2026).
	let away = null;
	const into = flight.finished.then( () => {
		away = card.animate(
			[
				{ transform: landed, opacity: 1 },
				{ transform: landed + ' scale(0.3)', opacity: 0 },
			],
			{ duration: tokenMs( '--mizzey-motion-duration-3' ) || 160, easing: token( '--mizzey-motion-easing-in' ) || 'ease-in', fill: 'forwards' }
		);
		return away.finished;
	} ).then( () => {
		entry.animate(
			[ { transform: 'scale(1)' }, { transform: 'scale(1.15)' }, { transform: 'scale(1)' } ],
			{ duration: tokenMs( '--mizzey-motion-duration-4' ) || 200, easing: token( '--mizzey-motion-easing-out' ) || 'ease-out' }
		);
	} );
	const undo = () => {
		flight.cancel();
		if ( away ) {
			away.cancel();
		}
		if ( card.matches( ':popover-open' ) ) {
			card.hidePopover();
		}
		card.removeAttribute( 'popover' );
		if ( null === before ) {
			card.removeAttribute( 'style' );
		} else {
			card.setAttribute( 'style', before );
		}
		room.remove();
	};
	return { done: into.then( () => {}, () => {} ), undo };
};

// When the card's flight below has landed (the header's account link is swapped then).
let landing = Promise.resolve();
// Complete your profile left (5.3 f7, drawn as 4.4b): the card itself goes into the account entry, at once on Skip for
// now and after the 600 ms the saved tick holds on Save and continue (`hold`). Nothing moves under reduced motion.
const fly = ( moment, hold = false ) => {
	landing = Promise.resolve();
	if ( ! moving() ) {
		return;
	}
	const flight = carry( moment.querySelector( '.mizzey-confirmed__card' ), hold ? tokenMs( '--mizzey-motion-duration-8' ) : 0 );
	if ( flight ) {
		landing = flight.done;
		shownAgain.add( flight.undo );
	}
};

// Signed in (C1-Motion-Moments 4.4c): the sign-in card takes the shopper's first name (none without one) and "Member
// since" from the answer, fading in from 0 to 400 ms; the card then holds still until 1,200 ms so the name reads (the
// owner's ruling of 19 December 2026), slides into the account entry from 1,200 to 1,800 ms (carry), and only then does
// the page open. Reduced motion: the words simply appear and the page opens. Gives
// back when to open the page, or null to open it at once. Back to this page kept by the browser shows the card as it was.
const signedInMoment = ( answer ) => {
	const member = answer && 'navigate' === answer.kind && answer.member && 'object' === typeof answer.member ? answer.member : null;
	const card = member ? [ ...document.querySelectorAll( '.mizzey-auth .mizzey-auth__member' ) ].find( shown ) : null;
	const name = card ? card.querySelector( '.mizzey-auth__member-name' ) : null;
	if ( ! name ) {
		return null;
	}
	const first = String( member.name || '' ).trim();
	const was = name.textContent;
	let lines = name.closest( '.mizzey-auth__member-lines' );
	const made = ! lines;
	if ( made ) {
		lines = document.createElement( 'span' );
		lines.className = 'mizzey-auth__member-lines';
		name.replaceWith( lines );
		lines.append( name );
	}
	const since = document.createElement( 'span' );
	since.className = 'mizzey-hub__since mizzey-auth__member-since';
	since.textContent = String( member.since || '' );
	name.textContent = first;
	name.hidden = '' === first;
	name.after( since );
	let flight = null;
	shownAgain.add( () => {
		if ( flight ) {
			flight.undo();
		}
		since.remove();
		name.textContent = was;
		name.hidden = false;
		if ( made ) {
			lines.replaceWith( name );
		}
	} );
	if ( ! moving() ) {
		return null;
	}
	const fill = tokenMs( '--mizzey-motion-duration-account-drop' );
	[ first ? name : null, since ].filter( Boolean ).forEach( ( words ) => words.animate( [ { opacity: 0 }, { opacity: 1 } ], { duration: fill, easing: token( '--mizzey-motion-easing-out' ) || 'ease-out', fill: 'backwards' } ) );
	const hold = tokenMs( '--mizzey-motion-duration-account-hold' ) || fill;
	flight = carry( card, hold );
	return flight ? flight.done : new Promise( ( open ) => window.setTimeout( open, hold ) );
};

// The letter (C1-Motion-Moments 4.3), on "Check your email" after Forgot your password and the sign-in link: the address
// typed folds into a letter as the form fades to a quarter (0 to 400 ms), the letter lifts and tilts (to 900), leaves
// for the top end corner with a short trail and is gone by 1,500, then the card's words arrive (1,500 to 1,900).
// Arabic mirrors the way it leaves. Under reduced motion, and without script, the card is simply in its final state.
const letterKept = ( form ) => {
	const field = form.querySelector( 'input[name="user_login"], input[name="mizzey_link_email"], input[type="email"]' );
	return { form: form.cloneNode( true ), box: form.getBoundingClientRect(), field: field ? field.getBoundingClientRect() : null, email: field ? field.value.trim() : '' };
};
const letter = ( kept ) => {
	const next = region();
	const card = next ? next.querySelector( '.mizzey-auth__card' ) : null;
	const envelope = card ? card.querySelector( '.mizzey-auth__envelope' ) : null;
	if ( ! kept || ! kept.field || ! envelope || ! moving() || ! document.body.animate ) {
		return;
	}
	const end = 'rtl' === window.getComputedStyle( card ).direction ? -1 : 1;
	const all = tokenMs( '--mizzey-motion-duration-account-letter' );
	const fold = tokenMs( '--mizzey-motion-duration-account-drop' );
	// The lift ends at 900 ms of the 1,500 (3 of 5).
	const lift = all * 0.6;
	const ease = token( '--mizzey-motion-easing-travel' ) || 'ease';
	// The form as it was, fading where it stood: to a quarter as the address folds, gone as the letter lifts.
	const form = kept.form;
	form.querySelectorAll( '[id], [name]' ).forEach( ( node ) => {
		node.removeAttribute( 'id' );
		node.removeAttribute( 'name' );
	} );
	[ ...form.attributes ].filter( ( attribute ) => /^(id|name|action|method|data-)/.test( attribute.name ) ).forEach( ( attribute ) => form.removeAttribute( attribute.name ) );
	form.classList.add( 'mizzey-letter__form' );
	form.inert = true;
	form.setAttribute( 'aria-hidden', 'true' );
	Object.assign( form.style, { left: kept.box.left + 'px', top: kept.box.top + 'px', width: kept.box.width + 'px' } );
	// The letter: the card's own envelope, drawn 150 by 135, with the address on its tag.
	const sent = document.createElement( 'div' );
	sent.className = 'mizzey-letter';
	sent.setAttribute( 'aria-hidden', 'true' );
	const drawn = envelope.cloneNode( true );
	drawn.removeAttribute( 'id' );
	const tag = document.createElement( 'span' );
	tag.className = 'mizzey-letter__tag';
	tag.dir = 'ltr';
	tag.textContent = kept.email;
	const trail = document.createElement( 'span' );
	trail.className = 'mizzey-letter__trail';
	trail.append( document.createElement( 'i' ), document.createElement( 'i' ), document.createElement( 'i' ) );
	sent.append( trail, drawn, tag );
	document.body.append( sent );
	const inline = sent.offsetWidth;
	const block = sent.offsetHeight;
	const from = { x: kept.field.left + kept.field.width / 2 - inline / 2, y: kept.field.top + kept.field.height / 2 - block / 2 };
	Object.assign( sent.style, { left: from.x + 'px', top: from.y + 'px' } );
	// Away: to the card's top end corner and 40 above it, drawn 84 wide.
	const target = card.getBoundingClientRect();
	const away = {
		x: ( end > 0 ? target.right : target.left ) - ( from.x + inline / 2 ),
		y: target.top - ( from.y + block / 2 ) - tokenPx( '--mizzey-space-7' ),
	};
	const small = ( tokenPx( '--mizzey-control-letter-away-inline' ) || 84 ) / Math.max( inline, 1 );
	const rise = -tokenPx( '--mizzey-space-3' );
	const flight = sent.animate(
		[
			{ offset: 0, opacity: 0, transform: 'translate(0px, 0px) rotate(0deg) scale(0.6)' },
			{ offset: fold / all, opacity: 1, transform: 'translate(0px, 0px) rotate(0deg) scale(1)', easing: ease },
			{ offset: lift / all, opacity: 1, transform: 'translate(0px, ' + rise + 'px) rotate(' + -8 * end + 'deg) scale(1)', easing: ease },
			{ offset: 0.8, opacity: 1, transform: 'translate(' + away.x * 0.75 + 'px, ' + away.y * 0.75 + 'px) rotate(' + -18 * end + 'deg) scale(' + ( 1 + ( small - 1 ) * 0.75 ) + ')' },
			{ offset: 1, opacity: 0, transform: 'translate(' + away.x + 'px, ' + away.y + 'px) rotate(' + -18 * end + 'deg) scale(' + small + ')' },
		],
		{ duration: all, fill: 'both' }
	);
	tag.animate( [ { opacity: 1, offset: 0 }, { opacity: 1, offset: lift / all }, { opacity: 0, offset: 0.75 }, { opacity: 0, offset: 1 } ], { duration: all, fill: 'both' } );
	trail.animate( [ { opacity: 0, offset: 0 }, { opacity: 0, offset: lift / all }, { opacity: 1, offset: 0.75 }, { opacity: 0, offset: 1 } ], { duration: all, fill: 'both' } );
	// The card's own words wait for the letter, then arrive.
	const words = [ ...card.children ].map( ( child ) => child.animate(
		[ { opacity: 0, transform: 'translateY(' + -rise + 'px)' }, { opacity: 1, transform: 'none' } ],
		{ duration: fold, delay: all, easing: token( '--mizzey-motion-easing-out' ) || 'ease-out', fill: 'backwards' }
	) );
	// The fading form stays inside the card so it keeps the card's own form styles.
	card.append( form );
	form.animate( [ { opacity: 1 }, { opacity: 0.25, offset: fold / lift }, { opacity: 0 } ], { duration: lift, fill: 'forwards' } );
	const clear = () => {
		sent.remove();
		form.remove();
	};
	flight.finished.then( clear, clear );
	shownAgain.add( () => {
		clear();
		words.forEach( ( word ) => word.cancel() );
	} );
};

// The code step confirmed (C1-Motion-Moments 4.11 f4): the code boxes, as they were, fade from 0 to 400 ms while the
// seal is pressed on the card that takes their place. Nothing under reduced motion.
const codeKept = ( form ) => {
	const boxes = form.querySelector( '.mizzey-code__boxes' );
	return boxes ? { boxes: boxes.cloneNode( true ), box: boxes.getBoundingClientRect() } : null;
};
const codeFades = ( kept ) => {
	const next = region();
	if ( ! kept || ! next || ! next.querySelector( '[data-mizzey-confirmed]' ) || ! moving() || ! document.body.animate ) {
		return;
	}
	const copy = kept.boxes;
	copy.querySelectorAll( '[id], [name]' ).forEach( ( node ) => {
		node.removeAttribute( 'id' );
		node.removeAttribute( 'name' );
	} );
	copy.className = 'mizzey-code__boxes mizzey-code-copy';
	copy.inert = true;
	copy.setAttribute( 'aria-hidden', 'true' );
	Object.assign( copy.style, { left: kept.box.left + 'px', top: kept.box.top + 'px', width: kept.box.width + 'px', height: kept.box.height + 'px' } );
	document.body.append( copy );
	const gone = () => copy.remove();
	copy.animate( [ { opacity: 1 }, { opacity: 0 } ], { duration: tokenMs( '--mizzey-motion-duration-account-drop' ), fill: 'forwards' } ).finished.then( gone, gone );
};

// The name typed in the first and last name boxes prints on a member card's name line, "Your name" while both are
// empty. Used by Complete your profile (5.3) and, by the owner's ruling of 19 December 2026, by Create an account, so
// the shopper sees their name on the card as they type it.
const typeName = ( cardName, first, last ) => {
	// Letter by letter, each about 40 ms behind its key (stagger-list), with a caret after the last one while a name
	// box has the focus; a letter taken away goes at once. Reduced motion: the name just appears, with no caret.
	const words = document.createTextNode( cardName.textContent );
	const caret = document.createElement( 'span' );
	caret.className = 'mizzey-confirmed__caret';
	cardName.replaceChildren( words );
	let shown = '';
	let target = '';
	let timer = 0;
	const behind = () => parseFloat( getComputedStyle( document.documentElement ).getPropertyValue( '--mizzey-motion-stagger-list' ) ) || 0;
	const draw = () => {
		words.data = shown || cardName.dataset.mizzeyAuthCardName;
		cardName.classList.toggle( 'is-empty', '' === shown );
		const typing = '' !== shown && [ first, last ].includes( document.activeElement ) && behind() > 0;
		if ( typing && ! caret.isConnected ) {
			cardName.append( caret );
		} else if ( ! typing && caret.isConnected ) {
			caret.remove();
		}
	};
	const step = () => {
		timer = 0;
		if ( shown !== target ) {
			shown = target.slice( 0, shown.length + 1 );
			draw();
		}
		if ( shown !== target ) {
			timer = window.setTimeout( step, behind() );
		}
	};
	const print = () => {
		target = [ first, last ].map( ( input ) => ( input ? input.value.trim() : '' ) ).filter( Boolean ).join( ' ' );
		let same = 0;
		while ( same < shown.length && shown[ same ] === target[ same ] ) {
			same++;
		}
		shown = shown.slice( 0, same );
		draw();
		if ( 0 === behind() ) {
			shown = target;
			draw();
		} else if ( ! timer && shown !== target ) {
			timer = window.setTimeout( step, behind() );
		}
	};
	// A name already there (a page asked for again) is shown at once.
	target = [ first, last ].map( ( input ) => ( input ? input.value.trim() : '' ) ).filter( Boolean ).join( ' ' );
	shown = target;
	draw();
	[ first, last ].forEach( ( input ) => {
		if ( input ) {
			input.addEventListener( 'input', print );
			input.addEventListener( 'focus', draw );
			input.addEventListener( 'blur', () => window.setTimeout( draw ) );
		}
	} );
};

// Complete your profile (C1-Account-Motion-Additions 5.3): the name prints on the sealed card as it is typed, "Your
// name" when both boxes are empty; nothing typed in the phone box moves the card. On Save and continue or Skip for
// now the card leaves for the header's account icon (fly), and My account opens. Under reduced motion the name just
// appears and nothing flies.
const profileStep = ( moment ) => {
	const form = moment.querySelector( 'form[data-mizzey-profile-step]' );
	const cardName = moment.querySelector( '[data-mizzey-auth-card-name]' );
	if ( ! form || ! cardName ) {
		return;
	}
	// The name boxes are there only for an account with no name yet; a named account's card keeps the name it was
	// printed with (the owner's ruling of 19 December 2026: the name is given on Create an account).
	const first = form.querySelector( '#mizzey_first_name' );
	const last = form.querySelector( '#mizzey_last_name' );
	if ( first || last ) {
		typeName( cardName, first, last );
	}
	if ( ! window.fetch || ! window.AbortController ) {
		// Without fetch the form is posted as a page (the server's redirect to My account); the card still flies.
		form.addEventListener( 'submit', () => fly( moment ) );
		return;
	}
	profileInPlace( moment, form );
};

// The alert icon of a field's message and a notice (icons.php 'alert'), for messages written in place.
const ALERT = '<svg class="mizzey-icon mizzey-icon--alert" viewBox="0 0 24 24" width="%d" height="%d" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5"/><path d="M12 16.5v.01"/></svg>';
const alertIcon = ( size ) => ALERT.replace( /%d/g, String( size ) );

// One field marked as the server refused it (components.php field()): the red border and icon, the message in Ink
// under the box with its red icon; the typed value stays. An empty text takes the mark away and gives a field's helper
// line back (the profile step's phone helper).
const markField = ( input, text ) => {
	const field = input.closest( '.mizzey-field' );
	const message = field ? field.querySelector( '#' + CSS.escape( input.id + '-message' ) ) : null;
	if ( ! field || ! message ) {
		return;
	}
	const on = '' !== text;
	field.classList.toggle( 'is-error', on );
	field.classList.toggle( 'mizzey-field--status', on );
	if ( on ) {
		input.setAttribute( 'aria-invalid', 'true' );
	} else {
		input.removeAttribute( 'aria-invalid' );
	}
	let status = field.querySelector( '.mizzey-field__status' );
	if ( on && ! status ) {
		status = document.createElement( 'span' );
		status.className = 'mizzey-field__status';
		status.setAttribute( 'aria-hidden', 'true' );
		status.innerHTML = alertIcon( 24 );
		input.after( status );
	} else if ( ! on && status ) {
		status.remove();
	}
	if ( message.classList.contains( 'mizzey-field__helper' ) ) {
		message.dataset.mizzeyHelper = message.textContent;
	}
	const helper = message.dataset.mizzeyHelper ?? '';
	message.className = on || '' === helper ? 'mizzey-field__message' : 'mizzey-field__helper';
	message.textContent = on ? '' : helper;
	if ( on ) {
		const mark = document.createElement( 'span' );
		mark.className = 'mizzey-field__message-icon';
		mark.setAttribute( 'aria-hidden', 'true' );
		mark.innerHTML = alertIcon( 16 );
		const words = document.createElement( 'span' );
		words.className = 'mizzey-field__message-text';
		words.textContent = text;
		message.append( mark, words );
	}
};

// Save and continue answered (C1-Account-Motion-Additions 5.4): the loader gives way to a white tick that draws in
// 320 ms, the fields changed take the 4 px Indigo ring in 120 ms that fades from 320 to 900 ms (account.css), and
// "Your profile is saved." arrives from the top at 320 ms. Under reduced motion the tick and the notice fade in
// together in 200 ms and nothing else moves. Skip for now and a save with nothing in it simply leave. Gives back how
// long to wait before the card flies.
const saved = ( form, button, notice, kept ) => {
	const template = form.querySelector( 'template[data-mizzey-profile-saved]' );
	const words = template ? template.content.textContent.trim() : '';
	if ( ! button || undefined === button.dataset.mizzeyBusy || '' === words || words !== String( notice || '' ).trim() ) {
		return 0;
	}
	const tokens = getComputedStyle( document.documentElement );
	const ms = ( name ) => parseFloat( tokens.getPropertyValue( name ) ) || 0;
	const still = window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	const tick = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
	tick.setAttribute( 'class', 'mizzey-button__tick' );
	tick.setAttribute( 'viewBox', '0 0 24 24' );
	tick.setAttribute( 'aria-hidden', 'true' );
	tick.setAttribute( 'focusable', 'false' );
	tick.innerHTML = '<path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>';
	button.replaceChildren( tick );
	button.classList.add( 'is-saved' );
	if ( still && tick.animate ) {
		tick.animate( [ { opacity: 0 }, { opacity: 1 } ], { duration: ms( '--mizzey-motion-duration-account-fade' ) } );
	}
	kept.forEach( ( before, field ) => {
		if ( field.value !== before ) {
			field.classList.add( 'is-saved' );
		}
	} );
	const arrive = still ? 0 : ms( '--mizzey-motion-duration-6' );
	const shown = template.content.firstElementChild.cloneNode( true );
	shown.dataset.mizzeyProfileNotice = '';
	const old = form.querySelector( '[data-mizzey-profile-notice]' );
	if ( old ) {
		old.remove();
	}
	// Put in when it arrives (320 ms), so the fields below make room for it then, not at the answer.
	window.setTimeout( () => {
		form.insertBefore( shown, form.querySelector( '.mizzey-profile-step__names' ) || form.firstElementChild );
		if ( shown.animate ) {
			shown.animate(
				still ? [ { opacity: 0 }, { opacity: 1 } ] : [ { opacity: 0, transform: 'translateY(calc(-1 * var(--mizzey-space-3)))' }, { opacity: 1, transform: 'none' } ],
				{ duration: still ? ms( '--mizzey-motion-duration-account-fade' ) : ms( '--mizzey-motion-duration-account-card' ), easing: tokens.getPropertyValue( '--mizzey-motion-easing-out' ).trim() || 'ease-out' }
			);
		}
	}, arrive );
	// The flight starts 600 ms after the answer (fly), while the ring fades; under reduced motion nothing flies, and My
	// account opens once the fade is over.
	return still ? ms( '--mizzey-motion-duration-account-fade' ) : 0;
};

// Complete your profile in place (the owner's rule of 7 December 2026): Save and continue and Skip for now are sent
// with fetch to the same handler (CompleteProfile), marked by the in-place header. A refused number or the limit is
// written in the step, nothing typed is lost; a saved or skipped step lets the card fly, then My account opens with
// its answer in the toast (CompleteProfile keeps it for the next page). A failed fetch posts the form as a page, as it is without script; no answer in 15
// seconds asks for the page again, so nothing is sent twice.
const profileInPlace = ( moment, form ) => {
	let busy = false;
	let undo = () => {};
	// Back to this page kept by the browser after a save: the step is ready to be sent again.
	shownAgain.add( () => {
		undo();
		undo = () => {};
		busy = false;
		form.removeAttribute( 'aria-busy' );
	} );
	form.addEventListener( 'submit', ( event ) => {
		if ( event.defaultPrevented ) {
			return;
		}
		event.preventDefault();
		if ( busy ) {
			return;
		}
		busy = true;
		const submitter = event.submitter || form.querySelector( 'button[type="submit"]' );
		const fields = new FormData( form );
		if ( submitter && submitter.name ) {
			fields.append( submitter.name, submitter.value );
		}
		const action = form.getAttribute( 'action' );
		const address = action ? new URL( action, window.location.href ).href : window.location.href;
		form.setAttribute( 'aria-busy', 'true' );
		const kept = new Map( [ ...form.elements ].filter( ( field ) => 'INPUT' === field.tagName && 'hidden' !== field.type ).map( ( field ) => [ field, field.defaultValue ] ) );
		const rest = waiting( submitter );
		undo = () => {
			rest();
			if ( submitter ) {
				submitter.classList.remove( 'is-saved' );
			}
			form.querySelectorAll( '.is-saved' ).forEach( ( field ) => field.classList.remove( 'is-saved' ) );
			form.querySelectorAll( '[data-mizzey-profile-notice]' ).forEach( ( notice ) => notice.remove() );
		};
		ask( address, { method: 'POST', body: fields } ).then( ( answer ) => {
			form.removeAttribute( 'aria-busy' );
			if ( answer && 'navigate' === answer.kind && 'string' === typeof answer.address ) {
				const after = saved( form, submitter, answer.notice, kept );
				window.setTimeout( () => {
					fly( moment, !! submitter && submitter.classList.contains( 'is-saved' ) );
					landing.then( () => window.location.assign( answer.address ) );
				}, after );
				return;
			}
			rest();
			busy = false;
			const errors = ( answer && answer.errors ) || {};
			const old = form.querySelector( '[data-mizzey-profile-notice]' );
			if ( old ) {
				old.remove();
			}
			let first = null;
			[ ...form.elements ].forEach( ( input ) => {
				if ( ! input.name || ! input.id || 'hidden' === input.type || 'BUTTON' === input.tagName ) {
					return;
				}
				const text = 'string' === typeof errors[ input.name ] ? errors[ input.name ] : '';
				markField( input, text );
				if ( text && ! first ) {
					first = input;
				}
			} );
			if ( 'string' === typeof errors.form && '' !== errors.form ) {
				const notice = document.createElement( 'div' );
				notice.className = 'mizzey-auth__notice mizzey-auth__notice--error';
				notice.setAttribute( 'role', 'alert' );
				notice.dataset.mizzeyProfileNotice = '';
				const mark = document.createElement( 'span' );
				mark.className = 'mizzey-auth__notice-icon';
				mark.setAttribute( 'aria-hidden', 'true' );
				mark.innerHTML = alertIcon( 20 );
				const words = document.createElement( 'div' );
				words.className = 'mizzey-auth__notice-text';
				words.textContent = errors.form;
				notice.append( mark, words );
				const anchor = form.querySelector( '.mizzey-profile-step__names' ) || form.firstElementChild;
				form.insertBefore( notice, anchor );
			} else if ( first ) {
				// The field takes the focus; its message is read with it (aria-describedby).
				first.focus( { preventScroll: false } );
			}
		}, ( failed ) => {
			form.removeAttribute( 'aria-busy' );
			if ( failed && 'AbortError' === failed.name ) {
				window.location.replace( place( window.location.href ) );
				return;
			}
			if ( submitter && submitter.name ) {
				const pressed = document.createElement( 'input' );
				pressed.type = 'hidden';
				pressed.name = submitter.name;
				pressed.value = submitter.value;
				form.append( pressed );
			}
			fly( moment );
			HTMLFormElement.prototype.submit.call( form );
		} );
	} );
};

// In place (the owner's rule of 7 December 2026): the card's forms are sent with fetch to the same address and the same
// handlers as the page, with the same fields and nonces, marked by a header the server answers with JSON (InPlace.php):
// the card's part of the next page, the element that takes the focus and the address. Only the card is swapped, so the
// drawn motion is seen. A successful sign-in opens its page normally. When the fetch fails or answers 5xx, the form is
// sent as a normal form, as it is without script. After 15 seconds without an answer the request may have reached the
// server, so the page is asked for again (GET) instead and nothing is posted twice.
const LIMIT = 15000;
const region = () => {
	const part = document.querySelector( '[data-mizzey-auth], [data-mizzey-code], [data-mizzey-confirmed], [data-mizzey-profile]' );
	return part ? part.closest( '.woocommerce' ) : null;
};
// The last way the shopper used the page: a tap or a click moves the focus with no ring (K-5), keys show it.
let pointer = false;
document.addEventListener( 'pointerdown', () => {
	pointer = true;
}, true );
// The last key pressed: the code row is ringed only when Tab brought the focus, not when the page gives it back.
let lastKey = '';
document.addEventListener( 'keydown', ( event ) => {
	pointer = false;
	lastKey = event.key;
}, true );

// The address the card stands at, without the part after '#', to tell a step of history from a jump on the page.
const place = ( address ) => {
	const url = new URL( address, window.location.href );
	url.hash = '';
	return url.href;
};
let here = place( window.location.href );

const ask = ( address, init ) => {
	const stop = new AbortController();
	const timer = window.setTimeout( () => stop.abort(), LIMIT );
	return window.fetch( address, {
		credentials: 'same-origin',
		redirect: 'follow',
		...init,
		headers: { 'X-Mizzey-In-Place': '1', Accept: 'application/json' },
		signal: stop.signal,
	} ).then( ( response ) => {
		const json = ( response.headers.get( 'Content-Type' ) || '' ).includes( 'application/json' );
		if ( ! response.ok || ! json ) {
			throw new Error( String( response.status ) );
		}
		return response.json();
	} ).finally( () => window.clearTimeout( timer ) );
};

// The header after the confirmed moment: each signed-out account link is replaced by the signed-in one the answer
// carries, once the flight (fly() above) has landed.
const signedIn = ( header ) => {
	const parts = { account: 'a.mizzey-header__account', tabbar: 'a.mizzey-tabbar__account' };
	landing.then( () => {
		Object.keys( parts ).forEach( ( part ) => {
			if ( 'string' !== typeof header[ part ] || '' === header[ part ] ) {
				return;
			}
			document.querySelectorAll( parts[ part ] ).forEach( ( old ) => {
				const holder = document.createElement( 'template' );
				holder.innerHTML = header[ part ];
				const next = holder.content.firstElementChild;
				// Signed in, the header's control is the account menu's button, its list after it (specs/069 FR-013).
				if ( next && next.matches( parts[ part ].slice( 1 ) ) ) {
					old.replaceWith( next );
					const menu = holder.content.firstElementChild;
					menu && ( next.closest( '.mizzey-tooltip-host' ) || next ).after( menu );
				}
			} );
		} );
	} );
};

// Puts the card of an answer in place of the one shown, then sets it up, announces its notices and moves the focus.
const swap = ( answer, history ) => {
	const old = region();
	if ( 'card' !== answer.kind || ! old || 'string' !== typeof answer.html ) {
		window.location.assign( answer.address || window.location.href );
		return;
	}
	const holder = document.createElement( 'template' );
	holder.innerHTML = answer.html;
	const next = holder.content.firstElementChild;
	if ( ! next ) {
		window.location.assign( answer.address || window.location.href );
		return;
	}
	// The notices are put in after the card, so a screen reader hears them as it hears a live region change.
	const notices = [ ...next.querySelectorAll( '.mizzey-auth__notice' ) ].map( ( notice ) => {
		const words = [ ...notice.childNodes ];
		notice.replaceChildren();
		return [ notice, words ];
	} );
	shownAgain.clear();
	// The section pills keep where they were scrolled (the current one in view), not the new rail's start.
	const rail = old.querySelector( '.mizzey-account-nav__links' );
	const railAt = rail ? rail.scrollLeft : 0;
	old.replaceWith( next );
	const nextRail = rail && next.querySelector( '.mizzey-account-nav__links' );
	if ( nextRail ) {
		nextRail.scrollLeft = railAt;
	}
	if ( answer.address && place( answer.address ) !== here ) {
		if ( 'push' === history ) {
			window.history.pushState( { mizzey: 'in-place' }, '', answer.address );
		} else {
			window.history.replaceState( { mizzey: 'in-place' }, '', answer.address );
		}
		here = place( answer.address );
	}
	enhance( next );
	window.setTimeout( () => notices.forEach( ( [ notice, words ] ) => notice.append( ...words ) ), 100 );
	const profileLive = next.querySelector( '[data-mizzey-profile] [data-mizzey-auth-attention]' );
	if ( profileLive ) {
		const said = answer.notice || [ ...next.querySelectorAll( '.mizzey-notice__text, .mizzey-field__message-text' ) ].map( ( node ) => node.textContent ).join( ' ' ) || ( next.querySelector( '.mizzey-code-step__title' ) || {} ).textContent || '';
		window.setTimeout( () => { profileLive.textContent = said; }, 120 );
	}
	// Fields the server refused: one polite announcement of how many, as after a refused submit in the browser. One
	// announcement per answer: an answer with a notice is heard through the notice alone.
	const refused = next.querySelectorAll( '[aria-invalid="true"]' ).length;
	const attention = next.querySelector( '[data-mizzey-auth-attention]' );
	const auth = next.matches( '[data-mizzey-auth]' ) ? next : next.querySelector( '[data-mizzey-auth]' );
	if ( refused && attention && ! notices.length && ! profileLive ) {
		let messages = {};
		try {
			messages = JSON.parse( ( auth && auth.dataset.messages ) || '{}' );
		} catch ( e ) {
			messages = {};
		}
		const said = ( messages.attention || {} )[ String( Math.min( refused, 9 ) ) ] || '';
		window.setTimeout( () => {
			attention.textContent = said;
		}, 100 );
	}
	// Signed in (the confirmed moment): the header's account link and the tab bar's Account item as signed in, put in
	// place once the card's flight lands (at once under reduced motion).
	if ( answer.header && 'object' === typeof answer.header ) {
		signedIn( answer.header );
	}
	const target = answer.focus ? next.querySelector( answer.focus ) : null;
	if ( target ) {
		target.focus( { preventScroll: true, focusVisible: ! pointer } );
	}
	// The header stays on top of the page (sticky), so the step is brought up to just under it, not under it. Going up
	// shows the whole header again (header-lazy.js), so its full height is allowed for, with the step's scroll margin.
	const bar = document.querySelector( '.mizzey-header' );
	const part = bar ? bar.closest( '.wp-block-template-part' ) : null;
	const room = part && 'sticky' === window.getComputedStyle( part ).position ? part.offsetHeight : 0;
	const top = next.getBoundingClientRect().top;
	if ( top < room ) {
		const margin = parseFloat( window.getComputedStyle( next ).scrollMarginTop ) || 0;
		window.scrollTo( { top: Math.max( 0, window.scrollY + top - room - margin ), behavior: 'instant' } );
	}
};

// The step at an address, asked for again in place (Back, Forward, the end of a lock); the page itself when that fails.
const again = ( address ) => {
	ask( address, { method: 'GET' } ).then( ( answer ) => swap( answer, 'replace' ), () => window.location.replace( address ) );
};
// Only where the sign-in screens are: another account page (the address book) keeps its own history and answers.
window.addEventListener( 'popstate', () => {
	if ( ! region() || place( window.location.href ) === here ) {
		return;
	}
	here = place( window.location.href );
	// No card of this script on screen (a page the store's in-place navigation shows, such as the account's Wishlist,
	// specs/069 FR-014): Back and Forward belong to that navigation, never asked for again here.
	if ( ! region() ) {
		return;
	}
	again( window.location.href );
} );

// Sends one form in place. The checks above run first: a form they stop is not sent. `options.recover`: a failed
// answer is never sent again, the page is asked for in place (GET) instead; `options.keep` reads what the form sent
// and `options.restore` gives it back to the answer's form (or plays the answer's moment with it).
const inPlace = ( form, options = {} ) => {
	let busy = false;
	form.addEventListener( 'submit', ( event ) => {
		if ( event.defaultPrevented ) {
			return;
		}
		event.preventDefault();
		if ( busy ) {
			return;
		}
		busy = true;
		const submitter = event.submitter || form.querySelector( 'button[type="submit"], input[type="submit"]' );
		const fields = new FormData( form );
		if ( submitter && submitter.name ) {
			fields.append( submitter.name, submitter.value );
		}
		// The answer replaces the button; a page the browser kept after a form posted as a page gets its words back and
		// can be sent again.
		const rest = waiting( submitter );
		shownAgain.add( () => {
			rest();
			busy = false;
		} );
		// The attribute, never form.action: a field named "action" (the profile form has one) hides that property.
		const action = form.getAttribute( 'action' );
		const address = action ? new URL( action, window.location.href ).href : window.location.href;
		const kept = options.keep ? options.keep( form ) : null;
		ask( address, { method: 'POST', body: fields } ).then( ( answer ) => {
			const show = () => {
				swap( answer, 'push' );
				if ( options.restore ) {
					options.restore( kept );
				}
			};
			// `options.before` plays a moment before the answer is shown (the signed-in card) and says when it ends.
			const moment = options.before ? options.before( answer ) : null;
			if ( moment ) {
				moment.then( show, show );
			} else {
				show();
			}
		}, ( failed ) => {
			if ( options.recover ) {
				// The change may have been saved: the page as it now stands, asked for in place, shows whether it was. The
				// form stays busy until that page arrives, so nothing is sent twice meanwhile.
				ask( place( address ), { method: 'GET' } ).then( ( answer ) => {
					busy = false;
					swap( answer, 'replace' );
				}, () => window.location.replace( place( address ) ) );
				return;
			}
			// No answer in time: the request may have reached the server, so it is never sent twice. The page is asked
			// for again (GET), without the part after '#' so the browser loads it.
			if ( failed && 'AbortError' === failed.name ) {
				window.location.replace( place( window.location.href ) );
				return;
			}
			// Sent as a normal form, with the button pressed, as the page sends it without script.
			if ( submitter && submitter.name ) {
				const pressed = document.createElement( 'input' );
				pressed.type = 'hidden';
				pressed.name = submitter.name;
				pressed.value = submitter.value;
				form.append( pressed );
			}
			HTMLFormElement.prototype.submit.call( form );
		} );
	} );
};

// One small function per form, so each can join a site-wide page layer later.
const signIn = ( form ) => inPlace( form, { before: signedInMoment } );
const register = ( form ) => inPlace( form );
const forgot = ( form ) => inPlace( form, { keep: letterKept, restore: letter } );
const link = ( form ) => inPlace( form, { keep: letterKept, restore: letter } );
const codeStep = ( form ) => inPlace( form, { keep: codeKept, restore: codeFades } );
const reset = ( form ) => inPlace( form );
const confirmLink = ( form ) => inPlace( form );
// Motion 5.4 (C1-Account-Motion-Additions, a Profile card saved): the word in Save turns into a white tick that draws
// itself, the changed fields take the soft Indigo ring (account-profile.css), and from 320 ms the saved notice
// arrives from the top. By 1,500 ms the word is back and Save is quiet again. Reduced motion: no ring and no drawn
// tick; the tick and the notice fade in over the account fade.
const SAVED_WORDS_BACK = 1500; // ms, board 5.4.
const SAVED_NOTICE_AT = 320; // ms, board 5.4: the notice arrives as the tick completes.
const profileNotice = ( form ) => {
	const card = form.closest( '[data-mizzey-profile-card]' );
	if ( ! card ) {
		return null;
	}
	const before = card.previousElementSibling;
	return card.querySelector( '[data-mizzey-profile-success]' ) || ( before && before.matches( '[data-mizzey-profile-success]' ) ? before : null );
};
const savedMoment = ( form, changed ) => {
	const tokens = getComputedStyle( document.documentElement );
	const reduced = window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	const easing = tokens.getPropertyValue( '--mizzey-motion-easing-out' ).trim() || 'ease-out';
	const notice = profileNotice( form );
	if ( notice ) {
		const lift = tokens.getPropertyValue( '--mizzey-space-3' ).trim() || '0.75rem';
		notice.animate( reduced ? [ { opacity: 0 }, { opacity: 1 } ] : [ { opacity: 0, transform: `translateY(calc(${ lift } * -1))` }, { opacity: 1, transform: 'none' } ], {
			duration: parseFloat( tokens.getPropertyValue( reduced ? '--mizzey-motion-duration-account-fade' : '--mizzey-motion-duration-6' ) ) || 0,
			delay: reduced ? 0 : SAVED_NOTICE_AT,
			fill: 'backwards',
			easing,
		} );
	}
	if ( ! reduced ) {
		changed.forEach( ( name ) => {
			const field = form.elements.namedItem( name );
			if ( field && field.classList ) {
				field.classList.add( 'is-saved' );
				field.addEventListener( 'animationend', () => field.classList.remove( 'is-saved' ), { once: true } );
			}
		} );
	}
	const button = form.querySelector( '[data-mizzey-profile-save]' );
	if ( ! button || ! changed.length ) {
		return;
	}
	const tick = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
	tick.setAttribute( 'class', 'mizzey-button__tick' );
	tick.setAttribute( 'viewBox', '0 0 24 24' );
	tick.setAttribute( 'aria-hidden', 'true' );
	tick.setAttribute( 'focusable', 'false' );
	tick.innerHTML = '<path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>';
	button.append( tick );
	button.classList.add( 'is-saved' );
	button.removeAttribute( 'aria-disabled' );
	if ( reduced ) {
		tick.animate( [ { opacity: 0 }, { opacity: 1 } ], { duration: parseFloat( tokens.getPropertyValue( '--mizzey-motion-duration-account-fade' ) ) || 0 } );
	}
	window.setTimeout( () => {
		button.classList.remove( 'is-saved' );
		tick.remove();
		quiet( form );
	}, SAVED_WORDS_BACK );
};

// A card's Save is quiet (aria-disabled, the soft fill) until one of its fields differs from what the page brought;
// pressed while quiet it sends nothing. It stays reachable, so the keyboard still finds it.
const typed = ( form ) => [ ...form.elements ].filter( ( field ) => field.name && 'INPUT' === field.tagName && 'hidden' !== field.type && field.value !== field.defaultValue );
const quiet = ( form ) => {
	const button = form.querySelector( '[data-mizzey-profile-save]' );
	if ( button && ! button.classList.contains( 'is-saved' ) ) {
		button.setAttribute( 'aria-disabled', typed( form ).length ? 'false' : 'true' );
	}
};

// Password: "Change password" opens the card in place, Cancel closes it and forgets what was typed. "Set a password"
// (an account with none) has nothing to close to: its Cancel only clears what was typed and quiets Save.
const passwordCard = ( card ) => {
	const row = card.querySelector( '[data-mizzey-profile-closed]' );
	const open = card.querySelector( '[data-mizzey-profile-opened]' );
	const opener = card.querySelector( '[data-mizzey-profile-open]' );
	const cancel = card.querySelector( '[data-mizzey-profile-cancel]' );
	if ( ! row || ! open || ! opener ) {
		return;
	}
	opener.addEventListener( 'click', ( event ) => {
		event.preventDefault();
		row.hidden = true;
		open.hidden = false;
		const first = open.querySelector( 'input:not([type="hidden"])' );
		first && first.focus( { focusVisible: ! pointer } );
	} );
	cancel && cancel.addEventListener( 'click', ( event ) => {
		event.preventDefault();
		const form = open.querySelector( 'form' );
		form && form.reset();
		form && form.querySelectorAll( 'input' ).forEach( ( input ) => input.dispatchEvent( new Event( 'input', { bubbles: true } ) ) );
		form && quiet( form );
		if ( 'clear' === cancel.dataset.mizzeyProfileCancel ) {
			return;
		}
		open.hidden = true;
		row.hidden = false;
		opener.focus( { focusVisible: ! pointer } );
	} );
};

// Emails from Mizzey: the switch saves as it is pressed. "Saving", then "Saved" with its tick for 3 seconds, only when
// the answer's card shows the switch as asked and saved. Otherwise the switch goes back and the line says why: the
// refusal the answer carries, or, without an answer, that Mizzey could not be reached.
const NEWS_SAVED_FOR = 3000; // ms, board.
const newsAnswer = ( html, asked ) => {
	const card = new DOMParser().parseFromString( html || '', 'text/html' ).querySelector( '[data-mizzey-profile-card="news"]' );
	const control = card && card.querySelector( '[data-mizzey-profile-news]' );
	const saved = !! control && control.getAttribute( 'aria-checked' ) === ( 'on' === asked ? 'true' : 'false' ) && !! card.querySelector( '.mizzey-profile__news-tick' );
	const notice = card && card.querySelector( '[data-mizzey-profile-notice]' );
	return { saved, refusal: notice ? notice.textContent.replace( /\s+/g, ' ' ).trim() : '' };
};
const news = ( form ) => {
	const control = form.querySelector( '[data-mizzey-profile-news]' );
	const status = form.querySelector( '[data-mizzey-profile-news-status]' );
	let timer = 0;
	form.addEventListener( 'submit', ( event ) => {
		event.preventDefault();
		if ( ! control || 'true' === form.dataset.busy ) {
			return;
		}
		form.dataset.busy = 'true';
		const asked = control.value;
		const fields = new FormData( form );
		fields.append( control.name, asked );
		control.setAttribute( 'aria-checked', 'on' === asked ? 'true' : 'false' );
		window.clearTimeout( timer );
		status.className = 'mizzey-profile__news-status is-waiting';
		status.removeAttribute( 'role' );
		// "Saving": three Indigo dots (1, .6, .3) 6 before the word (C1-Profile-Reorganised).
		const dots = Object.assign( document.createElement( 'span' ), { className: 'mizzey-profile__news-dots' } );
		dots.setAttribute( 'aria-hidden', 'true' );
		dots.append( document.createElement( 'span' ), document.createElement( 'span' ), document.createElement( 'span' ) );
		status.replaceChildren( dots, Object.assign( document.createElement( 'span' ), { textContent: status.dataset.saving } ) );
		const refused = ( text ) => {
			control.setAttribute( 'aria-checked', 'on' === asked ? 'false' : 'true' );
			status.className = 'mizzey-profile__news-status is-error';
			status.setAttribute( 'role', 'alert' );
			status.innerHTML = alertIcon( 16 );
			status.append( Object.assign( document.createElement( 'span' ), { textContent: text || status.dataset.offline } ) );
		};
		const action = form.getAttribute( 'action' );
		ask( action ? new URL( action, window.location.href ).href : window.location.href, { method: 'POST', body: fields } ).then( ( answer ) => {
			const read = newsAnswer( answer && answer.html, asked );
			if ( ! read.saved ) {
				refused( read.refusal );
				return;
			}
			control.value = 'on' === asked ? 'off' : 'on';
			status.className = 'mizzey-profile__news-status';
			status.innerHTML = '<svg class="mizzey-profile__news-tick" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" focusable="false" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
			status.append( Object.assign( document.createElement( 'span' ), { textContent: status.dataset.saved } ) );
			timer = window.setTimeout( () => { status.textContent = ''; }, NEWS_SAVED_FOR );
		}, () => refused( '' ) ).finally( () => {
			delete form.dataset.busy;
		} );
	} );
};

// Profile: four cards, each its own form. The answer replaces the page's account part; what the other cards held
// typed is put back, so only the card that was sent changes. The server never sends a password back: after a refused
// answer the two new passwords are put back from memory, unless the server marked them.
const PASSWORDS = [ 'password_current', 'password_1', 'password_2' ];
const profile = ( form ) => {
	const card = form.dataset.mizzeyProfileForm || '';
	if ( 'news' === card ) {
		news( form );
		return;
	}
	if ( 'password' === card ) {
		passwordCard( form.closest( '[data-mizzey-profile-card]' ) );
	}
	quiet( form );
	form.addEventListener( 'input', () => quiet( form ) );
	form.addEventListener( 'submit', ( event ) => {
		const button = form.querySelector( '[data-mizzey-profile-save]' );
		if ( button && 'true' === button.getAttribute( 'aria-disabled' ) ) {
			event.preventDefault();
		}
	} );
	inPlace( form, {
		recover: true,
		keep: ( sent ) => ( {
			// The Password card stays open when another card saves; its passwords are never carried into the new page.
			open: 'password' !== card && !! document.querySelector( '[data-mizzey-profile-card="password"] [data-mizzey-profile-opened]:not([hidden])' ),
			passwords: [ 'password_1', 'password_2' ].map( ( name ) => [ name, ( sent.elements.namedItem( name ) || {} ).value || '' ] ),
			changed: typed( sent ).map( ( field ) => field.name ),
			others: [ ...document.querySelectorAll( 'form[data-mizzey-profile-form]' ) ].filter( ( other ) => other !== sent )
				.flatMap( ( other ) => typed( other ).filter( ( field ) => ! PASSWORDS.includes( field.name ) ).map( ( field ) => [ other.dataset.mizzeyProfileForm, field.name, field.value ] ) ),
		} ),
		restore: ( kept ) => {
			const keptOpen = kept.open && document.querySelector( '[data-mizzey-profile-card="password"]' );
			if ( keptOpen ) {
				const row = keptOpen.querySelector( '[data-mizzey-profile-closed]' ), opened = keptOpen.querySelector( '[data-mizzey-profile-opened]' );
				row && opened && ( row.hidden = true, opened.hidden = false );
			}
			kept.others.forEach( ( [ name, field, value ] ) => {
				const other = document.querySelector( `form[data-mizzey-profile-form="${ name }"]` );
				const input = other && other.elements.namedItem( field );
				if ( input ) {
					input.value = value;
					quiet( other );
				}
			} );
			const next = document.querySelector( `form[data-mizzey-profile-form="${ card }"]` );
			if ( ! next ) {
				return;
			}
			const notice = profileNotice( next );
			if ( notice ) {
				// A refused new email shows its notice here too, as an error: no saved moment for it.
				if ( ! notice.querySelector( '.mizzey-notice--error' ) ) {
					savedMoment( next, kept.changed );
				}
				return;
			}
			kept.passwords.forEach( ( [ name, value ] ) => {
				const input = next.elements.namedItem( name );
				if ( input && '' !== value && 'true' !== input.getAttribute( 'aria-invalid' ) ) {
					input.value = value;
					input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				}
			} );
		},
	} );
};
const senders = { 'sign-in': signIn, register, lost: forgot, link, reset, 'confirm-link': confirmLink, profile };

// The sign-in panel at 1440 (the C1-Sign-In board) sticks one gap under the header's visible foot (header-lazy.js); it
// sticks only while the window holds the whole panel under the whole header.
const stick = ( main ) => {
	const aside = main.querySelector( ':scope > .mizzey-auth__aside' );
	if ( ! aside || main.dataset.mizzeyStick ) {
		return;
	}
	main.dataset.mizzeyStick = '1';
	const header = document.querySelector( '.wp-block-template-part:has(> .mizzey-header)' );
	const fit = () => {
		if ( ! main.isConnected ) {
			window.removeEventListener( 'resize', fit );
			watch?.disconnect();
			return;
		}
		const top = header ? Math.round( header.getBoundingClientRect().height ) : 0;
		// The token is in rem: turn it into pixels, or the panel sticks in a window that cannot hold it.
		const space = getComputedStyle( main ).getPropertyValue( '--mizzey-space-5' ).trim();
		const gap = ( parseFloat( space ) * ( space.endsWith( 'rem' ) ? parseFloat( getComputedStyle( document.documentElement ).fontSize ) : 1 ) ) || 24;
		main.classList.toggle( 'is-sticky', window.innerHeight >= top + gap + aside.offsetHeight + gap );
	};
	const watch = window.ResizeObserver ? new ResizeObserver( fit ) : null;
	watch?.observe( aside );
	if ( header ) {
		watch?.observe( header );
	}
	window.addEventListener( 'resize', fit );
	fit();
};

// Sets up every part found in the part of the page given.
// Create an account: the card beside the form shows the first and last name as they are typed (the owner's ruling of
// 19 December 2026); on the other tabs it keeps "Your name".
const signUpCard = ( auth ) => {
	const first = auth.querySelector( '#reg_mizzey_first_name' );
	const cardName = auth.querySelector( '.mizzey-auth__aside [data-mizzey-auth-card-name]' );
	if ( first && cardName ) {
		typeName( cardName, first, auth.querySelector( '#reg_mizzey_last_name' ) );
	}
};

const enhance = ( scope ) => {
	heading( scope );
	const find = ( selector ) => [ ...( scope.matches( selector ) ? [ scope ] : [] ), ...scope.querySelectorAll( selector ) ];
	find( '.mizzey-auth' ).forEach( stick );
	find( '[data-mizzey-auth]' ).forEach( card );
	find( '[data-mizzey-code]' ).forEach( step );
	find( '[data-mizzey-confirmed]' ).forEach( profileStep );
	find( '[data-mizzey-auth]' ).forEach( signUpCard );
	if ( ! window.fetch || ! window.AbortController ) {
		return;
	}
	find( 'form[data-mizzey-auth-form]' ).forEach( ( form ) => {
		const send = senders[ form.dataset.mizzeyAuthForm ];
		if ( send ) {
			send( form );
		}
	} );
	find( 'form[data-mizzey-code]' ).forEach( codeStep );
};

enhance( document.body );

// A link to one Profile field (the Overview's note: "#billing_phone") puts the cursor in it once the page opens
// (specs/069, the C1-Account board). Only a field of the profile form, and never over a field the server marked.
const linkedField = () => {
	let id = '';
	try {
		id = decodeURIComponent( window.location.hash.slice( 1 ) );
	} catch ( e ) {
		return; // A malformed address ("#%"): no field to open.
	}
	const page = document.querySelector( '[data-mizzey-profile]' );
	const field = id && page ? page.querySelector( 'form[data-mizzey-auth-form="profile"] input#' + CSS.escape( id ) ) : null;
	if ( field && ! page.querySelector( '[aria-invalid="true"], [data-mizzey-focus]' ) ) {
		// Below the sticky header in every browser (WebKit's own focus scroll does not move the page here).
		field.focus( { preventScroll: true } );
		field.scrollIntoView( { block: 'center' } );
	}
};
linkedField();
