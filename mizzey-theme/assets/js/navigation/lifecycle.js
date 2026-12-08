/**
 * The registry of page scripts (README.md, "Page scripts"). A script declares itself once with register(name,
 * { selector, mount }); mount(root, context) runs on every page whose new part holds the selector (every page without
 * one) and returns its own unmount, run before the page leaves. Registering a name again replaces the script.
 *
 * root is what is new: the body on a full load, the content region after an in-place change. context is
 * { url, first }, first true on the page as it was loaded in full.
 */

const scripts = new Map();
let root = null;
let context = null;

function mount( script ) {
	try {
		if ( ! script.selector || root.matches( script.selector ) || root.querySelector( script.selector ) ) {
			const off = script.mount( root, context );
			script.unmount = typeof off === 'function' ? off : null;
		}
	} catch ( error ) {
		// One script's fault stops neither the others nor the page.
		self.reportError?.( error );
	}
}

export function register( name, script ) {
	scripts.get( name )?.unmount?.();
	scripts.set( name, ( script = { ...script } ) );
	if ( root ) {
		mount( script );
	}
}

export function mountAll( next, ctx ) {
	root = next;
	context = ctx;
	scripts.forEach( mount );
}

export function unmountAll() {
	scripts.forEach( ( script ) => {
		try {
			script.unmount?.();
		} catch ( error ) {
			self.reportError?.( error );
		}
		script.unmount = null;
	} );
	root = null;
}
