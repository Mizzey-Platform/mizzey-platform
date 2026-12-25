/** Database-free regressions for spec 071's request and history boundary. */
const { test } = require( 'node:test' );
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const vm = require( 'node:vm' );
const directory = path.resolve( __dirname, '../../../mizzey-theme/assets/js/navigation' );
const pause = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );

// The runtime's own calls the swap uses, doing nothing.
const runtime = Object.fromEntries( [ 'render', 'getRegionRootFragment', 'toVdom', 'batch', 'populateServerData', 'parseServerData' ].map( ( name ) => [ name, () => ( {} ) ] ) );
async function fixture( options = {} ) {
	const listeners = {};
	const timers = new Set();
	const classes = new Set();
	const main = {};
	const location = new URL( 'https://store.test/product/' );
	const assigned = [];
	location.assign = ( href ) => assigned.push( href );
	const reloads = [];
	const stops = [];
	location.reload = () => { assigned.push( location.href ); reloads.push( location.href ); };
	class Anchor {
		constructor() {
			this.classes = new Set();
			this.classList = { add: ( ...names ) => names.forEach( ( n ) => this.classes.add( n ) ), remove: ( ...names ) => names.forEach( ( n ) => this.classes.delete( n ) ), contains: ( n ) => this.classes.has( n ) };
			this.style = { setProperty() {} };
		}
		get pathname() { return new URL( this.href ).pathname; }
		get search() { return new URL( this.href ).search; }
		get hash() { return new URL( this.href ).hash; }
		closest() { return null; }
		getAttribute() { return null; }
		hasAttribute() { return false; }
	}
	const observers = [];
	// Only the state of a change is observed (going.js): its records arrive together in one microtask, as in a browser.
	let told = false;
	const report = () => { told = false; observers.forEach( ( tell ) => tell() ); };
	const dataset = new Proxy( {}, { set( values, name, value ) { values[ name ] = value; told || queueMicrotask( report ); told = true; return true; } } );
	const html = { dataset, classList: { add: ( ...names ) => names.forEach( ( n ) => classes.add( n ) ), remove: ( ...names ) => names.forEach( ( n ) => classes.delete( n ) ), contains: ( n ) => classes.has( n ) } };
	const off = ( name, callback ) => { listeners[ name ] = ( listeners[ name ] || [] ).filter( ( one ) => one !== callback ); };
	const on = ( name, callback, { signal } = {} ) => { ( listeners[ name ] ||= [] ).push( callback ); signal?.addEventListener( 'abort', () => off( name, callback ) ); };
	const history = {
		state: options.state || { navigationKey: 'product', wpInteractivityId: 'session' },
		replaceState( state ) { this.state = state; },
		pushState( state, unused, href ) { this.state = state; location.href = href; },
	};
	const config = { timeout: 30, wait: 10, region: 'main', fullLoad: {}, progress: { class: 'loading' }, ...options.config };
	const router = {};
	const commits = [];
	const asked = [];
	const progress = { start() {}, done() {} };
	const api = { sessionId: 'session', ...runtime };
	const sandbox = {
		URL, AbortController, HTMLAnchorElement: Anchor, location, history, scrollY: options.scroll || 0,
		document: { documentElement: html, readyState: 'loading', querySelector: ( selector ) => selector === 'main' ? main : null, querySelectorAll: () => [], createElement: () => new Anchor(), head: { append() {} }, addEventListener: on, dispatchEvent: () => true, getElementById: () => null },
		addEventListener: on, stop() { stops.push( location.href ); }, scrollTo( x, y ) { sandbox.scrollY = y; },
		removeEventListener: off, navigation: { addEventListener: on },
		// No overlay holds an entry unless a test says so: the leave event is not cancelled.
		CustomEvent: class { constructor( type, init ) { Object.assign( this, { type }, init ); } },
		setTimeout( callback, ms ) { const id = setTimeout( () => { timers.delete( id ); callback(); }, ms ); timers.add( id ); return id; },
		clearTimeout( id ) { clearTimeout( id ); timers.delete( id ); },
		requestAnimationFrame: ( callback ) => sandbox.setTimeout( callback, 0 ),
		performance: { getEntriesByType: () => [], now: () => Date.now() },
		MutationObserver: class { constructor( tell ) { this.tell = tell; } observe() { observers.push( this.tell ); } },
		navigator: { vendor: '', ...options.navigator }, IntersectionObserver: class { observe() {} unobserve() {} disconnect() {} },
		fetch: options.fetch || ( () => new Promise( () => {} ) ),
	};
	sandbox.self = sandbox.window = sandbox;
	const context = vm.createContext( sandbox );
	let now = 1000;
	if ( options.clock ) { sandbox.Date = class extends Date { static now() { return now; } }; }
	const modules = new Map();
	const synthetic = ( id, exports ) => {
		const module = new vm.SyntheticModule( Object.keys( exports ), function () { Object.entries( exports ).forEach( ( [ key, value ] ) => this.setExport( key, value ) ); }, { context } );
		modules.set( id, module );
	};
	synthetic( 'in-place-navigation', { config, router, read: ( value ) => value } );
	synthetic( '@wordpress/interactivity', { privateApis: () => api } );
	// Heard by whoever listens (going.js), as in a browser.
	synthetic( 'in-place-navigation/events', { emit: ( name, detail ) => ( listeners[ 'navigation:' + name ] || [] ).forEach( ( callback ) => callback( { detail } ) ) } );
	if ( ! options.realProgress ) { synthetic( 'in-place-navigation/progress', { progress } ); }
	synthetic( 'in-place-navigation/swap', {
		skeleton() {}, say() {},
		// real: the exports of swap.js itself (swapModule), for what it decides from an answer's status.
		parse: ( got, href ) => ( options.real ? options.real.parse( got, href ) : { doc: got, url: new URL( href ) } ),
		async show( doc, url, scroll, silent, controls ) {
			if ( options.real && controls.refresh ) { return options.real.show( doc, url, scroll, silent, controls ); }
			await options.beforeCommit?.();
			if ( ! controls.current() ) { return null; }
			controls.commit(); commits.push( { url: url.href, silent, feedback: controls.feedback, scroll } );
			await options.afterCommit?.();
			return main;
		},
	} );
	async function moduleOf( id ) {
		if ( ! modules.has( id ) ) {
			const filename = path.join( id.startsWith( 'mizzey-theme/' ) ? path.dirname( directory ) : directory, id.split( '/' ).pop() + '.js' );
			modules.set( id, new vm.SourceTextModule( fs.readFileSync( filename, 'utf8' ), {
				context, initializeImportMeta: ( meta ) => { meta.url = 'https://store.test/going.js?ver=1'; }, importModuleDynamically: async ( name ) => {
					asked.push( name );
					if ( options.slowImports ) { await pause( options.slowImports ); }
					if ( options.rejectImports?.includes( name ) ) { throw new TypeError( 'Importing a module script failed.' ); }
					const module = await moduleOf( name ); if ( module.status === 'linked' ) { await module.evaluate(); } return module;
				},
			} ) );
		}
		const module = modules.get( id );
		if ( module.status === 'unlinked' ) { await module.link( moduleOf ); }
		return module;
	}
	const module = await moduleOf( 'in-place-navigation/router' );
	await module.evaluate();
	return {
		router, config, progress, commits, assigned, reloads, stops, asked, history, location, html, sandbox,
		heard: ( name ) => ( listeners[ name ] || [] ).length,
		event: ( name, event = {} ) => ( listeners[ name ] || [] ).forEach( ( callback ) => callback( event ) ),
		anchor: ( href ) => Object.assign( new Anchor(), { href } ),
		advance: ( ms ) => { now += ms; },
		async module( id ) { const module = await moduleOf( id ); if ( module.status === 'linked' ) { await module.evaluate(); } return module.namespace; },
		cleanup: () => timers.forEach( clearTimeout ),
	};
}

test( 'a tapped prefetch that never answers falls back at the configured deadline', async ( t ) => {
	const f = await fixture(); t.after( f.cleanup );
	f.router.take = () => new Promise( () => {} );
	void f.router.go( 'https://store.test/category/' );
	await pause( 70 );
	assert.deepEqual( f.assigned, [ 'https://store.test/category/' ] );
} );

test( 'FR-022 leaving for another page while a change loads: the fetch Safari stops then does not load the old page', async ( t ) => {
	let stop;
	const f = await fixture( { config: { timeout: 60000 } } ); t.after( f.cleanup );
	f.router.take = () => new Promise( ( resolve, reject ) => { stop = reject; } );
	void f.router.go( 'https://store.test/category/' );
	await pause( 10 );
	f.event( 'beforeunload' );
	stop( new TypeError( 'Load failed' ) );
	await pause( 10 );
	assert.deepEqual( [ f.assigned.length, f.commits.length, f.router.busy() ], [ 0, 0, false ], 'left: nothing is loaded over the new page' );
	// Not left, the same failure still loads the page in full; and nothing listens for the leaving between changes, which
	// would keep the page out of a browser's page cache.
	void f.router.go( 'https://store.test/category/' );
	await pause( 10 );
	stop( new TypeError( 'Load failed' ) );
	await pause( 10 );
	assert.deepEqual( f.assigned, [ 'https://store.test/category/' ] );
	let heard = 0;
	f.router.take = () => { heard++; return Promise.resolve( { status: 200 } ); };
	await f.router.go( 'https://store.test/other/' );
	assert.deepEqual( [ heard, f.commits.length, f.heard( 'beforeunload' ) ], [ 1, 1, 0 ] );
} );

test( 'FR-022 a press that leaves nothing (an address of an email, a file) lets the change on its way finish', async ( t ) => {
	const f = await fixture( { config: { timeout: 60000 } } ); t.after( f.cleanup );
	let answer;
	f.router.take = () => new Promise( ( resolve ) => { answer = resolve; } );
	const going = f.router.go( 'https://store.test/category/' );
	await pause( 10 );
	// Chromium says beforeunload for these too, and the page stays.
	f.event( 'beforeunload' );
	answer( { status: 200 } );
	await going;
	assert.deepEqual( f.commits.map( ( one ) => one.url ), [ 'https://store.test/category/' ] );
} );

test( 'FR-025 a move on the page shown never ends its own quiet refresh: what it shows may be from before a sign-out', async ( t ) => {
	const moves = {
		'a link to a part of it': ( f ) => { f.location.href = 'https://store.test/product/#part'; f.history.state = null; f.event( 'popstate', { state: null } ); },
		'Back out of a menu': ( f ) => f.event( 'popstate', { state: { navigationKey: 'product', wpInteractivityId: 'session' } } ),
		'its own link': ( f ) => f.event( 'click', { target: { closest: () => f.anchor( 'https://store.test/product/' ) }, preventDefault() {} } ),
		'an address of an email': ( f ) => f.event( 'beforeunload' ),
	};
	for ( const [ name, move ] of Object.entries( moves ) ) {
		const f = await fixture( { config: { timeout: 60000 } } ); t.after( f.cleanup );
		let answer;
		let asked = 0;
		f.router.take = () => { asked++; return new Promise( ( resolve ) => { answer = resolve; } ); };
		f.event( 'pageshow', { persisted: true } );
		await pause( 10 );
		move( f );
		answer( { status: 200 } );
		await pause( 20 );
		assert.deepEqual( [ asked, f.commits.length, f.router.busy() ], [ 1, 1, false ], name );
	}
} );

