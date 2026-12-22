/* Spec 066 slice 10: "Write a review" with photos (C1-Photo-Reviews; D-23, a gift). Loaded only for a customer who may
   review. The review goes to WordPress's comments route, which specs/020 checks; then its photos to specs/025's route.
   The button holds the i-dot loader until the server answers; only then does the thank-you show. Without this script
   the form posts as WordPress's own comment form, without photos. Every word comes from the page or the server. */

// The bot check (specs/070, FR-001): its module is imported on the first focus or press in a form that carries its slot,
// never with the page. A form sent before the module is here waits for it, then is sent as the shopper sent it; if it
// cannot be fetched, or is not here in ten seconds (turnstile.js's WAIT), the form goes as it is and the server decides. The same lines stand in account.js,
// account-tracking.js and the review form's entry.js. The form is told of the wait (mizzey-hold: its button waits, or it
// stops the send) and of a send the browser's own checks then stop (mizzey-free), as turnstile.js does.
let botReady = false;
const botTell = ( form, name, submitter ) => form.dispatchEvent( new CustomEvent( name, { bubbles: true, cancelable: true, detail: { submitter } } ) );
const botCheck = ( event ) => {
	const form = event.target.closest?.( 'form' );
	const slot = form?.querySelector( '[data-mizzey-turnstile]' );
	if ( botReady || ! slot ) {
		return;
	}
	const check = import( 'mizzey-site/turnstile' ).then( ( bot ) => {
		botReady = true;
		bot.start( slot );
	}, () => {} );
	if ( event.type !== 'submit' ) {
		return;
	}
	event.preventDefault();
	event.stopImmediatePropagation();
	const { submitter } = event;
	if ( form.dataset.mizzeyBotWait || ! botTell( form, 'mizzey-hold', submitter ) ) {
		return;
	}
	form.dataset.mizzeyBotWait = '1';
	form.setAttribute( 'aria-busy', 'true' );
	Promise.race( [ check, new Promise( ( go ) => { setTimeout( go, 10000 ); } ) ] ).then( () => {
		const here = botReady;
		delete form.dataset.mizzeyBotWait;
		form.removeAttribute( 'aria-busy' );
		botReady = true;
		form.requestSubmit( submitter );
		botReady = here;
		if ( ! form.noValidate && form.matches( ':invalid' ) ) {
			botTell( form, 'mizzey-free', submitter );
		}
	} );
};
for ( const type of [ 'focusin', 'pointerdown', 'submit' ] ) {
	document.addEventListener( type, botCheck, true );
}

const form = document.querySelector( '.mizzey-review-entry__form' );

if ( form ) {
	const input = form.querySelector( 'input[type="file"]' );
	const chosen = form.querySelector( '.mizzey-review-entry__chosen' );
	const error = form.querySelector( '.mizzey-review-entry__error' );
	const send = form.querySelector( '.mizzey-review-entry__send' );
	const max = Number( form.dataset.max ) || 5;
	let files = [];

	const draw = () => {
		chosen.replaceChildren( ...files.map( ( file ) => {
			const item = document.createElement( 'li' );
			const img = document.createElement( 'img' );
			img.src = URL.createObjectURL( file );
			img.alt = '';
			item.append( img );
			return item;
		} ) );
		form.querySelector( '.mizzey-review-entry__add' ).hidden = files.length >= max;
	};

	input.addEventListener( 'change', () => {
		files = files.concat( [ ...input.files ] ).slice( 0, max );
		input.value = '';
		draw();
	} );

	const answer = async ( response ) => {
		const body = await response.json().catch( () => ( {} ) );
		if ( ! response.ok ) {
			throw new Error( body.message || response.statusText );
		}
		return body;
	};

	// The button waits: its loader, and aria-busy, which keeps its colour while it is disabled for the send.
	const wait = ( on ) => {
		send.classList.toggle( 'is-busy', on );
		[ 'aria-busy', 'aria-disabled' ].forEach( ( name ) => on ? send.setAttribute( name, 'true' ) : send.removeAttribute( name ) );
	};
	// The bot check holds the send (specs/070, FR-001): the button waits from the press, and the send goes on with it.
	form.addEventListener( 'mizzey-hold', ( event ) => {
		if ( send.disabled ) {
			event.preventDefault();
			return;
		}
		error.textContent = '';
		wait( true );
	} );
	form.addEventListener( 'mizzey-free', () => wait( false ) );

	form.addEventListener( 'submit', async ( event ) => {
		event.preventDefault();
		if ( send.disabled ) {
			return;
		}
		send.disabled = true;
		error.textContent = '';
		wait( true );
		const headers = { 'X-WP-Nonce': form.dataset.nonce };
		let review = null;
		try {
			review = await answer( await fetch( form.dataset.rest, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { ...headers, 'Content-Type': 'application/json' },
				body: JSON.stringify( {
					post: Number( form.elements.comment_post_ID.value ),
					content: form.elements.comment.value,
					rating: Number( ( form.querySelector( 'input[name="rating"]:checked' ) || {} ).value ),
					// What the form carries for the bot checks (specs/070): the signup token, the trap, Cloudflare's token.
					...Object.fromEntries( [ 'mizzey_signup_token', 'mizzey_signup_extra', 'cf-turnstile-response' ]
						.map( ( name ) => [ name, form.elements[ name ] ? form.elements[ name ].value : '' ] ) ),
				} ),
			} ) );
			if ( files.length ) {
				const data = new FormData();
				files.forEach( ( file ) => data.append( 'photos[]', file ) );
				await answer( await fetch( `${ form.dataset.photos }${ review.id }/photos`, { method: 'POST', credentials: 'same-origin', headers, body: data } ) );
			}
		} catch ( failure ) {
			error.textContent = failure.message;
			send.disabled = false;
			wait( false );
			if ( ! review ) {
				return;
			}
		}
		// The review is held for approval: the form gives way to the thank-you, at the same place.
		const done = document.createElement( 'p' );
		done.className = 'mizzey-review-entry__note';
		done.setAttribute( 'role', 'status' );
		done.textContent = form.dataset.done;
		form.replaceWith( done, ...( error.textContent ? [ error ] : [] ) );
	} );
}
