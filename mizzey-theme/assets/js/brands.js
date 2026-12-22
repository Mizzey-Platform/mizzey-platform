/**
 * The brands index (spec 066, slice 7; C1-Brand-Desktop and C1-Brand-Phone, frame 5): the search field narrows the
 * list as the shopper types, and the letter whose brands are in view sits on the tint.
 *
 * Without this script the page still works: every brand is listed, and each letter is a link to its brands.
 *
 * Register ids: IA-05. See specs/066-stage-2-shop-front, slice 7.
 *
 * A page script of the in-place navigation (spec 071, FR-005): it starts on the index whether loaded in full or
 * reached in place, and its unmount takes its scroll listener away when the page leaves.
 */

( window.inPlaceNavigation ||= [] ).push( ( navigation ) => navigation.register( 'brands-index', {
	selector: '.mizzey-brands-index',
	mount( scope ) {
		const root = scope.matches( '.mizzey-brands-index' ) ? scope : scope.querySelector( '.mizzey-brands-index' );
		const field = root.querySelector( '.mizzey-brands-index__find' );
		const groups = [ ...root.querySelectorAll( '.mizzey-brands-index__group' ) ];
		const letters = new Map( [ ...root.querySelectorAll( 'a.mizzey-brands-index__letter' ) ].map( ( a ) => [ a.getAttribute( 'href' ).slice( 1 ), a ] ) );
		const status = root.querySelector( '.mizzey-brands-index__none' );

		/** The letter on the tint: the one whose brands are at the top of the window. */
		const mark = ( id ) => {
			letters.forEach( ( a, key ) => {
				if ( key === id && a.hasAttribute( 'href' ) ) {
					a.setAttribute( 'aria-current', 'true' );
					// On a phone the letters scroll in their own row: the current one is brought into it, in either
					// reading direction, without moving the page.
					const row = a.parentElement;
					if ( row.scrollWidth > row.clientWidth ) {
						const box = a.getBoundingClientRect();
						const frame = row.getBoundingClientRect();
						if ( box.left < frame.left || box.right > frame.right ) {
							row.scrollLeft += box.left + box.width / 2 - ( frame.left + frame.width / 2 );
						}
					}
				} else {
					a.removeAttribute( 'aria-current' );
				}
			} );
		};

		const current = () => {
			const shown = groups.filter( ( g ) => ! g.hidden );
			let id = shown.length ? shown[ 0 ].id : '';
			for ( const group of shown ) {
				if ( group.getBoundingClientRect().top <= window.innerHeight / 3 ) {
					id = group.id;
				}
			}
			mark( id );
		};

		let queued = false;
		const scroll = () => {
			if ( ! queued ) {
				queued = true;
				requestAnimationFrame( () => {
					queued = false;
					current();
				} );
			}
		};
		window.addEventListener( 'scroll', scroll, { passive: true } );
		letters.forEach( ( a, id ) => a.addEventListener( 'click', () => requestAnimationFrame( () => mark( id ) ) ) );

		const list = root.querySelector( '.mizzey-brands-index__list' );
		if ( field ) {
			field.addEventListener( 'input', () => {
				const query = field.value.trim().toLocaleLowerCase();
				let found = 0;
				for ( const group of groups ) {
					let any = false;
					for ( const item of group.querySelectorAll( 'li' ) ) {
						const match = '' === query || ( item.dataset.name || '' ).includes( query );
						item.hidden = ! match;
						any = any || match;
						found += match ? 1 : 0;
					}
					group.hidden = ! any;
					// A letter whose brands the search has hidden is plain text, not a link to nothing.
					const letter = letters.get( group.id );
					if ( letter ) {
						if ( any ) {
							letter.setAttribute( 'href', `#${ group.id }` );
							letter.removeAttribute( 'aria-hidden' );
						} else {
							letter.removeAttribute( 'href' );
							letter.removeAttribute( 'aria-current' );
							letter.setAttribute( 'aria-hidden', 'true' );
						}
					}
				}
				if ( status && list ) {
					status.textContent = 0 === found ? list.dataset.none : '';
				}
				current();
			} );
		}

		current();
		return () => window.removeEventListener( 'scroll', scroll );
	},
} ) );
