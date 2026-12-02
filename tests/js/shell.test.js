import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { follows, clicked, submitted, boot, installed, distance, blocked, atTop, pull, DELAY, GIVE_UP, THRESHOLD, MAX_PULL } = require( '../../assets/js/shell.js' );

const here = new URL( 'https://example.org/app/news/?pg=2' );

function click( html, over ) {
	document.body.innerHTML = html;
	const target = document.body.querySelector( '[data-t]' ) || document.body.firstElementChild;
	return Object.assign( { target, button: 0, defaultPrevented: false, metaKey: false, ctrlKey: false, shiftKey: false, altKey: false }, over );
}

describe( 'follows() (#149)', () => {
	it( 'follows an app screen on this site', () => {
		expect( follows( '/app/', here, '/app/' ) ).toBe( true );
		expect( follows( '/app', here, '/app/' ) ).toBe( true );
		expect( follows( 'https://example.org/app/s/terminals/', here, '/app/' ) ).toBe( true );
		expect( follows( '?pg=3', here, '/app/' ) ).toBe( true );
	} );

	it( 'ignores another site, a page outside the app and a bad address', () => {
		expect( follows( 'https://other.org/app/', here, '/app/' ) ).toBe( false );
		expect( follows( '/2026/12/post/', here, '/app/' ) ).toBe( false );
		expect( follows( '/apply/', here, '/app/' ) ).toBe( false );
		expect( follows( 'http://[bad', here, '/app/' ) ).toBe( false );
		expect( follows( '/app/', here, '' ) ).toBe( false );
	} );

	it( 'ignores a jump inside the same page', () => {
		expect( follows( '#site-pwa-main', here, '/app/' ) ).toBe( false );
		expect( follows( '/app/news/?pg=2#top', here, '/app/' ) ).toBe( false );
		expect( follows( '/app/#top', here, '/app/' ) ).toBe( true );
	} );
} );

describe( 'clicked() (#149)', () => {
	it( 'follows a plain click on an app link, also on an element inside it', () => {
		expect( clicked( click( '<a href="/app/more/">More</a>' ), here, '/app/' ) ).toBe( true );
		expect( clicked( click( '<a href="/app/more/"><span data-t>More</span></a>' ), here, '/app/' ) ).toBe( true );
		expect( clicked( click( '<a href="/app/more/" target="_self">More</a>' ), here, '/app/' ) ).toBe( true );
	} );

	it.each( [
		[ 'a cancelled click', '<a href="/app/more/">x</a>', { defaultPrevented: true } ],
		[ 'a middle click', '<a href="/app/more/">x</a>', { button: 1 } ],
		[ 'a click with a modifier', '<a href="/app/more/">x</a>', { ctrlKey: true } ],
		[ 'a download', '<a href="/app/file.csv" download>x</a>', {} ],
		[ 'a new tab', '<a href="/app/more/" target="_blank">x</a>', {} ],
		[ 'a link outside the app', '<a href="/2026/12/post/">x</a>', {} ],
		[ 'a click that is not on a link', '<button>x</button>', {} ],
	] )( 'ignores %s', ( label, html, over ) => {
		expect( clicked( click( html, over ), here, '/app/' ) ).toBe( false );
	} );
} );

describe( 'submitted() (#149)', () => {
	function submit( html, over ) {
		document.body.innerHTML = html;
		const form = document.querySelector( 'form' );
		return Object.assign( { target: form, defaultPrevented: false, submitter: form.querySelector( 'button' ) }, over );
	}

	it( 'follows a form sent to an app screen, by default to the page itself', () => {
		expect( submitted( submit( '<form action="/app/preferences/"><button>Save</button></form>' ), here, '/app/' ) ).toBe( true );
		expect( submitted( submit( '<form><button>Save</button></form>' ), here, '/app/' ) ).toBe( true );
		expect( submitted( submit( '<form action="/wp-admin/admin-post.php"><button formaction="/app/">Go</button></form>' ), here, '/app/' ) ).toBe( true );
	} );

	it( 'ignores a cancelled submit, a new window and a form sent outside the app', () => {
		expect( submitted( submit( '<form action="/app/"><button>x</button></form>', { defaultPrevented: true } ), here, '/app/' ) ).toBe( false );
		expect( submitted( submit( '<form action="/app/" target="_blank"><button>x</button></form>' ), here, '/app/' ) ).toBe( false );
		expect( submitted( submit( '<form action="/app/"><button formtarget="_blank">x</button></form>' ), here, '/app/' ) ).toBe( false );
		expect( submitted( submit( '<form action="/wp-admin/admin-post.php"><button>x</button></form>' ), here, '/app/' ) ).toBe( false );
		expect( submitted( { target: document.body, defaultPrevented: false }, here, '/app/' ) ).toBe( false );
	} );
} );

