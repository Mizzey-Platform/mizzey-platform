#!/usr/bin/env node
/**
 * t180's browser part (spec 071 FR-001, FR-007): a listing's sorting, a filter, paging and a product link change the
 * page in place for a guest and for a signed-in member of staff with the WordPress toolbar showing (the owner's
 * report of 21 December 2026: with the toolbar the store loaded every page in full). The toolbar follows the page.
 *
 * One JSON plan, one JSON verdict (the last line). A document load is a new performance.timeOrigin or a lost window
 * marker. The plan: engine, listing (a category with child categories and more than one page of products), signIn
 * (a cookie { name, value }, or null for a guest), toolbar (whether the toolbar is expected).
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const os = require( 'node:os' );
const { answer } = require( './_answer.cjs' );
const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const checks = [];
const check = ( ok, what ) => checks.push( { ok: !! ok, what } );

function playwright() {
	const candidates = [ process.env.PLAYWRIGHT_DIR, 'playwright' ].filter( Boolean );
	for ( const root of [ path.join( os.homedir(), 'AppData/Local/npm-cache/_npx' ), path.join( os.homedir(), '.npm/_npx' ) ] ) {
		if ( fs.existsSync( root ) ) { fs.readdirSync( root ).forEach( ( dir ) => candidates.push( path.join( root, dir, 'node_modules/playwright' ) ) ); }
	}
	for ( const candidate of candidates ) {
		try {
			const pw = require( candidate );
			if ( fs.existsSync( pw[ plan.engine ].executablePath() ) ) { return pw; }
		} catch ( error ) { /* The next installed copy. */ }
	}
	return null;
}