test( 'FR-025 a page left while a change or its refresh is in flight asks for itself again when it is shown again', async ( t ) => {
	for ( const refreshing of [ false, true ] ) {
		const f = await fixture( { config: { timeout: 60000 } } ); t.after( f.cleanup );
		const asked = [];
		const answers = [];
		f.router.take = ( href ) => { asked.push( href ); return new Promise( ( resolve ) => answers.push( resolve ) ); };
		if ( refreshing ) { f.event( 'pageshow', { persisted: true } ); } else { void f.router.go( 'https://store.test/category/' ); }
		await pause( 10 );
		// Left by the browser's own buttons, and kept whole.
		f.event( 'beforeunload' );
		f.event( 'pagehide', { persisted: true } );
		f.event( 'pageshow', { persisted: true } );
		await pause( 10 );
		answers.forEach( ( answer ) => answer( { status: 200 } ) );
		await pause( 20 );
		assert.deepEqual( [ asked.length, asked[ 1 ], f.commits.map( ( one ) => one.url ) ], [ 2, 'https://store.test/product/', [ 'https://store.test/product/' ] ], refreshing ? 'its refresh' : 'a change' );
	}
} );

test( 'FR-025 a refresh that cannot be shown loads the page in full, also after a press that left nothing', async ( t ) => {
	const f = await fixture( { config: { timeout: 60000 } } ); t.after( f.cleanup );
	let reloads = 0;
	f.location.reload = () => { reloads++; };
	let answer;
	f.router.take = () => new Promise( ( resolve ) => { answer = resolve; } );
	f.router.keep = () => { throw new Error( 'an answer for another page' ); };
	f.event( 'pageshow', { persisted: true } );
	await pause( 10 );
	f.event( 'beforeunload' ); // an address of an email
	answer( { status: 200 } );
	await pause( 20 );
	assert.equal( reloads, 1 );
} );

test( 'FR-025 a page shown again at one of its parts is asked for too, and stays where it is', async ( t ) => {
	const f = await fixture( { config: { timeout: 60000 } } ); t.after( f.cleanup );
	const asked = [];
	f.router.take = ( href ) => { asked.push( href ); return Promise.resolve( { status: 200 } ); };
	f.location.href = 'https://store.test/product/#part';
	f.event( 'pageshow', { persisted: true } );
	await pause( 20 );
	assert.deepEqual( [ asked, f.commits.length, f.assigned ], [ [ 'https://store.test/product/' ], 1, [] ] );
} );

test( 'Back from a part of the page returns to where the link was pressed, also at once after scrolling and while the page is refreshed', async ( t ) => {
	for ( const refreshing of [ false, true ] ) {
		const f = await fixture( { config: { timeout: 60000 } } ); t.after( f.cleanup );
		f.router.take = () => new Promise( () => {} );
		if ( refreshing ) { f.event( 'pageshow', { persisted: true } ); await pause( 10 ); }
		// Pressed before the scroll is recorded (150 ms after its last event).
		f.sandbox.scrollY = 800;
		f.event( 'scroll' );
		f.event( 'click', { target: { closest: () => f.anchor( 'https://store.test/product/#part' ) }, preventDefault() {} } );
		f.location.href = 'https://store.test/product/#part';
		f.history.state = null;
		f.sandbox.scrollY = 1700;
		f.event( 'popstate', { state: null } );
		f.location.href = 'https://store.test/product/';
		f.history.state = { navigationKey: 'product', wpInteractivityId: 'session' };
		f.event( 'popstate', { state: f.history.state } );
		assert.equal( f.sandbox.scrollY, 800, refreshing ? 'while refreshed' : 'at once' );
	}
} );

test( 'failed idle imports do not surface as script errors', async ( t ) => {
	const f = await fixture( { rejectImports: [ 'in-place-navigation/progress', 'in-place-navigation/swap', 'in-place-navigation/prefetch' ] } ); t.after( f.cleanup );
	f.sandbox.requestIdleCallback = ( callback ) => callback();
	f.event( 'load' );
	await pause( 30 );
	assert.equal( f.assigned.length, 0 );
} );

test( 'the first change asks for its two modules at once, not one after the other', async ( t ) => {
	const f = await fixture( { slowImports: 60, config: { timeout: 1000 } } ); t.after( f.cleanup );
	const began = Date.now();
	let requested;
	f.router.take = () => { requested = Date.now() - began; return new Promise( () => {} ); };
	void f.router.go( 'https://store.test/category/' );
	await pause( 20 );
	assert.deepEqual( f.asked, [ 'in-place-navigation/swap', 'in-place-navigation/progress' ] );
	await pause( 180 );
	assert.ok( requested >= 55 && requested < 115, `the page is asked for after one wait of 60 ms, not two (${ requested } ms)` );
} );

test( 'a change that fails after its address is shown, with a part named, loads the page again instead of scrolling', async ( t ) => {
	const f = await fixture( { config: { timeout: 1000 }, afterCommit() { throw new Error( 'half made' ); } } ); t.after( f.cleanup );
	f.router.take = () => Promise.resolve( { status: 200 } );
	await f.router.go( 'https://store.test/category/#reviews' );
	assert.deepEqual( f.reloads, [ 'https://store.test/category/#reviews' ] );
	f.reloads.length = f.assigned.length = 0;
	await f.router.go( 'https://store.test/cart/' );
	assert.deepEqual( [ f.reloads, f.assigned ], [ [], [ 'https://store.test/cart/' ] ], 'an address without one is loaded as before' );
} );

test( 'without the Interactivity runtime\'s own calls the link that asks loads in full, and no later one is taken', async ( t ) => {
	const partial = ( gone ) => () => Object.fromEntries( Object.entries( runtime ).filter( ( [ name ] ) => name !== gone ) );
	for ( const [ privateApis, reason ] of [ [ () => { throw new Error( 'Forbidden access.' ); }, /Forbidden/ ], ...Object.keys( runtime ).map( ( name ) => [ partial( name ), new RegExp( `no ${ name }` ) ] ) ] ) {
		const f = await fixture(); t.after( f.cleanup );
		const swap = new vm.SourceTextModule( fs.readFileSync( path.join( directory, 'swap.js' ), 'utf8' ), { context: vm.createContext( { document: { querySelector: () => null, body: { className: '' } }, CSS: { supports: () => false }, addEventListener() {} } ) } );
		const given = { '@wordpress/interactivity': { privateApis }, 'in-place-navigation': { config: f.config, read: ( n ) => n, router: f.router }, 'in-place-navigation/lifecycle': { mountAll() {}, unmountAll() {} }, 'in-place-navigation/events': { emit() {} } };
		await swap.link( ( id ) => new vm.SyntheticModule( Object.keys( given[ id ] ), function () { Object.entries( given[ id ] ).forEach( ( [ key, value ] ) => this.setExport( key, value ) ); }, { context: swap.context } ) );
		assert.equal( f.router.inPlace( f.anchor( 'https://store.test/category/' ) ), true );
		await assert.rejects( swap.evaluate(), reason );
		assert.equal( f.router.inPlace( f.anchor( 'https://store.test/category/' ) ), false );
	}
} );

test( 'a module rejected during an action delay falls back without an unhandled rejection', async ( t ) => {
	const f = await fixture( { rejectImports: [ 'in-place-navigation/swap' ], config: { timeout: 500 } } ); t.after( f.cleanup );
	await f.router.go( 'https://store.test/category/', { delay: 30 } );
	assert.deepEqual( f.assigned, [ 'https://store.test/category/' ] );
} );

test( 'returning to the shown entry cancels Back before its late answer can commit', async ( t ) => {
	const f = await fixture( { config: { timeout: 500 } } ); t.after( f.cleanup );
	let answer;
	f.router.take = () => new Promise( ( resolve ) => { answer = resolve; } );
	f.location.href = 'https://store.test/category/';
	f.event( 'popstate', { state: { navigationKey: 'category' } } );
	await pause( 5 );
	f.location.href = 'https://store.test/product/';
	f.event( 'popstate', { state: { navigationKey: 'product' } } );
	answer( { status: 200 } );
	await pause( 20 );
	assert.equal( f.commits.length, 0 );
	assert.equal( f.html.dataset.navigationState, 'ready' );
} );

test( 'an overlay stepping back to the shown entry, whose address the page itself changed, asks for nothing', async ( t ) => {
	const f = await fixture( { config: { timeout: 500 } } ); t.after( f.cleanup );
	const asked = [];
	f.router.take = ( href ) => { asked.push( href ); return Promise.resolve( { status: 200 } ); };
	// A product's option chosen: the page writes it into its own entry's address, keeping the entry's state.
	f.location.href = 'https://store.test/product/?attribute_flavour=Vanilla';
	// A menu opened and closed: its entry is taken back, and the browser lands on the page's own entry.
	f.event( 'popstate', { state: { navigationKey: 'product', wpInteractivityId: 'session' } } );
	await pause( 20 );
	assert.deepEqual( [ asked, f.commits.length ], [ [], 0 ], 'the page on screen is not loaded again' );
	// And it is the page shown now: a link to that address is not asked for either.
	f.event( 'click', { target: { closest: () => f.anchor( 'https://store.test/product/?attribute_flavour=Vanilla' ) }, preventDefault() {} } );
	await pause( 20 );
	assert.deepEqual( [ asked, f.commits.length ], [ [], 0 ] );
} );

test( 'a link to a part of the page shown stays where the browser put it, and Back returns to where it was pressed', async ( t ) => {
	const f = await fixture( { config: { timeout: 500 } } ); t.after( f.cleanup );
	const asked = [];
	f.router.take = ( href ) => { asked.push( href ); return Promise.resolve( { status: 200 } ); };
	f.sandbox.scrollY = 120;
	f.event( 'scroll' );
	await pause( 200 );
	// WebKit scrolls to the part first and sends popstate after it, for an entry of its own with no state.
	f.location.href = 'https://store.test/product/#part';
	f.history.state = null;
	f.sandbox.scrollY = 900;
	f.event( 'popstate', { state: null } );
	assert.equal( f.sandbox.scrollY, 900, 'the part stays under the header' );
	const part = f.history.state.navigationKey;
	assert.ok( part && part !== 'product', 'the entry has its own key' );
	f.location.href = 'https://store.test/product/';
	f.history.state = { navigationKey: 'product', wpInteractivityId: 'session' };
	f.event( 'popstate', { state: f.history.state } );
	assert.equal( f.sandbox.scrollY, 120, 'Back' );
	f.location.href = 'https://store.test/product/#part';
	f.history.state = { navigationKey: part };
	f.event( 'popstate', { state: f.history.state } );
	assert.equal( f.sandbox.scrollY, 900, 'Forward' );
	await pause( 20 );
	assert.deepEqual( asked, [], 'nothing is asked for' );
} );

