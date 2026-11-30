/**
 * The sign-up's answer in motion (spec 066, slice 5: HOME-09): the field becomes the letter, the open envelope rises to
 * meet it, the letter slips in, the flap folds over, the seal is pressed, and the sealed envelope is lifted to its
 * place as the words arrive. The section's script (Blocks/signup/view.js) asks for this file when the field first gets
 * the focus, and calls play() only after the server's "ok", with the final state and the focus already in place.
 *
 * The final state is the plain stylesheet. Every movement here is laid over it with the Web Animations API and is
 * cancelled at the end, when the tab is hidden, and when the panel changes width, so nothing can be left half way.
 * Things are moved with translate, never with left or top, so no movement counts as a layout shift.
 */

const OUT = 'cubic-bezier(0.22, 1, 0.36, 1)';
const MOVE = 'cubic-bezier(0.45, 0.05, 0.25, 1)';

/** The paper and its address inside the envelope, on the drawing's grid (Blocks/signup/style.css). */
const PAPER = { x: 12, y: 8, width: 148, height: 98, radius: 5 };
const ADDRESS = { x: 14, y: 12, width: 120, size: 10, line: 14 };

/** The line height the address is drawn at while it is still in the field. */
const FIELD_LINE = 24;

/** When each moment starts, in ms from the server's answer. */
const AT = { risen: 920, folding: 1480, upright: 1735, shut: 2095, seal: 2150, pressed: 2360, lift: 2620, end: 3300 };

/** How far above the open envelope's top the letter hangs, and how clear it stays of the words above it on a phone. */
const HANGS = 84;
const CLEAR = 12;

/** From 1024 wide: how much lower the open envelope stands than the sealed one, so it and the letter fit the panel. */
const STANDS = 30;

const px = ( value ) => `${ value }px`;
const down = ( value ) => `0 ${ value }px`;

/** Where everything starts, measured now: the field, and the envelope's final place in the panel. */
function measure( section, part ) {
	const box = ( el ) => el.getBoundingClientRect();
	const field = box( part( 'input' ) );
	const style = getComputedStyle( part( 'input' ) );
	const place = box( part( 'letter' ) );
	const panel = getComputedStyle( section );
	const stacked = getComputedStyle( part( 'done' ) ).flexDirection === 'column';
	const low = stacked ? Math.max( 0, box( section ).bottom - parseFloat( panel.paddingBottom ) - place.bottom ) : STANDS;
	return {
		stacked,
		low,
		top: stacked ? Math.max( low - HANGS, box( part( 'words' ) ).bottom + CLEAR - place.top ) : low - HANGS,
		x: field.left - place.left,
		y: field.top - place.top,
		width: field.width,
		height: field.height,
		radius: Math.min( parseFloat( style.borderTopLeftRadius ) || 0, field.height / 2 ),
		inset: parseFloat( style.paddingInlineStart ) || 0,
		size: style.fontSize,
		lean: panel.direction === 'rtl' ? 1 : -1,
	};
}

