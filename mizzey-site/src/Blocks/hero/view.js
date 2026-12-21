/**
 * The hero slider on the storefront (spec 066, slice 5: HOME-01), as C1-Hero-Banners draws it.
 *
 * A plain script module with no import: it loads only on a page that shows a hero slider. The slides sit in a row
 * that scrolls sideways and snaps, so a phone swipes it natively and Arabic runs the other way by itself; this script
 * moves it on a timer, follows a swipe, and keeps the dots, the label and the progress line in step.
 *
 * - At least six seconds a slide (the section's data-interval, never below MOTION.minSeconds).
 * - It holds while the visitor touches, hovers or focuses it, or the page is hidden, and starts again after. It also
 *   holds while a finger or a button is down anywhere on the page, so no slide changes during a tap: iOS Safari can
 *   treat a tap that sees content change as a hover only, and the tapped control would not act.
 * - The pause button stops it until it is pressed again. Play moves on at once, over the hover, focus or touch hold of
 *   that moment (pressing it puts the focus on the button), until the next hold begins: the rule of the announcement
 *   strip (mizzey-theme/assets/js/site-parts.js).
 * - Under reduced motion it starts paused and moves only after an explicit Play, without animation; the arrows and a
 *   swipe still change the slide. The button's name always says what pressing it does.
 * - Only the slide shown can be reached by keyboard and read; the others are inert.
 *
 * - It holds while it is off screen, too (C1-Motion-Playground: "pauses on hover, focus, touch and off screen").
 * - The timer, the arrows and Play move to the next slide by a cross-fade (C1-Motion-Playground, hero slider): the row
 *   stands at the incoming slide at once, the outgoing one is laid over it and fades out, its words gone before the
 *   incoming words arrive (style.css, .is-leaving and .is-arriving). Nothing travels across the screen; on a phone a
 *   finger's swipe still moves the row 1:1. From 1024 wide there is no row: the slides share one place and a swipe
 *   cross-fades too, so one slide is seen at any moment (the owner, 29 November 2026).
 * - Once the page has loaded, the slides on either side of the one shown load their photos, so none arrives bare.
 *
 * A page script of the in-place navigation (spec 071, FR-005): it starts on a hero that arrives in place, and its
 * unmount stops the timer and takes its page, screen and observer listeners away when the page leaves.
 *
 * How it moves is kept here, in MOTION, and in style.css: another way from C1-Slider-Options is a new name there and
 * its own rules, nothing else.
 */

const MOTION = {
	name: 'fade',
	minSeconds: 6,
	swipe: 48,
	wide: '(min-width: 1024px)',
};

const calm = window.matchMedia( '(prefers-reduced-motion: reduce)' );