test( 'tapping the shown page cancels a pending different page', async ( t ) => {
	const f = await fixture( { config: { timeout: 500 } } ); t.after( f.cleanup );
	let answer;
	f.router.take = () => new Promise( ( resolve ) => { answer = resolve; } );
	const pending = f.router.go( 'https://store.test/category/' );
	await pause( 5 );
	const link = f.anchor( f.location.href );
	f.event( 'click', { target: { closest: () => link }, preventDefault() {} } );
	answer( { status: 200 } );
	await pending;
	assert.equal( f.commits.length, 0 );
} );

test( 'a link inside an open overlay lets the overlay take its history entry back before the page is pushed', async ( t ) => {
	const f = await fixture( { config: { timeout: 500 } } ); t.after( f.cleanup );
	f.router.take = () => Promise.resolve( { status: 200 } );
	const asked = [];
	f.sandbox.CustomEvent = class { constructor( type, init ) { Object.assign( this, { type }, init ); } };
	f.sandbox.document.dispatchEvent = ( event ) => { asked.push( event ); return false; };
	const link = Object.assign( f.anchor( 'https://store.test/category/' ), { closest: ( q ) => ( q === 'dialog[open]' ? {} : null ) } );
	f.event( 'click', { target: { closest: () => link }, preventDefault() {} } );
	await pause( 20 );
	assert.deepEqual( [ asked.length, asked[ 0 ]?.type, asked[ 0 ]?.cancelable, f.commits.length ], [ 1, 'mizzey-leave', true, 0 ] );
	await asked[ 0 ].detail.go();
	assert.deepEqual( f.commits.map( ( c ) => c.url ), [ 'https://store.test/category/' ] );
} );

test( 'a link outside any dialog also asks first: an overlay holding an entry (a sheet with no dialog) takes it back before the page is pushed', async ( t ) => {
	const f = await fixture( { config: { timeout: 500 } } ); t.after( f.cleanup );
	f.router.take = () => Promise.resolve( { status: 200 } );
	const asked = [];
	f.sandbox.CustomEvent = class { constructor( type, init ) { Object.assign( this, { type }, init ); } };
	f.sandbox.document.dispatchEvent = ( event ) => { asked.push( event ); return false; };
	const link = f.anchor( 'https://store.test/category/' );
	f.event( 'click', { target: { closest: () => link }, preventDefault() {} } );
	await pause( 20 );
	assert.deepEqual( [ asked.length, asked[ 0 ]?.type, f.commits.length ], [ 1, 'mizzey-leave', 0 ] );
	await asked[ 0 ].detail.go();
	assert.deepEqual( f.commits.map( ( c ) => c.url ), [ 'https://store.test/category/' ] );
} );

test( 'a link to the page shown, inside an open overlay, still lets the overlay close and take its entry back', async ( t ) => {
	const f = await fixture( { config: { timeout: 500 } } ); t.after( f.cleanup );
	f.router.take = () => Promise.resolve( { status: 200 } );
	const asked = [];
	f.sandbox.CustomEvent = class { constructor( type, init ) { Object.assign( this, { type }, init ); } };
	f.sandbox.document.dispatchEvent = ( event ) => { asked.push( event ); return false; };
	const link = Object.assign( f.anchor( f.location.href ), { closest: ( q ) => ( q === 'dialog[open]' ? {} : null ) } );
	f.event( 'click', { target: { closest: () => link }, preventDefault() {} } );
	await pause( 20 );
	assert.deepEqual( [ asked.length, asked[ 0 ]?.type, f.commits.length ], [ 1, 'mizzey-leave', 0 ] );
	asked[ 0 ].detail.go();
	await pause( 20 );
	assert.equal( f.commits.length, 0, 'the page shown is not asked for again' );
} );

test( 'a link inside an overlay with no history entry of its own changes the page at once', async ( t ) => {
	const f = await fixture( { config: { timeout: 500 } } ); t.after( f.cleanup );
	f.router.take = () => Promise.resolve( { status: 200 } );
	f.sandbox.CustomEvent = class { constructor( type, init ) { Object.assign( this, { type }, init ); } };
	f.sandbox.document.dispatchEvent = () => true;
	const link = Object.assign( f.anchor( 'https://store.test/category/' ), { closest: ( q ) => ( q === 'dialog[open]' ? {} : null ) } );
	f.event( 'click', { target: { closest: () => link }, preventDefault() {} } );
	await pause( 20 );
	assert.deepEqual( f.commits.map( ( c ) => c.url ), [ 'https://store.test/category/' ] );
} );

test( 'history drops action feedback and can take a filtered listing from memory', async ( t ) => {
	const f = await fixture( { config: { timeout: 500 } } ); t.after( f.cleanup );
	let taken = 0;
	f.router.take = () => { taken++; return Promise.resolve( { status: 200 } ); };
	f.location.href = 'https://store.test/category/?brands=acme';
	f.event( 'popstate', { state: { navigationKey: 'filtered', navigationFeedback: { focus: 'input' } } } );
	await pause( 20 );
	assert.equal( taken, 1 );
	assert.equal( f.commits[ 0 ].silent, false );
	assert.equal( f.commits[ 0 ].feedback, null );
} );

test( 'a quiet refresh does not take over a pending change', async ( t ) => {
	const f = await fixture( { config: { timeout: 500 } } ); t.after( f.cleanup );
	let answer;
	f.router.take = () => new Promise( ( resolve ) => { answer = resolve; } );
	const pending = f.router.go( 'https://store.test/category/' );
	await pause( 5 );
	await f.router.go( f.location.href, { quiet: true, push: false, given: { status: 200 } } );
	answer( { status: 200 } );
	await pending;
	assert.deepEqual( f.commits.map( ( c ) => c.url ), [ 'https://store.test/category/' ] );
} );

test( 'a quiet refresh that fails reloads the page, but never one typed in', async ( t ) => {
	for ( const typed of [ false, true ] ) {
		const f = await fixture( { config: { timeout: 500 } } ); t.after( f.cleanup );
		f.router.typed = typed;
		await f.router.go( f.location.href, { quiet: true, push: false, given: Promise.reject( new Error( 'offline' ) ) } );
		assert.deepEqual( f.assigned, typed ? [] : [ f.location.href ], `typed ${ typed }` );
		// Its full load is on its way, so nothing quiet starts over it; a page kept as it is takes the next link at once.
		assert.equal( f.router.busy(), ! typed );
	}
} );

test( 'a page just loaded again is never loaded again for a copy said to be of another sign-in, so nothing loops', async ( t ) => {
	for ( const [ type, persisted, loads ] of [ [ 'reload', false, 0 ], [ 'back_forward', false, 1 ], [ 'reload', true, 1 ], [ 'navigate', true, 1 ] ] ) {
		const f = await fixture( { config: { timeout: 500 } } ); t.after( f.cleanup );
		f.sandbox.performance.getEntriesByType = () => [ { type } ];
		let asked = 0;
		f.router.take = () => ( asked++, Promise.reject( Object.assign( new Error( 'not in place' ), { state: true } ) ) );
		f.event( 'pageshow', { persisted } );
		await pause( 20 );
		assert.equal( asked, 1, `${ type }, kept ${ persisted }: asked once` );
		assert.equal( f.reloads.length, loads, `${ type }, kept ${ persisted }` );
		assert.equal( f.router.busy(), !! loads, `${ type }, kept ${ persisted }: the next link is taken when the page stays` );
	}
} );

test( 'scroll positions are saved on the history entry before leaving the document', async ( t ) => {
	const f = await fixture( { scroll: 420 } ); t.after( f.cleanup );
	f.event( 'scroll' );
	f.event( 'pagehide' );
	assert.equal( f.history.state.navigationScroll, 420 );
} );

test( 'a page left before its scroll event came still keeps the place', async ( t ) => {
	const f = await fixture( { scroll: 0 } ); t.after( f.cleanup );
	f.sandbox.scrollY = 400;
	f.event( 'pagehide' );
	assert.equal( f.history.state.navigationScroll, 400 );
} );

test( 'a page loaded again stands where it was left at once, before its quiet refresh', async ( t ) => {
	const f = await fixture( { state: { navigationKey: 'product', wpInteractivityId: 'session', navigationScroll: 420 } } ); t.after( f.cleanup );
	assert.equal( f.sandbox.scrollY, 420 );
	f.event( 'pagehide' );
	assert.equal( f.history.state.navigationScroll, 420, 'left again at once, the place is kept' );
} );

test( 'actions show delayed progress even when their address is in memory', async ( t ) => {
	const f = await fixture( { realProgress: true } ); t.after( f.cleanup );
	f.router.ready = () => true;
	const { progress } = await f.module( 'in-place-navigation/progress' );
	progress.start( f.location.href, null, true );
	assert.equal( f.html.classList.contains( 'loading' ), false );
	await pause( 25 );
	assert.equal( f.html.classList.contains( 'loading' ), true );
	progress.done();
} );

test( 'abandoning a request clears its delayed loading look', async ( t ) => {
	const f = await fixture( { realProgress: true, config: { wait: 30, timeout: 500 } } ); t.after( f.cleanup );
	f.router.take = () => new Promise( () => {} );
	const pending = f.router.go( 'https://store.test/category/' );
	await pause( 5 );
	const link = f.anchor( f.location.href );
	f.event( 'click', { target: { closest: () => link }, preventDefault() {} } );
	await pending;
	await pause( 70 );
	assert.equal( f.html.classList.contains( 'loading' ), false );
} );

test( 'expired private prefetches are not ready and their replacement gets the navigation signal', async ( t ) => {
	const f = await fixture( { clock: true, config: { cache: { once: 10 } } } ); t.after( f.cleanup );
	const cache = await f.module( 'in-place-navigation/cache' );
	cache.keep( f.location.href, Promise.resolve( { ok: true, control: 'private, no-store', text: '' } ) );
	await pause( 1 );
	assert.equal( cache.ready( f.location.href ), true );
	f.advance( 11 );
	assert.equal( cache.ready( f.location.href ), false );
	const controller = new AbortController();
	let signal;
	f.router.load = ( href, givenSignal ) => { signal = givenSignal; return Promise.resolve( { ok: true } ); };
	await cache.take( f.location.href, controller.signal );
	assert.equal( signal, controller.signal );
} );

test( 'page-view bridge obeys current consent without replaying refused views', () => {
	const document = { cookie: '', addEventListener() {} };
	const window = { mizzeyEvents: { events: [], language: 'en' } };
	vm.runInNewContext( fs.readFileSync( path.resolve( directory, '../../../../mizzey-site/assets/events.js' ), 'utf8' ), { window, document } );
	window.mizzeyNavigationPageView( { url: '/category/', title: 'Category' } );
	document.cookie = 'mizzey_consent=granted';
	window.mizzeyNavigationPageView( { url: '/product/', title: 'Product' } );
	document.cookie = 'mizzey_consent=denied';
	window.mizzeyNavigationPageView( { url: '/category/', title: 'Category' } );
	const views = window.dataLayer.filter( ( entry ) => entry.event === 'mizzey_page_view' );
	assert.equal( views.length, 1 );
	assert.equal( views[ 0 ].page_location, '/product/' );
} );

