/**
 * The sweep of the admin look (specs/094-admin-look-and-orders, FR-010). As a signed-in Administrator on the "Mizzey"
 * scheme it opens the screens of the menu at 1440 px and at 390 px and fails on: a visible WordPress blue or CoreX
 * gold, text below 4.5:1, a field's edge or a focus mark below 3:1, a page wider than its screen, and controls that
 * lie on each other. What is allowed to differ stands in admin-look-exceptions.json, each entry with its reason.
 *
 * node admin-look-sweep.cjs <plan.json>, run by t207 when MIZZEY_ADMIN_SWEEP is set. The plan:
 *   admin    the address of wp-admin/
 *   cookies  [{ name, value }] of the signed-in Administrator
 *   scope    "wordpress" for WordPress's own screens (the first slice), "all" for every page of the menu
 *   more     addresses to open besides the menu's, relative to wp-admin/
 * Prints { checks: [{ ok, what }], pages, exceptions } or { skipped }.
 */

const fs = require( 'node:fs' );
const path = require( 'node:path' );

const EXCEPTIONS = path.join( __dirname, 'admin-look-exceptions.json' );
const WIDTHS = [ 1440, 390 ];

/** WordPress's own screens, by file. */
const WORDPRESS = /^(index|update-core|edit|post-new|post|edit-tags|term|upload|media-new|edit-comments|themes|nav-menus|widgets|plugins|plugin-install|users|user-new|profile|tools|import|export|site-health|export-personal-data|erase-personal-data|options-[a-z]+|privacy)\.php/;

/** The list, or the reason it cannot be used. */
function exceptions( file = EXCEPTIONS ) {
	const list = JSON.parse( fs.readFileSync( file, 'utf8' ) );
	for ( const entry of list ) {
		for ( const key of [ 'screen', 'part', 'reason' ] ) {
			if ( ! String( entry[ key ] || '' ).trim() ) {
				throw new Error( `An exception without its ${ key }: ${ JSON.stringify( entry ) }` );
			}
		}
	}
	return list;
}

const forScreen = ( list, address ) => list.filter( ( entry ) => entry.screen === '*' || address.includes( entry.screen ) );

