/**
 * The magnifier over a product's photo (PDP-01; specs/055 and 075), one for the product page and both Quick Looks: a
 * round glass of the full-size picture at twice the photo's size, in place of the cursor. Where it cannot show, the
 * cursor is the same glass, small, with a plus where a press opens the zoom window. view.js loads it for a mouse only.
 */

// The full pictures asked for: true once come. Never a blank disc.
const pics = new Map();

// The stylesheet beside this file, once for the page, under the same version.
let styles = null;
const styled = () => ( styles = styles || new Promise( ( done ) => {
	const link = document.createElement( 'link' );
	link.rel = 'stylesheet';
	link.href = new URL( 'lens.css' + new URL( import.meta.url ).search, import.meta.url ).href;
	link.onload = done;
	link.onerror = () => ( styles = null );
	document.head.append( link );
} ) );

/** The small glass in the theme's colours, its hot spot in the middle of the glass, the handle to the inline end. */
function cursor( stage, rtl, press ) {
	const css = getComputedStyle( stage );
	const [ ink, tip, glass ] = [ 'primary', 'accent', 'surface' ].map( ( role ) => css.getPropertyValue( `--mizzey-color-role-${ role }` ).trim() );
	const stroke = ( color, width, d ) => `<path d="${ d }" fill="none" stroke="${ color }" stroke-width="${ width }" stroke-linecap="round"/>`;
	const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 32 32"><g${ rtl ? ' transform="matrix(-1 0 0 1 32 0)"' : '' }>` +
		stroke( glass, 7, 'M21 21l7 7' ) + `<circle cx="13" cy="13" r="10" fill="${ glass }" fill-opacity=".85" stroke="${ glass }" stroke-width="5"/>` +
		stroke( ink, 4, 'M21 21l7 7' ) + stroke( tip, 4, 'M26.5 26.5l1.5 1.5' ) + `<circle cx="13" cy="13" r="10" fill="none" stroke="${ ink }" stroke-width="2.5"/>` +
		( press ? stroke( ink, 2, 'M13 9v8M9 13h8' ) : '' ) + '</g></svg>';
	return `url("data:image/svg+xml,${ encodeURIComponent( svg ) }") ${ rtl ? 19 : 13 } 13, ${ press ? 'zoom-in' : 'default' }`;
}

/** One gallery's magnifier, until its signal stops it. `at`: the mouse's last move over the stage. */
export function lens( stage, signal, at ) {
	const row = stage.querySelector( '.mizzey-gallery__slides' );
	if ( ! row || signal.aborted ) {
		return;
	}
	const rtl = 'rtl' === getComputedStyle( stage ).direction;
	const small = cursor( stage, rtl, !! stage.querySelector( '.mizzey-gallery__zoom' ) );
	const box = document.createElement( 'span' );
	box.className = 'mizzey-lens';
	box.setAttribute( 'aria-hidden', 'true' );
	box.innerHTML = '<span class="mizzey-lens__handle"></span><span class="mizzey-lens__glass"></span>';
	const glass = box.lastChild;
	let ready = false;

	/** Places the glass over the mouse, or takes it away: after every move, and after anything that changes what is under it. */
	const refresh = () => {
		if ( ! ready || signal.aborted ) {
			return;
		}
		const slide = row.querySelector( '.is-current:not([data-failed])' );
		const img = slide?.querySelector( '.mizzey-gallery__image' );
		const r = img?.getBoundingClientRect();
		const { clientX: x, clientY: y } = at || {};
		// What is on top at the mouse is asked, so a control, a header or a window over the photo hides the glass.
		const over = at && r && x >= r.left && x <= r.right && y >= r.top && y <= r.bottom && row.contains( document.elementFromPoint( x, y ) );
		const full = over && ( slide.dataset.full || img.currentSrc );
		if ( full && ! pics.has( full ) ) {
			const pic = new Image();
			pics.set( full, false );
			pic.onload = () => {
				pics.set( full, true );
				document.dispatchEvent( new Event( 'mizzey-lens' ) );
			};
			pic.src = full;
		}
		const on = !! full && pics.get( full );
		if ( on ) {
			const s = stage.getBoundingClientRect();
			const half = box.offsetWidth / 2;
			box.style.translate = `${ rtl ? x - s.right + half : x - s.left - half }px ${ y - s.top - half }px`;
			Object.assign( glass.style, {
				backgroundImage: `url("${ full.replace( /"/g, '%22' ) }")`,
				backgroundSize: `${ r.width * 2 }px ${ r.height * 2 }px`,
				backgroundPosition: `${ half - ( x - r.left ) * 2 }px ${ half - ( y - r.top ) * 2 }px`,
			} );
		}
		box.classList.toggle( 'is-on', on );
		row.style.cursor = on ? 'none' : img ? small : '';
	};

	const passive = { signal, passive: true };
	stage.addEventListener( 'pointermove', ( event ) => {
		at = 'mouse' === event.pointerType ? event : null;
		refresh();
	}, passive );
	stage.addEventListener( 'pointerleave', () => {
		at = null;
		refresh();
	}, passive );
	// Under a mouse at rest: a scroll, a window opened or closed, a photo's picture come.
	document.addEventListener( 'scroll', refresh, { ...passive, capture: true } );
	document.addEventListener( 'focusin', refresh, passive );
	document.addEventListener( 'close', refresh, { ...passive, capture: true } );
	document.addEventListener( 'mizzey-lens', refresh, passive );
	row.addEventListener( 'load', refresh, { ...passive, capture: true } );
	// And another photo shown, or the shown one failed.
	const watch = new MutationObserver( refresh );
	watch.observe( row, { subtree: true, attributeFilter: [ 'class', 'data-failed' ] } );
	signal.addEventListener( 'abort', () => {
		watch.disconnect();
		box.remove();
		row.style.cursor = '';
	} );
	styled().then( () => {
		if ( ! signal.aborted ) {
			// Right after the photos, so every control of the stage stays above it; laid out once, so its first coming eases too.
			row.after( box );
			ready = box.offsetWidth > 0;
			refresh();
		}
	} );
}