test( 'only a committed change calls the analytics hook', async ( t ) => {
	let release;
	let held = true;
	const gate = new Promise( ( resolve ) => { release = resolve; } );
	const f = await fixture( { config: { timeout: 500, analytics: 'pageView' }, beforeCommit: () => held && gate } ); t.after( f.cleanup );
	const views = [];
	f.sandbox.pageView = ( page ) => views.push( page.url );
	f.router.take = () => Promise.resolve( { status: 200 } );
	assert.equal( views.length, 0 );
	const abandoned = f.router.go( 'https://store.test/category/' );
	await pause( 5 );
	const committed = f.router.go( 'https://store.test/other/' );
	held = false; release();
	await Promise.all( [ abandoned, committed ] );
	assert.deepEqual( views, [ 'https://store.test/other/' ] );
	await f.router.go( f.location.href, { push: false, quiet: true, given: { status: 200 } } );
	assert.equal( views.length, 1 );
} );

test( 'an abandoned WebKit swap cancels its filled leave animation', async () => {
	for ( const early of [ true, false ] ) {
		let faded = 0;
		let opacity = 1;
		let cancelled = 0;
		const main = { querySelectorAll: () => [], animate( frames, timing ) {
			if ( timing.fill === 'forwards' ) { opacity = 0; faded++; }
			return { finished: Promise.resolve(), cancel() { cancelled++; opacity = 1; } };
		} };
		const status = {};
		const document = {
			visibilityState: 'visible', body: { className: '' }, scripts: [],
			querySelector: ( selector ) => selector === 'main' ? main : null,
			querySelectorAll: () => [], getElementById: () => status,
		};
		let stylesheet;
		document.head = { append: ( link ) => { stylesheet = link; } };
		document.importNode = () => ( {} );
		const fetched = { ...document, querySelectorAll: () => [ { href: 'slow.css' } ] };
		const context = vm.createContext( {
			document, location: { href: 'https://store.test/a/' }, CSS: { supports: () => true }, matchMedia: () => ( { matches: false } ),
			getComputedStyle: () => ( { opacity } ),
			setTimeout: () => 0, addEventListener() {},
		} );
		const exportsById = {
			'in-place-navigation': { config: { region: 'main' }, read: ( n ) => n, router: {} },
			'@wordpress/interactivity': { privateApis: () => ( { ...runtime } ) },
			'in-place-navigation/lifecycle': { mountAll() {}, unmountAll() {} },
			'in-place-navigation/events': { emit() {} },
		};
		const module = new vm.SourceTextModule( fs.readFileSync( path.join( directory, 'swap.js' ), 'utf8' ), { context } );
		await module.link( ( id ) => new vm.SyntheticModule( Object.keys( exportsById[ id ] ), function () {
			Object.entries( exportsById[ id ] ).forEach( ( [ key, value ] ) => this.setExport( key, value ) );
		}, { context } ) );
		await module.evaluate();
		const controller = new AbortController();
		const pending = module.namespace.show( fetched, {}, 0, false, { signal: controller.signal, current: () => ! controller.signal.aborted } );
		await pause( 1 );
		assert.equal( opacity, 1, 'the page being left stays drawn while the new stylesheets load' );
		if ( early ) {
			controller.abort();
			stylesheet.onload();
			await pending;
			assert.equal( faded, 0, 'abandoned while they load: it never fades' );
			continue;
		}
		stylesheet.onload();
		await pause( 1 );
		assert.equal( opacity, 0 );
		controller.abort();
		assert.equal( opacity, 1 );
		stylesheet.onload();
		await pending;
		assert.ok( cancelled >= 1 );
	}
} );

test( 'FR-011 a touch prefetches a storefront page, never the cart, checkout, an account page or sign-out', async ( t ) => {
	const f = await fixture( { config: {
		fullLoad: { paths: [ '/cart/', '/checkout/', '/my-account/' ], params: [ 'customer-logout', '_wpnonce' ], except: [ '/my-account/wishlist/' ] },
		prefetch: { hover: 65, concurrent: 2, exclude: [ '/my-account/wishlist/' ] },
	} } );
	t.after( f.cleanup );
	await f.module( 'in-place-navigation/prefetch' );
	const asked = [];
	f.router.load = ( href ) => ( asked.push( new URL( href ).pathname + new URL( href ).search ), Promise.resolve( { ok: true, text: '' } ) );
	const touch = ( href ) => {
		const link = Object.assign( f.anchor( 'https://store.test' + href ), { closest: ( selector ) => ( selector === 'a[href]' ? link : null ) } );
		f.event( 'touchstart', { target: link, button: 0 } );
	};
	[ '/cart/', '/checkout/', '/my-account/', '/my-account/orders/', '/my-account/customer-logout/?_wpnonce=1', '/?customer-logout=1', '/my-account/wishlist/', '/category/skincare/', '/brand/acme/' ].forEach( touch );
	await pause( 5 );
	assert.deepEqual( asked, [ '/category/skincare/', '/brand/acme/' ], 'the wishlist, a private page, is never asked for ahead' );
} );

test( 'FR-011 prefetch.exclude keeps a page that changes in place from being asked ahead, by a touch or a press; empty, it is asked', async ( t ) => {
	const run = async ( exclude ) => {
		const f = await fixture( { config: {
			fullLoad: { paths: [ '/my-account/' ], params: [], except: [ '/my-account/wishlist/' ] },
			prefetch: { hover: 65, concurrent: 2, exclude },
		} } );
		t.after( f.cleanup );
		await f.module( 'in-place-navigation/prefetch' );
		const asked = [];
		f.router.load = ( href ) => ( asked.push( new URL( href ).pathname ), Promise.resolve( { ok: true, text: '' } ) );
		const link = ( href ) => {
			const a = Object.assign( f.anchor( 'https://store.test' + href ), { closest: ( selector ) => ( selector === 'a[href]' ? a : null ) } );
			return a;
		};
		f.event( 'touchstart', { target: link( '/my-account/wishlist/' ), button: 0 } );
		f.event( 'pointerdown', { target: link( '/my-account/wishlist/?page=2' ), button: 0 } );
		await pause( 5 );
		return asked;
	};
	assert.deepEqual( await run( [ '/my-account/wishlist/' ] ), [] );
	assert.deepEqual( await run( [] ), [ '/my-account/wishlist/', '/my-account/wishlist/' ] );
} );

/** swap.js in a sandbox: its exports, the document given (body, toolbar) and DOMParser answering with `parsed`. */
async function swapModule( { document = {}, parsed = null, listen = () => {}, config = {}, at = 'https://store.test/a/', fetch = null } = {} ) {
	const page = { body: { className: '', children: [] }, querySelector: () => null, getElementById: () => ( {} ), ...document };
	const context = vm.createContext( {
		document: page, location: new URL( at ), URL, performance, setTimeout, fetch, CSS: { supports: () => false }, addEventListener: listen, scrollY: 0,
		matchMedia: () => ( { matches: true } ),
		DOMParser: class { parseFromString() { return parsed; } },
	} );
	const exportsById = {
		'in-place-navigation': { config: { region: 'main', ...config }, read: ( n ) => n, router: { inPlace: () => true } },
		'@wordpress/interactivity': { privateApis: () => ( { ...runtime } ) },
		'in-place-navigation/lifecycle': { mountAll() {}, unmountAll() {} },
		'in-place-navigation/events': { emit() {} },
	};
	const module = new vm.SourceTextModule( fs.readFileSync( path.join( directory, 'swap.js' ), 'utf8' ), { context } );
	await module.link( ( id ) => new vm.SyntheticModule( Object.keys( exportsById[ id ] ), function () {
		Object.entries( exportsById[ id ] ).forEach( ( [ key, value ] ) => this.setExport( key, value ) );
	}, { context } ) );
	await module.evaluate();
	page.importNode = ( node ) => node.clone();
	return module.namespace;
}

test( 'a quiet refresh leaves a region in use as it is; the header\'s fields and a page shown again do not hold it', async () => {
	const field = ( inside, value = '' ) => { const el = { inside, value, defaultValue: '', closest: ( selector ) => ( selector.includes( 'input' ) ? el : null ) }; return el; };
	const kept = async ( { before = [], active = null, then = () => {}, at, moved = false } ) => {
		const heard = {};
		const region = { querySelectorAll: () => before, contains: ( el ) => !! el?.inside, matches: () => false, replaceWith() { left = true; } };
		let left = false;
		const module = await swapModule( { at, listen: ( name, callback ) => { const all = heard[ name ]; heard[ name ] = ( event ) => { all?.( event ); callback( event ); }; }, document: { body: { className: '', append() {} }, activeElement: active, adoptNode: ( node ) => node, querySelector: ( selector ) => ( selector === 'main' ? region : null ), querySelectorAll: () => [] } } );
		then( heard );
		const fetched = { scripts: [], body: { className: '', children: [] }, querySelector: () => ( {} ), querySelectorAll: () => [], getElementById: () => null };
		// A change in place first: the sandbox ends it once the old region has gone.
		if ( moved ) { await module.show( fetched, new URL( 'https://store.test/a/' ), 0, true ).catch( ( error ) => { if ( ! left ) { throw error; } } ); assert.ok( left ); }
		let replaced = false;
		// Past the check the swap commits first: stopped there, it has been let through.
		await module.show( fetched, new URL( 'https://store.test/a/' ), 0, true, { refresh: true, commit() { replaced = true; throw new Error( 'let through' ); } } ).catch( ( error ) => { if ( ! replaced ) { throw error; } } );
		return ! replaced;
	};
	assert.equal( await kept( { then: ( heard ) => heard.input( { target: field( true ) } ) } ), true, 'typed in' );
	assert.equal( await kept( { active: field( true ) } ), true, 'a field has the focus' );
	const press = ( inside ) => ( heard ) => heard.click( { target: { closest: ( selector ) => ( selector === 'form button' ? { inside } : null ) } } );
	assert.equal( await kept( { then: press( true ) } ), true, 'the first of two options chosen: not in the address yet' );
	assert.equal( await kept( { then: press( false ) } ), false, 'a button of the header' );
	assert.equal( await kept( { then: ( heard ) => { press( true )( heard ); heard.pageshow( { persisted: true } ); } } ), false, 'chosen before, and the page shown again by Back' );
	assert.equal( await kept( { then: press( true ), moved: true } ), false, 'chosen on a page left since, in place' );
	assert.equal( await kept( { at: 'https://store.test/a/?attribute_size=20' } ), true, 'an option chosen since' );
	assert.equal( await kept( { at: 'https://store.test/a/#reviews' } ), false, 'a part of the page gone to' );
	assert.equal( await kept( { before: [ field( true, 'sara@' ) ] } ), true, 'typed before the script loaded' );
	assert.equal( await kept( { before: [ field( true ) ] } ), false, 'nothing typed' );
	assert.equal( await kept( { active: field( false ), then: ( heard ) => heard.input( { target: field( false ) } ) } ), false, 'the header search' );
	assert.equal( await kept( { then: ( heard ) => { heard.input( { target: field( true ) } ); heard.pageshow( { persisted: false } ); } } ), false, 'shown again by Back' );
	assert.equal( await kept( { then: ( heard ) => { heard.input( { target: field( true ) } ); heard.pageshow( { persisted: true } ); } } ), true, 'a page the browser kept whole, with what was typed' );
} );

