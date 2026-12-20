/**
 * The service worker in a real browser (#322). The Vitest suite drives the
 * worker's `route()` as a pure function, which proves the decision and never
 * the registration, the scope, the precache or what Chromium does with a
 * navigation while offline. This script checks those against a running
 * WordPress with the app switched on:
 *
 * 1. the worker registers at the site root, from `/site-pwa-sw.js`;
 * 2. it precaches the offline page, and answers an app page with it offline;
 * 3. it answers an app page online too (network first, through the worker);
 * 4. it leaves a page outside the app alone, online and offline;
 * 5. axe-core finds no serious or critical violation on the app's pages, in
 *    the light and the dark scheme (#353), outside the EXCEPTIONS below.
 *
 * Usage:
 *   node .github/scripts/browser-smoke/smoke.mjs <base-url>
 *
 * The account is read from SITE_PWA_SMOKE_USER / SITE_PWA_SMOKE_PASS
 * (default admin / admin, what a throwaway install uses), and the browser
 * from SITE_PWA_CHROMIUM when set (a Chromium Playwright did not install).
 * With SITE_PWA_AXE_REPORT=1 the accessibility pass also prints every
 * finding of every impact, which is how an audit reads the whole picture.
 */

import { createRequire } from 'node:module';
import { chromium } from 'playwright';

const axePath = createRequire( import.meta.url ).resolve( 'axe-core/axe.min.js' );

const base = ( process.argv[ 2 ] || '' ).replace( /\/$/, '' );
if ( ! base ) {
	console.error( 'Usage: node smoke.mjs <base-url>' );
	process.exit( 1 );
}
const user = process.env.SITE_PWA_SMOKE_USER || 'admin';
const pass = process.env.SITE_PWA_SMOKE_PASS || 'admin';
const app = `${ base }/app/`;
const offline = `${ base }/app/offline/`;

const failures = [];
function check( label, ok, detail = '' ) {
	console.log( `${ ok ? 'PASS' : 'FAIL' }  ${ label }${ ok || ! detail ? '' : ` (${ detail })` }` );
	if ( ! ok ) {
		failures.push( label );
	}
}

/**
 * The axe-core findings the smoke accepts, each with its reason. An entry
 * names the rule and, optionally, the page label it is accepted on and a
 * piece of the element's selector; an entry that no longer matches any
 * finding fails the smoke, so the list cannot outlive what it excuses.
 *
 * @type {Array<{rule: string, page?: string, target?: string, reason: string}>}
 */
const EXCEPTIONS = [];

/** Only these impacts fail the smoke; the rest are reported with SITE_PWA_AXE_REPORT. */
const BLOCKING = [ 'serious', 'critical' ];

/**
 * The pages the accessibility pass reads: the label, the path and whether it
 * needs a signed-in account.
 */
const A11Y_PAGES = [
	{ label: 'app sign-in', path: '/app/login/', signedIn: false },
	{ label: 'WordPress login (standalone)', path: '/wp-login.php', signedIn: false, standalone: true },
	{ label: 'offline page', path: '/app/offline/', signedIn: false },
	{ label: 'home', path: '/app/', signedIn: true },
	{ label: 'More', path: '/app/more/', signedIn: true },
	{ label: 'Preferences', path: '/app/preferences/', signedIn: true },
	{ label: 'News', path: '/app/news/', signedIn: true },
	{ label: 'Notifications', path: '/app/notifications/', signedIn: true },
	{ label: 'Account', path: '/app/account/', signedIn: true },
];

/**
 * Headless Chromium cannot emulate `display-mode: standalone`, so the rules
 * under it (the login's, login.css) are copied out of their media block, the
 * way a screenshot of the installed login is taken.
 *
 * @param {import('playwright').Page} page The page.
 * @return {Promise<number>} How many rules were unwrapped.
 */
