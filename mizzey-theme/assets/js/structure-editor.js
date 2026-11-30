/**
 * The blocks a page is made of, in the editor (inc/structure.php, which names them): each a plain box with the block's
 * name and what it draws, and no settings. A plain script on WordPress's own globals: the theme has no build step.
 */
( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el } = wp.element;
	const { Named } = window.mizzeyCanvas;

	window.mizzeyStructure.blocks.forEach( ( name ) => registerBlockType( name, { edit: () => el( Named, { name } ), save: () => null } ) );
} )( window.wp );