test( 'a quiet refresh waits for a card whose "+" is still being answered, then asks again, and gives way to a newer change', async () => {
	const seen = async ( { answered = true, current = () => true, second = {} } ) => {
		let busy = true;
		let again = 0;
		let adopted = '';
		const region = { querySelectorAll: () => [], contains: () => false, matches: () => false, querySelector: ( selector ) => ( busy && /is-busy.*is-added/.test( selector ) ? {} : null ) };
		// A page as fetched. Its head is read first when it is put on screen (styles): which one was, tells which is shown.
		const made = ( name ) => ( { scripts: [], body: { className: '', children: [] }, getElementById: () => null, querySelector: ( selector ) => ( selector === 'main' ? { name } : null ), querySelectorAll: () => { adopted ||= name; return []; } } );
		const fetch = async () => {
			again++;
			assert.equal( busy, false, 'asked again only once the card is done' );
			adopted = '';
			if ( second.lost ) { throw new TypeError( 'network' ); }
			return { status: second.status || 200, ok: ! second.status, url: 'https://store.test/a/', redirected: false, headers: { get: () => 'text/html' }, text: async () => '' };
		};
		const status = {};
		const module = await swapModule( { fetch, parsed: second.other ? { ...made( 'second' ), getElementById: ( id ) => ( 'wpadminbar' === id ? {} : null ) } : made( 'second' ), config: { hold: '.is-busy,.is-added' }, document: { body: { className: '', append() {} }, activeElement: null, getElementById: ( id ) => ( 'navigation-status' === id ? status : null ), adoptNode: ( node ) => node, querySelector: ( selector ) => ( selector === 'main' ? region : null ), querySelectorAll: () => [] } } );
		let end = 'waiting';
		// Past the check the swap commits first: stopped there, it has been let through.
		module.show( made( 'first' ), new URL( 'https://store.test/a/' ), 0, true, { refresh: true, current, commit() { throw new Error( 'let through' ); } } )
			.then( ( fresh ) => { end = null === fresh ? 'kept' : 'shown'; }, ( error ) => { end = error.state ? 'full load' : error.message; } );
		await pause( 250 );
		assert.equal( end, 'waiting', 'nothing is replaced while the card waits' );
		busy = ! answered;
		for ( let i = 0; i < 30 && 'waiting' === end; i++ ) { await pause( 50 ); }
		const left = end;
		// Never a wait that outlives the test, whatever failed.
		busy = false;
		return [ left, again, adopted ];
	};
	assert.deepEqual( await seen( {} ), [ 'let through', 1, 'second' ], 'the refresh lands once the card is done, with the page asked for after it' );
	let newer = false;
	setTimeout( () => { newer = true; }, 400 );
	assert.deepEqual( ( await seen( { answered: false, current: () => ! newer } ) ).slice( 0, 2 ), [ 'kept', 0 ], 'a newer change ends the wait' );
	for ( const second of [ { lost: true }, { status: 429 }, { status: 500 } ] ) {
		assert.deepEqual( ( await seen( { second } ) ).slice( 0, 2 ), [ 'kept', 1 ], 'the page on screen stays when the second does not come: ' + JSON.stringify( second ) );
	}
	assert.equal( ( await seen( { second: { other: true } } ) )[ 0 ], 'full load', 'signed in or out meanwhile: the page loads in full' );
} );

/** The few element features the toolbar reconcile uses. */
class Node {
	constructor( tag, attrs = {}, children = [], html = '' ) {
		Object.assign( this, { tagName: tag.toUpperCase(), attrs: new Map( Object.entries( attrs ) ), children: [], html, parent: null } );
		children.forEach( ( child ) => this.insertBefore( child, null ) );
	}
	get id() { return this.attrs.get( 'id' ) || ''; }
	get classList() { return { contains: ( name ) => ( this.attrs.get( 'class' ) || '' ).split( ' ' ).includes( name ) }; }
	get attributes() { return [ ...this.attrs ].map( ( [ name, value ] ) => ( { name, value } ) ); }
	get innerHTML() { return this.html; }
	set innerHTML( html ) { this.html = html; }
	hasAttribute( name ) { return this.attrs.has( name ); }
	getAttribute( name ) { return this.attrs.has( name ) ? this.attrs.get( name ) : null; }
	setAttribute( name, value ) { this.attrs.set( name, value ); }
	removeAttribute( name ) { this.attrs.delete( name ); }
	insertBefore( node, before ) {
		node.remove();
		const at = this.children.indexOf( before );
		this.children.splice( at < 0 ? this.children.length : at, 0, node );
		node.parent = this;
	}
	remove() { this.parent?.children.splice( this.parent.children.indexOf( this ), 1 ); this.parent = null; }
	replaceWith( node ) { const parent = this.parent; parent.insertBefore( node, this ); this.remove(); }
	clone() { return new Node( this.tagName, Object.fromEntries( this.attrs ), this.children.map( ( c ) => c.clone() ), this.html ); }
}
const item = ( id, href, words, sub ) => new Node( 'li', { id, class: sub ? 'menupop' : '' }, [
	new Node( 'a', { class: 'ab-item', href }, [], words ),
	...( sub ? [ new Node( 'div', { class: 'ab-sub-wrapper' }, [ new Node( 'ul', {}, sub ) ] ) ] : [] ),
] );
const toolbar = ( edit ) => new Node( 'ul', { id: 'wp-admin-bar-root-default' }, [
	item( 'wp-admin-bar-site-name', '/', 'Mizzey', [ item( 'wp-admin-bar-dashboard', '/wp-admin/', 'Dashboard' ) ] ),
	...( edit ? [ item( 'wp-admin-bar-edit', edit.href, edit.words ) ] : [] ),
	item( 'wp-admin-bar-new-content', '/wp-admin/post-new.php', 'New', [ item( 'wp-admin-bar-new-post', '/wp-admin/post-new.php', 'Post' ) ] ),
] );

test( 'the toolbar follows the page with the nodes its scripts hold: items by id, links updated, new and gone items', async () => {
	const swap = await swapModule();
	const live = toolbar( { href: '/wp-admin/term.php?tag_ID=1', words: 'Edit Category' } );
	const [ site, edit, made ] = live.children;
	const link = edit.children[ 0 ];
	link.setAttribute( 'aria-expanded', 'true' );
	swap.reconcile( live, toolbar( { href: '/wp-admin/post.php?post=2', words: 'Edit Product' } ) );
	assert.deepEqual( live.children, [ site, edit, made ], 'the same list items, in order' );
	assert.equal( edit.children[ 0 ], link, 'the same link node' );
	assert.equal( link.getAttribute( 'href' ), '/wp-admin/post.php?post=2' );
	assert.equal( link.innerHTML, 'Edit Product' );
	assert.equal( link.hasAttribute( 'aria-expanded' ), false, 'an attribute only this page had goes' );
	swap.reconcile( live, toolbar() );
	assert.deepEqual( live.children.map( ( li ) => li.id ), [ 'wp-admin-bar-site-name', 'wp-admin-bar-new-content' ] );
	swap.reconcile( live, toolbar( { href: '/wp-admin/post.php?post=3', words: 'Edit Page' } ) );
	assert.deepEqual( live.children.map( ( li ) => li.id ), [ 'wp-admin-bar-site-name', 'wp-admin-bar-edit', 'wp-admin-bar-new-content' ] );
	assert.equal( live.children[ 0 ], site );
	assert.equal( live.children[ 2 ], made );
} );

test( 'synced parts pair by id, and parts without an id only among themselves', async () => {
	const swap = await swapModule();
	const mine = [ { id: 'wp-admin-bar-root-default' }, { id: '' , n: 1 }, { id: 'wp-admin-bar-top-secondary' }, { id: '', n: 2 } ];
	const theirs = [ { id: 'wp-admin-bar-top-secondary' }, { id: 'wp-admin-bar-root-default' }, { id: '', n: 'a' }, { id: '', n: 'b' } ];
	const got = swap.pairs( mine, theirs ).map( ( [ a, b ] ) => [ a.id || a.n, b.id || b.n ] );
	assert.deepEqual( got, [ [ 'wp-admin-bar-root-default', 'wp-admin-bar-root-default' ], [ 1, 'a' ], [ 'wp-admin-bar-top-secondary', 'wp-admin-bar-top-secondary' ], [ 2, 'b' ] ] );
} );

test( 'a page whose toolbar state differs from the one shown loads in full', async () => {
	const fetched = ( toolbar ) => ( { querySelector: ( s ) => 'main' === s ? {} : null, getElementById: ( id ) => 'wpadminbar' === id && toolbar ? {} : null } );
	const got = { ok: true, status: 200, url: 'https://store.test/b/', type: 'text/html', text: '' };
	for ( const [ shown, next, ok ] of [ [ true, true, true ], [ false, false, true ], [ true, false, false ], [ false, true, false ] ] ) {
		const swap = await swapModule( { document: { getElementById: ( id ) => 'wpadminbar' === id ? ( shown ? {} : null ) : {} }, parsed: fetched( next ) } );
		ok ? assert.ok( swap.parse( got, 'https://store.test/b/' ).doc ) : assert.throws( () => swap.parse( got, 'https://store.test/b/' ), /not in place/ );
	}
} );

/* The My Account sections of a signed-in visitor (FR-025), as inc/navigation.php prints them. */
const ACCOUNT = {
	fullLoad: {
		paths: [ '/my-account/', '/ar/%d8%ad%d8%b3%d8%a7%d8%a8%d9%8a/' ],
		params: [ 'customer-logout', '_wpnonce', 'action', 'key' ],
		except: [ '/my-account/$', '/my-account/orders/', '/my-account/view-order/', '/my-account/edit-address/', '/my-account/edit-account/', '/my-account/wishlist/' ],
		languages: [ 'ar' ],
	},
	prefetch: { hover: 65, concurrent: 2, exclude: [ '/my-account/' ] },
};
const ARABIC = {
	...ACCOUNT,
	fullLoad: { ...ACCOUNT.fullLoad, except: [ '/ar/%d8%ad%d8%b3%d8%a7%d8%a8%d9%8a/$', '/ar/%d8%ad%d8%b3%d8%a7%d8%a8%d9%8a/%d8%b7%d9%84%d8%a8%d8%a7%d8%aa/', '/ar/%d8%ad%d8%b3%d8%a7%d8%a8%d9%8a/orders/' ] },
};