function unwrapStandalone( page ) {
	return page.evaluate( () => {
		let count = 0;
		for ( const sheet of Array.from( document.styleSheets ) ) {
			let rules;
			try {
				rules = Array.from( sheet.cssRules );
			} catch {
				continue;
			}
			for ( const rule of rules ) {
				if ( rule instanceof CSSMediaRule && /display-mode:\s*standalone/.test( rule.conditionText ) ) {
					for ( const inner of Array.from( rule.cssRules ) ) {
						sheet.insertRule( inner.cssText, sheet.cssRules.length );
						count++;
					}
				}
			}
		}
		return count;
	} );
}

/**
 * Run axe-core on the page.
 *
 * @param {import('playwright').Page} page The page.
 * @return {Promise<{violations: Array<{id: string, impact: string, help: string, nodes: Array<{target: string[], impact: string}>}>, contrast: number, undecided: string[]}>}
 *         The violations, how many text/ground pairs the contrast rule measured, and the ones it could not decide.
 */
async function axe( page ) {
	await page.addScriptTag( { path: axePath } );
	return page.evaluate( async () => {
		const result = await window.axe.run( document );
		const contrast = result.passes.find( ( r ) => 'color-contrast' === r.id );
		return {
			violations: result.violations.map( ( v ) => ( {
				id: v.id,
				impact: v.impact,
				help: v.help,
				nodes: v.nodes.map( ( n ) => ( { target: n.target.map( String ), impact: n.impact } ) ),
			} ) ),
			contrast: contrast ? contrast.nodes.length : 0,
			undecided: result.incomplete.filter( ( r ) => 'color-contrast' === r.id ).flatMap( ( r ) => r.nodes.map( ( n ) => n.target.join( ' ' ) ) ),
		};
	} );
}

/**
 * Poll in the page until a condition holds, or give up.
 *
 * @param {import('playwright').Page} page The page.
 * @param {Function}                  fn   Evaluated in the page; truthy ends the wait.
 * @param {*}                         arg  Its argument.
 * @return {Promise<boolean>} Whether it held.
 */
async function eventually( page, fn, arg ) {
	try {
		await page.waitForFunction( fn, arg, { timeout: 15000, polling: 250 } );
		return true;
	} catch {
		return false;
	}
}

const browser = await chromium.launch( process.env.SITE_PWA_CHROMIUM ? { executablePath: process.env.SITE_PWA_CHROMIUM } : {} );
const context = await browser.newContext();
const page = await context.newPage();

try {
	await page.goto( `${ base }/wp-login.php?redirect_to=${ encodeURIComponent( app ) }` );
	await page.fill( '#user_login', user );
	await page.fill( '#user_pass', pass );
	await Promise.all( [ page.waitForURL( `${ app }**` ), page.click( '#wp-submit' ) ] );

	// 1. Registration and scope.
	const registered = await eventually( page, () => navigator.serviceWorker && navigator.serviceWorker.getRegistration().then( ( r ) => !! ( r && r.active ) ) );
	const worker = registered ? await page.evaluate( async () => {
		const r = await navigator.serviceWorker.ready;
		return { scope: r.scope, script: r.active.scriptURL };
	} ) : null;
	check( 'the worker registers', registered );
	check( 'its scope is the site root', !! worker && worker.scope === `${ base }/`, worker && worker.scope );
	check( 'its script is /site-pwa-sw.js', !! worker && new URL( worker.script ).pathname === '/site-pwa-sw.js', worker && worker.script );

	// 2. The precache.
	check( 'the offline page is precached', await eventually( page, ( url ) => caches.match( url ).then( Boolean ), offline ) );

	// 3. An app page, online, goes through the worker once it controls the page.
	const online = await page.reload();
	check( 'the worker controls the app page', await page.evaluate( () => !! navigator.serviceWorker.controller ) );
	check( 'an app page is answered through the worker', !! online && online.fromServiceWorker() && online.ok() );

	// 4. A page outside the app is not the worker's.
	const site = await page.goto( `${ base }/` );
	check( 'a page outside the app is not answered by the worker', !! site && ! site.fromServiceWorker() && site.ok() );
	const rest = await page.goto( `${ base }/wp-json/` );
	check( 'the REST API is not answered by the worker', !! rest && ! rest.fromServiceWorker() );

	// 2, continued, and 4 offline.
	await context.setOffline( true );
	const down = await page.goto( app ).catch( ( error ) => error );
	const answered = !! down && ! ( down instanceof Error );
	const title = answered ? await page.title() : String( down && down.message ).split( '\n' )[ 0 ];
	check( 'offline, an app page shows the offline page', answered && down.fromServiceWorker() && 'No connection' === title, title );
	let outside = 'answered';
	try {
		await page.goto( `${ base }/?p=1` );
	} catch ( error ) {
		outside = String( error.message ).includes( 'ERR_INTERNET_DISCONNECTED' ) ? 'refused' : error.message;
	}
	check( 'offline, a page outside the app is left to the browser', 'refused' === outside, outside );
	await context.setOffline( false );
} catch ( error ) {
	check( 'the smoke ran to the end', false, error.message );
}

