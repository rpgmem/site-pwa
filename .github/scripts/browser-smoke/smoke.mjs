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
 * 4. it leaves a page outside the app alone, online and offline.
 *
 * Usage:
 *   node .github/scripts/browser-smoke/smoke.mjs <base-url>
 *
 * The account is read from SITE_PWA_SMOKE_USER / SITE_PWA_SMOKE_PASS
 * (default admin / admin, what a throwaway install uses), and the browser
 * from SITE_PWA_CHROMIUM when set (a Chromium Playwright did not install).
 */

import { chromium } from 'playwright';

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
} finally {
	await browser.close();
}

if ( failures.length ) {
	console.error( `\n${ failures.length } check(s) failed.` );
	process.exit( 1 );
}
console.log( '\nEvery check passed.' );
