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

// The password rules the server applies (PasswordRules.php), checked as the shopper types: each true when met.
const runs = [ '0123456789012345678901234567890', 'abcdefghijklmnopqrstuvwxyz' ];
const rules = ( value, list ) => {
	const lower = value.toLowerCase();
	const usual = list.includes( lower ) || /^(.)\1+$/u.test( lower ) || runs.some( ( run ) => run.includes( lower ) );
	return {
		length: [ ...value ].length >= 8,
		mix: /\p{L}/u.test( value ) && /\p{Nd}/u.test( value ),
		common: ! usual,
	};
};
const met = ( value, list ) => Object.values( rules( value, list ) ).every( Boolean );
// The common passwords the server sends with the rule list under a field.
const common = ( input ) => {
	const box = input.id ? document.getElementById( input.id + '-strength' ) : null;
	try {
		return JSON.parse( ( box && box.dataset.common ) || '[]' );
	} catch ( e ) {
		return [];
	}
};

// Password strength under a new password (the owner's ruling of 7 December 2026): a bar and the rule list, each rule
// ticked (and faded, account.css) once met. Without this script the list is a plain list of the rules.
const strength = ( box, messages ) => {
	const input = document.getElementById( box.dataset.mizzeyStrength );
	if ( ! input ) {
		return;
	}
	const list = common( input );
	const meter = box.querySelector( '[data-mizzey-strength-meter]' );
	const level = box.querySelector( '[data-mizzey-strength-level]' );
	const items = [ ...box.querySelectorAll( '[data-rule]' ) ];
	const described = ( input.getAttribute( 'aria-describedby' ) || '' ).split( /\s+/ ).filter( Boolean );
	if ( ! described.includes( box.id ) ) {
		input.setAttribute( 'aria-describedby', [ ...described, box.id ].join( ' ' ) );
	}
	const update = () => {
		const now = rules( input.value, list );
		items.forEach( ( item ) => {
			const on = '' !== input.value && !! now[ item.dataset.rule ];
			item.classList.toggle( 'is-met', on );
			const said = item.querySelector( '[data-mizzey-strength-met]' );
			if ( said ) {
				said.textContent = on ? ( messages.met || '' ) + ' ' : '';
			}
		} );
		const score = '' === input.value ? 0 : Object.values( now ).filter( Boolean ).length;
		const word = [ 'weak', 'weak', 'fair', 'strong' ][ score ];
		box.dataset.level = '' === input.value ? '' : word;
		box.style.setProperty( '--mizzey-strength', String( '' === input.value ? 0 : Math.max( score, 1 ) / 3 ) );
		if ( meter ) {
			meter.hidden = '' === input.value;
		}
		if ( level ) {
			level.textContent = ( messages.strength || {} )[ word ] || '';
		}
	};
	input.addEventListener( 'input', update );
	update();
};

// Closes an overlay as Esc does: ui.js plays its way out, or it closes at once when ui.js is not there.
const shut = ( dialog ) => {
	const cancel = new Event( 'cancel', { cancelable: true } );
	dialog.dispatchEvent( cancel );
	if ( ! cancel.defaultPrevented && dialog.open ) {
		dialog.close();
	}
};

