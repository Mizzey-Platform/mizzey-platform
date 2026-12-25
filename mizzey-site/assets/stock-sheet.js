/**
 * The check, the apply and the undo of a stock sheet (specs/093-own-stock-sheet-and-returns, FR-009).
 *
 * Each is a form that does one batch. This asks for one batch after another, moves the bar and its count, and puts the
 * result in place when the last batch answers, so the page never loads again. A check goes on by itself when the page
 * opens; an apply or an undo only when its button is pressed. A discard is answered in place too, and a download fills
 * in the time its count starts from (FR-005, FR-011). Every word shown comes from the server. Without this script the
 * forms send the page as usual.
 */
( function () {
	'use strict';

	var part = document.getElementById( 'mizzey-stock-sheet' );
	if ( ! part || ! window.fetch ) {
		return;
	}
	var running = false;
	// How often a batch that found the sheet busy is asked for again, two seconds apart, before it stops.
	var TRIES = 5;

	function runs( how ) {
		return part.querySelector( 'form[data-sheet-run="' + how + '"]' );
	}

	// Marked and not disabled: a disabled button would drop the focus it has, and the next Tab would start elsewhere.
	function mark( controls, on ) {
		controls.forEach( function ( control ) {
			if ( on ) {
				control.setAttribute( 'aria-disabled', 'true' );
			} else {
				control.removeAttribute( 'aria-disabled' );
			}
		} );
	}

	// While one runs nothing else can be asked for, and a sheet cannot be discarded or stopped.
	function hold( on ) {
		running = on;
		mark( part.querySelectorAll( 'button, summary' ), on );
	}

	// The notice stands after its button, so showing or hiding it moves nothing that is about to be pressed. It is
	// shown before its words are put in, so that they are read out.
	function say( form, why ) {
		var stopped = form.querySelector( '[data-sheet-stopped]' );
		var words   = stopped.firstElementChild;
		if ( ! stopped.dataset.lost ) {
			stopped.dataset.lost = words.textContent;
		}
		stopped.hidden    = false;
		words.textContent = why || stopped.dataset.lost;
	}

	function stop( form, why ) {
		hold( false );
		say( form, why );
	}

	function put( html ) {
		part.innerHTML = html;
		hold( false );
		time();
	}

	function next( form, pressed, tries ) {
		var fields = new FormData( form );
		// The first batch of an apply or an undo changes what the screen shows, so it answers with all of it.
		fields.append( 'json', form.dataset.sheetRun === 'first' ? 'start' : '1' );
		fetch( form.action, { method: 'POST', body: fields, credentials: 'same-origin' } ).then( function ( answer ) {
			if ( ! answer.ok ) {
				throw new Error( 'refused' );
			}
			return answer.json();
		} ).then( function ( told ) {
			// Another request is at the sheet. A run under way waits for it; a press is told, and may be made again.
			if ( told.busy && form.dataset.sheetRun !== 'first' && tries > 0 ) {
				window.setTimeout( function () {
					next( form, pressed, tries - 1 );
				}, 2000 );
				return;
			}
			if ( told.error ) {
				stop( form, told.error );
				return;
			}
			if ( told.html ) {
				put( told.html );
				if ( pressed ) {
					document.getElementById( 'mizzey-stock-sheet-heading' ).focus();
				} else {
					document.getElementById( 'mizzey-stock-sheet-said' ).textContent = told.said;
				}
				// Only what was pressed goes on: an undo that met an apply must never carry the apply on.
				if ( form.dataset.sheetRun === 'first' && runs( 'next' ) && runs( 'next' ).action === form.action ) {
					start( runs( 'next' ), pressed );
				}
				return;
			}
			var bar = document.getElementById( 'mizzey-stock-sheet-bar' );
			// No further than before: another tab is at it, so it is given a moment. The last batch may only close the
			// sheet, with every row already counted.
			var waits = told.done <= bar.value && told.done < told.total;
			bar.max   = told.total;
			bar.value = told.done;
			document.getElementById( 'mizzey-stock-sheet-text' ).textContent = told.text;
			window.setTimeout( function () {
				next( form, pressed, TRIES );
			}, waits ? 2000 : 0 );
		} ).catch( function () {
			stop( form );
		} );
	}

	function start( form, pressed ) {
		if ( running ) {
			return;
		}
		form.querySelector( '[data-sheet-stopped]' ).hidden = true;
		hold( true );
		next( form, pressed, TRIES );
	}

	function discard( form ) {
		var fields = new FormData( form );
		fields.append( 'json', '1' );
		form.querySelector( '[data-sheet-stopped]' ).hidden = true;
		hold( true );
		fetch( form.action, { method: 'POST', body: fields, credentials: 'same-origin' } ).then( function ( answer ) {
			if ( ! answer.ok ) {
				throw new Error( 'refused' );
			}
			return answer.json();
		} ).then( function ( told ) {
			if ( told.error ) {
				stop( form, told.error );
				return;
			}
			put( told.html );
			( document.getElementById( 'mizzey-stock-sheet-message' ) || document.getElementById( 'mizzey-stock-sheet-heading' ) ).focus();
		} ).catch( function () {
			stop( form );
		} );
	}

	// The second press of a double click never counts: the first one may have put something else under the pointer.
	part.addEventListener( 'click', function ( event ) {
		var control = event.target.closest( 'button, summary' );
		if ( control && ( running || event.detail > 1 ) ) {
			event.preventDefault();
			event.stopPropagation();
			return;
		}
		if ( control && control.matches( '[data-sheet-keep]' ) ) {
			var ask = control.closest( 'details' );
			ask.open = false;
			ask.querySelector( 'summary' ).focus();
		}
		if ( control && control.matches( '[data-sheet-use]' ) ) {
			typed = '';
			time();
			document.getElementById( 'mizzey-stock-sheet-started' ).focus();
		}
	}, true );

	part.addEventListener( 'submit', function ( event ) {
		if ( running ) {
			event.preventDefault();
		} else if ( event.target.matches( 'form[data-sheet-run]' ) ) {
			event.preventDefault();
			start( event.target, true );
		} else if ( event.target.matches( 'form[data-sheet-discard]' ) ) {
			event.preventDefault();
			discard( event.target );
		}
	} );

	// When counting started: the last download made on this page, by the server's clock, unless a time was typed.
	var typed = '', last = '';

	function time() {
		var field = document.getElementById( 'mizzey-stock-sheet-started' );
		if ( ! field ) {
			return;
		}
		if ( typed || last ) {
			field.value = typed || last;
		}
		var note = part.querySelector( '[data-sheet-typed]' );
		note.hidden = ! ( typed && last && typed !== last );
		note.querySelector( '[data-sheet-time]' ).textContent = last.replace( 'T', ' ' );
	}

	part.addEventListener( 'input', function ( event ) {
		if ( event.target.id === 'mizzey-stock-sheet-started' ) {
			typed = event.target.value;
		}
	} );

	var download = document.getElementById( 'mizzey-stock-sheet-download' );
	if ( download ) {
		download.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			var button = download.querySelectorAll( 'button' );
			if ( button[ 0 ].hasAttribute( 'aria-disabled' ) ) {
				return;
			}
			var fields = new FormData( download );
			var name   = '', at = '';
			fields.append( 'json', '1' );
			download.querySelector( '[data-sheet-stopped]' ).hidden = true;
			mark( button, true );
			fetch( download.action, { method: 'POST', body: fields, credentials: 'same-origin' } ).then( function ( answer ) {
				at   = answer.headers.get( 'X-Mizzey-Downloaded' ) || '';
				name = ( /filename="([^"]+)"/.exec( answer.headers.get( 'Content-Disposition' ) || '' ) || [] )[ 1 ] || '';
				if ( ! answer.ok ) {
					throw new Error( 'refused' );
				}
				// Without its time it is no sheet: the reason in words, or a page that is no answer to this.
				return at ? answer.blob() : answer.json();
			} ).then( function ( told ) {
				mark( button, false );
				if ( ! at ) {
					say( download, told.error );
					return;
				}
				var link = document.createElement( 'a' );
				link.href     = URL.createObjectURL( told );
				link.download = name;
				document.body.appendChild( link );
				link.click();
				link.remove();
				window.setTimeout( function () {
					URL.revokeObjectURL( link.href );
				}, 60000 );
				last = at;
				time();
			} ).catch( function () {
				mark( button, false );
				say( download );
			} );
		} );
	}

	if ( runs( 'itself' ) ) {
		start( runs( 'itself' ), false );
	}
} )();
