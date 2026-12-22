/**
 * Cloudflare Turnstile on the shopper forms that carry a slot (specs/070-launch-security, FR-001).
 *
 * Nothing loads until the shopper starts on such a form (a focus or a press inside it; on checkout, anywhere on the
 * page, since its widget is invisible). Cloudflare's script is then added once and renders the widget into the slot,
 * shown only when Cloudflare needs the shopper to act, in the page's language. A form sent before its token is ready
 * waits for it (at most `wait` milliseconds) and is then sent as the shopper sent it. If Cloudflare's script cannot
 * load, the form is sent without a token and the server decides: it refuses while it can reach Cloudflare itself, and
 * lets the form through when it cannot. A failed load is tried again on the next focus or send, after a pause that
 * doubles each time (`backoff`, up to a minute), never given up for the page. Checkout asks
 * `mizzeyTurnstile.token(slot)` itself.
 * After each send the widget is reset, since a token is good once.
 */
( function () {
	'use strict';

	var config = window.mizzeyTurnstile = window.mizzeyTurnstile || {};
	var SLOT = '[data-mizzey-turnstile]';
	var states = new WeakMap();
	var released = new WeakSet();
	var loading = null;
	var failures = 0;
	var retryAt = 0;

	/** A failed load is forgotten, so a later step tries again, but not before a pause that doubles each time. */
	function failed( script ) {
		failures += 1;
		retryAt = Date.now() + Math.min( 60000, ( config.backoff || 2000 ) * Math.pow( 2, failures - 1 ) );
		loading = null;
		if ( script.parentNode ) {
			script.parentNode.removeChild( script );
		}
	}

	function waiting() {
		return Date.now() < retryAt;
	}

	function load() {
		if ( loading ) {
			return loading;
		}
		if ( waiting() ) {
			return Promise.resolve( null );
		}
		loading = new Promise( function ( resolve ) {
			if ( window.turnstile ) {
				resolve( window.turnstile );
				return;
			}
			var script = document.createElement( 'script' );
			script.src = config.src || '';
			script.onload = function () {
				if ( ! window.turnstile ) {
					failed( script );
				}
				resolve( window.turnstile || null );
			};
			script.onerror = function () {
				failed( script );
				resolve( null );
			};
			document.head.appendChild( script );
		} );
		return loading;
	}

	function state( slot ) {
		var found = states.get( slot );
		if ( ! found ) {
			found = { id: null, token: '', failed: false, broken: false, started: null, waiters: [] };
			states.set( slot, found );
		}
		return found;
	}

	function settle( found, token ) {
		found.token = token;
		var waiters = found.waiters;
		found.waiters = [];
		waiters.forEach( function ( waiter ) {
			waiter( token );
		} );
	}

	function start( slot ) {
		var found = state( slot );
		if ( found.started && ! ( found.failed && ! waiting() ) ) {
			return found.started;
		}
		found.failed = false;
		found.started = load().then( function ( api ) {
			if ( ! api ) {
				found.failed = true;
				settle( found, '' );
				return;
			}
			try {
				found.id = api.render( slot, {
					sitekey: slot.dataset.sitekey,
					action: slot.dataset.action,
					language: slot.dataset.language || 'auto',
					appearance: 'interaction-only',
					size: 'flexible',
					'refresh-expired': 'auto',
					callback: function ( token ) {
						settle( found, token );
					},
					'expired-callback': function () {
						found.token = '';
					},
					'error-callback': function () {
						// Sent without a token: the server refuses it ("Please try again") while it can reach Cloudflare.
						// The widget retries by itself, so a later send carries a token.
						settle( found, '' );
						return true;
					},
				} );
			} catch ( error ) {
				found.broken = true;
				settle( found, '' );
			}
		} );
		return found.started;
	}

	/** The slot's token, once it is ready: '' when Cloudflare's script did not load or did not answer in time. */
	function token( slot ) {
		if ( ! slot ) {
			return Promise.resolve( '' );
		}
		var found = state( slot );
		start( slot );
		if ( found.token || found.broken || found.failed ) {
			return Promise.resolve( found.token );
		}
		return new Promise( function ( resolve ) {
			var timer = setTimeout( function () {
				resolve( '' );
			}, config.wait || 10000 );
			found.waiters.push( function ( value ) {
				clearTimeout( timer );
				resolve( value );
			} );
		} );
	}

	/** A token is good once: after a send the widget makes a new one. */
	function reset( slot ) {
		var found = slot ? states.get( slot ) : null;
		if ( ! found || found.id === null || ! window.turnstile ) {
			return;
		}
		found.token = '';
		try {
			window.turnstile.reset( found.id );
		} catch ( error ) {
			// The widget is gone with its form; nothing to reset.
		}
	}

	function slotOf( target ) {
		var form = target && target.closest ? target.closest( 'form' ) : null;
		return form ? form.querySelector( SLOT ) : null;
	}

	function begin( event ) {
		var slot = slotOf( event.target );
		if ( slot ) {
			start( slot );
		}
		// The invisible checkout widget: started by any first step on the page, so Place order rarely waits.
		var invisible = document.querySelector( SLOT + '[data-mode="invisible"]' );
		if ( invisible ) {
			start( invisible );
		}
	}

	document.addEventListener( 'focusin', begin, true );
	document.addEventListener( 'pointerdown', begin, true );

	// A managed form sent before its token is ready waits for it, then is sent again as the shopper sent it. This runs
	// before the form's own handlers, which therefore see only the send that carries the token.
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		var slot = form && form.querySelector ? form.querySelector( SLOT + ':not([data-mode="invisible"])' ) : null;
		if ( ! slot ) {
			return;
		}
		var found = state( slot );
		if ( released.has( form ) || found.token || found.broken || ( found.failed && waiting() ) ) {
			released.delete( form );
			setTimeout( function () {
				reset( slot );
			}, 0 );
			return;
		}
		event.preventDefault();
		event.stopImmediatePropagation();
		var submitter = event.submitter && event.submitter.form === form ? event.submitter : null;
		form.setAttribute( 'aria-busy', 'true' );
		token( slot ).then( function () {
			form.removeAttribute( 'aria-busy' );
			released.add( form );
			if ( form.requestSubmit ) {
				form.requestSubmit( submitter || undefined );
			} else {
				form.submit();
			}
		} );
	}, true );

	config.token = token;
	config.reset = reset;
}() );
