import { describe, it, expect, beforeEach, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { route, down, retried, marked, speculative } = require( '../../assets/js/sw.js' );

const config = {
	origin: 'https://example.org',
	appPath: '/app/',
	precache: [ 'https://example.org/app/offline/', 'https://example.org/wp-content/plugins/site-pwa/assets/css/app.min.css?ver=0.1.0.1' ],
};
const at = ( path ) => new URL( path, 'https://example.org' );

describe( 'route()', () => {
	it( 'answers a navigation to an app page network-first', () => {
		expect( route( at( '/app/' ), 'GET', 'navigate', config ) ).toBe( 'app' );
		expect( route( at( '/app' ), 'GET', 'navigate', config ) ).toBe( 'app' );
		expect( route( at( '/app/offline/' ), 'GET', 'navigate', config ) ).toBe( 'app' );
		// A post drawn in the app: still a navigation network-first, never cached.
		expect( route( at( '/app/?p=42' ), 'GET', 'navigate', config ) ).toBe( 'app' );
	} );

	it( 'serves a precached file from the cache, whatever its version query', () => {
		expect( route( at( '/wp-content/plugins/site-pwa/assets/css/app.min.css?ver=9' ), 'GET', 'no-cors', config ) ).toBe( 'static' );
	} );

	it.each( [
		[ 'a post', '/2026/11/hello/' ],
		[ 'the front page', '/' ],
		[ 'wp-admin', '/wp-admin/' ],
		[ 'wp-login', '/wp-login.php' ],
		[ 'the REST API', '/wp-json/wp/v2/posts' ],
		[ 'admin-ajax', '/wp-admin/admin-ajax.php' ],
		[ 'a page that starts like the app', '/apply/' ],
	] )( 'leaves a navigation to %s to the network', ( label, path ) => {
		expect( route( at( path ), 'GET', 'navigate', config ) ).toBe( 'network' );
	} );

	it( 'never answers an admin, login or API path even under the app path', () => {
		expect( route( at( '/app/wp-admin/' ), 'GET', 'navigate', config ) ).toBe( 'network' );
		expect( route( at( '/app/wp-login.php' ), 'GET', 'navigate', config ) ).toBe( 'network' );
		expect( route( at( '/app/wp-json/x' ), 'GET', 'navigate', config ) ).toBe( 'network' );
		expect( route( at( '/app/?rest_route=/wp/v2/users/me' ), 'GET', 'navigate', config ) ).toBe( 'network' );
	} );

	it( 'leaves a non-GET request and another origin to the network', () => {
		expect( route( at( '/app/' ), 'POST', 'navigate', config ) ).toBe( 'network' );
		expect( route( new URL( 'https://cdn.example.com/app/' ), 'GET', 'navigate', config ) ).toBe( 'network' );
	} );

	it( 'does not cache an app request that is not a navigation', () => {
		expect( route( at( '/app/manifest.webmanifest' ), 'GET', 'cors', config ) ).toBe( 'network' );
	} );

	it( 'follows a subdirectory install', () => {
		const sub = { ...config, appPath: '/blog/app/', precache: [] };
		expect( route( at( '/blog/app/' ), 'GET', 'navigate', sub ) ).toBe( 'app' );
		expect( route( at( '/app/' ), 'GET', 'navigate', sub ) ).toBe( 'network' );
	} );
} );

describe( 'down() (#150)', () => {
	it.each( [ 502, 503, 504 ] )( 'reads %i as the site being down', ( status ) => {
		expect( down( status ) ).toBe( true );
	} );

	it.each( [ 200, 301, 404, 500 ] )( 'passes %i through', ( status ) => {
		expect( down( status ) ).toBe( false );
	} );
} );

describe( 'retried() (#183)', () => {
	it( 'asks once more after a 503 and keeps the second answer', async () => {
		const fetcher = vi.fn()
			.mockResolvedValueOnce( { status: 503 } )
			.mockResolvedValueOnce( { status: 200 } );
		const answer = await retried( fetcher, 'req', 0 );
		expect( answer.status ).toBe( 200 );
		expect( fetcher ).toHaveBeenCalledTimes( 2 );
		expect( fetcher ).toHaveBeenNthCalledWith( 2, 'req' );
	} );

	it( 'asks only twice when the site stays down', async () => {
		const fetcher = vi.fn( () => Promise.resolve( { status: 502 } ) );
		const answer = await retried( fetcher, 'req', 0 );
		expect( answer.status ).toBe( 502 );
		expect( fetcher ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'waits the given delay before asking again', async () => {
		vi.useFakeTimers();
		try {
			const fetcher = vi.fn()
				.mockResolvedValueOnce( { status: 504 } )
				.mockResolvedValueOnce( { status: 200 } );
			const pending = retried( fetcher, 'req', 1000 );
			await vi.advanceTimersByTimeAsync( 999 );
			expect( fetcher ).toHaveBeenCalledTimes( 1 );
			await vi.advanceTimersByTimeAsync( 1 );
			expect( ( await pending ).status ).toBe( 200 );
		} finally {
			vi.useRealTimers();
		}
	} );

	it.each( [ 200, 404, 500 ] )( 'never asks again after a %i', async ( status ) => {
		const fetcher = vi.fn( () => Promise.resolve( { status } ) );
		expect( ( await retried( fetcher, 'req', 0 ) ).status ).toBe( status );
		expect( fetcher ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'never asks again when the site cannot be reached', async () => {
		const fetcher = vi.fn( () => Promise.reject( new Error( 'offline' ) ) );
		await expect( retried( fetcher, 'req', 0 ) ).rejects.toThrow( 'offline' );
		expect( fetcher ).toHaveBeenCalledTimes( 1 );
	} );
} );

describe( 'marked() (#183)', () => {
	const cached = () => new Response( '<p class="site-pwa-muted" data-site-pwa-status hidden></p>', { status: 200 } );

	it( 'fills the status line and shows it', async () => {
		const page = await marked( cached(), 503 );
		expect( page.status ).toBe( 200 );
		expect( await page.text() ).toBe( '<p class="site-pwa-muted" data-site-pwa-status>HTTP 503</p>' );
	} );

	it( 'writes only a number', async () => {
		const page = await marked( cached(), '<b>502</b>' );
		expect( await page.text() ).toContain( 'HTTP NaN' );
	} );

	it( 'leaves a page without a body as it is', async () => {
		expect( await marked( 'plain', 503 ) ).toBe( 'plain' );
		expect( await marked( undefined, 503 ) ).toBe( undefined );
	} );
} );

describe( 'the worker', () => {
	let listeners;
	let cacheStore;
	let scope;

	beforeEach( () => {
		vi.resetModules();
		listeners = {};
		cacheStore = { addAll: vi.fn( () => Promise.resolve() ) };
		scope = {
			SITE_PWA_CONFIG: { ...config, cachePrefix: 'site-pwa-', cache: 'site-pwa-new', offlineUrl: 'https://example.org/app/offline/', unavailableUrl: 'https://example.org/app/unavailable/', retryDelay: 0 },
			location: { origin: 'https://example.org' },
			addEventListener: ( type, fn ) => {
				listeners[ type ] = fn;
			},
			skipWaiting: vi.fn( () => Promise.resolve() ),
			clients: { claim: vi.fn( () => Promise.resolve() ) },
			caches: {
				open: vi.fn( () => Promise.resolve( cacheStore ) ),
				keys: vi.fn( () => Promise.resolve( [ 'site-pwa-old', 'site-pwa-new', 'other-plugin' ] ) ),
				delete: vi.fn( () => Promise.resolve( true ) ),
				match: vi.fn( () => Promise.resolve( 'offline page' ) ),
			},
		};
		globalThis.self = scope;
		delete require.cache[ require.resolve( '../../assets/js/sw.js' ) ];
		require( '../../assets/js/sw.js' );
	} );

	it( 'precaches the offline page and the stylesheet on install', async () => {
		let done;
		listeners.install( { waitUntil: ( p ) => ( done = p ) } );
		await done;
		expect( cacheStore.addAll ).toHaveBeenCalledWith( config.precache );
		expect( scope.skipWaiting ).toHaveBeenCalled();
	} );

	it( 'deletes only its own old caches on activate', async () => {
		let done;
		listeners.activate( { waitUntil: ( p ) => ( done = p ) } );
		await done;
		expect( scope.caches.delete ).toHaveBeenCalledTimes( 1 );
		expect( scope.caches.delete ).toHaveBeenCalledWith( 'site-pwa-old' );
		expect( scope.clients.claim ).toHaveBeenCalled();
	} );

	it( 'shows the offline page when an app page cannot load, and never stores the page', async () => {
		globalThis.fetch = vi.fn( () => Promise.reject( new Error( 'offline' ) ) );
		let answer;
		listeners.fetch( {
			request: { url: 'https://example.org/app/', method: 'GET', mode: 'navigate', headers: new Headers() },
			respondWith: ( p ) => ( answer = p ),
		} );
		expect( await answer ).toBe( 'offline page' );
		expect( scope.caches.match ).toHaveBeenCalledWith( 'https://example.org/app/offline/' );
		expect( scope.caches.open ).not.toHaveBeenCalled();
	} );

	it( 'shows the site-down page when the site answers an app page with 503 (#150)', async () => {
		globalThis.fetch = vi.fn( () => Promise.resolve( { status: 503 } ) );
		scope.caches.match = vi.fn( () => Promise.resolve( 'site-down page' ) );
		let answer;
		listeners.fetch( {
			request: { url: 'https://example.org/app/news/', method: 'GET', mode: 'navigate', headers: new Headers() },
			respondWith: ( p ) => ( answer = p ),
		} );
		expect( await answer ).toBe( 'site-down page' );
		expect( scope.caches.match ).toHaveBeenCalledWith( 'https://example.org/app/unavailable/' );
	} );

	it( 'shows the app page when the second answer is normal (#183)', async () => {
		const page = { status: 200 };
		globalThis.fetch = vi.fn()
			.mockResolvedValueOnce( { status: 503 } )
			.mockResolvedValueOnce( page );
		let answer;
		listeners.fetch( {
			request: { url: 'https://example.org/app/?p=12', method: 'GET', mode: 'navigate', headers: new Headers() },
			respondWith: ( p ) => ( answer = p ),
		} );
		expect( await answer ).toBe( page );
		expect( globalThis.fetch ).toHaveBeenCalledTimes( 2 );
		expect( scope.caches.match ).not.toHaveBeenCalled();
	} );

	it( 'names the status on the site-down page (#183)', async () => {
		globalThis.fetch = vi.fn( () => Promise.resolve( { status: 504 } ) );
		scope.caches.match = vi.fn( () => Promise.resolve( new Response( '<p data-site-pwa-status hidden></p>' ) ) );
		let answer;
		listeners.fetch( {
			request: { url: 'https://example.org/app/news/', method: 'GET', mode: 'navigate', headers: new Headers() },
			respondWith: ( p ) => ( answer = p ),
		} );
		expect( await ( await answer ).text() ).toBe( '<p data-site-pwa-status>HTTP 504</p>' );
	} );

	it( 'keeps the site\'s own answer when the site-down page is not in the cache', async () => {
		const failed = { status: 502 };
		globalThis.fetch = vi.fn( () => Promise.resolve( failed ) );
		scope.caches.match = vi.fn( () => Promise.resolve( undefined ) );
		let answer;
		listeners.fetch( {
			request: { url: 'https://example.org/app/', method: 'GET', mode: 'navigate', headers: new Headers() },
			respondWith: ( p ) => ( answer = p ),
		} );
		expect( await answer ).toBe( failed );
	} );

	it.each( [ 200, 404, 500 ] )( 'passes an app page answered %i through untouched', async ( status ) => {
		const page = { status };
		globalThis.fetch = vi.fn( () => Promise.resolve( page ) );
		let answer;
		listeners.fetch( {
			request: { url: 'https://example.org/app/s/missing/', method: 'GET', mode: 'navigate', headers: new Headers() },
			respondWith: ( p ) => ( answer = p ),
		} );
		expect( await answer ).toBe( page );
		expect( scope.caches.match ).not.toHaveBeenCalled();
	} );

	it( 'serves a precached file from the cache, or from the network when missing', async () => {
		scope.caches.match = vi.fn( () => Promise.resolve( undefined ) );
		globalThis.fetch = vi.fn( () => Promise.resolve( 'from network' ) );
		let answer;
		listeners.fetch( {
			request: { url: 'https://example.org/wp-content/plugins/site-pwa/assets/css/app.min.css?ver=2', method: 'GET', mode: 'no-cors' },
			respondWith: ( p ) => ( answer = p ),
		} );
		expect( await answer ).toBe( 'from network' );
	} );

	it( 'tells the page which release it serves (#84)', () => {
		const port = { postMessage: vi.fn() };
		listeners.message( { data: { type: 'site-pwa-release' }, ports: [ port ] } );
		expect( port.postMessage ).toHaveBeenCalledWith( { release: 'site-pwa-new' } );
	} );

	it( 'ignores any other message, and one with no port to answer on', () => {
		const port = { postMessage: vi.fn() };
		listeners.message( { data: { type: 'other' }, ports: [ port ] } );
		listeners.message( { data: null, ports: [ port ] } );
		listeners.message( { data: { type: 'site-pwa-release' }, ports: [] } );
		listeners.message( { data: { type: 'site-pwa-release' } } );
		expect( port.postMessage ).not.toHaveBeenCalled();
	} );

	it( 'does not answer a request it leaves to the network', () => {
		const respondWith = vi.fn();
		listeners.fetch( { request: { url: 'https://example.org/wp-admin/', method: 'GET', mode: 'navigate', headers: new Headers() }, respondWith } );
		expect( respondWith ).not.toHaveBeenCalled();
	} );
	it( 'leaves a prefetch of an app page to the network, even one a CDN refuses (#206)', () => {
		globalThis.fetch = vi.fn( () => Promise.resolve( { status: 503 } ) );
		const respondWith = vi.fn();
		for ( const headers of [ { 'Sec-Purpose': 'prefetch' }, { 'Sec-Purpose': 'prefetch;prerender' }, { Purpose: 'prefetch' } ] ) {
			listeners.fetch( { request: { url: 'https://example.org/app/?p=42', method: 'GET', mode: 'navigate', headers: new Headers( headers ) }, respondWith } );
		}
		expect( respondWith ).not.toHaveBeenCalled();
		expect( globalThis.fetch ).not.toHaveBeenCalled();
	} );
} );

describe( 'speculative() (#206)', () => {
	it.each( [ 'prefetch', 'prefetch;prerender', 'prefetch; anonymous-client-ip', 'Prefetch', 'prerender' ] )( 'reads %s as a speculative load', ( purpose ) => {
		expect( speculative( purpose ) ).toBe( true );
	} );

	it.each( [ null, undefined, '', 'navigate', 'prefetcher' ] )( 'reads %s as a person opening the page', ( purpose ) => {
		expect( speculative( purpose ) ).toBe( false );
	} );
} );
