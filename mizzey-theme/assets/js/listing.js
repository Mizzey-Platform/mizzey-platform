/**
 * The listing's behaviour (spec 066 slice 6, spec 071 slice 3), mounted by in-place navigation.
 *
 * The page works without this script: the filter column is a form and the sorts are links. This adds:
 *
 * - **A desktop batches changes in place**: a box ticked, the switch, a price handle let go, a sort chosen. The
 *   address it goes to is the clean one WooCommerce reads (a value list joined by commas, an untouched price range
 *   left out), so the filters and the sort stay in the address and come back with the page.
 * - **The loading state**: when the answer takes over 300 ms from the request (navigation:waiting, the same rule and
 *   moment as the line on the header), each card gives way to its skeleton, in its place, with the breathing ZZ in
 *   the image well; nothing moves.
 * - **The phone's drawer**: the filter form moves into it when it opens and back when it closes. Each change asks the
 *   server for the count of every chosen filter together; until the answer comes, the button shows the i-dot loader
 *   and no number (motion never claims a result early); then it reads "Show N products". The button applies them.
 * - **The price slider**: the two handles never cross, the bars in the range turn Indigo, a bubble shows the price
 *   while a handle moves; Page Up and Page Down move a handle by ten steps; the range line opens two fields for
 *   typing. On a desktop the count line asks the server while a handle moves.
 * - **Brands**: the search field narrows the list; "Show more" shows the rest.
 * - **Back from a product**: navigation keeps scroll on each history entry, including across document loads.
 *
 * Every word comes from the server, translated. Reduced motion is honoured by the styles.
 */
// Navigation owns mounting, requests, history and fallback for this page.
const navigation = window.inPlaceNavigation = window.inPlaceNavigation || [];

let restore = null;
let priceModule = null;
const desktop = () => window.matchMedia( '(min-width: 1024px)' ).matches;
/** The clean address of the form's choices. */
function addressOf( root, form ) {
	const base = root.dataset.base;
	// What the base address already carries (a search's query) is not added twice.
	const kept = new URL( base, location.href ).searchParams;
	const groups = new Map();
	for ( const [ rawKey, rawValue ] of new FormData( form ) ) {
		const key = rawKey.replace( /\[\]$/, '' );
		const value = String( rawValue ).trim();
		if ( [ 'mizzey_filters', 'mizzey_price_low', 'mizzey_price_high' ].includes( key ) || kept.has( key ) || '' === value ) {
			continue;
		}
		if ( ! groups.has( key ) ) {
			groups.set( key, [] );
		}
		groups.get( key ).push( value );
	}
	const price = form.querySelector( '.mizzey-price' );
	if ( price ) {
		const low = Number( price.dataset.low );
		const high = Number( price.dataset.high );
		const min = Number( ( groups.get( 'min_price' ) || [ low ] )[ 0 ] );
		const max = Number( ( groups.get( 'max_price' ) || [ high ] )[ 0 ] );
		if ( min <= low && max >= high ) {
			groups.delete( 'min_price' );
			groups.delete( 'max_price' );
		} else {
			groups.set( 'min_price', [ String( Math.max( low, min ) ) ] );
			groups.set( 'max_price', [ String( Math.min( high, max ) ) ] );
		}
	}
	const query = new URLSearchParams();
	for ( const [ key, values ] of groups ) {
		query.set( key, values.join( ',' ) );
		if ( key.startsWith( 'filter_' ) && 'filter_stock_status' !== key && values.length > 1 ) {
			query.set( `query_type_${ key.slice( 7 ) }`, 'or' );
		}
	}
	const text = query.toString();
	return text ? `${ base }${ base.includes( '?' ) ? '&' : '?' }${ text }` : base;
}