/** Runs inside the page: everything wrong with what is on the screen now. */
function audit( allowed ) {
	const BANNED = '2271b1 135e96 3858e9 72aee6 183ad6 2145e6 0a4b78 007cba 3582c4 4f94d4 043959 c9a25e e2c188 ad8643 8b6427 76521d 573a10 e6cf9f f0d4a4'
		.split( ' ' ).map( ( hex ) => [ 0, 2, 4 ].map( ( at ) => parseInt( hex.slice( at, at + 2 ), 16 ) ).join() );
	const found = [];
	const seen = new Set();
	const canvas = document.createElement( 'canvas' ).getContext( '2d', { willReadFrequently: true } );
	const known = new Map();
	/** Any colour the browser prints, as [ r, g, b, a ]. */
	const read = ( text ) => {
		if ( ! known.has( text ) ) {
			const plain = text.match( /^rgba?\((\d+), (\d+), (\d+)(?:, ([\d.]+))?\)$/ );
			if ( plain ) {
				known.set( text, [ +plain[ 1 ], +plain[ 2 ], +plain[ 3 ], plain[ 4 ] === undefined ? 1 : +plain[ 4 ] ] );
			} else {
				canvas.clearRect( 0, 0, 1, 1 );
				canvas.fillStyle = text;
				canvas.fillRect( 0, 0, 1, 1 );
				const [ r, g, b, a ] = canvas.getImageData( 0, 0, 1, 1 ).data;
				known.set( text, [ r, g, b, a / 255 ] );
			}
		}
		return known.get( text );
	};
	const over = ( top, under ) => [ 0, 1, 2 ].map( ( i ) => top[ i ] * top[ 3 ] + under[ i ] * ( 1 - top[ 3 ] ) ).concat( 1 );
	const light = ( c ) => {
		const [ r, g, b ] = c.map( ( v ) => ( v / 255 <= 0.04045 ? v / 255 / 12.92 : ( ( v / 255 + 0.055 ) / 1.055 ) ** 2.4 ) );
		return 0.2126 * r + 0.7152 * g + 0.0722 * b;
	};
	const ratio = ( a, b ) => {
		const [ x, y ] = [ light( a ), light( b ) ].sort( ( m, n ) => n - m );
		return ( x + 0.05 ) / ( y + 0.05 );
	};
	/** The ground under an element, or null where a picture or a gradient lies there. */
	const ground = ( el ) => {
		const layers = [];
		for ( let at = el; at; at = at.parentElement ) {
			const style = getComputedStyle( at );
			if ( style.backgroundImage !== 'none' && ! at.matches( 'select, input' ) ) {
				return null;
			}
			const colour = read( style.backgroundColor );
			if ( colour[ 3 ] > 0 ) {
				layers.push( colour );
				if ( colour[ 3 ] === 1 ) {
					break;
				}
			}
		}
		return layers.reduceRight( ( under, top ) => over( top, under ), [ 255, 255, 255, 1 ] );
	};
	const skipped = ( el, kind ) => allowed.some( ( entry ) =>
		( ! entry.of || entry.of.includes( kind ) ) && ( entry.own ? el.matches( entry.part ) : el.closest( entry.part ) ) );
	const name = ( el ) => el.tagName.toLowerCase() + ( el.id ? '#' + el.id : '' ) +
		[ ...el.classList ].slice( 0, 3 ).map( ( c ) => '.' + c ).join( '' );
	const say = ( kind, el, detail ) => {
		const parent = el.parentElement ? name( el.parentElement ) + ' > ' : '';
		const line = `${ kind }: ${ parent }${ name( el ) } ${ detail }`;
		if ( ! seen.has( line ) ) {
			seen.add( line );
			found.push( line );
		}
	};
	/** What is left of an element's box inside the boxes that cut it; `scrolls` also counts those a person can scroll. */
	const left = ( el, scrolls ) => {
		const { left: l, top: t, right: r, bottom: b } = el.getBoundingClientRect();
		const box = { left: l, top: t, right: r, bottom: b };
		let position = getComputedStyle( el ).position;
		for ( let at = el.parentElement; at && at !== document.body; at = at.parentElement ) {
			const style = getComputedStyle( at );
			const holds = style.transform !== 'none';
			// Only a box the element is laid out in can cut it.
			if ( ( position === 'fixed' && ! holds ) || ( position === 'absolute' && style.position === 'static' && ! holds ) ) {
				continue;
			}
			position = style.position;
			const cut = at.getBoundingClientRect();
			const cuts = ( way ) => way === 'hidden' || way === 'clip' || ( scrolls && way !== 'visible' );
			if ( cuts( style.overflowX ) ) {
				[ box.left, box.right ] = [ Math.max( box.left, cut.left ), Math.min( box.right, cut.right ) ];
			}
			if ( cuts( style.overflowY ) ) {
				[ box.top, box.bottom ] = [ Math.max( box.top, cut.top ), Math.min( box.bottom, cut.bottom ) ];
			}
		}
		return box;
	};
	const visible = ( el ) => {
		const box = el.getBoundingClientRect();
		const rest = left( el, false );
		return rest.right - rest.left > 1 && rest.bottom - rest.top > 1 && box.width > 1 && box.height > 1 && box.right > 0 && box.bottom + scrollY > 0 &&
			el.checkVisibility( { checkOpacity: true, checkVisibilityCSS: true } ) &&
			! el.closest( '.screen-reader-text, .screen-reader-shortcut' );
	};
	const all = [ ...document.body.querySelectorAll( '*' ) ].filter( ( el ) => ! /^(SCRIPT|STYLE|TEMPLATE|NOSCRIPT)$/.test( el.tagName ) && visible( el ) );

	for ( const el of all ) {
		const parts = [ [ '', getComputedStyle( el ) ] ];
		for ( const pseudo of [ '::before', '::after' ] ) {
			const style = getComputedStyle( el, pseudo );
			if ( ! /^(none|normal)$/.test( style.content ) && style.display !== 'none' ) {
				parts.push( [ pseudo, style ] );
			}
		}
		const words = [ ...el.childNodes ].some( ( node ) => node.nodeType === 3 && node.textContent.trim() !== '' ) ||
			( el.matches( 'input:not([type="checkbox"]):not([type="radio"]):not([type="range"]):not([type="color"]), textarea, select' ) );
		if ( ! skipped( el, 'colour' ) ) {
			for ( const [ pseudo, style ] of parts ) {
				const colours = { ground: style.backgroundColor };
				if ( words || ( pseudo && ! /^""$/.test( style.content ) ) ) {
					colours.text = style.color;
				}
				for ( const side of [ 'Top', 'Right', 'Bottom', 'Left' ] ) {
					if ( parseFloat( style[ `border${ side }Width` ] ) > 0 && style[ `border${ side }Style` ] !== 'none' ) {
						colours[ 'border ' + side.toLowerCase() ] = style[ `border${ side }Color` ];
					}
				}
				if ( style.outlineStyle !== 'none' && parseFloat( style.outlineWidth ) > 0 ) {
					colours.outline = style.outlineColor;
				}
				if ( ! pseudo && el.closest( 'svg' ) && el.matches( 'path, circle, rect, polygon' ) && style.fill !== 'none' && ! style.fill.startsWith( 'url' ) ) {
					colours.fill = style.fill;
				}
				( style.boxShadow.match( /(rgba?|color)\([^)]*\)/g ) || [] ).forEach( ( c, i ) => ( colours[ 'shadow ' + ( i + 1 ) ] = c ) );
				for ( const [ where, text ] of Object.entries( colours ) ) {
					const c = read( text );
					if ( c[ 3 ] > 0 && BANNED.includes( c.slice( 0, 3 ).join() ) ) {
						say( 'colour', el, `${ pseudo } ${ where } ${ text }` );
					}
				}
			}
		}
		const off = el.closest( ':disabled, [aria-disabled="true"], .disabled, [aria-hidden="true"]' );
		if ( words && ! off && ! skipped( el, 'text' ) ) {
			const under = ground( el );
			const style = getComputedStyle( el );
			const measured = under && parseFloat( style.fontSize ) > 0 && ratio( over( read( style.color ), under ), under );
			if ( measured && measured < 4.5 ) {
				say( 'text', el, `${ measured.toFixed( 2 ) }:1 (${ style.color } on ${ under.slice( 0, 3 ).map( Math.round ) })` );
			}
		}
		if ( ! off && el.matches( 'input:not([type="submit"]):not([type="button"]):not([type="reset"]):not([type="hidden"]):not([type="range"]):not([type="color"]):not([type="file"]):not([type="image"]):not([readonly]), textarea, select' ) && ! skipped( el, 'edge' ) ) {
			const style = getComputedStyle( el );
			const under = el.parentElement && ground( el.parentElement );
			if ( under && parseFloat( style.borderTopWidth ) > 0 ) {
				const measured = Math.max( ratio( over( read( style.borderTopColor ), under ), under ), ratio( over( read( style.backgroundColor ), under ), under ) );
				if ( measured < 3 ) {
					say( 'edge', el, `${ measured.toFixed( 2 ) }:1 (${ style.borderTopColor })` );
				}
			}
		}
	}

	const wide = Math.max( document.documentElement.scrollWidth, document.body.scrollWidth );
	if ( wide > innerWidth + 1 ) {
		const cause = all.filter( ( el ) => el.getBoundingClientRect().right > innerWidth + 1 || el.getBoundingClientRect().left < -1 ).slice( 0, 3 ).map( name ).join( ', ' );
		say( 'width', document.body, `${ wide } px on a screen of ${ innerWidth } (${ cause })` );
	}

	const controls = all.filter( ( el ) => el.matches( 'button, a.button, .page-title-action, input:not([type="hidden"]), select, textarea' ) &&
		! el.closest( '#wpadminbar, #adminmenuwrap' ) && /^(static|relative)$/.test( getComputedStyle( el ).position ) && ! skipped( el, 'overlap' ) );
	const boxes = controls.map( ( el ) => left( el, true ) );
	for ( let i = 0; i < controls.length; i++ ) {
		for ( let j = i + 1; j < controls.length; j++ ) {
			const [ a, b ] = [ boxes[ i ], boxes[ j ] ];
			if ( Math.min( a.right, b.right ) - Math.max( a.left, b.left ) > 2 && Math.min( a.bottom, b.bottom ) - Math.max( a.top, b.top ) > 2 &&
				! controls[ i ].contains( controls[ j ] ) && ! controls[ j ].contains( controls[ i ] ) ) {
				say( 'overlap', controls[ i ], `with ${ name( controls[ j ] ) }` );
			}
		}
	}
	return found;
}

