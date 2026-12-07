/**
 * The sign-in card (specs/068, slice 3): tabs that switch in place, show or hide the password, the name on the
 * member card, and the drawn field errors. Without this script both forms still work: the tabs are links and the
 * browser checks the required fields.
 */

const root = document.querySelector( '[data-mizzey-auth]' );

// A screen that ends a step (password changed, a link that can't be used, sign-in required): its heading takes the
// focus, as the boards note, so a screen reader starts there. No ring shows: the heading is not a control.
const heading = document.querySelector( '[data-mizzey-focus]' );
if ( heading ) {
	heading.focus( { preventScroll: true } );
}

if ( root ) {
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
		summarise( [] );
		const url = new URL( window.location.href );
		url.searchParams.set( 'tab', name );
		window.history.replaceState( null, '', url );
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

	// The name the shopper types appears on the member card.
	const name = root.querySelector( 'input[name="mizzey_name"]' );
	const cardName = root.querySelector( '[data-mizzey-auth-card-name]' );
	if ( name && cardName ) {
		const fallback = cardName.dataset.mizzeyAuthCardName;
		const update = () => {
			cardName.textContent = name.value.trim() || fallback;
		};
		name.addEventListener( 'input', update );
		update();
	}

	// Field errors as drawn, in place of the browser's bubbles.
	const statusIcon = root.querySelector( 'template[data-mizzey-auth-status]' );
	const mark =( input, message ) => {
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
			if ( line.classList.contains( 'mizzey-field__helper' ) && undefined === line.dataset.helper ) {
				line.dataset.helper = line.textContent;
			}
			line.textContent = message || line.dataset.helper || '';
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
		if ( 'password' === input.name ) {
			if ( '' !== input.value ) {
				return '';
			}
			return 'register' === form.dataset.mizzeyAuthForm ? messages.choose : messages.password;
		}
		if ( 'password_1' === input.name ) {
			return '' === input.value ? messages.choose : '';
		}
		return input.required && '' === value ? messages.login : '';
	};
	root.querySelectorAll( '[data-mizzey-auth-form]' ).forEach( ( form ) => {
		form.noValidate = true;
		const inputs = [ ...form.querySelectorAll( 'input[required]' ) ];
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
			summarise( found );
			if ( found.length ) {
				event.preventDefault();
				found[ 0 ].input.focus();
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

	// Back to a page the browser kept: the button pressed before leaving works again.
	window.addEventListener( 'pageshow', ( event ) => {
		if ( event.persisted ) {
			root.querySelectorAll( 'form.lost_reset_password button[type="submit"]' ).forEach( ( send ) => {
				send.disabled = false;
			} );
		}
	} );

	// The drawn summary: "Please correct the following:", each problem a link to its field, above the form.
	const template = root.querySelector( 'template[data-mizzey-auth-summary]' );
	const place = root.querySelector( '.mizzey-auth__notices' );
	let shown = null;
	function summarise( found ) {
		if ( shown ) {
			shown.remove();
			shown = null;
		}
		if ( ! found.length || ! template || ! place ) {
			return;
		}
		shown = template.content.firstElementChild.cloneNode( true );
		const list = shown.querySelector( '.mizzey-auth__summary' );
		found.forEach( ( { input, message } ) => {
			const item = document.createElement( 'li' );
			const link = document.createElement( 'a' );
			link.href = '#' + input.id;
			// An address in the message ("name@example.com") stays on one line, left to right.
			message.split( /([^\s@]+@[^\s@]+\.[a-z]+)/i ).forEach( ( part, index ) => {
				if ( index % 2 ) {
					const address = document.createElement( 'span' );
					address.className = 'mizzey-auth__address';
					address.dir = 'ltr';
					address.textContent = part;
					link.append( address );
				} else if ( part ) {
					link.append( part );
				}
			} );
			link.addEventListener( 'click', ( event ) => {
				event.preventDefault();
				input.focus();
			} );
			item.append( link );
			list.append( item );
		} );
		place.prepend( shown );
	}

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
}