/** Each card gives way to its skeleton, in place; the results say they are busy. */
function showLoading( root ) {
	const results = root.querySelector( '.mizzey-listing__results' );
	const template = root.querySelector( '#mizzey-listing-skeleton' );
	if ( ! results || ! template || 'true' === results.getAttribute( 'aria-busy' ) ) {
		return;
	}
	results.setAttribute( 'aria-busy', 'true' );
	results.querySelectorAll( '.mizzey-products__item' ).forEach( ( item ) => {
		const card = item.firstElementChild;
		const skeleton = template.content.firstElementChild.cloneNode( true );
		if ( card ) {
			skeleton.style.blockSize = `${ card.getBoundingClientRect().height }px`;
			card.hidden = true;
		}
		item.append( skeleton );
	} );
}

function clearLoading( root ) {
	const results = root.querySelector( '.mizzey-listing__results' );
	if ( ! results ) {
		return;
	}
	results.setAttribute( 'aria-busy', 'false' );
	results.querySelectorAll( '.mizzey-card--skeleton' ).forEach( ( s ) => s.remove() );
	results.querySelectorAll( '.mizzey-products__item > [hidden]' ).forEach( ( c ) => {
		c.hidden = false;
	} );
}

/** Ask the server how many products a set of choices finds; one question at a time, the last one wins. */
function counter( signal ) {
	let controller = null;
	signal.addEventListener( 'abort', () => controller?.abort(), { once: true } );
	const ask = async ( url ) => {
		if ( controller ) {
			controller.abort();
		}
		const active = controller = new AbortController();
		const timer = setTimeout( () => active.abort(), 15000 );
		const countUrl = new URL( url, location.href );
		countUrl.searchParams.set( 'mizzey_count', '1' );
		try {
			const response = await fetch( countUrl, { signal: active.signal, credentials: 'same-origin', headers: { Accept: 'application/json' } } );
			if ( ! response.ok ) {
				throw new Error( String( response.status ) );
			}
			const answer = await response.json();
			active.signal.throwIfAborted();
			return answer;
		} finally { clearTimeout( timer ); }
	};
	ask.cancel = () => controller?.abort();
	return ask;
}

function setButton( button, state, text ) {
	const label = button.querySelector( '.mizzey-button__label' );
	button.setAttribute( 'aria-busy', 'waiting' === state ? 'true' : 'false' );
	button.classList.toggle( 'is-waiting', 'waiting' === state );
	button.disabled = 'waiting' === state;
	if ( label ) {
		label.textContent = text;
	}
}

/** Identify the same control after a server render; a removed chip returns focus to the filters. */
function focusSelector( control ) {
	if ( control?.closest( '.mizzey-pagination' ) ) { return '.mizzey-pagination [aria-current]'; }
	if ( control?.matches( '.mizzey-price__type' ) ) { return `.mizzey-price__type[data-end="${ control.dataset.end }"]`; }
	if ( control?.id ) { return '#' + CSS.escape( control.id ); }
	if ( control?.name ) { return `.mizzey-listing [name="${ CSS.escape( control.name ) }"][value="${ CSS.escape( control.value ) }"]`; }
	return desktop() ? '.mizzey-filters summary' : '.mizzey-listing__filters-open';
}

