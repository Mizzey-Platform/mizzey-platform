/**
 * The reviews' score coming into view (spec 066, slice 10; the owner, 30 November 2026), once a page: the stars fill
 * one after the other, the number counts up with them and the bars grow. Imported by view.js a little before the score
 * is reached. What the server printed is never changed: the counting number is drawn over it, hidden from assistive
 * technology, and every motion ends on the page's own look. Reduced motion: view.js does not load this.
 */
const token = ( name ) => getComputedStyle( document.documentElement ).getPropertyValue( name ).trim();
const ms = ( name ) => {
	const raw = token( name );
	return ( raw.endsWith( 'ms' ) ? parseFloat( raw ) : parseFloat( raw ) * 1000 ) || 0;
};
// A star starts 150 ms after the one before it and is full 220 later; it swells as it fills.
const APART = 150;
const FILLS = 220;
const SWELLS = 460;

function stars( list, out ) {
	const rtl = 'rtl' === getComputedStyle( list ).direction;
	[ ...list.children ].forEach( ( star, i ) => {
		const share = star.classList.contains( 'is-full' ) ? 1 : star.classList.contains( 'is-half' ) ? 0.5 : 0;
		const icon = star.querySelector( ':scope > svg' );
		if ( ! share || ! icon ) {
			return;
		}
		const part = ( filled ) => ( rtl ? `inset(0 0 0 ${ 100 - filled }%)` : `inset(0 ${ 100 - filled }% 0 0)` );
		const time = { duration: FILLS * share, delay: i * APART, fill: 'backwards', easing: 'linear' };
		// A whole star is drawn over an empty one; the half's own fill is already a part of its own.
		const over = star.querySelector( '.mizzey-stars__half' ) || icon.cloneNode( true );
		if ( over.parentElement !== star ) {
			over.classList.add( 'mizzey-stars__over' );
			star.append( over );
			const empty = getComputedStyle( document.documentElement ).getPropertyValue( '--mizzey-color-indigo-200' ).trim();
			icon.animate( [ { color: empty }, { color: empty } ], { duration: i * APART + FILLS } ).finished.then( () => over.remove(), () => over.remove() );
		}
		over.animate( [ { clipPath: part( 0 ) }, { clipPath: part( 100 * share ) } ], time );
		star.animate( [ { transform: 'none' }, { transform: 'scale(1.32) rotate(-10deg)', offset: 0.35 }, { transform: 'none' } ], { duration: SWELLS, delay: i * APART + FILLS / 2, easing: out } );
	} );
}

function count( el ) {
	const said = el.textContent.trim();
	const parts = /^(\d+)(\D)(\d+)$/.exec( said );
	if ( ! parts ) {
		return;
	}
	const [ , whole, point, tenths ] = parts;
	const target = Number( `${ whole }.${ tenths }` );
	const drawn = document.createElement( 'span' );
	drawn.className = 'mizzey-reviews__counting';
	drawn.setAttribute( 'aria-hidden', 'true' );
	el.after( drawn );
	el.classList.add( 'is-counting' );
	const from = performance.now();
	const lasts = ms( '--mizzey-motion-duration-9' );
	const tick = ( now ) => {
		const at = Math.min( 1, Math.max( 0, now - from ) / ( lasts || 1 ) );
		drawn.textContent = ( target * ( 1 - Math.pow( 1 - at, 3 ) ) ).toFixed( tenths.length ).replace( '.', point );
		if ( at < 1 && el.isConnected ) {
			requestAnimationFrame( tick );
			return;
		}
		drawn.remove();
		el.classList.remove( 'is-counting' );
	};
	tick( from );
}

export function play( summary ) {
	const out = token( '--mizzey-motion-easing-out' ) || 'ease-out';
	const list = summary.querySelector( '.mizzey-stars' );
	if ( ! list || ! list.animate ) {
		return;
	}
	stars( list, out );
	count( summary.querySelector( '.mizzey-reviews__number' ) );
	summary.querySelectorAll( '.mizzey-reviews__bar-track > span' ).forEach( ( bar, i ) => {
		bar.animate( [ { transform: 'scaleX(0)' }, { transform: 'none' } ], { duration: ms( '--mizzey-motion-duration-8' ), delay: ms( '--mizzey-motion-duration-2' ) + i * 70, easing: out, fill: 'backwards' } );
	} );
}

/** Played the first time most of it is in view. */
export function ready( summary ) {
	new IntersectionObserver( ( entries, observer ) => {
		if ( entries.some( ( entry ) => entry.isIntersecting ) ) {
			observer.disconnect();
			play( summary );
		}
	}, { threshold: 0.6 } ).observe( summary );
}
