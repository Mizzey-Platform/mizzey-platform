/**
 * The check, the apply and the undo of a stock sheet (specs/093-own-stock-sheet-and-returns, FR-009).
 *
 * Each is a form that does one batch. This asks for one batch after another, moves the bar and its count, and puts the
 * result in place when the last batch answers, so the page never loads again. A check goes on by itself when the page
 * opens; an apply or an undo only when its button is pressed. Every word shown comes from the server. Without this
 * script the form's own button does the next batch.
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

	// While one runs, no other batch can be asked for. The discard stays, to stop it.
	function hold( on ) {
		running = on;
		part.querySelectorAll( 'form[data-sheet-run] button' ).forEach( function ( button ) {
			button.disabled = on;
		} );
	}

	function stop( form, why ) {
		var stopped = form.querySelector( '[data-sheet-stopped]' );
		hold( false );
		if ( why ) {
			stopped.firstElementChild.textContent = why;
		}
		stopped.hidden = false;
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
				part.innerHTML = told.html;
				hold( false );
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

	part.addEventListener( 'submit', function ( event ) {
		if ( event.target.matches( 'form[data-sheet-run]' ) ) {
			event.preventDefault();
			start( event.target, true );
		}
	} );
	if ( runs( 'itself' ) ) {
		start( runs( 'itself' ), false );
	}
} )();
