/**
 * "Product order" on a category's and a collection's edit screen (ProductOrderBox): dragging, the Move buttons, and
 * the list of every product with its search and pages. The order is one hidden field, saved with the screen.
 */
( function ( wp, $ ) {
	const box = document.querySelector( '[data-mizzey-order]' );
	if ( ! box ) {
		return;
	}
	const { __, sprintf } = wp.i18n;
	const mine = box.querySelector( '[data-order-mine]' );
	const all = box.querySelector( '[data-order-all]' );
	const none = box.querySelector( '[data-order-none]' );
	const field = box.querySelector( '[name="mizzey_order"]' );
	const search = box.querySelector( '[data-order-search]' );
	const where = box.querySelector( '[data-order-where]' );
	const turn = ( step ) => box.querySelector( `[data-order-page="${ step }"]` );
	const template = document.getElementById( 'mizzey-order-item' );
	const name = ( item ) => item.querySelector( '.mizzey-order__name' ).textContent;
	const items = () => Array.from( mine.querySelectorAll( '[data-id]' ) );
	let page = 1;
	let pages = 1;
	let asked = 0;

	function changed() {
		field.value = items().map( ( item ) => item.dataset.id ).join( ',' );
		none.hidden = items().length > 0;
		items().forEach( ( item, i, list ) => {
			// A button that could do nothing is told so; it stays focusable, so the keyboard never loses its place.
			[ 'top', 'up' ].forEach( ( move ) => item.querySelector( `[data-order-move="${ move }"]` ).setAttribute( 'aria-disabled', String( i === 0 ) ) );
			item.querySelector( '[data-order-move="down"]' ).setAttribute( 'aria-disabled', String( i === list.length - 1 ) );
		} );
		all.querySelectorAll( '[data-add]' ).forEach( ( button ) => mark( button ) );
	}

	function mark( button ) {
		const placed = items().some( ( item ) => item.dataset.id === button.dataset.add );
		button.setAttribute( 'aria-disabled', String( placed ) );
		button.textContent = placed ? __( 'In your order', 'mizzey-site' ) : __( 'Add', 'mizzey-site' );
	}

	function say( item ) {
		/* translators: 1: a product's name, 2: its place, 3: how many products are placed. */
		wp.a11y.speak( sprintf( __( '%1$s is now %2$d of %3$d.', 'mizzey-site' ), name( item ), items().indexOf( item ) + 1, items().length ) );
	}

	mine.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '[data-order-move]' );
		if ( ! button || button.getAttribute( 'aria-disabled' ) === 'true' ) {
			return;
		}
		const item = button.closest( '[data-id]' );
		const move = button.dataset.orderMove;
		if ( move === 'out' ) {
			const next = item.nextElementSibling || item.previousElementSibling;
			item.remove();
			/* translators: %s: a product's name. */
			wp.a11y.speak( sprintf( __( '%s is out of your order.', 'mizzey-site' ), name( item ) ) );
			changed();
			( next ? next.querySelector( '[data-order-move="out"]' ) : search ).focus();
			return;
		}
		if ( move === 'top' ) {
			mine.prepend( item );
		} else if ( move === 'up' ) {
			item.previousElementSibling.before( item );
		} else {
			item.nextElementSibling.after( item );
		}
		changed();
		button.focus();
		say( item );
	} );

	$( mine ).sortable( { axis: 'y', handle: '.mizzey-order__handle', placeholder: 'mizzey-order__gap', forcePlaceholderSize: true, update: ( event, ui ) => {
		changed();
		say( ui.item[ 0 ] );
	} } );

	function add( product ) {
		const item = template.content.firstElementChild.cloneNode( true );
		item.dataset.id = String( product.id );
		item.querySelector( '.mizzey-order__name' ).textContent = product.title;
		item.querySelector( '.mizzey-order__note' ).textContent = product.note;
		item.querySelectorAll( '[data-order-move]' ).forEach( ( button ) => button.setAttribute( 'aria-label', button.getAttribute( 'aria-label' ).replace( '%s', () => product.title ) ) );
		mine.append( item );
		changed();
		say( item );
	}

	function show( answer ) {
		pages = Math.max( 1, answer.pages );
		all.replaceChildren( ...answer.products.map( ( product ) => {
			const row = document.createElement( 'li' );
			const label = document.createElement( 'span' );
			const note = document.createElement( 'span' );
			const button = document.createElement( 'button' );
			row.className = 'mizzey-order__item';
			label.className = 'mizzey-order__name';
			label.textContent = product.title;
			note.className = 'mizzey-order__note';
			note.textContent = product.note;
			button.type = 'button';
			button.className = 'button button-small';
			button.dataset.add = String( product.id );
			/* translators: %s: a product's name. */
			button.setAttribute( 'aria-description', product.title );
			button.addEventListener( 'click', () => button.getAttribute( 'aria-disabled' ) !== 'true' && add( product ) );
			mark( button );
			row.append( label, note, button );
			return row;
		} ) );
		/* translators: 1: a page number, 2: how many pages there are, 3: how many products there are. */
		where.textContent = sprintf( __( 'Page %1$d of %2$d, %3$d products', 'mizzey-site' ), Math.min( page, pages ), pages, answer.total );
		turn( -1 ).disabled = page <= 1;
		turn( 1 ).disabled = page >= pages;
	}

	function load() {
		const mineNow = ++asked;
		wp.apiFetch( { path: wp.url.addQueryArgs( '/mizzey/v1/product-order', { taxonomy: box.dataset.taxonomy, term: box.dataset.term, page, search: search.value.trim() } ) } ).then(
			( answer ) => mineNow === asked && show( answer ),
			() => {
				if ( mineNow === asked ) {
					where.textContent = __( 'The products could not be read. Reload the page and try again.', 'mizzey-site' );
				}
			}
		);
	}

	let wait;
	search.addEventListener( 'input', () => {
		clearTimeout( wait );
		wait = setTimeout( () => {
			page = 1;
			load();
		}, 250 );
	} );
	// Enter looks for the product; it does not send the whole screen.
	search.addEventListener( 'keydown', ( event ) => event.key === 'Enter' && event.preventDefault() );
	[ -1, 1 ].forEach( ( step ) => turn( step ).addEventListener( 'click', () => {
		page = Math.min( pages, Math.max( 1, page + step ) );
		load();
	} ) );

	changed();
	load();
} )( window.wp, window.jQuery );
