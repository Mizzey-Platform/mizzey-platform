/**
 * The end of a browser script that a scenario runs: print what the scenario reads, then end the process. After a step
 * that failed, a browser or server still open would keep the script, and the scenario waiting for it, for ever. The
 * process ends in the write's callback, so nothing printed is cut. Only the first end counts.
 */

const util = require( 'node:util' );

let ending = false;

function end( stream, text, code ) {
	if ( ending ) {
		return;
	}
	ending = true;
	stream.write( `${ text }\n`, () => process.exit( code ) );
}

/** Prints a line of text and ends. */
const say = ( text, code = 0 ) => end( process.stdout, text, code );

/** Prints one JSON line and ends. */
const answer = ( value, code = 0 ) => say( JSON.stringify( value ), code );

/** Prints an error as console.error does and ends with exit code 1. */
const fail = ( error ) => end( process.stderr, util.format( error ), 1 );

module.exports = { say, answer, fail };