/** Runs inside the page, before the first Tab: what every element looks like while nothing has the keyboard. */
function rest() {
	if ( document.activeElement && document.activeElement !== document.body ) {
		document.activeElement.blur();
	}
	// A mark that fades in would be read before it is there.
	document.head.appendChild( document.createElement( 'style' ) ).textContent = '*, *::before, *::after { transition: none !important; }';
	window.mizzeyRest = new WeakMap();
	for ( const el of document.body.querySelectorAll( '*' ) ) {
		window.mizzeyRest.set( el, [ null, '::before', '::after' ].map( ( pseudo ) => {
			const { outline, outlineOffset, boxShadow, borderTopWidth, borderTopStyle, borderTopColor } = getComputedStyle( el, pseudo );
			return { outline: outline + outlineOffset, boxShadow, borderTopWidth, borderTopStyle, borderTopColor };
		} ) );
	}
}

/**
 * Runs inside the page: the mark on the element that has the keyboard, and whether it can be seen. A mark is what is
 * there now and was not at rest (see rest()): an outline, a shadow with a solid edge, or a border that changed, on the
 * element itself or on what is drawn for it right beside it, 3:1 against what lies under it.
 */
function mark( allowed ) {
	const el = document.activeElement;
	if ( ! el || el === document.body || /^(IFRAME|OBJECT|EMBED)$/.test( el.tagName ) ||
		allowed.some( ( entry ) => ( ! entry.of || entry.of.includes( 'edge' ) ) && ( entry.own ? el.matches( entry.part ) : el.closest( entry.part ) ) ) ) {
		return null;
	}
	// The calendar button inside a date field is the browser's own stop: the field shows its mark on the stops before it.
	if ( el.matches( 'input[type="date"], input[type="time"], input[type="datetime-local"], input[type="month"]' ) && ! el.matches( ':focus-visible' ) ) {
		return null;
	}
	const name = el.tagName.toLowerCase() + ( el.id ? '#' + el.id : '' ) + [ ...el.classList ].slice( 0, 3 ).map( ( c ) => '.' + c ).join( '' );
	const canvas = document.createElement( 'canvas' ).getContext( '2d', { willReadFrequently: true } );
	const read = ( text ) => {
		canvas.clearRect( 0, 0, 1, 1 );
		canvas.fillStyle = text;
		canvas.fillRect( 0, 0, 1, 1 );
		const [ r, g, b, a ] = canvas.getImageData( 0, 0, 1, 1 ).data;
		return [ r, g, b, a / 255 ];
	};
	const over = ( top, under ) => [ 0, 1, 2 ].map( ( i ) => top[ i ] * top[ 3 ] + under[ i ] * ( 1 - top[ 3 ] ) ).concat( 1 );
	const light = ( c ) => {
		const [ r, g, b ] = c.map( ( v ) => ( v / 255 <= 0.04045 ? v / 255 / 12.92 : ( ( v / 255 + 0.055 ) / 1.055 ) ** 2.4 ) );
		return 0.2126 * r + 0.7152 * g + 0.0722 * b;
	};
	const ratio = ( a, b ) => {
		const [ x, y ] = [ light( a ), light( b ) ].sort( ( m, n ) => n - m );
		return ( x + 0.05 ) / ( y + 0.05 );
	};
	const ground = ( from ) => {
		const layers = [];
		for ( let at = from; at; at = at.parentElement ) {
			const colour = read( getComputedStyle( at ).backgroundColor );
			layers.push( colour );
			if ( colour[ 3 ] === 1 ) {
				break;
			}
		}
		return layers.reduceRight( ( under, top ) => over( top, under ), [ 255, 255, 255, 1 ] );
	};
	let best = 0;
	let seen = '';
	const weigh = ( colour, under, what ) => {
		const measured = ratio( over( read( colour ), under ), under );
		if ( measured > best ) {
			[ best, seen ] = [ measured, `${ what } ${ colour }` ];
		}
	};
	const near = new Set( [ el, ...[ ...el.querySelectorAll( '*' ) ].slice( 0, 12 ), ...( el.parentElement && el.parentElement !== document.body ? [ el.parentElement, ...[ ...el.parentElement.children ].slice( 0, 12 ) ] : [] ) ] );
	for ( const one of near ) {
		const before = ( window.mizzeyRest && window.mizzeyRest.get( one ) ) || [];
		[ null, '::before', '::after' ].forEach( ( pseudo, i ) => {
			const now = getComputedStyle( one, pseudo );
			if ( pseudo && /^(none|normal)$/.test( now.content ) ) {
				return;
			}
			const was = before[ i ];
			const inside = ground( one );
			const around = pseudo ? inside : ground( one.parentElement );
			// A ring drawn inwards lies on the element's own ground; one drawn outwards lies on what is around it.
			if ( now.outlineStyle !== 'none' && parseFloat( now.outlineWidth ) >= 1 && ( ! was || was.outline !== now.outline + now.outlineOffset ) ) {
				weigh( now.outlineColor, parseFloat( now.outlineOffset ) < 0 ? inside : around, 'outline' );
			}
			if ( now.boxShadow !== 'none' && ( ! was || was.boxShadow !== now.boxShadow ) ) {
				const old = was ? was.boxShadow.split( /,(?![^(]*\))/ ).map( ( s ) => s.trim() ) : [];
				for ( const shadow of now.boxShadow.split( /,(?![^(]*\))/ ).map( ( s ) => s.trim() ) ) {
					const [ , colour, sizes ] = shadow.match( /^(.*?\)|\S+) (.*)$/ );
					const [ x, y, blur, spread ] = sizes.split( ' ' ).map( parseFloat );
					// Half of the blur is all that is left of a soft edge.
					if ( ! old.includes( shadow ) && Math.max( Math.abs( x ), Math.abs( y ) ) + spread - blur / 2 >= 1 ) {
						weigh( colour, sizes.includes( 'inset' ) ? inside : around, 'shadow' );
					}
				}
			}
			if ( was && now.borderTopStyle !== 'none' && parseFloat( now.borderTopWidth ) >= 1 && ( was.borderTopColor !== now.borderTopColor || was.borderTopWidth !== now.borderTopWidth ) ) {
				const old = was.borderTopStyle !== 'none' && parseFloat( was.borderTopWidth ) >= 1 ? over( read( was.borderTopColor ), around ) : around;
				weigh( now.borderTopColor, old, 'border' );
			}
		} );
	}
	if ( best >= 3 ) {
		return null;
	}
	return best <= 1.001 ? `focus: ${ name } has no mark` : `focus: ${ name } ${ best.toFixed( 2 ) }:1 (${ seen })`;
}

