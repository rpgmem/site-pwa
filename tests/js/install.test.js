import { describe, it, expect, vi, beforeEach } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { isMobile, isInAppBrowser, menuHint, isStandalone, isIosSafari, iosBrowser, isQuiet, card, banner, installPage, sameOriginUrl, WAIT_MS } = require( '../../assets/js/install.js' );

const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';
const IPAD = 'Mozilla/5.0 (iPad; CPU OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';
const IPAD_DESKTOP = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Safari/605.1.15';
const IPHONE_CHROME = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/124.0 Mobile/15E148 Safari/604.1';
const ANDROID = 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Mobile Safari/537.36';
const DAY = 24 * 60 * 60 * 1000;

/**
 * A window double: which media queries match, the navigator, and listeners.
 */
function fakeWindow( { media = [], nav = {} } = {} ) {
	const listeners = {};
	return {
		navigator: { userAgent: ANDROID, ...nav },
		matchMedia: ( query ) => ( { matches: media.includes( query ) } ),
		addEventListener: ( type, fn ) => {
			( listeners[ type ] = listeners[ type ] || [] ).push( fn );
		},
		fire: ( type, event ) => ( listeners[ type ] || [] ).forEach( ( fn ) => fn( event ) ),
	};
}

const PHONE = [ '(pointer: coarse)', '(max-width: 1024px)' ];

function memoryStorage( initial = {} ) {
	const data = { ...initial };
	return {
		getItem: ( k ) => ( k in data ? data[ k ] : null ),
		setItem: ( k, v ) => {
			data[ k ] = String( v );
		},
		data,
	};
}

