/**
 * In-place navigation, the public entry (README.md). Loaded on every front-end page, router or not: it reads the
 * configuration the server prints, takes the page scripts that registered before it (window.inPlaceNavigation, an
 * array of functions until then), mounts them on the page as loaded, and says the page is ready.
 */

import { register, mountAll } from 'in-place-navigation/lifecycle';
import { emit } from 'in-place-navigation/events';

const data = document.getElementById( 'wp-script-module-data-in-place-navigation' );

/** The configuration (README.md, "Configuration"). */
export const config = data ? JSON.parse( data.textContent ) : {};

/** A configured value: a CSS custom property (--name) as the page computes it, otherwise the value as given. */
export const read = ( value ) => ( /^--/.test( value ) ? getComputedStyle( document.documentElement ).getPropertyValue( value ).trim() : value );

/** What the router and the prefetch module fill in where they run (go, inPlace, load, take, keep). */
export const router = {};

/** The public interface. */
export const navigation = {
	register,
	go: ( url, options ) => ( router.go ? router.go( new URL( url, location.href ).href, options ) : location.assign( url ) ),
	/** A page script's own Back stops a page on its way in full; true where it may not, and the page then loads (README.md). */
	halt: () => router.halt?.(),
	config,
};

const waiting = window.inPlaceNavigation;
window.inPlaceNavigation = { ...navigation, push: ( add ) => add( navigation ) };
mountAll( document.body, { url: location.href, first: true } );
[].concat( waiting || [] ).forEach( window.inPlaceNavigation.push );
emit( 'ready', { root: document.body, url: location.href, title: document.title } );
