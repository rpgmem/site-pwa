/**
 * Capture the screenshots in docs/screenshots/ from a WordPress seeded by
 * seed.php.
 *
 * Usage:
 *   node .github/scripts/screenshots/capture.mjs <base-url> [out-dir]
 *
 * The admin account is read from SITE_PWA_SHOT_USER / SITE_PWA_SHOT_PASS
 * (default admin / admin, which is what a throwaway install uses).
 * SITE_PWA_SHOT_RESOLVE maps the base URL's host to a local address
 * (`127.0.0.1:8891`), so the site runs under a fictitious domain and the
 * addresses in the shots stay neutral.
 *
 * The admin screens are taken first, while the seed leaves the app for
 * testers only (the Invite links tab needs that mode). The script then
 * switches Access to everyone, so the site banner shows to a visitor, and
 * takes the phone screens.
 */

import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';
import { join } from 'node:path';

const [ base, outDir = 'docs/screenshots' ] = process.argv.slice( 2 );
if ( ! base ) {
	console.error( 'Usage: node capture.mjs <base-url> [out-dir]' );
	process.exit( 1 );
}
const user = process.env.SITE_PWA_SHOT_USER || 'admin';
const pass = process.env.SITE_PWA_SHOT_PASS || 'admin';
mkdirSync( outDir, { recursive: true } );

const ANDROID = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36';
const IOS = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';
const PHONE = { viewport: { width: 412, height: 860 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, userAgent: ANDROID };
const DESKTOP = { viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 };

const app = ( path = '' ) => `${ base }/app/${ path }`;
const tab = ( id ) => `${ base }/wp-admin/options-general.php?page=site-pwa&tab=${ id }`;

async function open( page, url ) {
	await page.goto( url );
	await page.waitForLoadState( 'networkidle' );
}

async function shot( page, name, settle = 400 ) {
	await page.waitForTimeout( settle );
	await page.screenshot( { path: join( outDir, `${ name }.png` ) } );
	console.log( name );
}

async function signIn( context ) {
	const page = await context.newPage();
	await page.goto( `${ base }/wp-login.php` );
	await page.fill( '#user_login', user );
	await page.fill( '#user_pass', pass );
	await Promise.all( [ page.waitForNavigation(), page.click( '#wp-submit' ) ] );
	return page;
}

const resolve = process.env.SITE_PWA_SHOT_RESOLVE;
const browser = await chromium.launch(
	resolve ? { args: [ `--host-resolver-rules=MAP ${ new URL( base ).hostname } ${ resolve }` ] } : {}
);

// The admin screens.
const desk = await browser.newContext( DESKTOP );
const admin = await signIn( desk );
for ( const [ name, id ] of [
	[ '13-settings', 'general' ],
	[ '14-design', 'design' ],
	[ '15-invites', 'invites' ],
	[ '16-usage', 'usage' ],
	[ '18-diagnostics', 'diagnostics' ],
	[ '19-documentation', 'documentation' ],
] ) {
	await open( admin, tab( id ) );
	if ( 'documentation' === id ) {
		// Open on the first topic: the card above it credits the plugin's author.
		await admin.locator( 'h2:has-text("Complete Plugin Documentation")' ).evaluate( ( el ) => {
			el.closest( '.card' ).hidden = true;
		} );
	}
	await shot( admin, name );
}
await open( admin, `${ base }/wp-admin/tools.php?page=site-pwa-notice` );
await shot( admin, '17-notice' );

// Open the app to everyone, so a visitor sees the site banner.
await open( admin, tab( 'general' ) );
await admin.check( 'input[data-site-pwa-access][value="everyone"]', { force: true } );
await Promise.all( [ admin.waitForNavigation(), admin.click( 'button[form]' ) ] );
await desk.close();

// The phone screens, signed in.
const phone = await browser.newContext( PHONE );
const person = await signIn( phone );
// A headless browser offers no screen lock, so Home would open on the
// warning; dismiss it once, as a person would.
await open( person, app() );
await person.locator( '[data-site-pwa-lock-nudge] [data-dismiss]' ).click( { timeout: 5000 } ).catch( () => {} );
for ( const [ name, path ] of [
	[ '1-home', '' ],
	[ '2-screen', 's/timetable/' ],
	[ '3-more', 'more/' ],
	[ '4-news', 'news/' ],
	[ '6-notifications', 'notifications/' ],
	[ '7-preferences', 'preferences/' ],
] ) {
	await open( person, app( path ) );
	await shot( person, name );
}
await open( person, app( 'news/' ) );
const post = await person.locator( 'a[href*="?p="]' ).first().getAttribute( 'href' );
await open( person, post );
await shot( person, '5-post' );

await person.evaluate( () => localStorage.setItem( 'site-pwa-scheme', 'dark' ) );
await open( person, app() );
await shot( person, '8-home-dark' );
await person.evaluate( () => localStorage.removeItem( 'site-pwa-scheme' ) );

// The install card on Android, once the browser offers its dialog.
await open( person, app() );
await person.evaluate( () => {
	const event = new Event( 'beforeinstallprompt' );
	event.prompt = () => Promise.resolve();
	event.userChoice = Promise.resolve( { outcome: 'dismissed' } );
	window.dispatchEvent( event );
} );
await person.locator( '[data-install]' ).first().scrollIntoViewIfNeeded();
await shot( person, '11-install-android' );
await phone.close();

// Signed out: the app's sign-in, the site banner and the iOS steps.
const guest = await ( await browser.newContext( PHONE ) ).newPage();
await open( guest, app( 'login/' ) );
await shot( guest, '9-login' );
await open( guest, base );
await shot( guest, '10-site-banner' );

const ios = await ( await browser.newContext( { ...PHONE, userAgent: IOS } ) ).newPage();
await open( ios, app( 'install/' ) );
await shot( ios, '12-install-ios' );

await browser.close();
