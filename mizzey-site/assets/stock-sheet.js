/**
 * The check of an uploaded stock sheet (specs/093-own-stock-sheet-and-returns, FR-009).
 *
 * While a sheet waits to be checked, this asks for one batch after another, moves the bar and its count, and puts the
 * result in place of the form when the last batch answers, so the page never loads again. Every word shown comes from
 * the server. Without this script the form's own button checks the next batch.
 */
( function () {
	'use strict';

	var part = document.getElementById( 'mizzey-stock-sheet' );
	var form = document.getElementById( 'mizzey-stock-sheet-check' );
	if ( ! part || ! form || ! window.fetch ) {
		return;
	}
	var bar     = document.getElementById( 'mizzey-stock-sheet-bar' );
	var text    = document.getElementById( 'mizzey-stock-sheet-text' );
	var stopped = document.getElementById( 'mizzey-stock-sheet-stopped' );
	var running = false;

	function stop() {
		running        = false;
		form.hidden    = false;
		stopped.hidden = false;
	}

	function next() {
		var fields = new FormData( form );
		fields.append( 'json', '1' );
		fetch( form.action, { method: 'POST', body: fields, credentials: 'same-origin' } ).then( function ( answer ) {
			if ( ! answer.ok ) {
				throw new Error( 'refused' );
			}
			return answer.json();
		} ).then( function ( told ) {
			if ( told.html ) {
				part.innerHTML = told.html;
				return;
			}
			// No further than before: another tab is at it, so it is given a moment. The last batch only closes the
			// check, with every row already counted.
			var waits = told.done <= bar.value && told.done < told.total;
			bar.max          = told.total;
			bar.value        = told.done;
			text.textContent = told.text;
			window.setTimeout( next, waits ? 2000 : 0 );
		} ).catch( stop );
	}

	function start() {
		if ( running ) {
			return;
		}
		running        = true;
		form.hidden    = true;
		stopped.hidden = true;
		next();
	}

	form.addEventListener( 'submit', function ( event ) {
		event.preventDefault();
		start();
	} );
	start();
} )();
