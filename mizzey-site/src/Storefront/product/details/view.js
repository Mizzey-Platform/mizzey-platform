/* Spec 066 slice 10. Words come from the page; nothing is sent. prefers-reduced-motion: reduce is followed. */

const root = document.querySelector( '.mizzey-details' );
const $ = ( s, el = root ) => el.querySelector( s );
const glide = () => ( matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth' );

function jump( nav ) {
	const links = [ ...nav.querySelectorAll( 'a' ) ];
	const parts = links.map( ( a ) => document.getElementById( a.hash.slice( 1 ) ) );
	let held = 0;
	const mark = ( n ) => {
		links.forEach( ( a, i ) => ( i === n ? a.setAttribute( 'aria-current', 'true' ) : a.removeAttribute( 'aria-current' ) ) );
		nav.firstElementChild.style.setProperty( '--mizzey-details-current', n );
	};
	// Right under what the sticky header shows: all of it, or, tucked (is-tucked, header.css), without its strip and its
	// chips. Followed as it changes, so nothing of the page shows between the two (C1-Product-Phone, frame 2).
	const header = document.querySelector( '.wp-block-template-part:has(> .mizzey-header)' );
	const height = ( tucked ) => {
		if ( ! header || ! /sticky|fixed/.test( getComputedStyle( header ).position ) ) {
			return 0;
		}
		if ( ! tucked ) {
			return header.offsetHeight;
		}
		// The foot of what stays, as it is drawn: the bar, and the category row where the page is wide enough for one.
		const rest = [ ...header.querySelectorAll( '.mizzey-header__bar, .mizzey-header__row' ) ].map( ( el ) => el.getBoundingClientRect().bottom );
		const strip = parseFloat( header.style.getPropertyValue( '--mizzey-tuck' ) ) || 0;
		return Math.max( ...rest ) - header.getBoundingClientRect().top - strip;
	};
	let top = 0;
	const under = () => {
		top = height( header && header.classList.contains( 'is-tucked' ) );
		root.style.setProperty( '--mizzey-details-top', `${ top }px` );
	};
	under();
	addEventListener( 'resize', under, { passive: true } );
	if ( header ) {
		new MutationObserver( under ).observe( header, { attributes: true, attributeFilter: [ 'class', 'style' ] } );
		new ResizeObserver( under ).observe( header );
	}
	const stuck = () => nav.classList.toggle( 'is-stuck', $( '.mizzey-details__sentinel' ).getBoundingClientRect().top < top );
	addEventListener( 'scroll', stuck, { passive: true } );
	stuck();
	addEventListener( 'scroll', () => {
		if ( Date.now() - held > 900 ) {
			const line = nav.getBoundingClientRect().bottom + 8;
			mark( parts.reduce( ( n, p, i ) => ( p && p.getBoundingClientRect().top <= line ? i : n ), 0 ) );
		}
	}, { passive: true } );
	links.forEach( ( a, i ) => a.addEventListener( 'click', ( e ) => {
		e.preventDefault();
		held = Date.now();
		mark( i );
		// Where the part lands: under the header as that scroll leaves it, tucked going down, whole going up.
		const land = height( false );
		const down = parts[ i ].getBoundingClientRect().top > land + nav.offsetHeight;
		root.style.setProperty( '--mizzey-details-land', `${ down ? height( true ) : land }px` );
		parts[ i ].scrollIntoView( { behavior: glide() } );
		history.replaceState( null, '', a.hash );
	} ) );
}

function more( body, button ) {
	const label = button.textContent;
	const fit = () => {
		if ( button.getAttribute( 'aria-expanded' ) !== 'true' ) {
			button.hidden = body.scrollHeight <= body.clientHeight + 1;
		}
	};
	fit();
	addEventListener( 'resize', fit, { passive: true } );
	button.addEventListener( 'click', () => {
		const open = button.getAttribute( 'aria-expanded' ) !== 'true';
		button.setAttribute( 'aria-expanded', open );
		body.classList.toggle( 'is-open', open );
		button.textContent = open ? button.dataset.less : label;
	} );
}


if ( root ) {
	const nav = $( '.mizzey-details__jump' );
	const body = $( '.mizzey-details__body' );
	const sort = $( '.mizzey-reviews__sort input[name="review_sort"]' );
	const entry = $( '.mizzey-review-entry' );
	if ( nav ) {
		jump( nav );
	}
	if ( body ) {
		more( body, $( '.mizzey-details__more' ) );
	}
	// The score's motion is fetched a screen before it is reached, and plays when it is.
	const score = $( '.mizzey-reviews__summary[data-score]' );
	if ( score && 'smooth' === glide() ) {
		new IntersectionObserver( ( seen, observer ) => {
			if ( seen.some( ( entry ) => entry.isIntersecting ) ) {
				observer.disconnect();
				import( score.dataset.score ).then( ( m ) => m.ready( score ), () => {} );
			}
		}, { rootMargin: '100% 0px' } ).observe( score );
	}
	if ( sort ) {
		sort.addEventListener( 'change', () => sort.form.requestSubmit() );
	}
	root.querySelectorAll( '.mizzey-reviews__write-button' ).forEach( ( b ) => b.addEventListener( 'click', ( e ) => {
		entry.hidden = ! entry.hidden;
		b.setAttribute( 'aria-expanded', ! entry.hidden );
		if ( ! entry.hidden ) {
			entry.scrollIntoView( { behavior: glide(), block: 'nearest' } );
			// Keyboard only: no ring after a tap.
			if ( ! e.detail ) {
				$( 'input, textarea, a', entry ).focus( { preventScroll: true } );
			}
		}
	} ) );
}
