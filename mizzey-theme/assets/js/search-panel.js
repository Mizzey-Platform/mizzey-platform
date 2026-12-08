/**
 * The search field's suggestion panel (spec 066, slice 8; SRCH-03, SRCH-05), as C1-Menus-Desktop (3, 4 and D2) and
 * C1-Menus-Phone (4, 7, 10 and 11) draw it. Imported by search.js on the first focus of the header's field; the field
 * itself is slice 2's markup, which this module turns into a labelled combobox.
 *
 * - **While typing**: after a short pause the store's suggestion route (specs/058) is asked, the last question
 *   winning; from the first letter changed, the old answer is gone and in its place, in its height, the i-dot loader
 *   with "Finding suggestions" and skeleton rows. The answer: up to five completions of the words typed (the typed part plain, the rest bold; each searches
 *   itself), then on a desktop the matching products with their image and price, as the store prints it. A phone
 *   shows the completions only (C1-Menus-Phone 4): its options hold no product, and are rebuilt at the breakpoint;
 *   when only products match, one row leads to the results of the words typed.
 * - **No suggestions**: one line with what was typed, that Enter still searches, and up to four popular searches to
 *   tap (the route's `popular`: the most searched terms that found results, or the most stocked categories).
 * - **Keyboard**: the arrows move a tinted row (aria-activedescendant; focus stays in the field) and the field
 *   previews a suggestion; Enter searches it, or opens a product; Escape brings back what was typed, then closes.
 *   Tab and Shift+Tab walk through the panel's links, where Escape returns to the field; it closes when the focus
 *   leaves the form.
 * - **Desktop**: the panel opens under the field. **Phone**: the field opens a full-screen overlay with Cancel; the
 *   page behind it does not scroll.
 * - A tap or a click acts on the first try and leaves no focus ring (focus stays in the field, without the ring).
 *
 * Every word comes from the server, translated. Reduced motion is honoured by the styles.
 */

const DESKTOP = '(min-width: 1024px)';
const WAIT = 200;
const ROWS = 5;
const PRODUCTS = 2;
const CHIPS = 4;

const html = ( tag, attrs = {}, inner = '' ) => {
	const el = document.createElement( tag );
	for ( const [ key, value ] of Object.entries( attrs ) ) {
		if ( null !== value && false !== value ) {
			el.setAttribute( key, true === value ? '' : value );
		}
	}
	if ( inner instanceof Node ) {
		el.append( inner );
	} else if ( inner ) {
		el.innerHTML = inner;
	}
	return el;
};
const text = ( tag, attrs, words ) => {
	const el = html( tag, attrs );
	el.textContent = words;
	return el;
};
const fill = ( template, value ) => template.replace( '%s', value ).replace( '%d', value );

/** A name with the typed part plain and the rest bold (the board's completion). */
function marked( name, typed ) {
	const el = html( 'span', { class: 'mizzey-suggest__text' } );
	const at = typed ? name.toLocaleLowerCase().indexOf( typed.toLocaleLowerCase() ) : -1;
	const parts = at < 0 ? [ [ name, true ] ] : [ [ name.slice( 0, at ), true ], [ name.slice( at, at + typed.length ), false ], [ name.slice( at + typed.length ), true ] ];
	for ( const [ words, bold ] of parts ) {
		if ( words ) {
			el.append( bold ? text( 'b', {}, words ) : document.createTextNode( words ) );
		}
	}
	return el;
}

