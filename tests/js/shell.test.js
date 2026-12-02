import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { follows, clicked, submitted, boot, DELAY, GIVE_UP } = require( '../../assets/js/shell.js' );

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
