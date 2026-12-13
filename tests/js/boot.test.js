/**
 * The browser boot block of each script, the code after its `module.exports`
 * return (#321). Each file is run as a page runs it, under its real file name
 * so V8 attributes the coverage, against the markup the server prints.
 */
import { describe, it, expect, vi, afterEach } from 'vitest';
import { readFileSync } from 'node:fs';
import { runInThisContext } from 'node:vm';
import { resolve } from 'node:path';

const run = ( name ) => {
	const file = resolve( process.cwd(), `assets/js/${ name }.js` );
	runInThisContext( readFileSync( file, 'utf8' ), { filename: file } );
};
const flush = () => new Promise( ( done ) => setTimeout( done, 0 ) );

function script( attrs ) {
	const tag = document.createElement( 'script' );
	Object.entries( attrs ).forEach( ( [ name, value ] ) => tag.setAttribute( name, value ) );
	document.body.appendChild( tag );
	return tag;
}

describe( 'boot blocks', () => {
	afterEach( () => {
		vi.restoreAllMocks();
		vi.unstubAllGlobals();
		document.body.innerHTML = '';
		document.documentElement.className = '';
		delete window.SitePwa;
		delete window.wp;
		delete window.sitePwaIcon;
		try {
			window.localStorage.clear();
		} catch {
			// Nothing kept.
		}
	} );

	it( 'share.js wires every share box once the page is parsed', async () => {
		document.body.innerHTML = '<div class="site-pwa-share" data-url="https://x.test/p" data-title="T" data-copy-failed="Copy:"><button data-share hidden></button><p data-status></p></div>';
		const share = vi.fn( () => Promise.resolve( { ok: true } ) );
		window.SitePwa = { share, supports: () => true, errors: { CANCELLED: 'cancelled' } };

		run( 'share' );
		document.dispatchEvent( new Event( 'DOMContentLoaded' ) );
		const button = document.querySelector( '[data-share]' );
		expect( button.hidden ).toBe( false );
		button.click();
		expect( share ).toHaveBeenCalledWith( { title: 'T', url: 'https://x.test/p' } );
	} );

	it( 'home.js hides a banner dismissed earlier, and runs when storage is refused', () => {
		window.localStorage.setItem( 'site-pwa-banner:news', '1' );
		document.body.innerHTML = '<div data-banner="news"><button data-dismiss></button></div>';
		run( 'home' );
		expect( document.querySelector( '[data-banner]' ).hidden ).toBe( true );

		document.body.innerHTML = '<div data-banner="other"><button data-dismiss></button></div>';
		vi.spyOn( window, 'localStorage', 'get' ).mockImplementation( () => {
			throw new Error( 'refused' );
		} );
		run( 'home' );
		const banner = document.querySelector( '[data-banner]' );
		banner.querySelector( '[data-dismiss]' ).click();
		expect( banner.hidden ).toBe( true );
	} );

	it( 'badge.js asks for the count on opening and on every return', async () => {
		const tag = script( { src: '/badge.js', 'data-url': 'https://x.test/wp-json/site-pwa/v1/badge', 'data-nonce': 'fake-nonce' } );
		vi.spyOn( document, 'currentScript', 'get' ).mockReturnValue( tag );
		const setAppBadge = vi.fn( () => Promise.resolve() );
		Object.defineProperty( navigator, 'setAppBadge', { value: setAppBadge, configurable: true } );
		Object.defineProperty( navigator, 'clearAppBadge', { value: vi.fn( () => Promise.resolve() ), configurable: true } );
		const fetch = vi.fn( () => Promise.resolve( { ok: true, json: () => Promise.resolve( { count: 2 } ) } ) );
		vi.stubGlobal( 'fetch', fetch );

		run( 'badge' );
		await flush();
		expect( setAppBadge ).toHaveBeenCalledWith( 2 );

		vi.spyOn( document, 'visibilityState', 'get' ).mockReturnValue( 'hidden' );
		document.dispatchEvent( new Event( 'visibilitychange' ) );
		expect( fetch ).toHaveBeenCalledTimes( 1 );
		vi.spyOn( document, 'visibilityState', 'get' ).mockReturnValue( 'visible' );
		document.dispatchEvent( new Event( 'visibilitychange' ) );
		expect( fetch ).toHaveBeenCalledTimes( 2 );

		delete navigator.setAppBadge;
		delete navigator.clearAppBadge;
	} );

	it( 'usage.js reports an opening of the installed app, with or without storage', async () => {
		script( { 'data-url': 'https://x.test/wp-json/site-pwa/v1/seen', 'data-nonce': 'fake-nonce' } );
		window.SitePwa = { installed: () => true };
		const fetch = vi.fn( () => Promise.resolve( { ok: true } ) );
		vi.stubGlobal( 'fetch', fetch );

		run( 'usage' );
		await flush();
		expect( fetch ).toHaveBeenCalledTimes( 1 );
		expect( fetch.mock.calls[ 0 ][ 0 ] ).toBe( 'https://x.test/wp-json/site-pwa/v1/seen' );

		vi.spyOn( window, 'localStorage', 'get' ).mockImplementation( () => {
			throw new Error( 'refused' );
		} );
		run( 'usage' );
		await flush();
		expect( fetch ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'push.js wires the card and the invite, and keeps the invite hidden when storage is refused', async () => {
		document.body.innerHTML = '<div data-site-pwa-push><p data-push-state="wait"></p><p data-push-state="unsupported" hidden></p></div>'
			+ '<div data-site-pwa-push-invite hidden></div>';
		vi.spyOn( window, 'localStorage', 'get' ).mockImplementation( () => {
			throw new Error( 'refused' );
		} );

		run( 'push' );
		await flush();
		expect( document.querySelector( '[data-push-state="unsupported"]' ).hidden ).toBe( false );
		expect( document.querySelector( '[data-site-pwa-push-invite]' ).hidden ).toBe( true );

		document.body.innerHTML = '';
		expect( () => run( 'push' ) ).not.toThrow();
	} );

	it( 'more.js wires every Preferences control the page prints', () => {
		document.body.innerHTML = `
			<fieldset data-site-pwa-theme><input type="radio" name="t" value="auto"><input type="radio" name="t" value="dark"></fieldset>
			<fieldset data-site-pwa-text-size><input type="radio" name="s" value="100"><input type="radio" name="s" value="130"></fieldset>
			<fieldset data-site-pwa-contrast='["site-pwa-contrast-high"]'><input type="radio" name="c" value="auto"><input type="radio" name="c" value="high"></fieldset>
			<input type="checkbox" data-site-pwa-read-aloud-switch>
			<div data-site-pwa-device-prefs hidden><label hidden><input type="checkbox" data-site-pwa-vibrate-switch></label></div>
			<input type="checkbox" data-site-pwa-stats-switch data-id="G-FAKE">`;
		window.SitePwa = { supports: ( name ) => 'vibrate' === name };
		vi.stubGlobal( 'matchMedia', vi.fn( () => ( { matches: false } ) ) );

		run( 'more' );

		const size = document.querySelector( '[data-site-pwa-text-size] input[value="130"]' );
		size.checked = true;
		size.dispatchEvent( new Event( 'change' ) );
		expect( document.documentElement.classList.contains( 'site-pwa-text-130' ) ).toBe( true );

		const high = document.querySelector( '[data-site-pwa-contrast] input[value="high"]' );
		high.checked = true;
		high.dispatchEvent( new Event( 'change' ) );
		expect( document.documentElement.classList.contains( 'site-pwa-contrast-high' ) ).toBe( true );

		expect( document.querySelector( '[data-site-pwa-device-prefs]' ).hidden ).toBe( false );

		const stats = document.querySelector( '[data-site-pwa-stats-switch]' );
		stats.checked = false;
		stats.dispatchEvent( new Event( 'change' ) );
		expect( window[ 'ga-disable-G-FAKE' ] ).toBe( true );
		delete window[ 'ga-disable-G-FAKE' ];
	} );

	it( 'more.js runs on a page with no control and with storage refused', () => {
		vi.spyOn( window, 'localStorage', 'get' ).mockImplementation( () => {
			throw new Error( 'refused' );
		} );
		expect( () => run( 'more' ) ).not.toThrow();
	} );

	it( 'admin-dark.js follows the device while the mode is auto', () => {
		const tag = script( { 'data-mode': 'auto' } );
		vi.spyOn( document, 'currentScript', 'get' ).mockReturnValue( tag );
		const listeners = [];
		const query = { matches: true, addEventListener: ( type, fn ) => listeners.push( fn ) };
		vi.stubGlobal( 'matchMedia', vi.fn( () => query ) );

		run( 'admin-dark' );
		expect( document.documentElement.classList.contains( 'site-pwa-admin-dark' ) ).toBe( true );

		query.matches = false;
		listeners.forEach( ( fn ) => fn() );
		expect( document.documentElement.classList.contains( 'site-pwa-admin-dark' ) ).toBe( false );
	} );

	it( 'admin-dark.js stays light without its tag or matchMedia', () => {
		vi.spyOn( document, 'currentScript', 'get' ).mockReturnValue( null );
		vi.stubGlobal( 'matchMedia', undefined );
		run( 'admin-dark' );
		expect( document.documentElement.classList.contains( 'site-pwa-admin-dark' ) ).toBe( false );
	} );

	it( 'admin-invites.js wires the Copy buttons of the invites list', async () => {
		document.body.innerHTML = '<div id="site-pwa-invites"><div><input data-site-pwa-invite-url value="https://x.test/app/install/?invite=fake"><button data-site-pwa-copy data-copied="Copied"><span>Copy</span></button></div></div>';
		const writeText = vi.fn( () => Promise.resolve() );
		Object.defineProperty( navigator, 'clipboard', { value: { writeText }, configurable: true } );

		run( 'admin-invites' );
		document.querySelector( '[data-site-pwa-copy]' ).click();
		await flush();
		expect( writeText ).toHaveBeenCalledWith( 'https://x.test/app/install/?invite=fake' );
		expect( document.querySelector( '[data-site-pwa-copy] span' ).textContent ).toBe( 'Copied' );
		delete navigator.clipboard;
	} );

	it( 'admin-notice.js counts the audience after a change, and stays out of a page without the box', async () => {
		vi.useFakeTimers();
		try {
			document.documentElement.lang = 'pt-BR';
			document.body.innerHTML = '<form><select name="audience"><option value="all">All</option></select>'
				+ '<p data-site-pwa-notice-count data-url="https://x.test/wp-json/site-pwa/v1/notices/count" data-nonce="fake-nonce"><span data-site-pwa-notice-total></span></p></form>';
			const fetch = vi.fn( () => Promise.resolve( { ok: true, json: () => Promise.resolve( { count: 1234 } ) } ) );
			vi.stubGlobal( 'fetch', fetch );

			run( 'admin-notice' );
			document.querySelector( 'form' ).dispatchEvent( new Event( 'change' ) );
			await vi.runAllTimersAsync();
			expect( fetch ).toHaveBeenCalledTimes( 1 );
			expect( document.querySelector( '[data-site-pwa-notice-total]' ).textContent ).toBe( ( 1234 ).toLocaleString( 'pt-BR' ) );

			document.body.innerHTML = '<p data-site-pwa-notice-count></p>';
			expect( () => run( 'admin-notice' ) ).not.toThrow();
		} finally {
			document.documentElement.lang = '';
			vi.useRealTimers();
		}
	} );

	it( 'admin-icon.js redraws the mask preview on a change, and opens the media frames where WordPress offers them', () => {
		document.body.innerHTML = `
			<input type="radio" name="site_pwa[icon_source]" value="site" checked>
			<input type="checkbox" id="site-pwa-icon-maskable">
			<div data-site-pwa-icon><input data-site-pwa-icon-id><img data-site-pwa-icon-preview><button data-site-pwa-icon-choose></button></div>
			<div data-site-pwa-shots><ul data-site-pwa-shots-list></ul><template data-site-pwa-shot-template></template><button data-site-pwa-shots-add></button></div>`;
		const frame = { on: vi.fn(), open: vi.fn(), state: vi.fn() };
		const media = vi.fn( () => frame );
		window.wp = { media };

		run( 'admin-icon' );
		const maskable = document.querySelector( '#site-pwa-icon-maskable' );
		maskable.dispatchEvent( new Event( 'change' ) );
		maskable.dispatchEvent( new Event( 'input' ) );

		document.querySelector( '[data-site-pwa-icon-choose]' ).click();
		document.querySelector( '[data-site-pwa-shots-add]' ).click();
		expect( media ).toHaveBeenCalledTimes( 2 );
		expect( frame.open ).toHaveBeenCalledTimes( 2 );
	} );
} );