test( 'FR-025 the sections of My Account change in place, in English and Arabic; the rest of the account loads in full', async ( t ) => {
	const inPlace = async ( config, at, hrefs ) => {
		const f = await fixture( { config } );
		t.after( f.cleanup );
		f.location.href = 'https://store.test' + at;
		return hrefs.filter( ( href ) => f.router.inPlace( f.anchor( 'https://store.test' + href ) ) );
	};
	const sections = [ '/my-account/', '/my-account/?ref=menu', '/my-account/orders/', '/my-account/orders/2/', '/my-account/view-order/31/', '/my-account/edit-address/', '/my-account/edit-address/billing/', '/my-account/edit-account/', '/my-account/wishlist/' ];
	assert.deepEqual( await inPlace( ACCOUNT, '/product/', sections ), sections );
	const arabic = [ '/ar/%d8%ad%d8%b3%d8%a7%d8%a8%d9%8a/', '/ar/%d8%ad%d8%b3%d8%a7%d8%a8%d9%8a/%d8%b7%d9%84%d8%a8%d8%a7%d8%aa/2/', '/ar/%d8%ad%d8%b3%d8%a7%d8%a8%d9%8a/orders/' ];
	assert.deepEqual( await inPlace( ARABIC, '/ar/', arabic ), arabic, 'the English slug under /ar/ too' );
	assert.deepEqual( await inPlace( ACCOUNT, '/product/', [
		'/my-account/customer-logout/', '/my-account/lost-password/', '/my-account/register/', '/my-account/unknown/', '/my-account/orders/?_wpnonce=1',
		'/my-account/edit-account/?action=confirm', '/my-account/?key=1', '/my-account/?customer-logout=1', '/ar/%d8%ad%d8%b3%d8%a7%d8%a8%d9%8a/orders/',
	] ), [] );
	// Signed out: as before, only the Wishlist.
	assert.deepEqual( await inPlace( { ...ACCOUNT, fullLoad: { ...ACCOUNT.fullLoad, except: [ '/my-account/wishlist/' ] } }, '/product/', sections ), [ '/my-account/wishlist/' ] );
} );

test( 'FR-025 an ended session: the answer drawn for a signed-out visitor loads in full, never the sign-in card in place', async () => {
	const page = ( className ) => ( { body: { className }, querySelector: ( s ) => ( 'main' === s ? {} : null ), getElementById: () => null } );
	const got = { ok: true, status: 200, url: 'https://store.test/b/', type: 'text/html', text: '' };
	for ( const [ shown, next, ok ] of [ [ 'logged-in x', 'y logged-in', true ], [ 'x', 'y', true ], [ 'logged-in', 'woocommerce-account', false ], [ 'home', 'logged-in', false ] ] ) {
		const swap = await swapModule( { config: { cache: { private: 'logged-in' } }, document: { body: { className: shown }, getElementById: ( id ) => ( 'wpadminbar' === id ? null : {} ) }, parsed: page( next ) } );
		ok ? assert.ok( swap.parse( got, got.url ).doc ) : assert.throws( () => swap.parse( got, got.url ), /not in place/, `${ shown } then ${ next }` );
	}
} );

test( 'FR-025 a page drawn for another customer loads in full; a drawn 500, which names nobody, still shows in place', async () => {
	const page = ( className, who ) => ( { body: { className }, querySelector: ( s ) => ( 'main' === s ? {} : '.who' === s && who ? { textContent: who } : null ), getElementById: () => null } );
	for ( const [ status, className, who, ok ] of [ [ 200, 'logged-in', 'a@example.com', true ], [ 200, 'logged-in', 'b@example.com', false ], [ 429, 'logged-in', 'b@example.com', false ], [ 500, '', '', true ] ] ) {
		const swap = await swapModule( { config: { cache: { private: 'logged-in', who: '.who' } }, document: { body: { className: 'logged-in' }, getElementById: ( id ) => ( 'wpadminbar' === id ? null : {} ), querySelector: ( s ) => ( '.who' === s ? { textContent: 'a@example.com' } : null ) }, parsed: page( className, who ) } );
		const got = { ok: 200 === status, status, url: 'https://store.test/b/', type: 'text/html', text: '' };
		ok ? assert.ok( swap.parse( got, got.url ).doc, `${ status } ${ who }` ) : assert.throws( () => swap.parse( got, got.url ), ( error ) => true === error.state, `${ status } ${ who }` );
	}
} );

test( 'FR-025 no page of the account is asked for ahead, by a touch or a press', async ( t ) => {
	const f = await fixture( { config: ACCOUNT } );
	t.after( f.cleanup );
	await f.module( 'in-place-navigation/prefetch' );
	const asked = [];
	f.router.load = ( href ) => ( asked.push( href ), Promise.resolve( { ok: true, text: '' } ) );
	for ( const href of ACCOUNT.fullLoad.except ) {
		const link = Object.assign( f.anchor( 'https://store.test' + href.replace( '$', '' ) ), { closest: ( selector ) => ( selector === 'a[href]' ? link : null ) } );
		f.event( 'touchstart', { target: link, button: 0 } );
		f.event( 'pointerdown', { target: link, button: 0 } );
	}
	await pause( 5 );
	assert.deepEqual( asked, [] );
} );

/** The router with swap.js's own decisions, and a page the server drew with status 429. */
async function limited( t, options = {} ) {
	const parsed = { querySelector: ( s ) => ( 'main' === s ? {} : null ), getElementById: () => null };
	const real = await swapModule( { document: { getElementById: ( id ) => ( 'wpadminbar' === id ? null : {} ) }, parsed } );
	const f = await fixture( { real, config: { timeout: 500 }, ...options } ); t.after( f.cleanup );
	f.answer = ( href ) => ( { ok: false, status: 429, url: href, type: 'text/html', control: 'private,no-store', text: '' } );
	f.router.take = ( href ) => Promise.resolve( f.answer( href ) );
	return f;
}

test( 'FR-006 a link answered 429 shows its drawn page at its address, with no load in full', async ( t ) => {
	const f = await limited( t );
	await f.router.go( 'https://store.test/category/' );
	assert.deepEqual( f.assigned, [] );
	assert.deepEqual( f.commits.map( ( c ) => c.url ), [ 'https://store.test/category/' ] );
	assert.equal( f.location.href, 'https://store.test/category/' );
} );

test( 'FR-006 Back to an address answered 429 shows its drawn page and never reloads', async ( t ) => {
	const f = await limited( t );
	f.location.href = 'https://store.test/category/';
	f.event( 'popstate', { state: { navigationKey: 'category' } } );
	await pause( 20 );
	assert.deepEqual( f.assigned, [] );
	assert.equal( f.commits.length, 1 );
} );

test( 'FR-006 a reload, or Back from the browser\'s caches, answered 429 keeps the page on screen and never reloads', async ( t ) => {
	for ( const type of [ 'reload', 'back_forward', 'persisted' ] ) {
		const f = await limited( t );
		f.sandbox.performance.getEntriesByType = () => [ { type: 'persisted' === type ? 'navigate' : type } ];
		let asked = 0;
		f.router.take = ( href ) => ( asked++, Promise.resolve( f.answer( href ) ) );
		f.event( 'pageshow', { persisted: 'persisted' === type } );
		await pause( 20 );
		assert.equal( asked, 1, `${ type }: asked again once` );
		assert.deepEqual( f.assigned, [], `${ type }: not reloaded` );
		assert.deepEqual( f.commits, [], `${ type }: the page on screen stays` );
		assert.equal( f.router.busy(), false, `${ type }: the next link is taken` );
	}
} );

test( 'FR-006 a prefetch answered 429 is never the page a tap shows: the tap asks for it itself', async ( t ) => {
	const f = await fixture( { config: { cache: { once: 10000 } } } ); t.after( f.cleanup );
	const cache = await f.module( 'in-place-navigation/cache' );
	const href = 'https://store.test/category/';
	cache.keep( href, Promise.resolve( { ok: false, status: 429, control: 'private,no-store', text: '' } ) );
	await pause( 1 );
	assert.equal( cache.ready( href ), false );
	f.router.load = () => Promise.resolve( { ok: true, status: 200, control: '', text: '' } );
	assert.equal( ( await cache.take( href ) ).status, 200 );
} );

test( 'body classes a script took off stay off, those it added stay on, the rest are the new page\'s', async () => {
	const swap = await swapModule();
	assert.equal( swap.bodyClasses( 'home admin-bar customize-support', 'home admin-bar no-customize-support', 'archive admin-bar no-customize-support' ), 'archive admin-bar customize-support' );
} );

test( 'a page drawn for a signed-in visitor (its body class) is never kept, even with no cache header', async ( t ) => {
	const f = await fixture( { clock: true, config: { cache: { once: 10, private: 'logged-in' } } } ); t.after( f.cleanup );
	const cache = await f.module( 'in-place-navigation/cache' );
	cache.keep( f.location.href, Promise.resolve( { ok: true, control: '', text: '<body class="home logged-in admin-bar">' } ) );
	await pause( 1 );
	f.advance( 11 );
	assert.equal( cache.ready( f.location.href ), false );
} );

/* ---- The look moves on the press (going.js, specs/071 FR-020 to FR-022) ---------------------------------------- */

/** A bar of three places, the first one current, with the router and going.js both listening. */
async function bar( t, options = {} ) {
	const f = await fixture( { config: { timeout: 500 }, ...options } ); t.after( f.cleanup );
	const { start } = await f.module( 'mizzey-theme/going' );
	options.before?.( f );
	start( () => {} );
	const links = [ 'product', 'orders', 'addresses' ].map( ( name ) => f.anchor( `https://store.test/${ name }/` ) );
	links[ 0 ].getAttribute = ( name ) => 'aria-current' === name ? 'page' : null;
	links[ 0 ].hasAttribute = ( name ) => 'aria-current' === name;
	const group = { matches: () => false, querySelector: () => links[ 0 ], querySelectorAll: () => links };
	// `data-navigation="off"` stands for any page that loads in full: the router leaves those links to the browser.
	links.forEach( ( link ) => { link.matches = () => !! link.file; link.closest = ( q ) => q.includes( 'mizzey-tabbar' ) ? group : 'a[href]' === q ? link : options.full && q.includes( 'data-navigation' ) ? {} : null; } );
	const press = ( link, event = {} ) => {
		const click = { target: link, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; }, ...event };
		f.event( 'click', click );
		return click;
	};
	const look = () => links.map( ( link ) => [ 'is-chosen', 'is-left', 'is-pressed' ].filter( ( n ) => link.classes.has( n ) ).join( ' ' ) );
	return { f, links, press, look };
}
const REST = [ '', '', '' ];
const MOVED = [ 'is-left', 'is-chosen is-pressed', '' ];

test( 'the current look moves on the press, for a change in place and for a full load', async ( t ) => {
	for ( const full of [ false, true ] ) {
		const { f, links, press, look } = await bar( t, { full } );
		f.router.take = () => new Promise( () => {} );
		assert.equal( press( links[ 1 ] ).defaultPrevented, ! full );
		await pause( 1 );
		assert.deepEqual( look(), MOVED );
		assert.equal( links[ 0 ].getAttribute( 'aria-current' ), 'page', 'the page itself has not changed yet' );
	}
} );

test( 'the look returns when the change is cancelled', async ( t ) => {
	const { f, links, press, look } = await bar( t );
	f.router.take = () => new Promise( () => {} );
	press( links[ 1 ] );
	await pause( 1 );
	assert.deepEqual( look(), MOVED );
	press( links[ 0 ] ); // the page shown: the router cancels
	await pause( 5 );
	assert.deepEqual( look(), REST );
} );

