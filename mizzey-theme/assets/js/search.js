/**
 * The search field's hook (spec 066, slice 8): on every storefront page, and nothing more than this. The first focus
 * of the header's search field imports the suggestion panel (search-panel.js, which loads its own stylesheet). The
 * field's clear control empties it and focuses it before the panel is there. The words, icons and address come from
 * inc/search.php as module data.
 */
const field = document.querySelector( '.mizzey-header__search-input' );
const json = document.getElementById( 'wp-script-module-data-mizzey-theme/search' );
const data = json ? JSON.parse( json.textContent ) : {};
let ready = null;
const load = () => ( ready = ready || import( 'mizzey-theme/search-panel' ).then( ( m ) => m.attach( field, data ) ) );

if ( field ) {
	field.addEventListener( 'focus', load, { once: true } );
	const clear = field.form && field.form.querySelector( '.mizzey-header__search-clear' );
	if ( clear ) {
		clear.addEventListener( 'pointerdown', ( event ) => event.preventDefault(), { once: true } );
		clear.addEventListener( 'click', () => {
			field.value = '';
			clear.hidden = true;
			field.focus( { focusVisible: false } );
		}, { once: true } );
	}
	if ( document.activeElement === field ) {
		load();
	}
}