describe( 'boot()', () => {
	let listeners;
	let win;

	beforeEach( () => {
		vi.useFakeTimers();
		listeners = {};
		document.body.innerHTML = '<div class="site-pwa-progress" data-app-path="/app/" hidden></div><p class="site-pwa-offline" hidden></p><a href="/app/more/">More</a>';
		win = {
			navigator: { onLine: true },
			location: here,
			addEventListener: ( type, fn ) => {
				listeners[ type ] = fn;
			},
			setTimeout: ( fn, ms ) => setTimeout( fn, ms ),
			clearTimeout: ( id ) => clearTimeout( id ),
		};
	} );

	afterEach( () => {
		vi.useRealTimers();
	} );

	const bar = () => document.querySelector( '.site-pwa-progress' );
	const notice = () => document.querySelector( '.site-pwa-offline' );

	it( 'shows the bar only after the delay, so a fast screen never flashes it (#149)', () => {
		boot( document, win );
		listeners.click( { target: document.querySelector( 'a' ), button: 0, defaultPrevented: false } );
		vi.advanceTimersByTime( DELAY - 1 );
		expect( bar().hidden ).toBe( true );
		vi.advanceTimersByTime( 1 );
		expect( bar().hidden ).toBe( false );
	} );

	it( 'clears the bar on a page restored from the back/forward cache, and gives up on a navigation that never leaves', () => {
		boot( document, win );
		listeners.click( { target: document.querySelector( 'a' ), button: 0, defaultPrevented: false } );
		vi.advanceTimersByTime( DELAY );
		listeners.pageshow();
		expect( bar().hidden ).toBe( true );
		vi.advanceTimersByTime( DELAY );
		// The pending show was cancelled too.
		expect( bar().hidden ).toBe( true );

		listeners.submit( { target: Object.assign( document.createElement( 'form' ), { action: '/app/' } ), defaultPrevented: false } );
		vi.advanceTimersByTime( DELAY );
		expect( bar().hidden ).toBe( false );
		vi.advanceTimersByTime( GIVE_UP );
		expect( bar().hidden ).toBe( true );
	} );

	it( 'leaves the bar alone for a click it does not follow', () => {
		boot( document, win );
		listeners.click( { target: document.querySelector( 'a' ), button: 0, defaultPrevented: true } );
		listeners.submit( { target: document.body, defaultPrevented: false } );
		vi.advanceTimersByTime( GIVE_UP );
		expect( bar().hidden ).toBe( true );
	} );

	it( 'shows the offline notice while the device is offline (#150)', () => {
		win.navigator.onLine = false;
		boot( document, win );
		expect( notice().hidden ).toBe( false );
		win.navigator.onLine = true;
		listeners.online();
		expect( notice().hidden ).toBe( true );
		win.navigator.onLine = false;
		listeners.offline();
		expect( notice().hidden ).toBe( false );
	} );

	it( 'does nothing on a page without the bar or the notice', () => {
		document.body.innerHTML = '';
		expect( boot( document, win ) ).toBeNull();
		expect( listeners ).toEqual( {} );
	} );
} );

