/**
 * The new-password field shared by every form that sets a password (Create an account, the new-password forms, Profile
 * and the account offer on Order confirmed): the Show button and the strength meter, one script for all of them.
 */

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
// The server scores only the first 32 characters (PasswordRules::JUDGED); so does the meter.
const JUDGED = 32;
const LEVELS = [ 'weak', 'weak', 'fair', 'good', 'strong' ];
const level = ( score, value, min ) => ( [ ...value ].length < min ? 'weak' : LEVELS[ Math.max( 0, Math.min( 4, score ) ) ] );
export const strength = ( box, messages ) => {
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
			// From 32 characters on, more characters change nothing (only the first 32 are judged): no "add characters".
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

// The Show button inside a password field (password_field() in inc/account.php): hidden without script, shown here,
// and it switches the field between hidden and shown words, its own words following.
export const reveal = ( root ) => {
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
};