test( 'FR-021 the look stays when the change fails and its page loads in full, and returns when that page does not come', async ( t ) => {
	const { f, links, press, look } = await bar( t, { config: { timeout: 60 } } );
	f.router.take = async () => { await pause( 10 ); throw new TypeError( 'offline' ); };
	press( links[ 1 ] );
	await pause( 1 );
	assert.deepEqual( look(), MOVED );
	await pause( 20 );
	assert.deepEqual( [ look(), f.assigned ], [ MOVED, [ 'https://store.test/orders/' ] ] );
	await pause( 80 );
	assert.deepEqual( [ look(), f.router.busy() ], [ REST, false ], 'given up' );
	// Escape at once, and a newer press, whose page is not landed over by the one still loading.
	press( links[ 1 ] );
	await pause( 20 );
	f.event( 'navigation:failed', { detail: { full: true } } );
	assert.deepEqual( look(), MOVED );
	f.event( 'keydown', { key: 'Escape' } );
	await pause( 10 );
	assert.deepEqual( look(), REST );
	press( links[ 1 ] );
	await pause( 15 );
	const before = f.stops.length;
	f.router.take = () => new Promise( () => {} );
	press( links[ 2 ] );
	await pause( 1 );
	assert.deepEqual( [ look(), f.stops.length - before ], [ [ 'is-left', '', 'is-chosen is-pressed' ], 1 ] );
} );

/** The bar, with its last link loading in full. */
async function slowPage( t, options ) {
	const all = await bar( t, options );
	const { f, links } = all;
	const closest = links[ 2 ].closest;
	links[ 2 ].closest = ( q ) => q.includes( 'data-navigation' ) ? {} : closest( q );
	const order = [];
	f.router.take = () => { order.push( 'fetch ' + f.stops.length ); return new Promise( () => {} ); };
	await pause( 5 );
	return { ...all, order };
}

test( 'FR-021 a page on its way in full is stopped by a newer move, before that one asks for anything, and never by its own press', async ( t ) => {
	const moves = {
		'a section': [ ( { press, links } ) => press( links[ 1 ] ), [ 'fetch 1' ], MOVED ],
		'the page shown': [ ( { press, links } ) => press( links[ 0 ] ), [], REST ],
		Back: [ ( { f } ) => { f.location.href = 'https://store.test/orders/'; f.event( 'popstate', { state: { navigationKey: 'before', wpInteractivityId: 'session' } } ); }, [ 'fetch 1' ] ],
	};
	for ( const [ name, [ move, fetched, end ] ] of Object.entries( moves ) ) {
		const all = await slowPage( t );
		const { f, links, press, look, order } = all;
		assert.equal( press( links[ 2 ] ).defaultPrevented, false );
		await pause( 20 );
		assert.deepEqual( [ f.stops.length, look()[ 2 ] ], [ 0, 'is-chosen is-pressed' ], `${ name }: its own press stops nothing` );
		f.html.classList.add( 'mizzey-nav' );
		move( all );
		await pause( 10 );
		assert.deepEqual( [ f.stops.length, order, f.assigned ], [ 1, fetched, [] ], name );
		end && assert.deepEqual( look(), end, name );
		assert.equal( f.html.classList.contains( 'mizzey-nav' ), fetched.length > 0, `${ name }: no line stays behind at rest` );
	}
} );

test( 'FR-021 the page shown and Back stop a change that failed and loads in full', async ( t ) => {
	for ( const back of [ false, true ] ) {
		const { f, links, press, look } = await slowPage( t );
		f.router.take = async () => { throw new TypeError( 'offline' ); };
		press( links[ 1 ] );
		await pause( 15 );
		assert.deepEqual( [ f.assigned.length, f.stops.length, look() ], [ 1, 0, MOVED ] );
		if ( back ) { f.event( 'popstate', { state: { navigationKey: 'before', wpInteractivityId: 'session' } } ); } else { press( links[ 0 ] ); }
		await pause( 10 );
		assert.deepEqual( [ f.stops.length, f.router.busy(), look() ], [ 1, false, REST ], back ? 'Back' : 'the page shown' );
	}
} );

test( 'FR-021 after something that may be saving nothing is stopped: the newer page loads in full instead', async ( t ) => {
	const acts = {
		'a button': ( f ) => f.event( 'click', { target: { closest: () => null } } ),
		'a field': ( f ) => f.event( 'change', {} ),
		'a form answered in place': ( f ) => f.event( 'submit', { defaultPrevented: true } ),
	};
	for ( const [ name, act ] of Object.entries( acts ) ) for ( const shown of [ false, true ] ) {
		const { f, links, press, order } = await slowPage( t );
		act( f );
		press( links[ 2 ] );
		await pause( 5 );
		press( links[ shown ? 0 : 1 ] );
		await pause( 10 );
		assert.deepEqual( [ f.stops, order, f.assigned ], [ [], [], [ `https://store.test/${ shown ? 'product' : 'orders' }/` ] ], name );
	}
	// With no page on its way in full, a section opens in place as always.
	const { f, links, press, order } = await slowPage( t );
	acts[ 'a button' ]( f );
	press( links[ 1 ] );
	await pause( 10 );
	assert.deepEqual( [ f.stops, order, f.assigned ], [ [], [ 'fetch 0' ], [] ] );
} );

test( 'FR-021 a form on its way to its own page is never stopped, nor loaded over by a change that fails', async ( t ) => {
	const { f, links, press } = await slowPage( t );
	press( links[ 2 ] );
	f.event( 'submit', { defaultPrevented: false } );
	f.router.take = async () => { throw new TypeError( 'Load failed' ); };
	press( links[ 1 ] );
	await pause( 15 );
	assert.deepEqual( [ f.stops, f.assigned, f.router.busy() ], [ [], [], false ] );
} );

test( 'FR-021 the entry of a window on this page is no newer move: the page on its way comes, with its look', async ( t ) => {
	for ( const busy of [ false, true ] ) {
		const { f, links, press, look } = await slowPage( t );
		busy && f.event( 'click', { target: { closest: () => null } } );
		press( links[ 2 ] );
		await pause( 5 );
		f.event( 'popstate', { state: { navigationKey: 'product', wpInteractivityId: 'session', mizzeyOverlay: 0 } } );
		await pause( 10 );
		assert.deepEqual( [ f.stops, f.assigned, look()[ 2 ] ], [ [], [], 'is-chosen is-pressed' ] );
	}
} );

test( 'FR-021 a search gives way to a newer press, as a link does', async ( t ) => {
	for ( const way of [ { target: { method: 'get' } }, { target: { method: 'post' }, submitter: { formMethod: 'get' } } ] ) {
		const { f, links, press } = await slowPage( t );
		f.event( 'submit', { defaultPrevented: false, ...way } );
		await pause( 5 );
		press( links[ 1 ] );
		await pause( 10 );
		assert.deepEqual( [ f.stops, f.assigned ], [ [], [ 'https://store.test/orders/' ] ] );
	}
	// One that posts does not, nor does a dialog's own form count as either.
	const { f, links, press } = await slowPage( t );
	f.event( 'submit', { defaultPrevented: false, target: { method: 'dialog' } } );
	f.router.take = async () => { throw new TypeError( 'Load failed' ); };
	press( links[ 1 ] );
	await pause( 15 );
	assert.deepEqual( f.assigned, [ 'https://store.test/orders/' ] );
} );

test( 'FR-021 a form that takes the place of a link\'s page keeps its own guard; Escape and the browser\'s Stop end it', async ( t ) => {
	const ends = {
		'its own replacement': [ ( f ) => f.event( 'navigateerror', {} ), [] ],
		Escape: [ ( f ) => f.event( 'keydown', { key: 'Escape' } ), [ 'https://store.test/orders/' ] ],
		Stop: [ async ( f ) => { await pause( 120 ); f.event( 'navigateerror', {} ); }, [ 'https://store.test/orders/' ] ],
	};
	for ( const [ name, [ end, assigned ] ] of Object.entries( ends ) ) {
		const { f, links, press } = await slowPage( t );
		press( links[ 2 ] );
		await pause( 120 );
		f.event( 'submit', { defaultPrevented: false, target: { method: 'post' } } );
		await pause( 5 );
		await end( f );
		f.router.take = async () => { throw new TypeError( 'Load failed' ); };
		press( links[ 1 ] );
		await pause( 15 );
		assert.deepEqual( f.assigned, assigned, name );
	}
} );

test( 'FR-021 after a sign-out the page shown is loaded again, also when the sign-out was stopped', async ( t ) => {
	for ( const stop of [ false, true ] ) {
		const { f, links, press } = await slowPage( t );
		links[ 2 ].href = 'https://store.test/my-account/customer-logout/?_wpnonce=1';
		press( links[ 2 ] );
		await pause( stop ? 120 : 5 );
		stop && f.event( 'navigateerror', {} );
		press( links[ 0 ] );
		await pause( 10 );
		assert.deepEqual( [ f.stops.length, f.reloads.length ], [ 0, 1 ] );
	}
} );

test( 'an entry of an earlier load of the page, which the runtime loads in full, is never stopped', async ( t ) => {
	const { f, links, press } = await slowPage( t );
	press( links[ 2 ] );
	await pause( 5 );
	f.location.href = 'https://store.test/orders/';
	f.event( 'popstate', { state: { navigationKey: 'old', wpInteractivityId: 'another' } } );
	await pause( 5 );
	assert.deepEqual( [ f.stops, f.assigned ], [ [], [] ] );
} );

test( 'FR-021 a change given up for its time keeps the loading look until the page comes or will not', async ( t ) => {
	const f = await fixture( { config: { timeout: 40 } } ); t.after( f.cleanup );
	let done = 0;
	f.progress.done = () => { done++; };
	f.router.take = () => new Promise( () => {} );
	void f.router.go( 'https://store.test/orders/' );
	await pause( 60 );
	assert.deepEqual( [ f.assigned.length, done, f.router.busy() ], [ 1, 0, true ] );
	await pause( 50 );
	assert.deepEqual( [ done, f.router.busy() ], [ 1, false ] );
} );

test( 'a page shown again from the browser\'s cache has its true look', async ( t ) => {
	const { f, links, press, look } = await bar( t, { full: true } );
	press( links[ 1 ] );
	await pause( 1 );
	assert.deepEqual( look(), MOVED );
	f.event( 'pageshow', { persisted: true } );
	assert.deepEqual( look(), REST );
} );

test( 'FR-021 a page shown again from the browser\'s cache has no page left to stop', async ( t ) => {
	const { f, links, press, order } = await slowPage( t );
	press( links[ 2 ] );
	await pause( 5 );
	f.event( 'pageshow', { persisted: true } );
	f.router.cancel();
	press( links[ 1 ] );
	await pause( 10 );
	assert.deepEqual( [ f.stops, order.at( -1 ) ], [ [], 'fetch 0' ] );
} );

test( 'FR-022 a link that loads in full ends the change in flight by its press (an iPhone tells nothing of the leaving)', async ( t ) => {
	const { f, links, press, look } = await bar( t );
	let stop;
	f.router.take = () => new Promise( ( resolve, reject ) => { stop = reject; } );
	press( links[ 1 ] );
	await pause( 1 );
	const closest = links[ 2 ].closest;
	links[ 2 ].closest = ( q ) => q.includes( 'data-navigation' ) ? {} : closest( q );
	assert.equal( press( links[ 2 ] ).defaultPrevented, false );
	await pause( 5 );
	stop( new TypeError( 'Load failed' ) );
	await pause( 5 );
	assert.deepEqual( [ f.assigned, f.router.busy() ], [ [], false ] );
	assert.deepEqual( look(), [ 'is-left', '', 'is-chosen is-pressed' ] );
} );