( async () => {
	const pw = playwright();
	if ( ! pw ) {
		answer( { skipped: plan.engine + ' is not installed' } );
		return;
	}
	const who = plan.signIn ? 'signed in with the toolbar' : 'a guest';
	const browser = await pw[ plan.engine ].launch( { headless: true } );
	const errors = [];
	try {
		const context = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
		if ( plan.signIn ) {
			await context.addCookies( [ { name: plan.signIn.name, value: plan.signIn.value, url: new URL( plan.listing ).origin } ] );
		}
		const page = await context.newPage();
		page.on( 'pageerror', ( error ) => errors.push( String( error.message ).slice( 0, 200 ) ) );
		const open = async () => {
			await page.goto( plan.listing, { waitUntil: 'load' } );
			await page.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState, null, { timeout: 8000 } ).catch( () => {} );
			// The listing's own script mounts after the router (on idle).
			await page.waitForTimeout( 1500 );
			return page.evaluate( () => {
				window.__t180 = 1;
				return { origin: performance.timeOrigin, toolbar: !! document.getElementById( 'wpadminbar' ), edit: document.querySelector( '#wp-admin-bar-edit a' )?.getAttribute( 'href' ) || '' };
			} );
		};
		const after = async ( before, what, address ) => {
			await page.waitForFunction( ( want ) => want.test( location.href ) && 'loading' !== document.documentElement.dataset.navigationState, new RegExp( address ), { timeout: 10000 } ).catch( () => {} );
			await page.waitForTimeout( 400 );
			const now = await page.evaluate( () => ( { origin: performance.timeOrigin, marker: 1 === window.__t180, href: location.href, edit: document.querySelector( '#wp-admin-bar-edit a' )?.getAttribute( 'href' ) || '' } ) );
			check( new RegExp( address ).test( now.href ), `${ who }: ${ what } reaches its address (${ now.href })` );
			check( now.origin === before.origin && now.marker, `${ who }: ${ what } changes the page in place, no document load` );
			return now;
		};

		const first = await open();
		check( first.toolbar === !! plan.toolbar, `${ who }: the toolbar is ${ plan.toolbar ? 'shown' : 'not shown' }` );

		// Sorting: the desktop sort list, a choice other than the current one.
		await page.click( '#mizzey-sort' );
		const option = page.locator( '.mizzey-listing__sort [role="option"]:not([aria-selected="true"])' ).first();
		await option.waitFor( { state: 'visible', timeout: 5000 } );
		const sort = await option.getAttribute( 'data-value' );
		await option.click();
		await after( first, 'a sort choice', `orderby=${ sort }` );

		// A filter: a child category of the listing.
		const second = await open();
		const group = page.locator( '.mizzey-filters details:has(input[name="categories[]"]) > summary' ).first();
		( await group.count() ) && ! ( await page.locator( '.mizzey-filters details:has(input[name="categories[]"])[open]' ).count() ) && await group.click();
		const box = page.locator( '.mizzey-filters input[name="categories[]"]' ).first();
		const value = await box.getAttribute( 'value' );
		await box.check( { force: true } );
		await after( second, 'a filter choice', `categories=${ value }` );

		// Paging: page 2, by its path or parameter: a site's own address may hold a 2 (mizzey2, port 8082).
		const third = await open();
		await page.locator( '.mizzey-pagination a:is([href*="/page/2"], [href*="paged=2"])' ).first().click();
		await after( third, 'paging', '(paged=2|/page/2)' );

		// A product link; with the toolbar, its Edit link follows the page.
		const fourth = await open();
		const card = page.locator( 'main .mizzey-card__name > a' ).first();
		const product = await card.getAttribute( 'href' );
		await card.click();
		const shown = await after( fourth, 'a product link', product.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) );
		if ( plan.toolbar ) {
			check( shown.edit && shown.edit !== fourth.edit && /post\.php\?post=\d+/.test( shown.edit ), `${ who }: the toolbar's Edit link follows the product shown (${ fourth.edit } then ${ shown.edit })` );
			// WordPress binds the toolbar's menus once, at the first load: after the change they still open.
			const away = async () => {
				await page.mouse.move( 640, 700 );
				await page.keyboard.press( 'Escape' );
				await page.waitForTimeout( 500 );
			};
			const opens = async ( id ) => {
				await away();
				const box = await page.locator( `#${ id } > .ab-item` ).boundingBox();
				await page.mouse.move( box.x + 4, box.y + 4 );
				await page.mouse.move( box.x + box.width / 2, box.y + box.height / 2, { steps: 4 } );
				await page.waitForTimeout( 600 );
				return page.locator( `#${ id } > .ab-sub-wrapper` ).isVisible();
			};
			check( await opens( 'wp-admin-bar-site-name' ), `${ who }: the toolbar's site menu opens on hover after the change` );
			check( await opens( 'wp-admin-bar-new-content' ), `${ who }: the toolbar's New menu opens on hover after the change` );
			check( await opens( 'wp-admin-bar-my-account' ) && await page.locator( '#wp-admin-bar-logout a' ).isVisible() && /_wpnonce=/.test( await page.locator( '#wp-admin-bar-logout a' ).getAttribute( 'href' ) ), `${ who }: Log out shows in the account menu, with its nonce` );
			await away();
			await page.focus( '#wp-admin-bar-new-content > .ab-item' );
			await page.keyboard.press( 'Enter' );
			await page.waitForTimeout( 400 );
			const still = await page.evaluate( () => 1 === window.__t180 ).catch( () => false );
			check( still && await page.locator( '#wp-admin-bar-new-content > .ab-sub-wrapper' ).isVisible().catch( () => false ), `${ who }: Enter on a toolbar menu opens it after the change` );
			await away();
			// Customize (classic themes only: a block theme's toolbar has none): core's script takes no-customize-support off
			// the body at the first load, and the change must not put it back.
			const customize = page.locator( '#wp-admin-bar-customize > .ab-item' );
			if ( await customize.count() ) {
				const url = new URL( await customize.getAttribute( 'href' ), page.url() ).searchParams.get( 'url' );
				check( await customize.isVisible() && url === page.url(), `${ who }: Customize shows after the change, for the page shown (${ url })` );
			}
		}
		check( 0 === errors.length, `${ who }: no script error (${ errors.join( ' | ' ) })` );
	} catch ( error ) {
		check( false, `${ who }: the run finished (${ String( error.message ).split( '\n' )[ 0 ] })` );
	} finally {
		await browser.close();
	}
	answer( { checks } );
} )().catch( ( error ) => answer( { checks: [ ...checks, { ok: false, what: `the script stopped: ${ String( error && error.stack || error ).slice( 0, 1500 ) }` } ] } ) );