// 5. Accessibility, in a fresh context so the worker above plays no part.
const used = new Set();
for ( const scheme of [ 'light', 'dark' ] ) {
	const a11y = await browser.newContext( { colorScheme: scheme, serviceWorkers: 'block' } );
	const view = await a11y.newPage();
	try {
		let signedIn = false;
		for ( const target of A11Y_PAGES ) {
			if ( target.signedIn && ! signedIn ) {
				await view.goto( `${ base }/wp-login.php?redirect_to=${ encodeURIComponent( app ) }` );
				await view.fill( '#user_login', user );
				await view.fill( '#user_pass', pass );
				await Promise.all( [ view.waitForURL( `${ app }**` ), view.click( '#wp-submit' ) ] );
				signedIn = true;
			}
			const label = `${ target.label }, ${ scheme }`;
			const response = await view.goto( `${ base }${ target.path }` );
			if ( ! response || ! response.ok() ) {
				check( `${ label }: the page answers`, false, response ? String( response.status() ) : 'no response' );
				continue;
			}
			if ( target.standalone ) {
				check( `${ label }: the standalone rules apply`, await unwrapStandalone( view ) > 0 );
			}
			const blocking = [];
			const found = await axe( view );
			if ( process.env.SITE_PWA_AXE_REPORT ) {
				console.log( `  axe  ${ label } | contrast pairs measured: ${ found.contrast }, undecided: ${ found.undecided.join( ', ' ) || 'none' }` );
			}
			// A page whose text axe could not measure would pass on nothing.
			check( `${ label }: axe measured the contrast`, found.contrast > 0 );
			for ( const violation of found.violations ) {
				for ( const node of violation.nodes ) {
					const impact = node.impact || violation.impact;
					const selector = node.target.join( ' ' );
					if ( process.env.SITE_PWA_AXE_REPORT ) {
						console.log( `  axe  ${ label } | ${ violation.id } | ${ impact } | ${ selector }` );
					}
					if ( ! BLOCKING.includes( impact ) ) {
						continue;
					}
					const excused = EXCEPTIONS.findIndex( ( e ) => e.rule === violation.id && ( ! e.page || e.page === target.label ) && ( ! e.target || selector.includes( e.target ) ) );
					if ( excused >= 0 ) {
						used.add( excused );
						continue;
					}
					blocking.push( `${ violation.id } (${ impact }) on ${ selector }: ${ violation.help }` );
				}
			}
			check( `${ label }: no serious or critical axe finding`, ! blocking.length, blocking.join( '; ' ) );
		}
	} catch ( error ) {
		check( `the accessibility pass ran to the end (${ scheme })`, false, error.message );
	} finally {
		await a11y.close();
	}
}
EXCEPTIONS.forEach( ( exception, index ) => {
	check( `the axe exception for ${ exception.rule } still matches a finding`, used.has( index ), exception.reason );
} );

await browser.close();

if ( failures.length ) {
	console.error( `\n${ failures.length } check(s) failed.` );
	process.exit( 1 );
}
console.log( '\nEvery check passed.' );
