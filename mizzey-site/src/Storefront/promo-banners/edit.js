/**
 * The promotional banners block in the editor (SSC-09): staff place it in a page by hand, and choose whether it shows
 * the banner set for that page or one banner. What is shown, and when, is the server's (Promotions::render()).
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { useBlockProps, InspectorControls } = wp.blockEditor;
	const { PanelBody, SelectControl, Placeholder } = wp.components;
	const { createElement: el, Fragment } = wp.element;
	const { useSelect } = wp.data;
	const { __ } = wp.i18n;

	function Edit( { attributes, setAttributes } ) {
		const banners = useSelect( ( select ) => select( 'core' ).getEntityRecords( 'postType', 'mizzey_promo', { per_page: 100, _fields: 'id,title' } ), [] ) || [];
		const note = ( text ) => el( Placeholder, { icon: 'megaphone', label: __( 'Promotional banners', 'mizzey-site' ), instructions: text } );
		const options = [ { value: 0, label: __( 'The banner set for this page', 'mizzey-site' ) } ]
			.concat( banners.map( ( b ) => ( { value: b.id, label: ( b.title && ( b.title.raw || b.title.rendered ) ) || `#${ b.id }` } ) ) );
		return el(
			Fragment,
			null,
			el( InspectorControls, null, el( PanelBody, { title: __( 'Banner', 'mizzey-site' ) }, el( SelectControl, {
				__next40pxDefaultSize: true,
				__nextHasNoMarginBottom: true,
				label: __( 'What to show', 'mizzey-site' ),
				help: __( 'A banner shows only within its dates, which are set on the banner.', 'mizzey-site' ),
				value: attributes.banner || 0,
				options,
				onChange: ( value ) => setAttributes( { banner: Number( value ) } ),
			} ) ) ),
			el( 'div', useBlockProps(), attributes.banner
				? el( wp.serverSideRender, { block: 'mizzey/promo-banners', attributes, EmptyResponsePlaceholder: () => note( __( 'This banner is not live now, so visitors do not see it.', 'mizzey-site' ) ) } )
				: note( __( 'The live banner set for this page is shown here. Of several, the first in your order.', 'mizzey-site' ) ) )
		);
	}

	registerBlockType( 'mizzey/promo-banners', { edit: Edit, save: () => null } );
} )( window.wp );
