/** Price interaction, loaded on first intent on the price group (spec 071, D-21). */
/* ---- The price slider -------------------------------------------------------------------------------------- */

function priceParts( price ) {
	return {
		price,
		min: price.querySelector( '.mizzey-price__min' ),
		max: price.querySelector( '.mizzey-price__max' ),
		track: price.querySelector( '.mizzey-price__track' ),
		bubble: price.querySelector( '.mizzey-price__bubble' ),
		range: price.querySelector( '.mizzey-price__range' ),
		typed: [ ...price.querySelectorAll( '.mizzey-price__type' ) ],
		bars: [ ...price.querySelectorAll( '.mizzey-price__bar' ) ],
		low: Number( price.dataset.low ),
		high: Number( price.dataset.high ),
		step: Number( price.dataset.step ) || 1,
		format: price.dataset.format || '',
	};
}

const group = ( n ) => new Intl.NumberFormat( document.documentElement.lang || 'en', { numberingSystem: 'latn', maximumFractionDigits: 0 } ).format( n );
const rangeText = ( p, from, to ) => p.format.replace( '1,111', group( from ) ).replace( '2,222', group( to ) ).replace( '1111', group( from ) ).replace( '2222', group( to ) );

function paint( p, moving ) {
	let from = Number( p.min.value );
	let to = Number( p.max.value );
	if ( from > to ) {
		if ( moving === p.min ) {
			from = to;
			p.min.value = String( to );
		} else {
			to = from;
			p.max.value = String( from );
		}
	}
	const span = p.high - p.low || 1;
	p.track.style.setProperty( '--mizzey-price-from', `${ ( 100 * ( from - p.low ) ) / span }%` );
	p.track.style.setProperty( '--mizzey-price-to', `${ ( 100 * ( to - p.low ) ) / span }%` );
	p.bars.forEach( ( bar ) => bar.classList.toggle( 'is-in', Number( bar.dataset.end ) > from && Number( bar.dataset.start ) < to ) );
	const text = rangeText( p, from, to );
	p.range.textContent = text;
	p.typed.forEach( ( input ) => {
		if ( document.activeElement !== input ) {
			input.value = String( 'min' === input.dataset.end ? from : to );
		}
	} );
	if ( moving && p.bubble ) {
		const value = moving === p.min ? from : to;
		p.bubble.textContent = bubbleText( p, value );
		p.bubble.style.setProperty( '--mizzey-price-at', String( ( value - p.low ) / span ) );
	}
	return { from, to };
}

/** The bubble: one price in the store's format ("EGP 6,000"), from the range format with both ends the same. */
function bubbleText( p, value ) {
	const both = rangeText( p, value, value );
	const number = group( value );
	const first = both.indexOf( number );
	const last = both.lastIndexOf( number );
	if ( first < 0 || first === last ) {
		return both;
	}
	// Keep the currency on its side of the first number, drop " to <number>".
	const before = both.slice( 0, first );
	const after = both.slice( last + number.length );
	return `${ before }${ number }${ after }`.replace( /\s+/g, ' ' ).trim();
}

export function mount( priceEl, { root, form, on, ask, addressOf, desktop, inDrawer, signal, moving, changed } ) {
	let timer = 0;
	let ticket = 0;
	if ( priceEl ) {
		const p = priceParts( priceEl );
		const count = priceEl.querySelector( '.mizzey-price__count' );
		const found = priceEl.querySelector( '.mizzey-price__found' );

		const liveCount = () => {
			if ( ! desktop() || inDrawer() || ! count ) {
				return;
			}
			const mine = ++ticket;
			ask.cancel();
			clearTimeout( timer );
			count.classList.add( 'is-waiting' );
			timer = setTimeout( async () => {
				try {
					const answer = await ask( addressOf( root, form ) );
					if ( mine === ticket && ! signal.aborted ) { found.textContent = answer.products; }
				} catch ( e ) {} finally { if ( mine === ticket ) { count.classList.remove( 'is-waiting' ); } }
			}, 250 );
		};
		[ p.min, p.max ].forEach( ( input ) => {
			on( input, 'input', () => {
				paint( p, input );
				p.bubble.hidden = false;
				liveCount();
			} );
			on( input, 'pointerdown', () => {
				input.classList.add( 'is-moving' );
				paint( p, input );
				p.bubble.hidden = false;
			} );
			const settle = () => {
				input.classList.remove( 'is-moving' );
				p.bubble.hidden = true;
			};
			on( input, 'pointerup', settle );
			on( input, 'blur', settle );
			on( input, 'keydown', ( event ) => {
				if ( 'PageUp' !== event.key && 'PageDown' !== event.key ) {
					return;
				}
				event.preventDefault();
				const next = Number( input.value ) + ( 'PageUp' === event.key ? 10 : -10 ) * p.step;
				input.value = String( Math.max( p.low, Math.min( p.high, next ) ) );
				input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
		} );

		p.typed.forEach( ( input ) => {
			const apply = () => {
				const target = 'min' === input.dataset.end ? p.min : p.max;
				const value = Math.max( p.low, Math.min( p.high, Math.round( Number( input.value ) || 0 ) ) );
				target.value = String( value );
				paint( p, null );
				target.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			};
			on( input, 'change', apply );
			on( input, 'keydown', ( event ) => {
				if ( 'Enter' !== event.key ) {
					return;
				}
				event.preventDefault();
				p.typed.forEach( ( field ) => {
					( 'min' === field.dataset.end ? p.min : p.max ).value = String( Math.max( p.low, Math.min( p.high, Math.round( Number( field.value ) || 0 ) ) ) );
				} );
				paint( p, null );
				p.max.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} );
		} );
		paint( p, moving );
		if ( moving ) {
			moving.classList.add( 'is-moving' );
			p.bubble.hidden = false;
			changed && liveCount();
		}
	}
	signal.addEventListener( 'abort', () => clearTimeout( timer ), { once: true } );
}