function setup( hero ) {
	const track = hero.querySelector( '.mizzey-hero__track' );
	const slides = [ ...hero.querySelectorAll( '.mizzey-hero__slide' ) ];
	const dots = [ ...hero.querySelectorAll( '.mizzey-hero__dot' ) ];
	const status = hero.querySelector( '.mizzey-hero__dots' );
	const pause = hero.querySelector( '.mizzey-hero__pause' );
	if ( ! track || slides.length < 2 ) {
		return;
	}
	const stop = new AbortController();
	const { signal } = stop;
	let watch;
	const seconds = Math.max( MOTION.minSeconds, parseInt( hero.dataset.interval, 10 ) || MOTION.minSeconds );
	hero.style.setProperty( '--mizzey-hero-interval', `${ seconds }s` );
	hero.dataset.motion = MOTION.name;

	let index = 0;
	let timer = 0;
	let moving = false;
	let settle = 0;
	let stopped = calm.matches;
	const holds = { hover: false, focus: false, touch: false, hidden: false, press: false, offscreen: false };
	const viewport = hero.querySelector( '.mizzey-hero__viewport' ) || hero;
	const wide = window.matchMedia( MOTION.wide );

	const rtl = () => getComputedStyle( track ).direction === 'rtl';
	const held = () => stopped || Object.values( holds ).some( Boolean );

	/** The outgoing slide back in its own place in the row. */
	function settled() {
		slides.forEach( ( slide ) => slide.classList.remove( 'is-leaving' ) );
	}

	/** The photos of the slides either side of the one shown. */
	function ready() {
		[ index + 1, index - 1 ].forEach( ( i ) => slides[ ( i + slides.length ) % slides.length ].querySelectorAll( 'img[loading="lazy"]' ).forEach( ( img ) => ( img.loading = 'eager' ) ) );
	}

	function show( next ) {
		index = next;
		slides.forEach( ( slide, i ) => {
			const on = i === index;
			slide.classList.toggle( 'is-active', on );
			slide.toggleAttribute( 'inert', ! on );
			slide.setAttribute( 'aria-hidden', on ? 'false' : 'true' );
		} );
		dots.forEach( ( dot, i ) => dot.classList.toggle( 'is-active', i === index ) );
		// "Previous" has nowhere to go on the first slide.
		hero.querySelectorAll( '.mizzey-hero__arrow[data-step="-1"]' ).forEach( ( arrow ) => arrow.setAttribute( 'aria-disabled', index === 0 ? 'true' : 'false' ) );
		if ( status && status.dataset.label ) {
			status.setAttribute( 'aria-label', status.dataset.label.replace( '%1$d', String( index + 1 ) ).replace( '%2$d', String( slides.length ) ) );
		}
		if ( document.readyState === 'complete' ) {
			ready();
		}
		restart();
	}

	function go( next ) {
		const target = ( next + slides.length ) % slides.length;
		settled();
		const from = slides[ index ];
		const box = track.getBoundingClientRect();
		const at = slides[ target ].getBoundingClientRect();
		const away = at.x - from.getBoundingClientRect().x;
		// The slide's start edge against the row's: its far edge in Arabic.
		const edge = ( r ) => ( rtl() ? r.x + r.width : r.x );
		const left = track.scrollLeft + edge( at ) - edge( box );
		// The row jumps: the scroll it causes is not a swipe.
		moving = true;
		window.clearTimeout( settle );
		settle = window.setTimeout( () => ( moving = false ), 300 );
		if ( ! calm.matches && target !== index ) {
			// The outgoing slide itself over the incoming one, so its photo never loads or paints again. The arriving
			// photo is larger by what it moves, so its well never shows at its edge.
			from.style.setProperty( '--mizzey-hero-away', `${ away }px` );
			hero.style.setProperty( '--mizzey-hero-cover', String( 1 + 48 / ( at.width || 1 ) ) );
			from.classList.add( 'is-leaving' );
		}
		track.scrollTo( { left, behavior: 'auto' } );
		hero.classList.remove( 'is-arriving' );
		if ( ! calm.matches ) {
			void hero.offsetWidth; // start the arrival again for this slide
			hero.classList.add( 'is-arriving' );
		}
		show( target );
	}

	function restart() {
		window.clearTimeout( timer );
		hero.classList.remove( 'is-running' );
		hero.classList.toggle( 'is-paused', stopped );
		if ( held() ) {
			return;
		}
		void hero.offsetWidth; // restart the progress line's fill from empty
		hero.classList.add( 'is-running' );
		timer = window.setTimeout( () => go( index + 1 ), seconds * 1000 );
	}

	function hold( key, on ) {
		if ( holds[ key ] !== on ) {
			holds[ key ] = on;
			restart();
		}
	}

	slides.forEach( ( slide ) => slide.addEventListener( 'animationend', ( e ) => e.target === slide && settled() ) );

	let frame = 0;
	track.addEventListener( 'scrollend', () => ( moving = false ) );
	track.addEventListener( 'scroll', () => {
		if ( moving || wide.matches ) {
			return;
		}
		window.cancelAnimationFrame( frame );
		frame = window.requestAnimationFrame( () => {
			const width = track.clientWidth || 1;
			const seen = Math.round( Math.abs( track.scrollLeft ) / width );
			if ( seen !== index && seen >= 0 && seen < slides.length ) {
				// A swipe brought it: it is already in place, nothing arrives.
				settled();
				hero.classList.remove( 'is-arriving' );
				show( seen );
			}
		} );
	}, { passive: true } );

	hero.querySelectorAll( '.mizzey-hero__arrow' ).forEach( ( arrow ) => arrow.addEventListener( 'click', () => arrow.getAttribute( 'aria-disabled' ) !== 'true' && go( index + Number( arrow.dataset.step || 1 ) ) ) );
	function name() {
		if ( pause ) {
			pause.setAttribute( 'aria-label', stopped ? pause.dataset.labelPlay : pause.dataset.labelPause );
		}
	}

	function setStopped( on ) {
		stopped = on;
		name();
		if ( on ) {
			restart();
			return;
		}
		// An explicit play overrides the hover, focus or touch hold of the moment (the next one holds again) and moves on
		// at once. The page being hidden is not a hold a press can lift.
		holds.hover = false;
		holds.focus = false;
		holds.touch = false;
		go( index + 1 );
	}

	if ( pause ) {
		pause.addEventListener( 'click', () => setStopped( ! stopped ) );
	}
	name();
	viewport.addEventListener( 'pointerenter', ( e ) => e.pointerType === 'mouse' && hold( 'hover', true ) );
	viewport.addEventListener( 'pointerleave', ( e ) => e.pointerType === 'mouse' && hold( 'hover', false ) );
	viewport.addEventListener( 'touchstart', () => hold( 'touch', true ), { passive: true } );
	viewport.addEventListener( 'touchend', () => hold( 'touch', false ), { passive: true } );
	viewport.addEventListener( 'touchcancel', () => hold( 'touch', false ), { passive: true } );
	// A swipe from 1024 wide: to the slide beside, as a phone's, never round the ends.
	let down = null;
	track.addEventListener( 'touchstart', ( e ) => ( down = e.touches.length === 1 ? e.touches[ 0 ] : null ), { passive: true } );
	track.addEventListener( 'touchend', ( e ) => {
		const up = e.changedTouches[ 0 ];
		const x = down ? up.clientX - down.clientX : 0;
		const next = index + ( x < 0 === rtl() ? -1 : 1 );
		if ( wide.matches && Math.abs( x ) >= MOTION.swipe && Math.abs( x ) > Math.abs( up.clientY - down.clientY ) && slides[ next ] ) {
			go( next );
		}
		down = null;
	}, { passive: true } );
	// On the signal too: a focused control taken away with the page fires focusout after the hero has stopped.
	hero.addEventListener( 'focusin', () => hold( 'focus', true ), { signal } );
	hero.addEventListener( 'focusout', ( e ) => ! hero.contains( e.relatedTarget ) && hold( 'focus', false ), { signal } );
	document.addEventListener( 'visibilitychange', () => hold( 'hidden', document.hidden ), { signal } );
	document.addEventListener( 'pointerdown', () => hold( 'press', true ), { capture: true, passive: true, signal } );
	[ 'pointerup', 'pointercancel' ].forEach( ( name ) => document.addEventListener( name, () => hold( 'press', false ), { capture: true, passive: true, signal } ) );
	holds.hidden = document.hidden;
	if ( 'IntersectionObserver' in window ) {
		watch = new IntersectionObserver( ( entries ) => entries.forEach( ( entry ) => hold( 'offscreen', ! entry.isIntersecting ) ) );
		watch.observe( hero );
	}
	calm.addEventListener( 'change', () => {
		if ( calm.matches ) {
			setStopped( true );
		}
	}, { signal } );

	// Back to the phone's row (a turned tablet): it stands at the slide shown.
	wide.addEventListener( 'change', () => go( index ), { signal } );
	window.addEventListener( 'load', ready, { signal } );
	show( 0 );
	return () => {
		stop.abort();
		watch?.disconnect();
		window.clearTimeout( timer );
		window.clearTimeout( settle );
		window.cancelAnimationFrame( frame );
	};
}

( window.inPlaceNavigation ||= [] ).push( ( navigation ) => navigation.register( 'hero', {
	selector: '.mizzey-hero--slider',
	mount( root ) {
		const stops = [ ...root.querySelectorAll( '.mizzey-hero--slider' ) ].map( setup );
		return () => stops.forEach( ( stop ) => stop?.() );
	},
} ) );