async function main() {
	const { loadPlaywright } = require( './_theme-preview.cjs' );
	const { answer } = require( './_answer.cjs' );
	const { localSite } = require( './_local.cjs' );
	const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
	const list = exceptions();
	const site = localSite( plan.admin );
	const { pw, launch } = loadPlaywright() || {};
	if ( ! pw ) {
		return answer( { skipped: 'Playwright is not installed.' } );
	}
	const browser = await pw.chromium.launch( launch );
	const checks = [];
	const pages = [];
	let addresses = null;
	for ( const width of WIDTHS ) {
		const phone = width < 600;
		const context = await browser.newContext( { viewport: { width, height: 900 }, isMobile: phone, hasTouch: phone, reducedMotion: 'reduce' } );
		await context.addCookies( plan.cookies.map( ( { name, value } ) => ( { name, value, url: site.origin + '/' } ) ) );
		await context.route( site.outside, ( route ) => route.abort() );
		const page = await context.newPage();
		page.on( 'dialog', ( dialog ) => dialog.accept().catch( () => {} ) );
		if ( ! addresses ) {
			await page.goto( plan.admin, { waitUntil: 'domcontentloaded' } );
			const menu = await page.$$eval( '#adminmenu a[href]', ( links ) => links.map( ( link ) => link.href ) );
			// One of each kind reached from a list: a post, a page, a term, a person.
			const inside = [];
			for ( const from of [ 'edit.php', 'edit.php?post_type=page', 'edit-tags.php?taxonomy=category', 'users.php' ] ) {
				await page.goto( new URL( from, plan.admin ).href, { waitUntil: 'domcontentloaded' } );
				inside.push( ...await page.$$eval( '#the-list a.row-title, #the-list .username a', ( links ) => links.slice( 0, 1 ).map( ( link ) => link.href ) ) );
			}
			// A link that carries an action or a check would do something: the sweep only looks.
			addresses = [ ...new Set( [ ...menu, ...inside, ...( plan.more || [] ).map( ( more ) => new URL( more, plan.admin ).href ) ].map( ( href ) => href.split( '#' )[ 0 ] ) ) ]
				.filter( ( href ) => href.startsWith( plan.admin ) && ! /_wpnonce=|[?&]action=(?!edit\b)/.test( href ) )
				.filter( ( href ) => plan.scope === 'all' || WORDPRESS.test( href.slice( plan.admin.length ) || 'index.php' ) && ! href.includes( 'page=' ) );
			checks.push( { ok: addresses.length > 10, what: `the menu was read: ${ addresses.length } screens` } );
		}
		for ( const address of addresses ) {
			const short = address.slice( plan.admin.length ) || 'index.php';
			const allowed = forScreen( list, address );
			const wrong = [];
			const look = async ( state ) => {
				for ( const line of await page.evaluate( audit, allowed ) ) {
					wrong.push( state ? `${ state }: ${ line }` : line );
				}
			};
			try {
				const response = await page.goto( address, { waitUntil: 'load', timeout: 60000 } );
				await page.waitForTimeout( 600 );
				if ( ! response || response.status() !== 200 ) {
					wrong.push( `answered ${ response ? response.status() : 'nothing' }` );
				} else if ( ! await page.evaluate( () => document.body.classList.contains( 'admin-color-mizzey' ) ) ) {
					wrong.push( 'does not wear the scheme' );
				} else {
					await look( '' );
					if ( ! phone ) {
						await page.evaluate( rest );
						for ( let press = 0; press < 40; press++ ) {
							await page.keyboard.press( 'Tab' );
							const line = await page.evaluate( mark, allowed );
							if ( line && ! wrong.includes( line ) ) {
								wrong.push( line );
							}
						}
					}
					const quick = page.locator( '#the-list .editinline' ).first();
					if ( await quick.count() ) {
						await quick.evaluate( ( button ) => button.click() );
						await page.waitForTimeout( 200 );
						await look( 'quick edit' );
					}
					const shot = page.locator( '.attachments .attachment' ).first();
					if ( short.startsWith( 'upload.php' ) && await shot.count() ) {
						await shot.click();
						await page.waitForTimeout( 500 );
						await look( 'media window' );
					}
				}
			} catch ( error ) {
				wrong.push( 'could not be read: ' + String( error.message ).split( '\n' )[ 0 ] );
			}
			pages.push( `${ short } at ${ width }` );
			checks.push( { ok: wrong.length === 0, what: `${ short } at ${ width } px${ wrong.length ? ': ' + wrong.slice( 0, 12 ).join( ' | ' ) + ( wrong.length > 12 ? ` | and ${ wrong.length - 12 } more` : '' ) : '' }` } );
		}
		await context.close();
	}
	await browser.close();
	answer( { checks, pages, exceptions: list.map( ( { screen, part, reason } ) => `${ screen }: ${ part }: ${ reason }` ) } );
}

if ( require.main === module ) {
	main().catch( ( error ) => require( './_answer.cjs' ).fail( error ) );
}

module.exports = { audit, rest, mark, exceptions, forScreen };