export function attach( input, data ) {
	if ( ! input || input.dataset.suggest ) {
		return;
	}
	input.dataset.suggest = '1';
	const words = data.words || {};
	const icons = data.icons || {};
	const form = input.closest( 'form' );
	const root = document.documentElement;
	const wide = window.matchMedia( DESKTOP );

	if ( data.css && ! document.querySelector( 'link[data-mizzey-search-panel]' ) ) {
		document.head.append( html( 'link', { rel: 'stylesheet', href: data.css, 'data-mizzey-search-panel': '' } ) );
	}

	// The parts the panel adds to slice 2's field: Cancel (phone), the panel and its list. The clear control is the
	// header's own (inc/header.php).
	const clear = form.querySelector( '.mizzey-header__search-clear' ) || html( 'button', { type: 'button', class: 'mizzey-header__search-clear', 'aria-label': words.clear, hidden: true }, icons.close );
	const cancel = text( 'button', { type: 'button', class: 'mizzey-suggest__cancel' }, words.cancel || '' );
	const panel = html( 'div', { class: 'mizzey-suggest', id: 'mizzey-suggest', hidden: true } );
	const box = html( 'div', { class: 'mizzey-suggest__panel' } );
	const status = html( 'p', { class: 'mizzey-visually-hidden', role: 'status', 'aria-live': 'polite' } );
	const state = html( 'div', { class: 'mizzey-suggest__state' } );
	const list = html( 'div', { class: 'mizzey-suggest__list', id: 'mizzey-suggest-list', role: 'listbox', 'aria-label': words.suggestions } );
	box.append( state, list );
	panel.append( box, status );
	if ( ! clear.isConnected ) {
		input.after( clear );
	}
	form.append( cancel, panel );
	input.setAttribute( 'role', 'combobox' );
	input.setAttribute( 'aria-autocomplete', 'list' );
	input.setAttribute( 'aria-controls', list.id );
	input.setAttribute( 'aria-expanded', 'false' );

	let typed = input.value;
	let options = [];
	let active = -1;
	let timer = 0;
	let controller = null;
	let generation = 0; // Raised with every change of the words: an answer to an older one is never shown.
	let shown = null; // The answer on show, and the words it answers.

	const focus = () => input.focus( { focusVisible: false } );
	const isOpen = () => ! panel.hidden;
	const showClear = () => {
		clear.hidden = '' === input.value;
		form.classList.toggle( 'has-value', '' !== input.value );
	};

	function open() {
		panel.hidden = false;
		form.classList.add( 'is-suggesting' );
		input.setAttribute( 'aria-expanded', 'true' );
		if ( ! wide.matches ) {
			root.classList.add( 'mizzey-search-open' );
		}
	}

	/** Nothing asked before this may be shown: the pause, the question and its answer are dropped. */
	function cancelAsking() {
		generation++;
		clearTimeout( timer );
		if ( controller ) {
			controller.abort();
			controller = null;
		}
	}

	function close() {
		cancelAsking();
		setActive( -1 );
		if ( box.classList.contains( 'is-loading' ) ) {
			reset();
		}
		panel.hidden = true;
		form.classList.remove( 'is-suggesting' );
		input.setAttribute( 'aria-expanded', 'false' );
		root.classList.remove( 'mizzey-search-open' );
	}

	function setActive( index ) {
		options.forEach( ( o, i ) => o.setAttribute( 'aria-selected', i === index ? 'true' : 'false' ) );
		active = index;
		const option = options[ index ];
		if ( option ) {
			input.setAttribute( 'aria-activedescendant', option.id );
			option.scrollIntoView( { block: 'nearest' } );
			input.value = option.dataset.value || typed;
		} else {
			input.removeAttribute( 'aria-activedescendant' );
		}
	}

	function reset() {
		shown = null;
		box.classList.remove( 'is-loading' );
		box.style.blockSize = '';
		box.style.overflow = '';
		state.replaceChildren();
		list.replaceChildren();
		options = [];
		active = -1;
		input.removeAttribute( 'aria-activedescendant' );
	}

	function loading() {
		if ( box.classList.contains( 'is-loading' ) ) {
			return;
		}
		// The panel keeps the height of the answer it had until the next one is there.
		const height = isOpen() && wide.matches && list.childElementCount + state.childElementCount > 0 ? box.offsetHeight : 0;
		reset();
		box.classList.add( 'is-loading' );
		if ( height ) {
			box.style.blockSize = `${ height }px`;
			box.style.overflow = 'hidden';
		}
		const row = html( 'p', { class: 'mizzey-suggest__loading' }, data.loader || '' );
		row.append( text( 'span', {}, words.finding || '' ) );
		const skeleton = ( inline, product ) => html( 'span', { class: 'mizzey-suggest__skeleton' + ( product ? ' is-product' : '' ), 'aria-hidden': 'true', style: `--mizzey-suggest-skeleton:${ inline }%` },
			'<span class="mizzey-skeleton mizzey-suggest__skeleton-mark"></span><span class="mizzey-skeleton mizzey-suggest__skeleton-line"></span>' + ( product ? '<span class="mizzey-skeleton mizzey-suggest__skeleton-line is-short"></span><span class="mizzey-skeleton mizzey-suggest__skeleton-price"></span>' : '' ) );
		const rows = html( 'div', { class: 'mizzey-suggest__skeletons' } );
		[ 46, 38, 52, 42 ].forEach( ( w ) => rows.append( skeleton( w ) ) );
		const products = html( 'div', { class: 'mizzey-suggest__skeletons is-products' } );
		[ 70, 70 ].forEach( ( w ) => products.append( skeleton( w, true ) ) );
		products.prepend( text( 'span', { class: 'mizzey-suggest__label', 'aria-hidden': 'true' }, words.products || '' ) );
		state.append( row, rows, products );
	}

	function option( index, attrs, inner ) {
		const el = html( 'div', { id: `mizzey-suggest-option-${ index }`, role: 'option', 'aria-selected': 'false', ...attrs } );
		el.append( ...inner );
		options.push( el );
		return el;
	}

	function render( answer, query ) {
		reset();
		shown = { answer, query };
		const terms = ( answer.completions || [] ).slice( 0, ROWS );
		const found = ( answer.products || [] ).slice( 0, PRODUCTS );
		// The options hold only what is displayed: a phone shows no product rows.
		const products = wide.matches ? found : [];
		if ( ! terms.length && ! found.length ) {
			none( query, answer.popular );
			return;
		}
		if ( ! terms.length && ! products.length ) {
			terms.push( { term: query } ); // A phone, and only products match: the row to the results of the words typed.
		}
		if ( terms.length ) {
			const group = html( 'div', { class: 'mizzey-suggest__group mizzey-suggest__group--terms', role: 'group', 'aria-label': words.suggestions } );
			terms.forEach( ( t ) => group.append( option( options.length, { class: 'mizzey-suggest__option', 'data-value': t.term }, [
				html( 'span', { class: 'mizzey-suggest__icon', 'aria-hidden': 'true' }, icons.search ),
				marked( t.term, query ),
				html( 'span', { class: 'mizzey-suggest__fill', 'aria-hidden': 'true' }, icons.fill ),
			] ) ) );
			list.append( group );
		}
		if ( products.length ) {
			const group = html( 'div', { class: 'mizzey-suggest__group mizzey-suggest__group--products', role: 'group', 'aria-label': words.products } );
			group.append( text( 'span', { class: 'mizzey-suggest__label', 'aria-hidden': 'true' }, words.products || '' ) );
			products.forEach( ( p ) => {
				// The option itself opens the product: no link inside it (an option holds nothing interactive).
				const link = html( 'span', { class: 'mizzey-suggest__link' } );
				const thumb = html( 'span', { class: 'mizzey-suggest__thumb' } );
				if ( p.image ) {
					thumb.append( html( 'img', { src: p.image, alt: '', width: '36', height: '36', loading: 'lazy', decoding: 'async' } ) );
				}
				link.append( thumb, text( 'span', { class: 'mizzey-suggest__name' }, p.name ), text( 'span', { class: 'mizzey-suggest__price' }, p.priceText || '' ) );
				group.append( option( options.length, { class: 'mizzey-suggest__product', 'data-url': p.url }, [ link ] ) );
			} );
			list.append( group );
		}
		status.textContent = fill( words.count || '%d', String( options.length ) );
	}

	function none( query, popular ) {
		const block = html( 'div', { class: 'mizzey-suggest__none' } );
		// The words typed, isolated, so a Latin query keeps its place in an Arabic sentence.
		const title = html( 'p', { class: 'mizzey-suggest__none-title' } );
		const [ before, after = '' ] = ( words.none || '%s' ).split( '%s' );
		title.append( before, text( 'bdi', {}, query ), after );
		block.append( title );
		const help = html( 'p', { class: 'mizzey-suggest__none-text' } );
		help.append( text( 'span', { class: 'mizzey-suggest__desktop' }, words.noneDesktop || '' ), text( 'span', { class: 'mizzey-suggest__phone' }, words.nonePhone || '' ) );
		block.append( help );
		const cats = ( popular || [] ).filter( ( c ) => c.url ).slice( 0, CHIPS );
		if ( cats.length ) {
			const chips = html( 'ul', { class: 'mizzey-suggest__chips', role: 'list' } );
			cats.forEach( ( c ) => {
				const li = html( 'li' );
				li.append( text( 'a', { class: 'mizzey-chip mizzey-suggest__chip', href: c.url }, c.label ) );
				chips.append( li );
			} );
			block.append( chips );
		}
		state.append( block );
		status.textContent = block.firstChild.textContent;
	}

	async function ask( query, asked ) {
		controller = new AbortController();
		loading();
		open();
		try {
			const url = new URL( data.url, location.href );
			url.searchParams.set( 'q', query );
			const response = await fetch( url, { signal: controller.signal, credentials: 'same-origin', headers: { Accept: 'application/json' } } );
			if ( ! response.ok ) {
				throw new Error( String( response.status ) );
			}
			const answer = await response.json();
			if ( asked === generation ) {
				render( answer, query );
			}
		} catch ( e ) {
			if ( 'AbortError' !== e.name && asked === generation ) {
				reset();
				state.append( text( 'p', { class: 'mizzey-suggest__failed' }, words.failed || '' ) );
			}
		}
	}

	function changed() {
		typed = input.value;
		showClear();
		cancelAsking();
		const query = typed.trim();
		if ( query.replace( /[^\p{L}\p{N}]/gu, '' ).length < 2 ) {
			reset();
			if ( wide.matches ) {
				close();
			}
			return;
		}
		if ( isOpen() ) {
			loading();
		} else {
			reset();
		}
		const asked = generation;
		timer = setTimeout( () => ask( query, asked ), WAIT );
	}

	function act( index ) {
		const chosen = options[ index ];
		if ( ! chosen ) {
			return false;
		}
		// The page is left as it is (the overlay stays until the next page): closing it first would change the viewport
		// under the page transition.
		if ( chosen.dataset.url ) {
			window.location.assign( chosen.dataset.url );
		} else {
			input.value = chosen.dataset.value;
			form.requestSubmit();
		}
		return true;
	}

	input.addEventListener( 'input', changed );
	input.addEventListener( 'focus', () => {
		if ( isOpen() ) {
			return; // Back from one of the panel's links.
		}
		if ( ! wide.matches ) {
			open();
			if ( '' !== input.value.trim() && ! shown ) {
				changed();
			}
		} else if ( '' !== input.value.trim() && list.childElementCount + state.childElementCount > 0 ) {
			open();
		}
	} );
	input.addEventListener( 'keydown', ( event ) => {
		if ( 'ArrowDown' === event.key || 'ArrowUp' === event.key ) {
			if ( ! isOpen() ) {
				if ( '' !== input.value.trim() ) {
					open();
					if ( ! shown ) {
						changed();
					}
				}
				event.preventDefault();
				return;
			}
			if ( ! options.length ) {
				return;
			}
			event.preventDefault();
			const step = 'ArrowDown' === event.key ? 1 : -1;
			let next = active + step;
			if ( next >= options.length ) {
				next = -1;
			} else if ( next < -1 ) {
				next = options.length - 1;
			}
			setActive( next );
			if ( -1 === next ) {
				input.value = typed;
			}
		} else if ( 'Enter' === event.key ) {
			if ( active >= 0 && act( active ) ) {
				event.preventDefault();
			}
		} else if ( 'Escape' === event.key ) {
			if ( active >= 0 ) {
				event.preventDefault();
				setActive( -1 );
				input.value = typed;
			} else if ( isOpen() ) {
				event.preventDefault();
				close();
				if ( ! wide.matches ) {
					input.blur();
				}
			}
		}
	} );
	form.addEventListener( 'keydown', ( event ) => {
		if ( 'Escape' === event.key && event.target !== input && isOpen() ) {
			event.preventDefault();
			input.focus();
		} else if ( 'Tab' === event.key ) {
			// Where the focus went is known after the key: out of the page, no element is told.
			setTimeout( () => isOpen() && ! form.contains( document.activeElement ) && close() );
		}
	} );
	form.addEventListener( 'focusout', ( event ) => {
		if ( event.relatedTarget && isOpen() && ! form.contains( event.relatedTarget ) ) {
			close();
		}
	} );

	// A press inside the panel keeps the focus in the field: the field stays the combobox, and no ring appears.
	panel.addEventListener( 'pointerdown', ( event ) => {
		if ( event.target.closest( '[role="option"], .mizzey-suggest__chip' ) ) {
			event.preventDefault();
		}
	} );
	list.addEventListener( 'click', ( event ) => {
		const chosen = event.target.closest( '[role="option"]' );
		if ( chosen ) {
			event.preventDefault();
			act( options.indexOf( chosen ) );
		}
	} );
	clear.addEventListener( 'pointerdown', ( event ) => event.preventDefault() );
	clear.addEventListener( 'click', () => {
		input.value = '';
		changed();
		focus();
	} );
	cancel.addEventListener( 'pointerdown', ( event ) => event.preventDefault() );
	cancel.addEventListener( 'click', () => {
		close();
		input.blur();
	} );
	document.addEventListener( 'pointerdown', ( event ) => {
		if ( isOpen() && wide.matches && ! form.contains( event.target ) ) {
			close();
		}
	} );
	// A page changed in place closes the suggestions and the phone's overlay (the owner's report, 7 December 2026).
	document.addEventListener( 'navigation:before-leave', () => isOpen() && close() );
	// Leaving the page from the phone's overlay: no page transition (the header group would grow from a full-screen
	// sheet), and the transition's own promises are answered so nothing is reported as an error.
	window.addEventListener( 'pageswap', ( event ) => {
		const transition = event.viewTransition;
		if ( transition && root.classList.contains( 'mizzey-search-open' ) ) {
			[ transition.ready, transition.finished, transition.updateCallbackDone ].forEach( ( p ) => p && p.catch( () => {} ) );
			transition.skipTransition();
		}
	} );
	wide.addEventListener( 'change', () => {
		if ( wide.matches ) {
			root.classList.remove( 'mizzey-search-open' );
		} else if ( isOpen() ) {
			root.classList.add( 'mizzey-search-open' );
		}
		if ( active >= 0 ) {
			setActive( -1 );
			input.value = typed;
		}
		if ( shown ) {
			render( shown.answer, shown.query );
		} else {
			box.style.blockSize = '';
			box.style.overflow = '';
		}
	} );

	showClear();
	if ( document.activeElement === input ) {
		if ( ! wide.matches ) {
			open();
		}
		if ( '' !== input.value.trim() && input.value !== data.query ) {
			changed();
		}
	}
}
