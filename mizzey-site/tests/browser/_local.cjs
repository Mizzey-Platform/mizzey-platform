/**
 * The local test site a browser script drives, taken from a page address in the scenario's plan: its origin (with the
 * port, where it has one), its host name (a cookie's domain carries no port) and the requests that leave it. Only the
 * two local test sites, by exact host name; the script ends on any other.
 */

const HOSTS = [ 'mizzey.local', 'mizzey2.localhost' ];

function localSite( address ) {
	const url = new URL( address );
	if ( ! HOSTS.includes( url.hostname ) ) {
		throw new Error( 'Not a local test site: ' + url.hostname );
	}
	const host = url.host.replace( /\./g, '\\.' );
	return { origin: url.origin, hostname: url.hostname, outside: new RegExp( `^https?://(?!${ host }/)` ) };
}

module.exports = { localSite };