// The terms and the privacy policy are opened before agreeing (the owner's ruling of 7 December 2026): the links open
// each page's text in the design system's overlay (a sheet on the phone, a dialog from 1024 px), whose I agree turns
// active at the end of the text. Agreeing to the first opens the other; agreeing to both ticks the box. Ticking the box
// before both are read opens the first unread one. Without this script the links open the pages and the box is a box.
const policies = ( root ) => {
	const box = root.querySelector( 'input[name="mizzey_terms"]' );
	const links = [ ...root.querySelectorAll( 'a[data-mizzey-policy]' ) ];
	const kinds = links.map( ( link ) => link.dataset.mizzeyPolicy ).filter( ( kind ) => document.getElementById( 'mizzey-policy-' + kind ) );
	if ( ! box || ! kinds.length || ! window.HTMLDialogElement ) {
		return;
	}
	const read = new Set( box.checked ? kinds : [] );
	const wide = window.matchMedia( '(min-width: 1024px)' );
	const popup = ( kind ) => document.getElementById( 'mizzey-policy-' + kind );
	let back = null;
	const reached = ( dialog ) => {
		const text = dialog.querySelector( '[data-mizzey-policy-text]' );
		const agree = dialog.querySelector( '[data-mizzey-policy-agree]' );
		if ( text && agree && agree.disabled && text.scrollHeight - text.scrollTop - text.clientHeight <= 2 ) {
			agree.disabled = false;
		}
	};
	const show = ( kind, from ) => {
		const dialog = popup( kind );
		if ( ! dialog || dialog.open ) {
			return;
		}
		dialog.classList.toggle( 'mizzey-overlay--dialog', wide.matches );
		dialog.classList.toggle( 'mizzey-overlay--sheet', ! wide.matches );
		back = from || back;
		dialog.showModal();
		window.requestAnimationFrame( () => reached( dialog ) );
	};
	kinds.forEach( ( kind ) => {
		const dialog = popup( kind );
		const text = dialog.querySelector( '[data-mizzey-policy-text]' );
		const agree = dialog.querySelector( '[data-mizzey-policy-agree]' );
		const close = dialog.querySelector( '.mizzey-overlay__header button' );
		if ( text ) {
			text.addEventListener( 'scroll', () => reached( dialog ), { passive: true } );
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
			if ( back && ! kinds.some( ( other ) => popup( other ).open ) ) {
				back.focus( { focusVisible: ! pointer } );
				back = null;
			}
		} );
		if ( agree ) {
			agree.addEventListener( 'click', () => {
				read.add( kind );
				const next = kinds.find( ( other ) => ! read.has( other ) );
				if ( next ) {
					shut( dialog );
					show( next );
					return;
				}
				box.checked = true;
				box.dispatchEvent( new Event( 'change', { bubbles: true } ) );
				back = box;
				shut( dialog );
			} );
		}
	} );
	links.forEach( ( link ) => {
		const kind = link.dataset.mizzeyPolicy;
		if ( ! kinds.includes( kind ) ) {
			return;
		}
		link.setAttribute( 'aria-haspopup', 'dialog' );
		link.setAttribute( 'aria-controls', 'mizzey-policy-' + kind );
		link.addEventListener( 'click', ( event ) => {
			if ( event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
				return;
			}
			event.preventDefault();
			show( kind, link );
		} );
	} );
	box.addEventListener( 'click', ( event ) => {
		const unread = kinds.find( ( kind ) => ! read.has( kind ) );
		if ( box.checked && unread ) {
			event.preventDefault();
			show( unread, box );
		}
	} );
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
		showName();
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

	// The name the shopper types appears on the member card on Create an account; any other tab shows "Your name"
	// (the owner's ruling of 7 December 2026).
	const name = root.querySelector( 'input[name="mizzey_name"]' );
	const cardName = root.querySelector( '[data-mizzey-auth-card-name]' );
	const registering = () => {
		const panel = root.querySelector( '#mizzey-auth-register' );
		return !! panel && ! panel.hidden;
	};
	function showName() {
		if ( name && cardName ) {
			cardName.textContent = ( registering() && name.value.trim() ) || cardName.dataset.mizzeyAuthCardName;
		}
	}
	if ( name && cardName ) {
		name.addEventListener( 'input', showName );
		showName();
	}

	// The email as typed, under the name on the card (the owner's ruling of 8 December 2026); empty until typed.
	const email = root.querySelector( 'form[data-mizzey-auth-form="register"] input[name="email"]' );
	const cardEmail = root.querySelector( '[data-mizzey-auth-card-email]' );
	if ( email && cardEmail ) {
		const showEmail = () => {
			cardEmail.textContent = email.value.trim();
		};
		email.addEventListener( 'input', showEmail );
		showEmail();
	}

	// Name and phone fold under one quiet row (the owner's ruling of 8 December 2026). Open from the start when either
	// has a value or an error, so nothing typed is hidden; without script they show open.
	root.querySelectorAll( '[data-mizzey-auth-more]' ).forEach( ( more ) => {
		const toggle = more.querySelector( '.mizzey-auth__more-toggle' );
		const fields = toggle && document.getElementById( toggle.getAttribute( 'aria-controls' ) );
		if ( ! fields ) {
			return;
		}
		const inputs = [ ...fields.querySelectorAll( 'input:not([type="hidden"])' ) ];
		const set = ( on ) => {
			toggle.setAttribute( 'aria-expanded', on ? 'true' : 'false' );
			fields.hidden = ! on;
		};
		set( inputs.some( ( input ) => '' !== input.value.trim() || 'true' === input.getAttribute( 'aria-invalid' ) ) );
		toggle.parentElement.hidden = false;
		toggle.addEventListener( 'click', () => {
			const on = 'true' !== toggle.getAttribute( 'aria-expanded' );
			set( on );
			// From the keyboard the first field takes the focus; after a tap it stays on the row, with no ring.
			if ( on && ! pointer && inputs[ 0 ] ) {
				inputs[ 0 ].focus();
			}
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
			return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( value ) ? '' : messages.email;
		}
		if ( 'username' === input.name && 'sign-in' === form.dataset.mizzeyAuthForm ) {
			return '' === value ? messages.login : '';
		}
		// A new password meets the rules the server applies (PasswordRules.php).
		const weak = ( value ) => ( met( value, common( input ) ) ? '' : messages.weak || '' );
		if ( 'password' === input.name ) {
			if ( '' !== input.value ) {
				return 'register' === form.dataset.mizzeyAuthForm ? weak( input.value ) : '';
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
		// The full row's ring is the keyboard's only (K-5): marked as a key brings the focus, gone on a tap.
		input.addEventListener( 'focus', () => code.toggleAttribute( 'data-mizzey-key', ! pointer ) );
		input.addEventListener( 'pointerdown', () => code.removeAttribute( 'data-mizzey-key' ) );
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

	const draw = () => {
		const digits = input.value;
		boxes.forEach( ( box, index ) => {
			box.textContent = digits.charAt( index );
			box.classList.toggle( 'is-active', digits.length < size && index === digits.length );
		} );
	};
	const fill = ( digits ) => {
		input.value = digits;
		previous = digits;
		// The red of a wrong code goes once the shopper types again.
		if ( code.classList.contains( 'mizzey-code--wrong' ) ) {
			code.classList.remove( 'mizzey-code--wrong' );
			input.removeAttribute( 'aria-invalid' );
		}
		draw();
		if ( size === digits.length && ! sent && confirm && ! confirm.disabled ) {
			if ( 'function' === typeof code.requestSubmit ) {
				code.requestSubmit( confirm );
			} else {
				confirm.click();
			}
		}
	};
	// Typed digits are taken one at a time; what is not only digits (a text the browser put in) is read as a paste,
	// and the field stays as it was when it holds no code.
	const typed = () => {
		const text = western( input.value );
		if ( /^[\d\s\u00A0\u200E\u200F-]*$/.test( text ) ) {
			const digits = text.replace( /\D/g, '' );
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
				fill( found );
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

// The confirmed moment: once the seal is pressed, a copy of the member card goes into the account icon of the header,
// then the words rise (account.css). The card itself stays, as the board's final state shows it. Nothing moves under
// reduced motion.
// When the flight below has landed (the header's account link is swapped then).
let landing = Promise.resolve();
const fly = ( moment ) => {
	landing = Promise.resolve();
	if ( window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		return;
	}
	const member = moment.querySelector( '.mizzey-confirmed__card' );
	const icon = [ ...document.querySelectorAll( '.mizzey-header__account, .mizzey-tabbar__account' ) ].find( ( element ) => {
		const box = element.getBoundingClientRect();
		return box.width > 0 && box.height > 0;
	} );
	const style = window.getComputedStyle( document.documentElement );
	const ms = ( name ) => parseFloat( style.getPropertyValue( name ) ) || 0;
	if ( member && icon && member.animate ) {
		let landed = () => {};
		landing = new Promise( ( resolve ) => {
			landed = resolve;
		} );
		window.setTimeout( () => {
			const from = member.getBoundingClientRect();
			const to = icon.getBoundingClientRect();
			const ghost = member.cloneNode( true );
			ghost.classList.add( 'mizzey-confirmed__ghost' );
			Object.assign( ghost.style, {
				position: 'fixed',
				top: from.top + 'px',
				left: from.left + 'px',
				width: from.width + 'px',
				height: from.height + 'px',
				margin: '0',
				zIndex: '60',
				pointerEvents: 'none',
			} );
			document.body.append( ghost );
			const dx = to.left + to.width / 2 - ( from.left + from.width / 2 );
			const dy = to.top + to.height / 2 - ( from.top + from.height / 2 );
			const scale = Math.max( to.width / from.width, 0.05 );
			ghost.animate(
				[
					{ transform: 'none', opacity: 1 },
					{ transform: 'translate(' + dx + 'px, ' + dy + 'px) scale(' + scale + ')', opacity: 0 },
				],
				{ duration: ms( '--mizzey-motion-duration-7' ), easing: style.getPropertyValue( '--mizzey-motion-easing-travel' ).trim() || 'ease', fill: 'forwards' }
			).finished.then( () => ghost.remove(), () => ghost.remove() ).then( landed );
		}, ms( '--mizzey-motion-duration-8' ) );
	}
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
document.addEventListener( 'keydown', () => {
	pointer = false;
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
	if ( next.getBoundingClientRect().top < 0 ) {
		next.scrollIntoView( { block: 'start' } );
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
// and `options.restore` gives it back to the answer's form.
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
		// The attribute, never form.action: a field named "action" (the profile form has one) hides that property.
		const action = form.getAttribute( 'action' );
		const address = action ? new URL( action, window.location.href ).href : window.location.href;
		const kept = options.keep ? options.keep( form ) : null;
		ask( address, { method: 'POST', body: fields } ).then( ( answer ) => {
			swap( answer, 'push' );
			if ( options.restore ) {
				options.restore( kept );
			}
		}, ( failed ) => {
			if ( options.recover ) {
				// The change may have been saved: the page as it now stands, asked for in place, shows whether it was.
				busy = false;
				ask( place( address ), { method: 'GET' } ).then( ( answer ) => swap( answer, 'replace' ), () => window.location.replace( place( address ) ) );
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
const signIn = ( form ) => inPlace( form );
const register = ( form ) => inPlace( form );
const forgot = ( form ) => inPlace( form );
const link = ( form ) => inPlace( form );
const codeStep = ( form ) => inPlace( form );
const reset = ( form ) => inPlace( form );
const confirmLink = ( form ) => inPlace( form );
// Motion 4.6 (C1-Motion-Moments, profile and password saved): the button's words turn into a white tick that draws
// itself, the changed fields take a soft Indigo ring that fades (account-profile.css), and the words come back with
// the success notice. Reduced motion: simply the final state, the notice and no ring.
const SAVED_WORDS_BACK = 1000; // ms, board 4.6: the tick holds from 0 to 1,000 ms, the words are back by 1,300.
const savedMoment = ( form, changed ) => {
	if ( window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		return;
	}
	changed.forEach( ( name ) => {
		const field = form.elements.namedItem( name );
		if ( field && field.classList ) {
			field.classList.add( 'is-saved' );
			field.addEventListener( 'animationend', () => field.classList.remove( 'is-saved' ), { once: true } );
		}
	} );
	const notice = form.querySelector( '[data-mizzey-profile-success]' );
	if ( notice ) {
		const tokens = getComputedStyle( document.documentElement );
		notice.animate( [ { opacity: 0 }, { opacity: 1 } ], {
			duration: parseFloat( tokens.getPropertyValue( '--mizzey-motion-duration-account-card' ) ) || 0,
			delay: SAVED_WORDS_BACK,
			fill: 'backwards',
			easing: tokens.getPropertyValue( '--mizzey-motion-easing-out' ).trim() || 'ease-out',
		} );
	}
	const button = form.querySelector( 'button[type="submit"]' );
	if ( ! button ) {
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
	window.setTimeout( () => {
		button.classList.remove( 'is-saved' );
		tick.remove();
	}, SAVED_WORDS_BACK );
};

// Profile: the server never sends a password back. After a refused answer the two new passwords the customer typed
// are put back from memory, unless the server marked them; the current password is typed again.
const profile = ( form ) => inPlace( form, {
	recover: true,
	keep: ( sent ) => ( {
		passwords: [ 'password_1', 'password_2' ].map( ( name ) => [ name, ( sent.elements.namedItem( name ) || {} ).value || '' ] ),
		changed: [ ...sent.elements ].filter( ( field ) => field.name && 'hidden' !== field.type && 'INPUT' === field.tagName && field.value !== field.defaultValue ).map( ( field ) => field.name ),
	} ),
	restore: ( kept ) => {
		const next = document.querySelector( '[data-mizzey-auth-form="profile"]' );
		if ( ! next ) {
			return;
		}
		if ( next.querySelector( '[data-mizzey-profile-success]' ) ) {
			// A refused new email shows its notice here too, as an error: no saved moment for it.
			if ( ! next.querySelector( '[data-mizzey-profile-success] .mizzey-notice--error' ) ) {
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
const senders = { 'sign-in': signIn, register, lost: forgot, link, reset, 'confirm-link': confirmLink, profile };

// The sign-in panel at 1440 (the C1-Sign-In board) sticks one gap under the whole header, which is measured here
// because the header's height changes with its rows; it sticks only while the window holds the whole panel.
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
		const gap = parseFloat( getComputedStyle( main ).getPropertyValue( '--mizzey-space-5' ) ) || 24;
		if ( header ) {
			main.style.setProperty( '--mizzey-auth-header', top + 'px' );
		}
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
const enhance = ( scope ) => {
	heading( scope );
	const find = ( selector ) => [ ...( scope.matches( selector ) ? [ scope ] : [] ), ...scope.querySelectorAll( selector ) ];
	find( '.mizzey-auth' ).forEach( stick );
	find( '[data-mizzey-auth]' ).forEach( card );
	find( '[data-mizzey-code]' ).forEach( step );
	find( '[data-mizzey-confirmed]' ).forEach( fly );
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
	const form = document.querySelector( 'form[data-mizzey-auth-form="profile"]' );
	const field = id && form ? form.querySelector( 'input#' + CSS.escape( id ) ) : null;
	if ( field && ! form.querySelector( '[aria-invalid="true"], [data-mizzey-focus]' ) ) {
		field.focus( { preventScroll: false } );
	}
};
linkedField();