navigation.push( ( nav ) => nav.register( 'listing', {
	selector: '.mizzey-listing',
	mount( region ) {
		const root = region.matches( '.mizzey-listing' ) ? region : region.querySelector( '.mizzey-listing' );
		const lifetime = new AbortController();
		const signal = lifetime.signal;
		const on = ( el, name, callback, options = {} ) => el.addEventListener( name, callback, { ...options, signal } );
		let pointer = false;
		on( document, 'pointerdown', () => { pointer = true; }, { capture: true } );
		on( document, 'keydown', () => { pointer = false; }, { capture: true } );
		let waiting = 0;
		let countTimer = 0;
		const clean = ( pending = false ) => {
			clearTimeout( countTimer );
			pending || clearLoading( root );
			root.querySelector( '.mizzey-price__count' )?.classList.remove( 'is-waiting' );
		};
		const form = root.querySelector( '.mizzey-filters__panel' );
		const aside = root.querySelector( '.mizzey-filters' );
		const drawer = root.querySelector( '#mizzey-filters-drawer' );
		const drawerBody = drawer?.querySelector( '.mizzey-listing__drawer-body' );
		const show = form?.querySelector( '.mizzey-listing__show' );
		const ask = counter( signal );
		root.classList.add( 'is-enhanced' );
		const expanded = restore && restore.base === root.dataset.base ? restore.open : {};
		if ( restore && restore.base === root.dataset.base ) {
			root.querySelectorAll( 'details[data-group]' ).forEach( ( group ) => {
				if ( group.dataset.group in expanded ) { group.open = expanded[ group.dataset.group ]; }
			} );
			const fields = root.querySelector( '.mizzey-price__fields' );
			if ( fields && restore.fields ) {
				fields.hidden = false;
				root.querySelector( '.mizzey-price__range' ).setAttribute( 'aria-expanded', 'true' );
			}
		}
		restore = null;
		on( document, 'navigation:before-leave', () => {
			restore = {
				base: root.dataset.base,
				open: { ...expanded, ...Object.fromEntries( [ ...root.querySelectorAll( 'details[data-group]' ) ].map( ( group ) => [ group.dataset.group, group.open ] ) ) },
				fields: root.querySelector( '.mizzey-price__fields' )?.hidden === false,
			};
		} );
		// A failed answer falls back to a full load of the same address: the loading look stays until it replaces the page.
		on( document, 'navigation:failed', () => showLoading( root ) );
		// The answer not back 300 ms after the request started (progress.js, with the line): the cards' skeletons.
		on( document, 'navigation:waiting', () => showLoading( root ) );
		on( window, 'popstate', () => { ++waiting; ask.cancel(); clean( document.documentElement.dataset.navigationState === 'loading' ); } );
		const go = ( url, focus = document.activeElement ) => {
			clean( true );
			const selector = focusSelector( focus );
			const run = () => {
				return nav.go( url, { delay: 300, scroll: scrollY, feedback: { focus: selector, announce: '.mizzey-listing__count', attribute: 'data-result-count', focusVisible: ! pointer } } );
			};
			// Let the overlay remove its history entry before navigation pushes the applied state.
			if ( document.dispatchEvent( new CustomEvent( 'mizzey-leave', { cancelable: true, detail: { url, go: run } } ) ) ) { run(); }
		};
		const setSort = ( value ) => {
			if ( ! form ) { return; }
			let input = form.querySelector( '[name="orderby"]' );
			if ( ! input ) {
				input = Object.assign( document.createElement( 'input' ), { type: 'hidden', name: 'orderby' } );
				form.append( input );
			}
			input.value = value;
			go( addressOf( root, form ), root.querySelector( desktop() ? '#mizzey-sort' : '.mizzey-listing__sort-open' ) );
		};
		on( root, 'click', ( event ) => {
			const link = event.target.closest( '.mizzey-listing__applied a, .mizzey-listing__clear, .mizzey-pagination a[href], .mizzey-listing__sort-links a, .mizzey-listing__empty a' );
			if ( ! link || ! form || event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.hasAttribute( 'download' ) || ( link.target && link.target !== '_self' ) || new URL( link.href ).origin !== location.origin ) { return; }
			event.preventDefault();
			const next = new URL( link.href );
			if ( link.closest( '.mizzey-pagination' ) ) {
				const url = new URL( addressOf( root, form ) );
				next.searchParams.has( 'paged' ) && url.searchParams.set( 'paged', next.searchParams.get( 'paged' ) );
				next.search = url.search;
				root.querySelectorAll( '.mizzey-pagination [aria-current]' ).forEach( ( el ) => el.removeAttribute( 'aria-current' ) );
				link.setAttribute( 'aria-current', 'page' );
				go( next.href, link );
				return;
			}
			if ( link.closest( '.mizzey-listing__sort-links' ) ) { setSort( next.searchParams.get( 'orderby' ) || root.dataset.defaultSort ); return; }
			const param = link.dataset.param;
			const before = new URL( location.href ).searchParams;
			for ( const input of form.elements ) {
				const key = input.name.replace( /\[\]$/, '' );
				if ( ! key || [ 'orderby', 'mizzey_filters', 'mizzey_price_low', 'mizzey_price_high' ].includes( key ) || ( param && key !== param && ! ( param === 'price' && /^(min|max)_price$/.test( key ) ) ) ) { continue; }
				if ( input.type === 'checkbox' ) {
					// Remove only the value this chip removes; retain choices made since the server drew it.
					const removed = ( before.get( key ) || '' ).split( ',' ).filter( ( v ) => ! ( next.searchParams.get( key ) || '' ).split( ',' ).includes( v ) );
					if ( ! param || removed.includes( input.value ) ) { input.checked = false; }
				} else if ( input.type === 'range' ) {
					input.value = input.classList.contains( 'mizzey-price__min' ) ? input.min : input.max;
				} else if ( key === 'badge' ) { input.value = ''; }
			}
			if ( ! param ) { root.querySelector( '.mizzey-listing__applied' )?.remove(); } else { link.closest( 'li' )?.remove(); }
			go( addressOf( root, form ), root.querySelector( desktop() ? '.mizzey-filters summary' : '.mizzey-listing__filters-open' ) );
		} );
		// The desktop sort.
		const sortValue = root.querySelector( '.mizzey-listing__sort-value' );
		if ( sortValue ) {
			on( sortValue, 'change', () => {
				const option = root.querySelector( `.mizzey-listing__sort [role="option"][data-value="${ CSS.escape( sortValue.value ) }"]` );
				if ( option && option.dataset.url ) {
					setSort( sortValue.value );
				}
			} );
		}
		// The phone's sort sheet.
		root.querySelectorAll( '#mizzey-sort-sheet input[type="radio"]' ).forEach( ( radio ) => {
			on( radio, 'change', () => {
				const option = root.querySelector( `.mizzey-listing__sort [role="option"][data-value="${ CSS.escape( radio.value ) }"]` );
				if ( option && option.dataset.url ) {
					setSort( radio.value );
				}
			} );
		} );

		if ( ! form ) {
			return () => { lifetime.abort(); clean(); };
		}

		// The drawer holds the form while it is open.
		const opener = root.querySelector( '.mizzey-listing__filters-open' );
		if ( opener && drawer && drawerBody ) {
			on( opener, 'click', () => {
				if ( ! drawer.open ) {
					drawerBody.append( form );
				}
			}, { capture: true } );
			// A press before mizzey/ui has hydrated the opener opens the drawer here, not the no-script page section.
			on( document, 'click', ( event ) => {
				if ( ! event.defaultPrevented && ! drawer.open && opener.contains( event.target ) ) {
					event.preventDefault();
					drawer.showModal();
				}
			} );
			on( drawer, 'close', () => {
				aside.append( form );
				if ( show ) {
					setButton( show, 'done', show.dataset.shown );
				}
			} );
		}
		const inDrawer = () => drawer && drawer.open && drawer.contains( form );

		// A change: applied at once on a desktop; in the drawer, the server is asked for the count.
		const recount = async () => {
			const ticket = ++waiting;
			setButton( show, 'waiting', root.dataset.updating );
			try {
				const answer = await ask( addressOf( root, form ) );
				if ( ticket === waiting ) {
					setButton( show, 'done', answer.label );
				}
			} catch ( e ) {
				if ( ticket === waiting && ! signal.aborted ) {
					setButton( show, 'done', show.dataset.shown );
				}
			}
		};
		on( form, 'change', ( event ) => {
			if ( event.target.matches( '.mizzey-filter__find, .mizzey-price__type' ) ) {
				return;
			}
			if ( inDrawer() ) {
				++waiting;
				ask.cancel();
				clearTimeout( countTimer );
				setButton( show, 'waiting', root.dataset.updating );
				countTimer = setTimeout( recount, 300 );
			} else if ( desktop() ) {
				go( addressOf( root, form ), document.activeElement?.matches( '.mizzey-price__type' ) ? document.activeElement : event.target );
			}
		} );
		on( form, 'submit', ( event ) => {
			event.preventDefault();
			if ( show && 'true' === show.getAttribute( 'aria-busy' ) ) {
				return;
			}
			go( addressOf( root, form ), drawer?.open ? opener : document.activeElement );
		} );

		// Brands: search and show more.
		form.querySelectorAll( '.mizzey-filter' ).forEach( ( filter ) => {
			const find = filter.querySelector( '.mizzey-filter__find' );
			const more = filter.querySelector( '.mizzey-filter__more' );
			const options = [ ...filter.querySelectorAll( '.mizzey-filter__option' ) ];
			if ( more ) {
				on( more, 'click', () => {
					const open = filter.classList.toggle( 'is-collapsed' );
					more.setAttribute( 'aria-expanded', open ? 'false' : 'true' );
					more.textContent = open ? more.dataset.more : more.dataset.fewer;
				} );
			}
			if ( find ) {
				on( find, 'input', () => {
					const words = find.value.trim().toLowerCase();
					filter.classList.toggle( 'is-searching', '' !== words );
					options.forEach( ( option ) => {
						option.hidden = '' !== words && ! option.dataset.name.includes( words );
					} );
				} );
				on( find, 'keydown', ( event ) => {
					if ( 'Enter' === event.key ) {
						event.preventDefault();
					}
				} );
			}
		} );

		// Keep the first gesture while the price module arrives; cached modules mount during capture on later pages.
		const price = form.querySelector( '.mizzey-price' );
		if ( price ) {
			let ready = null;
			let mounted = false;
			let moving = null;
			let changed = false;
			const pending = [];
			const edited = new Set();
			const mountPrice = () => {
				if ( mounted || signal.aborted ) { return; }
				const fields = [ ...edited ].map( ( input ) => [ input, input.value ] );
				priceModule.mount( price, { root, form, on, ask, addressOf, desktop, inDrawer, signal, moving, changed } );
				mounted = true;
				fields.forEach( ( [ input, value ] ) => { input.value = value; } );
				pending.forEach( ( [ input, event ] ) => input.dispatchEvent( event ) );
				pending.length = 0;
			};
			const enhancePrice = () => {
				if ( priceModule ) { mountPrice(); return; }
				ready ||= import( 'mizzey-theme/listing-price' ).then( ( module ) => {
					priceModule = module;
					mountPrice();
				}, () => { ready = null; } );
			};
			on( price, 'pointerdown', ( event ) => {
				moving = event.target.matches( '.mizzey-price__input' ) ? event.target : null;
				changed = false;
				enhancePrice();
			}, { capture: true } );
			on( document, 'pointerup', () => { moving = null; }, { capture: true } );
			on( document, 'pointercancel', () => { moving = null; }, { capture: true } );
			on( price, 'input', ( event ) => {
				changed = true;
				if ( ! mounted && event.target.matches( '.mizzey-price__type' ) ) { edited.add( event.target ); }
			} );
			[ 'pointerover', 'focusin', 'touchstart' ].forEach( ( name ) => on( price, name, enhancePrice, { capture: true } ) );
			// Opening the fields and focusing them cannot wait for a network request.
			on( price.querySelector( '.mizzey-price__range' ), 'click', ( event ) => {
				const fields = price.querySelector( '.mizzey-price__fields' );
				fields.hidden = ! fields.hidden;
				event.currentTarget.setAttribute( 'aria-expanded', fields.hidden ? 'false' : 'true' );
				fields.hidden || fields.querySelector( 'input' ).focus();
			} );
			on( price, 'change', ( event ) => {
				if ( ! mounted && event.target.matches( '.mizzey-price__type' ) ) {
					edited.add( event.target );
					pending.push( [ event.target, new Event( 'change', { bubbles: true } ) ] );
				}
			}, { capture: true } );
			on( price, 'keydown', ( event ) => {
				if ( ! mounted && ( event.target.matches( '.mizzey-price__type' ) && event.key === 'Enter' || event.target.matches( '.mizzey-price__input' ) && [ 'PageUp', 'PageDown' ].includes( event.key ) ) ) {
					event.preventDefault();
					pending.push( [ event.target, new KeyboardEvent( 'keydown', { key: event.key, bubbles: true, cancelable: true } ) ] );
				}
			}, { capture: true } );
		}

		return () => { lifetime.abort(); clean(); };
	},
} ) );
