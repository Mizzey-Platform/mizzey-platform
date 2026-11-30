/**
 * The picture fields of the category, brand and collection screens (MizzeySite\Storefront\TermContent): WordPress's
 * media library opens from a button, the picture chosen is previewed, and Remove takes it away when the form is saved.
 * Without JavaScript the same field takes a media library address or id.
 */
( function ( $, wp ) {
	const show = ( box, id, url ) => {
		box.querySelector( '.mizzey-picture__value' ).value = id || '';
		box.querySelector( '.mizzey-picture__gone' ).checked = ! id;
		const preview = box.querySelector( '.mizzey-picture__preview' );
		preview.replaceChildren();
		if ( url ) {
			const img = document.createElement( 'img' );
			img.src = url;
			img.alt = '';
			img.style.maxWidth = '240px';
			img.style.height = 'auto';
			preview.append( img );
		}
		const choose = box.querySelector( '.mizzey-picture__choose' );
		choose.textContent = id ? choose.dataset.replace : choose.dataset.choose;
		box.querySelector( '.mizzey-picture__remove' ).hidden = ! id;
	};

	document.addEventListener( 'click', ( event ) => {
		const box = event.target.closest( '.mizzey-picture' );
		if ( ! box ) {
			return;
		}
		const choose = box.querySelector( '.mizzey-picture__choose' );
		if ( event.target.closest( '.mizzey-picture__remove' ) ) {
			show( box, 0, '' );
			choose.focus();
			return;
		}
		if ( event.target !== choose ) {
			return;
		}
		const frame = wp.media( { title: box.dataset.title, library: { type: 'image' }, multiple: false } );
		frame.on( 'open', () => {
			const id = box.querySelector( '.mizzey-picture__value' ).value;
			if ( /^\d+$/.test( id ) ) {
				frame.state().get( 'selection' ).add( wp.media.attachment( id ) );
			}
		} );
		frame.on( 'select', () => {
			const picked = frame.state().get( 'selection' ).first().toJSON();
			const size = ( picked.sizes && ( picked.sizes.medium || picked.sizes.full ) ) || picked;
			show( box, picked.id, size.url );
		} );
		frame.on( 'close', () => choose.focus() );
		frame.open();
	} );

	// The Add form is sent in place and kept: after a term is added, its pictures are cleared with its other fields.
	$( document ).on( 'ajaxComplete', ( event, request, options ) => {
		const data = String( options.data || '' );
		if ( data.includes( 'action=add-tag' ) && request.responseXML && ! request.responseXML.querySelector( 'wp_error' ) ) {
			document.querySelectorAll( '#addtag .mizzey-picture' ).forEach( ( box ) => show( box, 0, '' ) );
		}
	} );
} )( window.jQuery, window.wp );
