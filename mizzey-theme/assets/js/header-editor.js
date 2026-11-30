/**
 * The site header's settings in the Site Editor (spec 066, slice 2): its style (the three headers of
 * C1-Header-Footer-Styles), the navigation menu of its category row, where Help leads, the site logo and the logo file
 * for the Indigo header. The header itself is rendered by the server (inc/header.php) and previewed here as it renders.
 * A plain script on WordPress's own globals: the theme has no build step.
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { InspectorControls, MediaUpload, MediaUploadCheck } = wp.blockEditor;
	const { PanelBody, BaseControl, SelectControl, TextControl, Button } = wp.components;
	const { useSelect } = wp.data;
	const { createElement: el, Fragment } = wp.element;
	const { __ } = wp.i18n;
	const { Part } = window.mizzeyCanvas;

	// The site logo, WordPress's own setting, through the store's route: saved by the Site Editor's Save with the header.
	wp.data.dispatch( 'core' ).addEntities( [
		{ kind: 'root', name: 'mizzeySiteLogo', key: 'id', baseURL: '/mizzey/v1/site-logo', label: __( 'Site logo', 'mizzey-site' ), getTitle: () => __( 'Site logo', 'mizzey-site' ) },
	] );

	registerBlockType( 'mizzey/site-header', {
		edit( { attributes, setAttributes } ) {
			const menus = useSelect( ( select ) => select( 'core' ).getEntityRecords( 'postType', 'wp_navigation', { per_page: -1, status: 'publish' } ) || [], [] );
			const [ siteLogo, setSiteLogo ] = wp.coreData.useEntityProp( 'root', 'mizzeySiteLogo', 'logo', 'site' );
			const logoUrl = useSelect( ( select ) => {
				const media = siteLogo ? select( 'core' ).getEntityRecord( 'postType', 'attachment', siteLogo ) : null;
				return media ? media.source_url : '';
			}, [ siteLogo ] );
			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Header', 'mizzey-site' ) },
						el( SelectControl, {
							label: __( 'Style', 'mizzey-site' ),
							value: attributes.style,
							options: [
								{ value: 'white', label: __( 'White, logo at the start', 'mizzey-site' ) },
								{ value: 'indigo', label: __( 'Royal Indigo, logo at the start', 'mizzey-site' ) },
								{ value: 'centred', label: __( 'White, logo centred', 'mizzey-site' ) },
							],
							onChange: ( style ) => setAttributes( { style } ),
						} ),
						el( SelectControl, {
							label: __( 'Menu of the category row', 'mizzey-site' ),
							help: __( 'Each language uses its own translation of the menu. With none chosen, the menu titled "Mizzey header" is used.', 'mizzey-site' ),
							value: String( attributes.menu || 0 ),
							options: [ { value: '0', label: __( 'The menu titled "Mizzey header"', 'mizzey-site' ) } ].concat(
								menus.map( ( m ) => ( { value: String( m.id ), label: ( m.title && m.title.rendered ) || String( m.id ) } ) )
							),
							onChange: ( menu ) => setAttributes( { menu: Number( menu ) || 0 } ),
						} ),
						el( TextControl, {
							label: __( 'Help link', 'mizzey-site' ),
							help: __( 'The address Help leads to. A page of this site is followed to its translation. Leave empty to hide Help.', 'mizzey-site' ),
							type: 'url',
							value: attributes.helpUrl,
							onChange: ( helpUrl ) => setAttributes( { helpUrl } ),
						} ),
						el( TextControl, {
							label: __( 'Help link in Arabic', 'mizzey-site' ),
							help: __( 'Only when Arabic leads somewhere else. Leave empty to follow the one above.', 'mizzey-site' ),
							type: 'url',
							value: attributes.helpUrlAr,
							onChange: ( helpUrlAr ) => setAttributes( { helpUrlAr } ),
						} ),
						el(
							MediaUploadCheck,
							null,
							el( MediaUpload, {
								allowedTypes: [ 'image' ],
								value: siteLogo || 0,
								onSelect: ( media ) => setSiteLogo( media.id ),
								render: ( { open } ) =>
									el(
										BaseControl,
										{ __nextHasNoMarginBottom: true, help: __( 'The White header, the White footer and the phone menu, in both languages. With none, the name of the store shows.', 'mizzey-site' ) },
										el( BaseControl.VisualLabel, null, __( 'Site logo', 'mizzey-site' ) ),
										logoUrl ? el( 'img', { src: logoUrl, alt: '', style: { display: 'block', maxWidth: '100%', maxHeight: '48px', marginBottom: '8px' } } ) : null,
										el( Button, { variant: 'secondary', onClick: open }, siteLogo ? __( 'Replace the site logo', 'mizzey-site' ) : __( 'Choose the site logo', 'mizzey-site' ) ),
										siteLogo ? el( Button, { variant: 'link', isDestructive: true, onClick: () => setSiteLogo( 0 ) }, __( 'Remove the site logo', 'mizzey-site' ) ) : null
									),
							} )
						),
						attributes.style === 'indigo' &&
							el(
								MediaUploadCheck,
								null,
								el( MediaUpload, {
									allowedTypes: [ 'image' ],
									value: attributes.darkLogo,
									onSelect: ( media ) => setAttributes( { darkLogo: media.id } ),
									render: ( { open } ) =>
										el(
											'div',
											null,
											el( Button, { variant: 'secondary', onClick: open }, attributes.darkLogo ? __( 'Replace the logo for the Indigo header', 'mizzey-site' ) : __( 'Choose the logo for the Indigo header', 'mizzey-site' ) ),
											attributes.darkLogo ? el( Button, { variant: 'link', isDestructive: true, onClick: () => setAttributes( { darkLogo: 0 } ) }, __( 'Use the site logo', 'mizzey-site' ) ) : null
										),
								} )
							)
					)
				),
				el( Part, { block: 'mizzey/site-header', attributes: Object.assign( {}, attributes, siteLogo === undefined ? {} : { previewLogo: siteLogo || -1 } ) } )
			);
		},
		save: () => null,
	} );
} )( window.wp );
