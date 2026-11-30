/** The Preview button, printed after the form, moved beside the screen's save button (MizzeySite\Storefront\Preview). */
window.addEventListener( 'load', () => {
	document.querySelectorAll( '[data-mizzey-preview]' ).forEach( ( button ) => {
		const save = [ ...document.querySelectorAll( button.dataset.after ) ].filter( ( one ) => one.form === button.form ).pop();
		if ( save ) {
			save.after( ' ', button );
		}
		// A tab of its own each time, named: it can then go back to this one, which holds what was typed.
		button.addEventListener( 'click', () => {
			button.formTarget = `mizzey-preview-${ Date.now() }`;
		} );
	} );
} );
