/**
 * The header, the strip and the footer in the editor's canvas (inc/canvas.php): drawn by the server in the language being
 * edited, in that language's direction, inert, and with the category row's overflow under "More" as the store shows it.
 * Used by header-editor.js and site-parts-editor.js, and by structure-editor.js for a block it only names. A plain script on WordPress's own globals, loaded by the editor
 * only: no script of the store runs in the canvas.
 */
( function ( wp ) {
	const { useBlockProps } = wp.blockEditor;
	const { Disabled, Placeholder } = wp.components;
	const { useRefEffect } = wp.compose;
	const { useSelect } = wp.data;
	const { createElement: el } = wp.element;
	const ServerSideRender = wp.serverSideRender;

	const page = window.mizzeyCanvasData || { language: 'en', lang: 'en', dir: 'ltr', forms: {} };

	/** The row as the store's header.js leaves it: no more than it can hold, the rest under "More" (closed here). */
	function fit( root ) {
		const list = root.querySelector( '.mizzey-header__links' );
		const more = root.querySelector( '.mizzey-header__more' );
		if ( ! list || ! more || ! list.getClientRects().length ) {
			return;
		}
		const header = root.querySelector( '.mizzey-header' );
		const max = Number( JSON.parse( header.getAttribute( 'data-wp-context' ) || '{}' ).rowMax ) || 8;
		const items = [ ...list.querySelectorAll( ':scope > .mizzey-header__item' ) ];
		const over = () => list.scrollWidth > list.clientWidth + 1;
		items.forEach( ( item, i ) => {
			item.hidden = i >= max;
		} );
		more.hidden = items.length <= max;
		for ( let i = Math.min( items.length, max ) - 1; i >= 0 && over(); i-- ) {
			more.hidden = false;
			items[ i ].hidden = true;
		}
	}

	/** The header's form on the page or the template being edited. */
	function useForm() {
		return useSelect( ( select ) => {
			const editor = select( 'core/editor' );
			const type = editor ? editor.getCurrentPostType() : '';
			const id = editor ? editor.getCurrentPostId() : 0;
			if ( type !== 'wp_template' ) {
				return page.forms[ id ] || 'listing';
			}
			const slug = String( ( select( 'core' ).getEditedEntityRecord( 'postType', type, id ) || {} ).slug || '' );
			if ( [ 'front-page', 'home', '404' ].includes( slug ) ) {
				return 'home';
			}
			return /^(single-product|page-cart|page-checkout)/.test( slug ) ? 'compact' : 'listing';
		}, [] );
	}

	/** The menus edited and not yet saved, by id, as JSON; '' when there are none. */
	function useMenuDrafts() {
		return useSelect( ( select ) => {
			const core = select( 'core' );
			const drafts = {};
			( core.getEntityRecords( 'postType', 'wp_navigation', { per_page: -1, status: 'publish' } ) || [] ).forEach( ( { id } ) => {
				if ( core.hasEditsForEntityRecord( 'postType', 'wp_navigation', id ) ) {
					const record = core.getEditedEntityRecord( 'postType', 'wp_navigation', id );
					const { blocks, content } = record;
					drafts[ id ] = blocks ? wp.blocks.serialize( blocks ) : String( typeof content === 'function' ? content( record ) : ( content && content.raw ) || content || '' );
				}
			} );
			return Object.keys( drafts ).length ? JSON.stringify( drafts ) : '';
		}, [] );
	}

	/** One of the parts as the store shows it. */
	function Part( { block, attributes } ) {
		const form = useForm();
		const drafts = useMenuDrafts();
		const shown = drafts && 'mizzey/announcement-strip' !== block ? { ...attributes, previewMenus: drafts } : attributes;
		const ref = useRefEffect( ( node ) => {
			const canvas = node.ownerDocument;
			if ( canvas !== window.document ) {
				canvas.documentElement.lang = page.lang;
				canvas.documentElement.dir = page.dir;
			}
			const again = () => fit( node );
			const { MutationObserver, ResizeObserver } = canvas.defaultView;
			const drawn = new MutationObserver( again );
			const sized = new ResizeObserver( again );
			drawn.observe( node, { childList: true, subtree: true } );
			sized.observe( node );
			again();
			canvas.fonts.ready.then( again );
			return () => {
				drawn.disconnect();
				sized.disconnect();
			};
		}, [] );
		return el(
			'div',
			useBlockProps( { ref, lang: page.lang, dir: page.dir } ),
			el( Disabled, null, el( ServerSideRender, { block, attributes: shown, httpMethod: drafts ? 'POST' : 'GET', urlQueryArgs: { mizzey_language: page.language, mizzey_form: form } } ) )
		);
	}

	/** A block the server draws from the page being visited: its name and what it draws, in the administration's language. */
	function Named( { name } ) {
		const type = useSelect( ( select ) => select( 'core/blocks' ).getBlockType( name ), [ name ] );
		const { lang, dir } = window.document.documentElement;
		return el( 'div', useBlockProps( { lang, dir: dir || 'ltr' } ), el( Placeholder, { label: type.title, instructions: type.description } ) );
	}

	window.mizzeyCanvas = { Part, Named };
} )( window.wp );
