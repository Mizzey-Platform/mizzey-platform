/**
 * Giving stars (spec 066, slice 10; the owner, 30 November 2026), with the review form only. The form keeps its radios,
 * their arrows and the page's own filled look; this moves it: the stars up to the chosen one pop in turn, the word
 * for them rolls in under them ("Very good", from the page, translated), and five throws the brand's dots, once.
 * The word is for the eye: each star already says its number. Reduced motion: the stars and the word just change.
 */
const stars = document.querySelector( '.mizzey-review-entry__stars[data-words]' );

if ( stars ) {
	const calm = () => matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
	const token = ( name ) => getComputedStyle( document.documentElement ).getPropertyValue( name ).trim();
	const ms = ( name ) => {
		const raw = token( name );
		return ( raw.endsWith( 'ms' ) ? parseFloat( raw ) : parseFloat( raw ) * 1000 ) || 0;
	};
	const bouncy = () => token( '--mizzey-motion-easing-spring-bouncy' ) || 'ease-out';
	const out = () => token( '--mizzey-motion-easing-out' ) || 'ease-out';
	const words = JSON.parse( stars.dataset.words );
	const labels = [ ...stars.querySelectorAll( '.mizzey-review-entry__star' ) ];
	const APART = 55;
	const DOT = 'M692.62,406.81h48.33c8.47,0,14.5,8.22,11.96,16.3l-11.92,38c-1.64,5.23-6.49,8.79-11.97,8.79h-24.75c-5.52,0-10.38-3.6-12-8.87l-11.65-38C678.15,414.97,684.18,406.81,692.62,406.81Z';
	let given = 0;
	let thrown = false;

	const word = document.createElement( 'p' );
	word.className = 'mizzey-review-entry__word';
	word.setAttribute( 'aria-hidden', 'true' );
	stars.after( word );

	const say = ( text, up ) => {
		const now = document.createElement( 'span' );
		now.textContent = text;
		const was = word.lastElementChild;
		[ ...word.children ].slice( 0, -1 ).forEach( ( old ) => old.remove() );
		word.append( now );
		if ( calm() || ! was ) {
			word.replaceChildren( now );
		}
		if ( calm() ) {
			return;
		}
		const far = 18 * ( up ? 1 : -1 );
		if ( was ) {
			was.animate( [ { transform: 'none', opacity: 1 }, { transform: `translateY(${ -far }px)`, opacity: 0 } ], { duration: ms( '--mizzey-motion-duration-2' ), fill: 'forwards' } ).finished.then( () => was.remove(), () => {} );
		}
		now.animate( [ { transform: `translateY(${ far }px)`, opacity: 0 }, { transform: 'none', opacity: 1 } ], { duration: ms( '--mizzey-motion-duration-7' ), delay: was ? ms( '--mizzey-motion-duration-2' ) : 0, easing: bouncy(), fill: 'backwards' } );
	};

	const burst = ( label ) => {
		for ( let i = 0; i < 8; i++ ) {
			const angle = ( i * Math.PI ) / 4 + 0.3;
			const dot = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
			dot.setAttribute( 'viewBox', '680 406.75 73.5 63.25' );
			dot.setAttribute( 'class', 'mizzey-review-entry__dot' );
			dot.setAttribute( 'aria-hidden', 'true' );
			const path = document.createElementNS( 'http://www.w3.org/2000/svg', 'path' );
			path.setAttribute( 'd', DOT );
			dot.append( path );
			label.append( dot );
			dot.animate( [
				{ transform: 'scale(.3)', opacity: 0 },
				{ opacity: 1, offset: 0.25 },
				{ transform: `translate(${ Math.cos( angle ) * 46 }px, ${ Math.sin( angle ) * 46 }px) scale(1)`, opacity: 0 },
			], { duration: 800, delay: 280, easing: out(), fill: 'backwards' } ).finished.then( () => dot.remove(), () => dot.remove() );
		}
	};

	stars.addEventListener( 'change', ( event ) => {
		const next = Number( event.target.value );
		const from = given;
		given = next;
		document.dispatchEvent( new CustomEvent( 'mizzey-feel', { detail: 'star' } ) );
		say( words[ next - 1 ], next > from );
		if ( calm() ) {
			return;
		}
		const empty = token( '--mizzey-color-indigo-200' );
		labels.forEach( ( label, i ) => {
			const icon = label.querySelector( 'svg' );
			const delay = Math.max( 0, i - from ) * APART;
			if ( i >= next ) {
				icon.animate( [ { transform: 'none' }, { transform: 'scale(.86)' }, { transform: 'none' } ], { duration: ms( '--mizzey-motion-duration-4' ), easing: out() } );
			} else if ( i >= Math.min( from, next - 1 ) ) {
				icon.animate( [ { transform: 'none' }, { transform: 'scale(.55) rotate(-18deg)', offset: 0.2 }, { transform: 'none' } ], { duration: 480, delay, easing: bouncy() } );
				if ( delay && i >= from ) {
					icon.animate( [ { color: empty }, { color: empty } ], { duration: delay } );
				}
			}
		} );
		if ( 5 === next && ! thrown ) {
			thrown = true;
			burst( labels[ 4 ] );
		}
	} );
}
