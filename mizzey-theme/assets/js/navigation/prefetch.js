/**
 * Prefetch (README.md, "Prefetch and the memory cache"), loaded by the router once the page has loaded and the
 * browser is idle, with the memory cache it fills.
 *
 * - Intent: a pointer resting on a link that changes in place for config.prefetch.hover ms, a touch, or a press
 *   (pointerdown, which also asks for it at once; the click still decides whether the page changes).
 * - Idle: the links of config.prefetch.idle in view, one at a time when the browser is idle, up to
 *   config.prefetch.bytes of pages for each page shown; only on a fast connection.
 * - At most config.prefetch.concurrent requests at once (a press is not held back); none with Save-Data or on a 2g
 *   connection; never a link that loads in full, one under a path of config.prefetch.exclude (a private page that
 *   changes in place), the page shown, or one already kept.
 * - Speculation rules (config.speculation): the links on the page that load in full, have no query, are not to the page
 *   shown and are not in config.speculation.exclude are prefetched by the browser itself, with config.speculation.eagerness.
 */

import { config, router } from 'in-place-navigation';
import { has, keep, ready, take } from 'in-place-navigation/cache';

const rules = config.prefetch || {};
const net = navigator.connection || {};
const slow = () => net.saveData || /2g/.test( net.effectiveType || '' );
const left = ( href ) => ( rules.exclude || [] ).some( ( path ) => new URL( href ).pathname.startsWith( path ) );
let running = 0;
let spent = 0;

Object.assign( router, { keep, take, ready } );

/** Ask for a page ahead, unless it is kept already, shown, or loads in full. now: a press, not held back. */
function prefetch( link, now ) {
	const href = link.href.split( '#' )[ 0 ];
	if ( slow() || ! router.inPlace( link ) || left( href ) || new URL( href ).pathname + new URL( href ).search === router.shown() || ( ! now && running >= ( rules.concurrent || 2 ) ) ) {
		return null;
	}
	if ( has( href ) ) {
		return null;
	}
	running++;
	const page = router.load( href, undefined, true ).finally( () => running-- );
	keep( href, page );
	return page;
}

const linkOf = ( event ) => event.target.closest?.( 'a[href]' );
let resting = 0;
document.addEventListener( 'pointerover', ( event ) => {
	const link = linkOf( event );
	clearTimeout( resting );
	link && 'mouse' === event.pointerType && ( resting = setTimeout( () => prefetch( link ), rules.hover || 65 ) );
} );
document.addEventListener( 'pointerout', () => clearTimeout( resting ) );
[ 'touchstart', 'pointerdown' ].forEach( ( name ) => document.addEventListener( name, ( event ) => linkOf( event ) && ! event.button && prefetch( linkOf( event ), true ), { passive: true } ) );

/** The links of config.prefetch.idle that come into view, prefetched one by one while the browser is idle. */
const waiting = [];
let busy = false;
const idle = () => {
	busy = waiting.length > 0;
	busy && ( self.requestIdleCallback || ( ( fn ) => setTimeout( fn, 1000 ) ) )( async () => {
		const link = waiting.shift();
		if ( link?.isConnected && spent < ( rules.bytes || 0 ) && ! /[23]g/.test( net.effectiveType || '' ) ) {
			spent += ( ( await prefetch( link )?.catch( () => null ) )?.text || '' ).length;
		}
		idle();
	}, { timeout: 2000 } );
};
const seen = new IntersectionObserver( ( entries ) => entries.forEach( ( entry ) => {
	if ( entry.isIntersecting ) {
		seen.unobserve( entry.target );
		waiting.push( entry.target );
		busy || idle();
	}
} ) );

/** Speculation rules for the links on the page that load in full. */
function speculate() {
	const set = config.speculation;
	document.getElementById( 'navigation-speculation' )?.remove();
	if ( ! set || ! HTMLScriptElement.supports?.( 'speculationrules' ) ) {
		return;
	}
	const urls = [ ...new Set( [ ...document.links ].filter( ( link ) => {
		const url = new URL( link.href );
		return url.origin === location.origin && ! url.search && url.pathname !== router.shown() && ! link.hasAttribute( 'download' ) && ! router.inPlace( link ) && ! ( set.exclude || [] ).some( ( path ) => url.pathname.startsWith( path ) );
	} ).map( ( link ) => link.href.split( '#' )[ 0 ] ) ) ];
	urls.length && document.head.append( Object.assign( document.createElement( 'script' ), { type: 'speculationrules', id: 'navigation-speculation', textContent: JSON.stringify( { prefetch: [ { source: 'list', urls, eagerness: set.eagerness || 'moderate' } ] } ) } ) );
}

/** On each page shown: its links watched, its byte budget restarted, its rules written. */
function start() {
	spent = 0;
	waiting.length = 0;
	seen.disconnect();
	rules.idle && document.querySelectorAll( rules.idle ).forEach( ( link ) => seen.observe( link ) );
	speculate();
}
document.addEventListener( 'navigation:ready', start );
start();
