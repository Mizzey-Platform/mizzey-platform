/** A canonical address that is none, said in the page editor's own notice (MizzeySite\Seo\SeoFields::box). */
const mizzeyCanonical = document.currentScript.dataset.notice;
document.querySelector( '#mizzey-seo [name="mizzey_seo[canonical]"]' ).addEventListener( 'change', ( event ) => {
	const typed = event.target.value.trim();
	const notices = window.wp && window.wp.data && window.wp.data.dispatch( 'core/notices' );
	if ( ! notices ) {
		return;
	}
	let ok = typed === '';
	try {
		const url = new URL( typed );
		ok = [ 'http:', 'https:' ].includes( url.protocol ) && url.hostname.includes( '.' );
	} catch ( e ) {
		// Not an address.
	}
	if ( ok ) {
		notices.removeNotice( 'mizzey-canonical' );
	} else {
		notices.createWarningNotice( mizzeyCanonical.replace( '%s', typed ), { id: 'mizzey-canonical' } );
	}
} );