describe( 'install.js decisions', () => {
	it( 'treats a coarse pointer on a narrow screen, or the mobile hint, as mobile', () => {
		expect( isMobile( fakeWindow( { media: PHONE } ) ) ).toBe( true );
		expect( isMobile( fakeWindow( { media: [ '(pointer: coarse)' ] } ) ) ).toBe( false );
		expect( isMobile( fakeWindow( { media: [ '(max-width: 1024px)' ] } ) ) ).toBe( false );
		expect( isMobile( fakeWindow( { nav: { userAgentData: { mobile: true } } } ) ) ).toBe( true );
		expect( isMobile( fakeWindow( { nav: { userAgentData: { mobile: false } } } ) ) ).toBe( false );
		expect( isMobile( { navigator: {} } ) ).toBe( false );
	} );

	it( 'knows when the app already runs installed', () => {
		expect( isStandalone( fakeWindow( { media: [ '(display-mode: standalone)' ] } ) ) ).toBe( true );
		expect( isStandalone( fakeWindow( { nav: { standalone: true } } ) ) ).toBe( true );
		expect( isStandalone( fakeWindow() ) ).toBe( false );
	} );

	it( 'recognises Safari on iPhone and iPad, and not Chrome on iOS or Android', () => {
		expect( isIosSafari( { userAgent: IPHONE } ) ).toBe( true );
		expect( isIosSafari( { userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Safari/605.1.15', platform: 'MacIntel', maxTouchPoints: 5 } ) ).toBe( true );
		expect( isIosSafari( { userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Version/17.4 Safari/605.1.15', platform: 'MacIntel', maxTouchPoints: 0 } ) ).toBe( false );
		expect( isIosSafari( { userAgent: IPHONE_CHROME } ) ).toBe( false );
		expect( isIosSafari( { userAgent: ANDROID } ) ).toBe( false );
	} );

	it( 'sorts iOS browsers into Safari, a recent other browser and an old one', () => {
		expect( iosBrowser( { userAgent: IPHONE } ) ).toBe( 'safari' );
		expect( iosBrowser( { userAgent: IPHONE_CHROME } ) ).toBe( 'other' );
		expect( iosBrowser( { userAgent: IPHONE_CHROME.replace( '17_4', '16_4' ) } ) ).toBe( 'other' );
		expect( iosBrowser( { userAgent: IPHONE_CHROME.replace( '17_4', '16_3' ) } ) ).toBe( 'old' );
		expect( iosBrowser( { userAgent: IPHONE_CHROME.replace( '17_4', '15_7' ) } ) ).toBe( 'old' );
		expect( iosBrowser( { userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/124.0 Safari/604.1', platform: 'MacIntel', maxTouchPoints: 5 } ) ).toBe( 'other' );
		expect( iosBrowser( { userAgent: ANDROID } ) ).toBeNull();
	} );

	it( 'stays quiet for 30 days after a dismissal and for good after installing', () => {
		const now = 100 * DAY;
		expect( isQuiet( memoryStorage(), 'k', now ) ).toBe( false );
		expect( isQuiet( memoryStorage( { k: String( now - 29 * DAY ) } ), 'k', now ) ).toBe( true );
		expect( isQuiet( memoryStorage( { k: String( now - 31 * DAY ) } ), 'k', now ) ).toBe( false );
		expect( isQuiet( memoryStorage( { k: 'installed' } ), 'k', now ) ).toBe( true );
		expect( isQuiet( memoryStorage( { k: 'garbage' } ), 'k', now ) ).toBe( false );
		expect( isQuiet( null, 'k', now ) ).toBe( false );
		expect( isQuiet( { getItem: () => {
			throw new Error( 'blocked' );
		} }, 'k', now ) ).toBe( false );
	} );
} );

describe( 'install.js in-app browsers (#378)', () => {
	it.each( [
		[ 'Mozilla/5.0 (Linux; Android 14; Pixel 7; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/124.0 Mobile Safari/537.36', true ],
		[ 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/450.0.0.0]', true ],
		[ 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Mobile Safari/537.36 Line/14.0.0', true ],
		[ ANDROID, false ],
		[ IPHONE, false ],
		[ IPHONE_CHROME, false ],
		[ 'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/25.0 Chrome/121.0 Mobile Safari/537.36', false ],
	] )( 'reads %s as in-app: %s', ( userAgent, expected ) => {
		expect( isInAppBrowser( { userAgent } ) ).toBe( expected );
	} );
} );

describe( 'install.js menu hint (#380)', () => {
	it.each( [
		[ 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 OPR/110.0.0.0', 'menu' ],
		[ 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36 Edg/124.0', 'menu' ],
		[ 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Mobile Safari/537.36 OPR/82.0.0.0', 'shortcut' ],
	] )( 'reads %s as %s', ( userAgent, expected ) => {
		expect( menuHint( { userAgent } ) ).toBe( expected );
	} );
} );

describe( 'install.js card', () => {
	let el;
	const now = () => 50 * DAY;

	beforeEach( () => {
		document.body.innerHTML = `
			<section class="site-pwa-install" data-key="site-pwa-install" hidden>
				<button data-dismiss>x</button>
				<div data-install-prompt hidden><button data-install>Install</button></div>
				<div data-install-ios hidden>steps</div>
			</section>`;
		el = document.querySelector( '.site-pwa-install' );
	} );

	it( 'shows the install button only once the browser offers to install, and opens its dialog', async () => {
		const win = fakeWindow( { media: PHONE } );
		const storage = memoryStorage();
		card( el, win, storage, now );
		expect( el.hidden ).toBe( true );

		const event = { preventDefault: vi.fn(), prompt: vi.fn(), userChoice: Promise.resolve( { outcome: 'accepted' } ) };
		win.fire( 'beforeinstallprompt', event );

		expect( event.preventDefault ).toHaveBeenCalled();
		expect( el.hidden ).toBe( false );
		expect( el.querySelector( '[data-install-prompt]' ).hidden ).toBe( false );
		expect( el.querySelector( '[data-install-ios]' ).hidden ).toBe( true );

		el.querySelector( '[data-install]' ).click();
		expect( event.prompt ).toHaveBeenCalledTimes( 1 );
		await event.userChoice;
		await Promise.resolve();
		expect( el.hidden ).toBe( true );
		expect( storage.data[ 'site-pwa-install' ] ).toBe( 'installed' );

		el.querySelector( '[data-install]' ).click();
		expect( event.prompt ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps the card after a declined install', async () => {
		const win = fakeWindow( { media: PHONE } );
		const storage = memoryStorage();
		card( el, win, storage, now );
		const event = { preventDefault: vi.fn(), prompt: vi.fn(), userChoice: Promise.resolve( { outcome: 'dismissed' } ) };
		win.fire( 'beforeinstallprompt', event );
		el.querySelector( '[data-install]' ).click();
		await event.userChoice;
		await Promise.resolve();

		expect( el.hidden ).toBe( false );
		expect( storage.data[ 'site-pwa-install' ] ).toBeUndefined();
	} );

	it( 'shows the two steps on iOS Safari, which has no install event', () => {
		card( el, fakeWindow( { media: PHONE, nav: { userAgent: IPHONE } } ), memoryStorage(), now );

		expect( el.hidden ).toBe( false );
		expect( el.querySelector( '[data-install-ios]' ).hidden ).toBe( false );
		expect( el.querySelector( '[data-install-prompt]' ).hidden ).toBe( true );
	} );

	it.each( [
		[ 'on a desktop', { media: [] } ],
		[ 'inside the installed app', { media: [ ...PHONE, '(display-mode: standalone)' ] } ],
	] )( 'never shows %s, even when the browser offers to install', ( label, opts ) => {
		const win = fakeWindow( opts );
		card( el, win, memoryStorage(), now );
		win.fire( 'beforeinstallprompt', { preventDefault: vi.fn() } );
		expect( el.hidden ).toBe( true );
	} );

	it( 'shows nothing in a phone browser that neither offers to install nor is iOS Safari', () => {
		card( el, fakeWindow( { media: PHONE, nav: { userAgent: IPHONE_CHROME } } ), memoryStorage(), now );
		expect( el.hidden ).toBe( true );
	} );

	it( 'stays hidden while dismissed, and a dismissal is remembered with its time', () => {
		const quiet = fakeWindow( { media: PHONE } );
		card( el, quiet, memoryStorage( { 'site-pwa-install': String( now() - DAY ) } ), now );
		quiet.fire( 'beforeinstallprompt', { preventDefault: vi.fn() } );
		expect( el.hidden ).toBe( true );

		const win = fakeWindow( { media: PHONE, nav: { userAgent: IPHONE } } );
		const storage = memoryStorage();
		card( el, win, storage, now );
		el.querySelector( '[data-dismiss]' ).click();
		expect( el.hidden ).toBe( true );
		expect( storage.data[ 'site-pwa-install' ] ).toBe( String( now() ) );
	} );

	it( 'hides for good when the browser reports the app installed', () => {
		const win = fakeWindow( { media: PHONE, nav: { userAgent: IPHONE } } );
		const storage = memoryStorage();
		card( el, win, storage, now );
		win.fire( 'appinstalled' );
		expect( el.hidden ).toBe( true );
		expect( storage.data[ 'site-pwa-install' ] ).toBe( 'installed' );
	} );
} );

describe( 'install.js site banner', () => {
	let el;
	const now = () => 50 * DAY;

	beforeEach( () => {
		document.body.innerHTML = '<aside class="site-pwa-site-banner" data-key="site-pwa-banner" hidden><a href="/app/">Use the app</a><button data-dismiss>x</button></aside>';
		el = document.querySelector( '.site-pwa-site-banner' );
	} );

	it( 'shows on a phone browser, without waiting for any install event', () => {
		banner( el, fakeWindow( { media: PHONE } ), memoryStorage(), now );
		expect( el.hidden ).toBe( false );
	} );

	it.each( [
		[ 'on a desktop', fakeWindow(), memoryStorage() ],
		[ 'inside the installed app', fakeWindow( { media: [ ...PHONE, '(display-mode: standalone)' ] } ), memoryStorage() ],
		[ 'while dismissed', fakeWindow( { media: PHONE } ), memoryStorage( { 'site-pwa-banner': String( 49 * DAY ) } ) ],
	] )( 'stays hidden %s', ( label, win, storage ) => {
		banner( el, win, storage, now );
		expect( el.hidden ).toBe( true );
	} );

	it( 'remembers a dismissal under its own key', () => {
		const storage = memoryStorage();
		banner( el, fakeWindow( { media: PHONE } ), storage, now );
		el.querySelector( '[data-dismiss]' ).click();
		expect( el.hidden ).toBe( true );
		expect( storage.data ).toEqual( { 'site-pwa-banner': String( now() ) } );
	} );
} );

describe( 'install.js init', () => {
	it( 'wires every card and banner in the document, and survives storage that throws', () => {
		document.body.innerHTML = `
			<section class="site-pwa-install" data-key="a" hidden><button data-dismiss></button><div data-install-prompt hidden><button data-install></button></div><div data-install-ios hidden></div></section>
			<aside class="site-pwa-site-banner" data-key="b" hidden><button data-dismiss></button></aside>`;
		const { init } = require( '../../assets/js/install.js' );
		const win = fakeWindow( { media: PHONE, nav: { userAgent: IPHONE } } );
		Object.defineProperty( win, 'localStorage', { get() {
			throw new Error( 'blocked' );
		} } );

		init( document, win );

		expect( document.querySelector( '.site-pwa-install' ).hidden ).toBe( false );
		expect( document.querySelector( '.site-pwa-site-banner' ).hidden ).toBe( false );
		document.querySelector( '.site-pwa-site-banner [data-dismiss]' ).click();
		expect( document.querySelector( '.site-pwa-site-banner' ).hidden ).toBe( true );
	} );
} );

describe( 'install.js install page', () => {
	let page;

	const STATES = [ 'wait', 'prompt', 'ios-safari', 'ios-other', 'ios-old', 'installed', 'in-app', 'unsupported' ];

	beforeEach( () => {
		vi.useRealTimers();
		document.body.innerHTML = `
			<main data-install-page data-home="https://example.org/app/" data-copied="Copied." data-copy-failed="Select it.">
				${ STATES.map( ( state ) => `<section data-state="${ state }" hidden>${
					state === 'prompt' ? '<button type="button" data-install>Install</button>' : ''
				}${
					state === 'unsupported' || state === 'ios-old' || state === 'in-app' ? '<input data-address value="https://example.org/app/install/"><button type="button" data-copy>Copy</button>' : ''
				}${
					state === 'unsupported' ? [ 'shortcut', 'samsung', 'menu' ].map( ( h ) => `<p data-menu-hint="${ h }" hidden></p>` ).join( '' ) + '<p data-install-alternative></p>' : ''
				}</section>` ).join( '' ) }
				<p data-copy-status></p>
			</main>`;
		page = document.querySelector( '[data-install-page]' );
	} );

	const shown = () => STATES.filter( ( state ) => ! page.querySelector( `[data-state="${ state }"]` ).hidden );

	function pageWindow( nav = {}, media = [] ) {
		const win = fakeWindow( { nav, media } );
		win.timers = [];
		win.setTimeout = ( fn, ms ) => win.timers.push( { fn, ms } );
		win.location = { href: 'https://example.org/app/install/', replace: vi.fn() };
		return win;
	}

	it( 'shows the browser\'s install button when the browser offers it, and installs on one tap', async () => {
		const win = pageWindow();
		installPage( page, win );
		expect( shown() ).toEqual( [ 'wait' ] );

		const event = { preventDefault: vi.fn(), prompt: vi.fn(), userChoice: Promise.resolve( { outcome: 'accepted' } ) };
		win.fire( 'beforeinstallprompt', event );
		expect( event.preventDefault ).toHaveBeenCalled();
		expect( shown() ).toEqual( [ 'prompt' ] );

		page.querySelector( '[data-install]' ).click();
		expect( event.prompt ).toHaveBeenCalledTimes( 1 );
		await event.userChoice;
		await Promise.resolve();
		expect( shown() ).toEqual( [ 'installed' ] );

		page.querySelector( '[data-install]' ).click();
		expect( event.prompt ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'keeps the button after a dismissed dialog, and shows Open the app once installed', async () => {
		const win = pageWindow();
		installPage( page, win );
		const event = { preventDefault: vi.fn(), prompt: vi.fn(), userChoice: Promise.resolve( { outcome: 'dismissed' } ) };
		win.fire( 'beforeinstallprompt', event );
		page.querySelector( '[data-install]' ).click();
		await event.userChoice;
		expect( shown() ).toEqual( [ 'prompt' ] );

		win.fire( 'appinstalled' );
		expect( shown() ).toEqual( [ 'installed' ] );
	} );

	it( 'says the app is installed when the browser reports it, and never reverts to unsupported', async () => {
		const win = pageWindow( { getInstalledRelatedApps: () => Promise.resolve( [ { platform: 'webapp' } ] ) } );
		installPage( page, win );
		await Promise.resolve();
		await Promise.resolve();
		expect( shown() ).toEqual( [ 'installed' ] );

		win.timers.forEach( ( t ) => t.fn() );
		expect( shown() ).toEqual( [ 'installed' ] );
	} );

	it( 'shows the button at once where the Web Install API exists, and installs through it (#312)', async () => {
		const install = vi.fn( () => Promise.resolve( {} ) );
		const win = pageWindow( { install } );
		installPage( page, win );
		expect( shown() ).toEqual( [ 'prompt' ] );

		page.querySelector( '[data-install]' ).click();
		expect( install ).toHaveBeenCalledTimes( 1 );
		expect( install ).toHaveBeenCalledWith();
		await Promise.resolve();
		await Promise.resolve();
		expect( shown() ).toEqual( [ 'installed' ] );

		win.timers.forEach( ( t ) => t.fn() );
		expect( shown() ).toEqual( [ 'installed' ] );
	} );

	it( 'prefers the Web Install API over a deferred beforeinstallprompt', async () => {
		const install = vi.fn( () => Promise.resolve( {} ) );
		const win = pageWindow( { install } );
		installPage( page, win );
		const event = { preventDefault: vi.fn(), prompt: vi.fn(), userChoice: Promise.resolve( { outcome: 'accepted' } ) };
		win.fire( 'beforeinstallprompt', event );

		page.querySelector( '[data-install]' ).click();
		expect( install ).toHaveBeenCalledTimes( 1 );
		expect( event.prompt ).not.toHaveBeenCalled();
	} );

	it( 'keeps the button when the visitor cancels the Web Install dialog', async () => {
		const install = vi.fn( () => Promise.reject( new DOMException( 'cancelled', 'AbortError' ) ) );
		const win = pageWindow( { install } );
		installPage( page, win );
		page.querySelector( '[data-install]' ).click();
		await Promise.resolve();
		await Promise.resolve();
		expect( shown() ).toEqual( [ 'prompt' ] );

		page.querySelector( '[data-install]' ).click();
		expect( install ).toHaveBeenCalledTimes( 2 );
	} );

	it.each( [ 'DataError', 'NotAllowedError', 'InvalidStateError' ] )( 'falls back to beforeinstallprompt when the Web Install API refuses with %s', async ( name ) => {
		const install = vi.fn( () => Promise.reject( new DOMException( 'refused', name ) ) );
		const win = pageWindow( { install } );
		installPage( page, win );
		const event = { preventDefault: vi.fn(), prompt: vi.fn(), userChoice: Promise.resolve( { outcome: 'accepted' } ) };
		win.fire( 'beforeinstallprompt', event );

		page.querySelector( '[data-install]' ).click();
		await Promise.resolve();
		await Promise.resolve();
		expect( event.prompt ).toHaveBeenCalledTimes( 1 );
		await event.userChoice;
		await Promise.resolve();
		expect( shown() ).toEqual( [ 'installed' ] );
	} );

	it( 'says this browser offers no button when the Web Install API refuses and nothing else was offered', async () => {
		const install = vi.fn( () => Promise.reject( new DOMException( 'no manifest', 'DataError' ) ) );
		const win = pageWindow( { install } );
		installPage( page, win );
		page.querySelector( '[data-install]' ).click();
		await Promise.resolve();
		await Promise.resolve();
		expect( shown() ).toEqual( [ 'unsupported' ] );

		page.querySelector( '[data-install]' ).click();
		expect( install ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'leaves iOS on its steps even where navigator.install exists', () => {
		const install = vi.fn();
		const win = pageWindow( { userAgent: IPHONE, install } );
		installPage( page, win );
		expect( shown() ).toEqual( [ 'ios-safari' ] );
		expect( install ).not.toHaveBeenCalled();
	} );

	const SAMSUNG = 'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/25.0 Chrome/121.0 Mobile Safari/537.36';
	const ANDROID_WEBVIEW = 'Mozilla/5.0 (Linux; Android 14; Pixel 7; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/124.0 Mobile Safari/537.36';
	const INSTAGRAM_IOS = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 330.0.0.0';
	const FACEBOOK_ANDROID = 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/450.0.0.0]';

	it.each( [
		[ 'an Android WebView', ANDROID_WEBVIEW ],
		[ 'Instagram on iOS', INSTAGRAM_IOS ],
		[ 'Facebook on Android', FACEBOOK_ANDROID ],
	] )( 'asks %s to open the address in the device\'s browser, with no button and no iOS steps (#378)', ( label, userAgent ) => {
		const install = vi.fn();
		const win = pageWindow( { userAgent, install } );
		expect( installPage( page, win ) ).toBe( 'in-app' );
		expect( shown() ).toEqual( [ 'in-app' ] );
		expect( page.querySelector( '[data-state="in-app"] [data-address]' ) ).not.toBeNull();

		page.querySelector( '[data-install]' ).click();
		expect( install ).not.toHaveBeenCalled();
		expect( win.timers ).toEqual( [] );
	} );

	it( 'keeps Samsung Internet on the browser\'s own install button', () => {
		const win = pageWindow( { userAgent: SAMSUNG } );
		installPage( page, win );
		expect( shown() ).toEqual( [ 'wait' ] );
		const event = { preventDefault: vi.fn(), prompt: vi.fn(), userChoice: Promise.resolve( { outcome: 'accepted' } ) };
		win.fire( 'beforeinstallprompt', event );
		expect( shown() ).toEqual( [ 'prompt' ] );
	} );

	const hints = () => [ ...page.querySelectorAll( '[data-menu-hint]' ) ].filter( ( el ) => ! el.hidden ).map( ( el ) => el.getAttribute( 'data-menu-hint' ) );

	const alternativeShown = () => ! page.querySelector( '[data-install-alternative]' ).hidden;

	it.each( [
		[ 'Opera on Android', 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Mobile Safari/537.36 OPR/82.0.0.0', [ 'shortcut' ], false ],
		[ 'Firefox on Android', 'Mozilla/5.0 (Android 14; Mobile; rv:133.0) Gecko/133.0 Firefox/133.0', [ 'shortcut' ], false ],
		[ 'Edge on Android', 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Mobile Safari/537.36 EdgA/124.0', [ 'shortcut' ], false ],
		[ 'Samsung Internet', 'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/25.0 Chrome/121.0 Mobile Safari/537.36', [ 'samsung' ], true ],
		[ 'Firefox on a computer', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0', [], true ],
		[ 'another browser', ANDROID, [ 'menu' ], true ],
	] )( 'tells %s what its menu really does (#380, #382)', ( label, userAgent, expected, alternative ) => {
		const win = pageWindow( { userAgent } );
		installPage( page, win );
		win.timers[ 0 ].fn();
		expect( shown() ).toEqual( [ 'unsupported' ] );
		expect( hints() ).toEqual( expected );
		expect( alternativeShown() ).toBe( alternative );
	} );

	it( 'still switches Opera to the button when the browser offers it late', () => {
		const win = pageWindow( { userAgent: 'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Mobile Safari/537.36 OPR/82.0.0.0' } );
		installPage( page, win );
		win.timers[ 0 ].fn();
		win.fire( 'beforeinstallprompt', { preventDefault: vi.fn(), prompt: vi.fn(), userChoice: Promise.resolve( {} ) } );
		expect( shown() ).toEqual( [ 'prompt' ] );
	} );

	it( 'falls back to the unsupported text when nothing is offered in time', async () => {
		const win = pageWindow( { getInstalledRelatedApps: () => Promise.resolve( [] ) } );
		installPage( page, win );
		await Promise.resolve();
		expect( shown() ).toEqual( [ 'wait' ] );
		expect( win.timers[ 0 ].ms ).toBe( WAIT_MS );

		win.timers[ 0 ].fn();
		expect( shown() ).toEqual( [ 'unsupported' ] );
	} );

	it.each( [
		[ IPHONE, 'ios-safari' ],
		[ IPAD, 'ios-other' ],
		[ IPHONE_CHROME, 'ios-other' ],
		[ IPHONE_CHROME.replace( '17_4', '15_7' ), 'ios-old' ],
	] )( 'shows the iPhone steps that fit the browser', ( userAgent, state ) => {
		const win = pageWindow( { userAgent } );
		expect( installPage( page, win ) ).toBe( state );
		expect( shown() ).toEqual( [ state ] );
		expect( win.timers ).toEqual( [] );
	} );

	it( 'sends Safari on an iPad to the top, where its Share is, even asking for the desktop site', () => {
		expect( iosBrowser( { userAgent: IPAD } ) ).toBe( 'other' );
		expect( iosBrowser( { userAgent: IPAD_DESKTOP, platform: 'MacIntel', maxTouchPoints: 5 } ) ).toBe( 'other' );
		expect( iosBrowser( { userAgent: IPHONE } ) ).toBe( 'safari' );
	} );

	it( 'goes straight to the app inside the installed app', () => {
		const win = pageWindow( {}, [ '(display-mode: standalone)' ] );
		expect( installPage( page, win ) ).toBe( 'app' );
		expect( win.location.replace ).toHaveBeenCalledWith( 'https://example.org/app/' );
		expect( shown() ).toEqual( [] );
	} );

	it( 'leaves for the app only on its own origin', () => {
		for ( const home of [ 'https://evil.example/app/', 'javascript:alert(1)', '//evil.example/', 'http://example.org/app/' ] ) {
			page.setAttribute( 'data-home', home );
			const win = pageWindow( {}, [ '(display-mode: standalone)' ] );
			expect( installPage( page, win ) ).not.toBe( 'app' );
			expect( win.location.replace ).not.toHaveBeenCalled();
		}
	} );

	it( 'resolves a home on the page\'s origin and refuses anything else', () => {
		const win = { location: { href: 'https://example.org/app/install/' } };
		expect( sameOriginUrl( '/app/', win ) ).toBe( 'https://example.org/app/' );
		expect( sameOriginUrl( 'https://example.org/app/', win ) ).toBe( 'https://example.org/app/' );
		expect( sameOriginUrl( 'https://evil.example/', win ) ).toBe( '' );
		expect( sameOriginUrl( 'javascript:alert(1)', win ) ).toBe( '' );
		expect( sameOriginUrl( 'http://[', win ) ).toBe( '' );
		expect( sameOriginUrl( '', win ) ).toBe( '' );
		expect( sameOriginUrl( null, win ) ).toBe( '' );
		expect( sameOriginUrl( '/app/', { location: {} } ) ).toBe( '' );
	} );

	it( 'copies the address and says so, or selects it when the clipboard refuses', async () => {
		const writeText = vi.fn().mockResolvedValueOnce().mockRejectedValueOnce( new Error( 'denied' ) );
		const win = pageWindow( { clipboard: { writeText } } );
		installPage( page, win );
		win.timers[ 0 ].fn();
		const button = page.querySelector( '[data-state="unsupported"] [data-copy]' );
		const status = page.querySelector( '[data-copy-status]' );

		button.click();
		await Promise.resolve();
		await Promise.resolve();
		expect( writeText ).toHaveBeenCalledWith( 'https://example.org/app/install/' );
		expect( status.textContent ).toBe( 'Copied.' );

		button.click();
		await Promise.resolve();
		await Promise.resolve();
		expect( status.textContent ).toBe( 'Select it.' );
		expect( document.activeElement ).toBe( page.querySelector( '[data-state="unsupported"] [data-address]' ) );
	} );
} );
