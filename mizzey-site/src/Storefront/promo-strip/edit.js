/**
 * The promotional strip in the editor (SSC-09; spec 066): what a promotional banner is made of, and all of it. The
 * canvas shows the strip with the storefront's own classes and stylesheet; its title, line and button words are typed
 * in place. The sidebar holds the picture, the part of it that stays in view, its description and the button's link.
 *
 * A plain script on WordPress's globals: there is no build step in this repository. The inserter offers the block on a
 * banner's own screen only, for a banner written before the strip was drawn; a new banner starts with it, locked.
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { useBlockProps, RichText, InspectorControls } = wp.blockEditor;
	const { PanelBody, TextControl } = wp.components;
	const { useSelect } = wp.data;
	const { createElement: el, Fragment } = wp.element;
	const { addFilter } = wp.hooks;
	const { __ } = wp.i18n;
	const lib = window.mizzeyLibrary;

	const focus = ( attributes ) => attributes.focus || { x: 0.5, y: 0.5 };
	const percent = ( value ) => `${ Math.round( value * 100 ) }%`;

	addFilter( 'blocks.registerBlockType', 'mizzey/promo-strip-inserter', ( settings, name ) => (
		'mizzey/promo-strip' === name && 'mizzey_promo' === window.typenow
			? Object.assign( {}, settings, { supports: Object.assign( {}, settings.supports, { inserter: true } ) } )
			: settings
	) );

	function Edit( { attributes, setAttributes } ) {
		const media = useSelect( ( select ) => ( attributes.imageId ? select( 'core' ).getMedia( attributes.imageId, { context: 'view' } ) : null ), [ attributes.imageId ] );
		const picture = media && media.source_url;
		const field = ( key, tag, className, label, placeholder ) => el( RichText, {
			tagName: tag,
			className,
			'aria-label': label,
			placeholder,
			value: attributes[ key ] || '',
			onChange: ( value ) => setAttributes( { [ key ]: value } ),
			allowedFormats: [],
			disableLineBreaks: true,
			withoutInteractiveFormatting: true,
		} );

		return el(
			Fragment,
			null,
			el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Promotional strip', 'mizzey-site' ), initialOpen: true },
					el( lib.ImageChooser, {
						label: __( 'Choose the banner picture', 'mizzey-site' ),
						imageId: attributes.imageId,
						onChange: ( id ) => setAttributes( { imageId: id } ),
						help: __( 'Optional. It fades in at the end of the strip, beside the words.', 'mizzey-site' ),
					} ),
					el( lib.PhotoFocus, {
						label: __( 'Banner picture focus', 'mizzey-site' ),
						imageId: attributes.imageId,
						focus: focus( attributes ),
						onChange: ( value ) => setAttributes( { focus: value } ),
					} ),
					el( TextControl, {
						__next40pxDefaultSize: true,
						__nextHasNoMarginBottom: true,
						label: __( 'Banner picture description', 'mizzey-site' ),
						help: __( 'For people who cannot see the picture. Leave empty when it only decorates.', 'mizzey-site' ),
						value: attributes.imageAlt || '',
						onChange: ( value ) => setAttributes( { imageAlt: value } ),
					} ),
					el( TextControl, {
						__next40pxDefaultSize: true,
						__nextHasNoMarginBottom: true,
						type: 'url',
						label: __( 'Banner button link', 'mizzey-site' ),
						help: __( 'The button shows when it has both its words and its link.', 'mizzey-site' ),
						value: attributes.ctaUrl || '',
						onChange: ( value ) => setAttributes( { ctaUrl: value } ),
					} )
				)
			),
			el(
				'div',
				useBlockProps( { className: 'mizzey-promos alignfull' } ),
				el(
					'section',
					{ className: 'mizzey-promo mizzey-on-brand' + ( picture ? ' has-picture' : '' ) },
					el(
						'div',
						{ className: 'mizzey-promo__body' },
						el(
							'div',
							{ className: 'mizzey-promo__words' },
							field( 'title', 'h2', 'mizzey-promo__title', __( 'Banner title', 'mizzey-site' ), __( 'Wellness week: up to 25% off', 'mizzey-site' ) ),
							field( 'text', 'p', 'mizzey-promo__text', __( 'Banner line', 'mizzey-site' ), __( 'On vitamins and home care, until Friday', 'mizzey-site' ) )
						),
						field( 'ctaLabel', 'span', 'mizzey-button mizzey-button--secondary mizzey-promo__button', __( 'Banner button', 'mizzey-site' ), __( 'See the offers', 'mizzey-site' ) )
					),
					picture ? el( 'div', { className: 'mizzey-promo__art', style: { '--mizzey-photo-focus': `${ percent( focus( attributes ).x ) } ${ percent( focus( attributes ).y ) }` } }, el( 'img', { className: `mizzey-promo__image${ media.mizzey_as_is ? ' mizzey-as-is' : '' }`, src: media.source_url, alt: '' } ) ) : null
				)
			)
		);
	}

	registerBlockType( 'mizzey/promo-strip', { edit: Edit, save: () => null } );
} )( window.wp );
