/**
 * The loading look (README.md, "The loading look"): the one renderer the router calls, start( href, link, action )
 * when a request starts and done() when the change ends, so the look can change here without touching the router.
 *
 * - A change from memory (prefetched, cached) shows nothing but the tapped link's pressed state, however long its swap.
 * - Any other change still loading after config.wait ms (FR-014: 300), one timer for both: config.progress.class on the
 *   html element (the theme draws its line) and the skeletons. An answer inside the wait shows neither. A change that
 *   takes over from one whose loading state shows keeps it, with the look of the page now asked for.
 * - An action (filters, sort, paging) keeps its page: the line, and navigation:waiting { url } for the page's own
 *   skeletons. A change of page: the line, and the region gets a skeleton of the page it goes to, built by swap.js
 *   (skeleton), which loads after the page or as the change starts, so the shapes are not in the first load.
 * - The stylesheet config.progress.style is linked on idle or before the first change starts its request. The line, the
 *   label and navigation:waiting do not wait for it; the skeleton does, which without it would push the page about. If it
 *   fails to load, no skeleton is drawn.
 * - The new page is in (navigation:swapped): a wait that has not shown by then never does, however long the page's own
 *   scripts take. Drawn over the page it would hide it again, and its heading from the focus. The same from the moment
 *   the page left starts to fade (navigation:fading): built in it, the skeleton would fade with it and then show again.
 * - done(): the skeleton, aria-busy and the busy class go; the line takes `<class>-done` until the stylesheet's fade
 *   (config.progress.fade, CSS custom properties or milliseconds, added up) is over.
 */

import { config, read, router } from 'in-place-navigation';
import { emit } from 'in-place-navigation/events';
import { say, skeleton } from 'in-place-navigation/swap';

const html = document.documentElement;
const look = config.progress || {};
const name = look.class;
const ms = ( value ) => parseFloat( read( value ) ) || 0;
let fading = 0;
let waiting = 0;
let active = 0;
/** The skeleton that waits for its stylesheet. */
let held = null;

// The skeleton's stylesheet, linked before the first change starts its 300 ms wait. Whether it is here is told by its
// load alone: Chromium gives a link that failed a sheet too.
let sheet = look.style && document.getElementById( name + '-style' );
if ( look.style && ! sheet ) {
	sheet = Object.assign( document.createElement( 'link' ), { id: name + '-style', rel: 'stylesheet', href: look.style } );
	document.head.append( sheet );
}
let styled = ! sheet || !! sheet.sheet;
styled || sheet.addEventListener( 'load', () => {
	styled = true;
	held?.();
	held = null;
}, { once: true } );

/** The wait is over with nothing (more) to show. */
const drop = () => {
	clearTimeout( waiting );
	held = null;
};
[ 'fading', 'swapped' ].forEach( ( at ) => document.addEventListener( 'navigation:' + at, drop ) );

export const progress = {
	start( href = location.href, link = null, action = false ) {
		clearTimeout( fading );
		drop();
		const showing = html.classList.contains( name ) && ! html.classList.contains( name + '-done' );
		active++;
		// A page here in memory shows at once: nothing but the press, whatever the swap takes.
		if ( ! action && router.ready?.( href ) ) {
			skeleton();
			return;
		}
		const mine = active;
		const show = () => {
			html.classList.remove( name + '-done' );
			html.classList.add( name );
			const draw = () => skeleton( ! action && href, link );
			styled ? draw() : ( held = draw );
			action ? emit( 'waiting', { url: href } ) : say();
		};
		showing ? show() : ( waiting = setTimeout( () => mine === active && show(), ms( config.wait ) ) );
	},
	done() {
		clearTimeout( fading );
		drop();
		active++;
		skeleton();
		if ( html.classList.contains( name ) ) {
			html.classList.add( name + '-done' );
			fading = setTimeout( () => html.classList.remove( name, name + '-done' ), ( look.fade || [] ).reduce( ( sum, value ) => sum + ms( value ), 0 ) );
		}
	},
};