describe( 'pull to refresh (#144)', () => {
	function fakeWin( over ) {
		const listeners = {};
		return Object.assign( {
			navigator: { standalone: true },
			matchMedia: () => ( { matches: false } ),
			scrollY: 0,
			location: { reload: vi.fn() },
			addEventListener: ( type, fn ) => {
				( listeners[ type ] = listeners[ type ] || [] ).push( fn );
			},
			fire: ( type, event ) => ( listeners[ type ] || [] ).forEach( ( fn ) => fn( event ) ),
			listeners,
		}, over );
	}
	const touch = ( y, target = document.body, count = 1 ) => ( { touches: Array.from( { length: count }, () => ( { clientY: y } ) ), target } );

	beforeEach( () => {
		document.documentElement.className = '';
		document.body.innerHTML = '<div class="site-pwa-pull" aria-hidden="true" hidden><svg></svg></div><main><div data-t></div></main>';
	} );

	it( 'knows the installed app on iOS and elsewhere, and a browser tab', () => {
		expect( installed( { navigator: { standalone: true } } ) ).toBe( true );
		expect( installed( { navigator: {}, matchMedia: ( q ) => ( { matches: q === '(display-mode: standalone)' } ) } ) ).toBe( true );
		expect( installed( { navigator: {}, matchMedia: () => ( { matches: false } ) } ) ).toBe( false );
		expect( installed( { navigator: {} } ) ).toBe( false );
	} );

	it( 'moves the sign half the finger\'s travel, never up, never past the most', () => {
		expect( distance( -30 ) ).toBe( 0 );
		expect( distance( 0 ) ).toBe( 0 );
		expect( distance( 100 ) ).toBe( 50 );
		expect( distance( 1000 ) ).toBe( MAX_PULL );
		expect( THRESHOLD ).toBeLessThan( MAX_PULL );
	} );

	it( 'waits while a screen is busy or the app is locked', () => {
		expect( blocked( document, {} ) ).toBe( false );
		expect( blocked( document, { SitePwa: { isBusy: () => true } } ) ).toBe( true );
		expect( blocked( document, { SitePwa: { isBusy: () => false } } ) ).toBe( false );
		document.documentElement.classList.add( 'site-pwa-locked' );
		expect( blocked( document, {} ) ).toBe( true );
	} );

	it( 'starts only at the top of the page and of anything scrolled under the finger', () => {
		const inner = document.querySelector( '[data-t]' );
		expect( atTop( inner, { scrollY: 0 } ) ).toBe( true );
		expect( atTop( inner, { scrollY: 5 } ) ).toBe( false );
		Object.defineProperty( inner.parentElement, 'scrollTop', { value: 20, configurable: true } );
		expect( atTop( inner, { scrollY: 0 } ) ).toBe( false );
	} );

	it( 'is not wired in a browser tab or without the sign', () => {
		expect( pull( document, fakeWin( { navigator: {} } ) ) ).toBe( false );
		document.body.innerHTML = '';
		expect( pull( document, fakeWin() ) ).toBe( false );
	} );

	it( 'reloads after a pull past the threshold, showing the sign as it goes', () => {
		const win = fakeWin();
		const sign = document.querySelector( '.site-pwa-pull' );
		expect( pull( document, win ) ).toBe( true );
		win.fire( 'touchstart', touch( 10 ) );
		win.fire( 'touchmove', touch( 60 ) );
		expect( sign.hidden ).toBe( false );
		expect( sign.classList.contains( 'is-ready' ) ).toBe( false );
		expect( sign.style.getPropertyValue( '--site-pwa-pull' ) ).toBe( '25px' );
		win.fire( 'touchmove', touch( 10 + THRESHOLD * 2 ) );
		expect( sign.classList.contains( 'is-ready' ) ).toBe( true );
		win.fire( 'touchend', {} );
		expect( win.location.reload ).toHaveBeenCalledTimes( 1 );
		expect( sign.classList.contains( 'is-loading' ) ).toBe( true );
		win.fire( 'pageshow', {} );
		expect( sign.hidden ).toBe( true );
		expect( sign.classList.contains( 'is-loading' ) ).toBe( false );
	} );

	it( 'does nothing for a short pull, a pull up or a cancelled touch', () => {
		const win = fakeWin();
		const sign = document.querySelector( '.site-pwa-pull' );
		pull( document, win );
		win.fire( 'touchstart', touch( 10 ) );
		win.fire( 'touchmove', touch( 40 ) );
		win.fire( 'touchend', {} );
		win.fire( 'touchstart', touch( 200 ) );
		win.fire( 'touchmove', touch( 100 ) );
		expect( sign.hidden ).toBe( true );
		win.fire( 'touchend', {} );
		win.fire( 'touchstart', touch( 10 ) );
		win.fire( 'touchmove', touch( 400 ) );
		win.fire( 'touchcancel', {} );
		win.fire( 'touchend', {} );
		expect( win.location.reload ).not.toHaveBeenCalled();
		expect( sign.hidden ).toBe( true );
	} );

	it( 'ignores a pull that starts scrolled down, with two fingers, or while busy', () => {
		const win = fakeWin( { scrollY: 30 } );
		pull( document, win );
		win.fire( 'touchstart', touch( 10 ) );
		win.fire( 'touchmove', touch( 400 ) );
		win.fire( 'touchend', {} );
		win.scrollY = 0;
		win.fire( 'touchstart', touch( 10, document.body, 2 ) );
		win.fire( 'touchmove', touch( 400 ) );
		win.fire( 'touchend', {} );
		win.fire( 'touchstart', touch( 10 ) );
		win.fire( 'touchmove', touch( 400, document.body, 2 ) );
		win.fire( 'touchend', {} );
		win.SitePwa = { isBusy: () => true };
		win.fire( 'touchstart', touch( 10 ) );
		win.fire( 'touchmove', touch( 400 ) );
		win.fire( 'touchend', {} );
		expect( win.location.reload ).not.toHaveBeenCalled();
	} );

	it( 'does not reload when a screen turns busy during the pull, or the app locks', () => {
		const win = fakeWin();
		pull( document, win );
		win.fire( 'touchstart', touch( 10 ) );
		win.fire( 'touchmove', touch( 400 ) );
		document.documentElement.classList.add( 'site-pwa-locked' );
		win.fire( 'touchend', {} );
		expect( win.location.reload ).not.toHaveBeenCalled();
	} );
} );
