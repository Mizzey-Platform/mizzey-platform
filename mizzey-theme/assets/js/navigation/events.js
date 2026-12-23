/**
 * The layer's named events (README.md, "Events"): a CustomEvent on document named `navigation:<name>`, its detail an
 * object. before-leave { root, url }, fading { url }, swapped { root, url },
 * ready { root, url, title }, failed { url, reason }.
 */

export const emit = ( name, detail ) => document.dispatchEvent( new CustomEvent( 'navigation:' + name, { detail } ) );