export function play( section, address ) {
	if ( document.hidden || ! section.animate || ! CSS.supports( 'translate', down( 1 ) ) || window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) {
		return;
	}
	const part = ( name ) => section.querySelector( `.mizzey-signup__${ name }` );
	const [ stage, ground, back, flapOpen, sheet, paper, pocket, flap, seal ] = [ 'stage', 'ground', 'back', 'flap-open', 'sheet', 'paper', 'pocket', 'flap', 'seal' ].map( part );
	const m = measure( section, part );
	const { low, top } = m;
	const running = [];
	const run = ( el, frames, delay, duration, easing = 'linear', fill = 'none' ) => running.push( el.animate( frames, { delay, duration, easing, fill } ) );
	/** Keeps a value over a stretch of time. */
	const keep = ( el, frame, from, to, fill = 'none' ) => run( el, [ frame, frame ], from, to - from, 'linear', fill );
	const standing = { translate: down( low ) };
	part( 'paper-address' ).textContent = address;

	// 1. Everything of the form but the field leaves, and the open envelope rises, its flap up.
	for ( const name of [ 'label', 'consent', 'button' ] ) {
		run( part( name ), [ { visibility: 'visible', opacity: 1 }, { visibility: 'visible', opacity: 0 } ], 0, 180, 'ease-in' );
	}
	keep( stage, { perspectiveOrigin: `50% ${ low + 46 }px` }, 0, AT.end );
	for ( const layer of [ back, flapOpen, pocket ] ) {
		run( layer, [ { translate: down( low + 120 ), opacity: 0, easing: 'cubic-bezier(0.3, 0.6, 0.3, 1)' }, { opacity: 1, offset: 0.3 }, { ...standing, opacity: 1 } ], 360, AT.risen - 360, 'ease-out', 'backwards' );
	}
	keep( flapOpen, { visibility: 'visible' }, 0, AT.upright );
	run( flapOpen, [ { transform: 'rotateX(172deg)' }, { transform: 'rotateX(184deg)', offset: 0.6 }, { transform: 'rotateX(180deg)' } ], 380, 660, OUT, 'backwards' );
	keep( flap, { visibility: 'hidden' }, 0, AT.upright );
	keep( seal, { visibility: 'hidden' }, 0, AT.seal );

	// 2. The field itself becomes the letter: from a pill to a sheet, on an arc, the address still written on it.
	keep( sheet, { visibility: 'visible' }, 0, AT.seal );
	run( sheet, [ { translate: px( m.x - PAPER.x ) }, { translate: '0px' } ], 40, 720, MOVE, 'both' );
	run( paper, [ { width: px( m.width ) }, { width: px( PAPER.width ) } ], 40, 560, MOVE, 'both' );
	run( paper, [ { translate: down( m.y - PAPER.y ) }, { translate: down( top - 4 - PAPER.y ), offset: 0.8, easing: 'ease-in-out' }, { translate: down( top - PAPER.y ) } ], 40, 800, 'cubic-bezier(0.5, 0.1, 0.3, 1)', 'both' );
	run( paper, [ { height: px( m.height ), borderRadius: px( m.radius ) }, { height: px( PAPER.height ), borderRadius: px( PAPER.radius ) } ], 40, 560, MOVE, 'both' );
	run( paper, [ { rotate: '0deg' }, { rotate: `${ 3 * m.lean }deg`, offset: 0.6 }, { rotate: '-1.5deg' } ], 40, 900, 'ease-in-out', 'both' );
	run( part( 'paper-address' ), [
		{ translate: `${ m.inset - ADDRESS.x }px ${ ( m.height - FIELD_LINE ) / 2 - ADDRESS.y }px`, width: px( m.width - 2 * m.inset ), fontSize: m.size, lineHeight: px( FIELD_LINE ) },
		{ translate: '0px 0px', width: px( ADDRESS.width ), fontSize: px( ADDRESS.size ), lineHeight: px( ADDRESS.line ) },
	], 40, 560, MOVE, 'both' );
	section.querySelectorAll( '.mizzey-signup__paper-line' ).forEach( ( line, i ) => run( line, [ { scale: '0 1' }, { scale: '1 1' } ], 460 + i * 110, 260, OUT, 'both' ) );

	// 3. It hangs for a beat, then slips in: slow at the mouth, then falling, and the envelope takes the weight.
	run( paper, [ { translate: down( top - PAPER.y ) }, { translate: down( top - PAPER.y - 5 ), offset: 0.2, easing: 'cubic-bezier(0.5, 0, 0.75, 0.35)' }, standing ], 960, 460, 'linear', 'forwards' );
	run( paper, [ { rotate: '-1.5deg' }, { rotate: '0.8deg', offset: 0.6 }, { rotate: '0deg' } ], 960, 460, 'ease-in-out', 'forwards' );
	run( stage, [ { transform: 'none' }, { transform: 'translateY(4px) scale(1.012, 0.985)', offset: 0.28 }, { transform: 'translateY(-1.5px)', offset: 0.62 }, { transform: 'none' } ], 1400, 320, 'ease-out' );

	// 4. The flap folds over: lifted slowly, falling fast, one soft rebound. Behind the letter until upright, then over it.
	run( flapOpen, [ { transform: 'rotateX(180deg)', filter: 'brightness(1)' }, { transform: 'rotateX(90deg)', filter: 'brightness(0.72)' } ], AT.folding, AT.upright - AT.folding, 'cubic-bezier(0.6, 0, 0.9, 0.5)', 'backwards' );
	const closed = { ...standing, transform: 'rotateX(0deg)', filter: 'brightness(1) drop-shadow(0 2px 2.5px rgba(14, 22, 52, 0.42))' };
	run( flap, [
		{ ...standing, transform: 'rotateX(90deg)', filter: 'brightness(1.35) drop-shadow(0 16px 12px rgba(14, 22, 52, 0.1))' },
		{ ...closed, offset: 0.52, easing: 'ease-out' },
		{ ...standing, transform: 'rotateX(15deg)', filter: 'brightness(1.06) drop-shadow(0 6px 5px rgba(14, 22, 52, 0.34))', offset: 0.74, easing: 'ease-in' },
		closed,
	], AT.upright, AT.shut - AT.upright, 'cubic-bezier(0.3, 0.2, 0.7, 1)', 'backwards' );

	// 5. The wax seal is pressed: it comes from near the eye, spreads as it lands, and the envelope gives under it.
	run( seal, [ { transform: `translateY(${ low - 34 }px) scale(1.9) rotate(-16deg)`, opacity: 0 }, { opacity: 1, offset: 0.45 }, { transform: `translateY(${ low }px) scale(0.96) rotate(-2deg)`, opacity: 1 } ], AT.seal, AT.pressed - AT.seal, 'cubic-bezier(0.5, 0, 0.9, 0.4)', 'backwards' );
	run( seal, [ { transform: `translateY(${ low }px) scale(1.18, 1.08)` }, { transform: `translateY(${ low }px) scale(0.96, 0.98)`, offset: 0.5 }, { transform: `translateY(${ low }px)` } ], AT.pressed, AT.lift - AT.pressed, 'ease-out' );
	run( stage, [ { transform: 'none' }, { transform: 'translateY(3px) scale(0.968)', offset: 0.25 }, { transform: 'translateY(-1px) scale(1.006)', offset: 0.65 }, { transform: 'none' } ], AT.pressed - 15, 320, 'ease-out' );

	// 6. Sealed, it is lifted to its place, and the words arrive beside it.
	keep( back, standing, AT.risen, AT.lift );
	keep( pocket, standing, AT.risen, AT.lift );
	keep( flapOpen, standing, AT.risen, AT.upright );
	keep( flap, standing, AT.shut, AT.lift );
	keep( ground, standing, 0, AT.lift );
	for ( const layer of [ back, pocket, flap, seal, ground ] ) {
		run( layer, [ standing, { translate: '0 0px' } ], AT.lift, 480, OUT );
	}
	run( ground, [ { opacity: 0, scale: '0.7 1' }, { opacity: 0, scale: '0.7 1', offset: 0.12 }, { opacity: 0.5, scale: '0.9 1', offset: 0.2 }, { opacity: 0.9, scale: '1 1', offset: 0.75 }, { opacity: 1, scale: '0.94 0.9' } ], 60, 3040, 'ease-out', 'backwards' );
	run( stage, [ { rotate: '0deg' }, { rotate: `${ 2.5 * m.lean }deg`, offset: 0.45 }, { rotate: '0deg' } ], AT.lift, 620, 'ease-in-out' );
	if ( m.stacked ) {
		// The message takes the whole panel: the words above leave just before the envelope is lifted into their place.
		run( part( 'words' ), [ { visibility: 'visible', opacity: 1 }, { visibility: 'visible', opacity: 1, offset: 0.94, easing: 'ease-in' }, { visibility: 'visible', opacity: 0 } ], 0, AT.lift );
	}
	const words = [ { opacity: 0, translate: '0 14px' }, { opacity: 1, translate: '0 0px' } ];
	const later = m.stacked ? 200 : 0;
	run( part( 'done-title' ), words, 2560 + later, 450, OUT, 'backwards' );
	run( part( 'done-text' ), words, 2650 + later, 450, OUT, 'backwards' );

	const width = section.offsetWidth;
	const resized = new ResizeObserver( () => section.offsetWidth !== width && stop() );
	const hidden = () => document.hidden && stop();
	function stop() {
		resized.disconnect();
		document.removeEventListener( 'visibilitychange', hidden );
		running.forEach( ( animation ) => animation.cancel() );
	}
	resized.observe( section );
	document.addEventListener( 'visibilitychange', hidden );
	Promise.allSettled( running.map( ( animation ) => animation.finished ) ).then( stop );
}