test( 'FR-022 a form sent to another page ends the change in flight, one answered in place does not', async ( t ) => {
	for ( const answered of [ false, true ] ) {
		const { f, links, press } = await bar( t );
		let stop;
		f.router.take = () => new Promise( ( resolve, reject ) => { stop = reject; } );
		press( links[ 1 ] );
		await pause( 1 );
		f.event( 'submit', { defaultPrevented: answered } );
		await pause( 5 );
		assert.equal( f.router.busy(), answered );
		stop( new TypeError( 'Load failed' ) );
		await pause( 5 );
		assert.deepEqual( f.assigned, answered ? [ 'https://store.test/orders/' ] : [] );
	}
} );

test( 'of two quick presses the last one wins', async ( t ) => {
	const { f, links, press, look } = await bar( t );
	f.router.take = () => new Promise( () => {} );
	press( links[ 1 ] );
	press( links[ 2 ] );
	await pause( 5 );
	assert.deepEqual( look(), [ 'is-left', '', 'is-chosen is-pressed' ] );
} );

test( 'a modified click, a new tab and the current place leave the look where it is', async ( t ) => {
	for ( const event of [ { ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { button: 1 } ] ) {
		const { links, press, look } = await bar( t );
		press( links[ 1 ], event );
		await pause( 1 );
		assert.deepEqual( look(), REST );
	}
	for ( const full of [ false, true ] ) {
		const { links, press, look } = await bar( t, { full } );
		links[ 1 ].target = '_blank';
		press( links[ 1 ] );
		await pause( 1 );
		assert.deepEqual( look(), REST, 'a new tab' );
	}
	const { links, press, look } = await bar( t, { full: true } );
	links[ 1 ].file = true;
	press( links[ 1 ] );
	await pause( 1 );
	assert.deepEqual( look(), REST, 'a file to download is never held' );
	press( links[ 0 ] );
	await pause( 1 );
	assert.deepEqual( look(), [ 'is-pressed', '', '' ], 'the current place loads again: pressed, and nothing moves' );
} );

test( 'a second press while the first page loads in full takes the press from the first link', async ( t ) => {
	const { links, press, look } = await bar( t, { full: true } );
	press( links[ 1 ] );
	await pause( 1 );
	press( links[ 2 ] );
	assert.deepEqual( look(), [ 'is-left', '', 'is-chosen is-pressed' ] );
} );

test( 'a page that never comes lets go after 15 s, and its loading line goes', async ( t ) => {
	const late = [];
	const { f, links, press, look } = await bar( t, { full: true, before: ( { sandbox } ) => {
		const real = sandbox.setTimeout;
		sandbox.setTimeout = ( callback, ms ) => ms < 1000 ? real( callback, ms ) : late.push( { callback, ms } );
	} } );
	press( links[ 1 ] );
	f.html.classList.add( 'mizzey-nav' );
	assert.deepEqual( late.map( ( { ms } ) => ms ), [ 15000 ] );
	assert.deepEqual( look(), MOVED );
	late[ 0 ].callback();
	assert.deepEqual( look(), REST );
	assert.equal( f.html.classList.contains( 'mizzey-nav' ), false );
} );

test( 'a full load stopped with Escape: the look returns and the line goes, also one that was about to show', async ( t ) => {
	const { f, links, press, look } = await bar( t, { full: true } );
	press( links[ 1 ] );
	f.html.classList.add( 'mizzey-nav' );
	f.event( 'keydown', { key: 'a' } );
	assert.deepEqual( look(), MOVED, 'any other key' );
	f.event( 'keydown', { key: 'Escape' } );
	assert.deepEqual( look(), REST );
	assert.equal( f.html.classList.contains( 'mizzey-nav' ), false );
	f.html.classList.add( 'mizzey-nav' ); // early-taps.js's own wait, still running
	await pause( 380 );
	assert.equal( f.html.classList.contains( 'mizzey-nav' ), false );
} );

test( 'a full load stopped by the browser\'s Stop: the look returns, but not for the error of the load this press ended', async ( t ) => {
	let failed;
	const { links, press, look } = await bar( t, { full: true, before: ( { sandbox } ) => {
		sandbox.navigation = { addEventListener: ( name, callback ) => { assert.equal( name, 'navigateerror' ); failed = callback; } };
	} } );
	press( links[ 1 ] );
	failed();
	assert.deepEqual( look(), MOVED );
	await pause( 120 );
	failed();
	assert.deepEqual( look(), REST );
} );

test( 'a change that starts long after a press another script answered is not that press\'s', async ( t ) => {
	for ( const [ later, seen ] of [ [ 900, MOVED ], [ 1100, REST ] ] ) {
		let now = 1000;
		const { f, links, press, look } = await bar( t, { full: true, before: ( { sandbox } ) => { sandbox.performance = { now: () => now }; } } );
		press( links[ 1 ], { defaultPrevented: true } );
		assert.deepEqual( look(), REST );
		now += later;
		f.html.dataset.navigationState = 'loading';
		await pause( 1 );
		assert.deepEqual( look(), seen, `${ later } ms` );
	}
} );

test( 'a skeleton whose wait ends while the page left fades is never built (progress.js, FR-025)', () => {
	for ( const at of [ '', 'fading', 'swapped' ] ) {
		const on = {}, timers = new Map(), built = [];
		let id = 0;
		const sandbox = {
			config: { wait: 300, progress: { class: 'x' } }, read: ( value ) => value, router: {}, emit() {}, say() {}, skeleton: ( href ) => href && built.push( href ),
			document: { getElementById: () => null, documentElement: { classList: { add() {}, remove() {}, contains: () => false } }, addEventListener: ( name, callback ) => { on[ name ] = callback; } },
			setTimeout: ( callback ) => { timers.set( ++id, callback ); return id; }, clearTimeout: ( n ) => timers.delete( n ),
		};
		const source = fs.readFileSync( path.join( directory, 'progress.js' ), 'utf8' ).replace( /^import .*$/gm, '' ).replace( 'export const progress', 'this.progress' );
		vm.runInNewContext( source, sandbox );
		sandbox.progress.start( 'https://store.test/orders/' );
		assert.equal( timers.size, 1, 'the wait runs' );
		at && on[ 'navigation:' + at ]?.();
		[ ...timers.values() ].forEach( ( callback ) => callback() );
		assert.deepEqual( built, at ? [] : [ 'https://store.test/orders/' ], at || 'no event' );
	}
} );

test( 'the line and the word show after the wait, and the skeleton only once its stylesheet is here (progress.js, FR-014)', () => {
	const href = 'https://store.test/orders/';
	for ( const [ at, action ] of [ [ '' ], [ '', true ], [ 'fading' ], [ 'swapped' ], [ 'done' ], [ 'error' ] ] ) {
		const on = {}, timers = new Map(), built = [], told = [], classes = new Set();
		let id = 0, said = 0;
		const link = { sheet: null, addEventListener: ( name, callback ) => { on[ name ] = callback; } };
		const sandbox = {
			config: { wait: 300, progress: { class: 'x', style: '/navigation.css' } }, read: ( value ) => value, router: {}, emit: ( name, detail ) => told.push( [ name, detail.url ] ),
			skeleton: ( to ) => to && built.push( to ), say: () => said++,
			document: { getElementById: () => link, documentElement: { classList: { add: ( name ) => classes.add( name ), remove() {}, contains: ( name ) => classes.has( name ) } }, addEventListener: ( name, callback ) => { on[ name ] = callback; } },
			setTimeout: ( callback ) => { timers.set( ++id, callback ); return id; }, clearTimeout: ( n ) => timers.delete( n ),
		};
		const source = fs.readFileSync( path.join( directory, 'progress.js' ), 'utf8' ).replace( /^import .*$/gm, '' ).replace( 'export const progress', 'this.progress' );
		const waited = () => { [ ...timers.values() ].forEach( ( callback ) => callback() ); timers.clear(); };
		vm.runInNewContext( source, sandbox );
		sandbox.progress.start( href, null, action );
		assert.deepEqual( [ [ ...classes ], said, told ], [ [], 0, [] ], 'nothing inside the wait' );
		waited();
		assert.deepEqual( [ built, [ ...classes ], said, told ], [ [], [ 'x' ], action ? 0 : 1, action ? [ [ 'waiting', href ] ] : [] ], 'the stylesheet is still on its way: all but the skeleton' );
		if ( 'error' === at ) {
			// Chromium gives a link whose stylesheet failed a sheet all the same.
			link.sheet = {};
			on.error?.();
			sandbox.progress.done();
			sandbox.progress.start( href );
			waited();
			assert.deepEqual( [ built, said ], [ [], 2 ], 'a stylesheet that failed: never a skeleton, always the word' );
			continue;
		}
		'done' === at ? sandbox.progress.done() : on[ 'navigation:' + at ]?.();
		link.sheet = {};
		on.load();
		assert.deepEqual( built, at || action ? [] : [ href ], at || 'the stylesheet is here' );
	}
} );

test( 'leaving within 300 ms of the press ends the wait for the loading line, so the page shown again has none (early-taps.js)', () => {
	const load = ( file, ...events ) => {
		const on = {}, classes = new Set(), timers = new Map();
		let id = 0;
		const listen = ( name, callback ) => ( on[ name ] ||= [] ).push( callback );
		const sandbox = {
			URL, location: new URL( 'https://store.test/' ), addEventListener: listen,
			document: { documentElement: { classList: { add: ( n ) => classes.add( n ), remove: ( ...names ) => names.forEach( ( n ) => classes.delete( n ) ) }, hasAttribute: () => true }, addEventListener: listen },
			setTimeout: ( callback, ms ) => { timers.set( ++id, { callback, ms: ms || 0 } ); return id; }, clearTimeout: ( n ) => timers.delete( n ),
		};
		vm.runInNewContext( fs.readFileSync( path.join( path.dirname( directory ), 'early-taps.js' ), 'utf8' ), sandbox );
		const due = ( ms ) => [ ...timers ].filter( ( [ , timer ] ) => timer.ms <= ms ).forEach( ( [ n, { callback } ] ) => { timers.delete( n ); callback(); } );
		const link = { href: 'https://store.test/orders/', type: file ? 'application/pdf' : '' };
		on.click.forEach( ( callback ) => callback( { type: 'click', timeStamp: 1, target: { closest: ( q ) => 'a[href]' === q ? link : null } } ) );
		due( 0 );
		events.forEach( ( event ) => on[ event.type ].forEach( ( callback ) => callback( event ) ) );
		due( 300 );
		return [ ...classes ];
	};
	const run = load.bind( null, false );
	assert.deepEqual( run(), [ 'mizzey-nav' ], 'a slow page shows the line' );
	assert.deepEqual( load( true ), [], 'a file to download shows none' );
	assert.deepEqual( run( { type: 'pagehide' }, { type: 'pageshow', persisted: true } ), [] );
} );
