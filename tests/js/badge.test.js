import { describe, it, expect, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { apply, refresh } = require( '../../assets/js/badge.js' );
const { badge, notification } = require( '../../assets/js/sw.js' );

function nav() {
	return { setAppBadge: vi.fn( () => Promise.resolve() ), clearAppBadge: vi.fn( () => Promise.resolve() ) };
}

function env( answer, over ) {
	const script = document.createElement( 'script' );
	script.setAttribute( 'data-url', 'https://x.test/wp-json/site-pwa/v1/badge' );
	script.setAttribute( 'data-nonce', 'fake-nonce' );
	return Object.assign( {
		nav: nav(),
		script,
		fetch: vi.fn( () => Promise.resolve( answer ) ),
	}, over );
}

const ok = ( count ) => ( { ok: true, json: () => Promise.resolve( { count } ) } );

describe( 'badge.js (#141)', () => {
	it( 'shows the count, and clears the badge at zero', async () => {
		const e = env( ok( 3 ) );
		expect( await refresh( e ) ).toBe( true );
		expect( e.nav.setAppBadge ).toHaveBeenCalledWith( 3 );
		const [ url, init ] = e.fetch.mock.calls[ 0 ];
		expect( url ).toBe( 'https://x.test/wp-json/site-pwa/v1/badge' );
		expect( init.headers[ 'X-WP-Nonce' ] ).toBe( 'fake-nonce' );

		const zero = env( ok( 0 ) );
		expect( await refresh( zero ) ).toBe( true );
		expect( zero.nav.clearAppBadge ).toHaveBeenCalled();
		expect( zero.nav.setAppBadge ).not.toHaveBeenCalled();
	} );

	it( 'leaves the badge alone without the API, the attributes, a good answer or the network', async () => {
		const none = env( ok( 2 ), { nav: {} } );
		expect( await refresh( none ) ).toBe( false );
		expect( none.fetch ).not.toHaveBeenCalled();

		const bare = env( ok( 2 ), { script: document.createElement( 'script' ) } );
		expect( await refresh( bare ) ).toBe( false );

		const refused = env( { ok: false } );
		expect( await refresh( refused ) ).toBe( false );
		expect( refused.nav.setAppBadge ).not.toHaveBeenCalled();

		const odd = env( { ok: true, json: () => Promise.resolve( { count: 'many' } ) } );
		expect( await refresh( odd ) ).toBe( false );

		const offline = env( null, { fetch: vi.fn( () => Promise.reject( new Error( 'offline' ) ) ) } );
		expect( await refresh( offline ) ).toBe( false );
	} );

	it( 'reports a badge the browser refuses as not set', async () => {
		const refusing = { setAppBadge: () => Promise.reject( new Error( 'no' ) ), clearAppBadge: () => Promise.resolve() };
		expect( await apply( refusing, 2 ) ).toBe( false );
		expect( await apply( {}, 2 ) ).toBe( false );
	} );
} );

describe( 'a push\'s count in the worker (#141)', () => {
	const config = { origin: 'https://example.org', appPath: '/app/', name: 'Viva', icon: 'https://example.org/icon.png' };

	it( 'reads the count a push carries, and nothing else', () => {
		expect( notification( JSON.stringify( { title: 'x', badge: 4 } ), config ).badge ).toBe( 4 );
		expect( notification( JSON.stringify( { title: 'x', badge: 0 } ), config ).badge ).toBe( 0 );
		expect( notification( JSON.stringify( { title: 'x', badge: -1 } ), config ).badge ).toBe( null );
		expect( notification( JSON.stringify( { title: 'x', badge: '4' } ), config ).badge ).toBe( null );
		expect( notification( JSON.stringify( { title: 'x' } ), config ).badge ).toBe( null );
	} );

	it( 'sets it, clears it at zero, and leaves it without a count or the API', async () => {
		const n = nav();
		await badge( n, 4 );
		expect( n.setAppBadge ).toHaveBeenCalledWith( 4 );
		await badge( n, 0 );
		expect( n.clearAppBadge ).toHaveBeenCalled();
		const quiet = nav();
		await badge( quiet, null );
		await badge( {}, 3 );
		await badge( null, 3 );
		expect( quiet.setAppBadge ).not.toHaveBeenCalled();
		await expect( badge( { setAppBadge: () => Promise.reject( new Error( 'no' ) ), clearAppBadge: () => {} }, 1 ) ).resolves.toBeUndefined();
	} );
} );
