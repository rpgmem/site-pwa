import { describe, it, expect, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { report, platform, installed } = require( '../../assets/js/usage.js' );

const ANDROID = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/131 Mobile Safari/537.36';
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148';
const IPAD_AS_MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Version/18.0 Safari/605.1.15';
const LINUX = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/131 Safari/537.36';

function memory( initial ) {
	const data = { 'site-pwa-seen': initial || '' };
	return {
		getItem: ( k ) => data[ k ] || null,
		setItem: ( k, v ) => {
			data[ k ] = v;
		},
		data,
	};
}

function env( over ) {
	const script = document.createElement( 'script' );
	script.setAttribute( 'data-url', 'https://x.test/wp-json/site-pwa/v1/seen' );
	script.setAttribute( 'data-nonce', 'fake-nonce' );
	return Object.assign( {
		win: { navigator: { userAgent: ANDROID, maxTouchPoints: 5 }, SitePwa: { installed: () => true } },
		script,
		fetch: vi.fn( () => Promise.resolve( { ok: true } ) ),
		storage: memory(),
		now: new Date( '2027-01-01T10:00:00Z' ),
	}, over );
}

describe( 'usage.js', () => {
	it( 'tells the site once a day, with the kind of device', async () => {
		const e = env();
		expect( await report( e ) ).toBe( true );
		const [ url, init ] = e.fetch.mock.calls[ 0 ];
		expect( url ).toBe( 'https://x.test/wp-json/site-pwa/v1/seen' );
		expect( init.method ).toBe( 'POST' );
		expect( init.headers[ 'X-WP-Nonce' ] ).toBe( 'fake-nonce' );
		expect( JSON.parse( init.body ) ).toEqual( { platform: 'android' } );
		expect( e.storage.data[ 'site-pwa-seen' ] ).toBe( '2027-01-01|android' );

		expect( await report( e ) ).toBe( false );
		expect( e.fetch ).toHaveBeenCalledTimes( 1 );

		e.now = new Date( '2027-01-02T00:30:00Z' );
		expect( await report( e ) ).toBe( true );
		expect( e.fetch ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'sends nothing from a browser tab or without its route', async () => {
		const tab = env( { win: { navigator: { userAgent: ANDROID }, SitePwa: { installed: () => false } } } );
		expect( await report( tab ) ).toBe( false );
		expect( tab.fetch ).not.toHaveBeenCalled();

		const bare = env( { script: null } );
		expect( await report( bare ) ).toBe( false );
		expect( bare.fetch ).not.toHaveBeenCalled();
	} );

	it( 'keeps trying after a refusal or a network error', async () => {
		const refused = env( { fetch: vi.fn( () => Promise.resolve( { ok: false } ) ) } );
		expect( await report( refused ) ).toBe( false );
		expect( refused.storage.data[ 'site-pwa-seen' ] ).toBe( '' );

		const offline = env( { fetch: vi.fn( () => Promise.reject( new Error( 'offline' ) ) ) } );
		expect( await report( offline ) ).toBe( false );
	} );

	it( 'survives storage that throws', async () => {
		const broken = {
			getItem: () => {
				throw new Error( 'denied' );
			},
			setItem: () => {
				throw new Error( 'denied' );
			},
		};
		const e = env( { storage: broken } );
		expect( await report( e ) ).toBe( true );
	} );

	it( 'tells the kinds of device apart', () => {
		expect( platform( { userAgent: ANDROID } ) ).toBe( 'android' );
		expect( platform( { userAgent: IPHONE } ) ).toBe( 'ios' );
		expect( platform( { userAgent: IPAD_AS_MAC, maxTouchPoints: 5 } ) ).toBe( 'ios' );
		expect( platform( { userAgent: IPAD_AS_MAC, maxTouchPoints: 0 } ) ).toBe( 'desktop' );
		expect( platform( { userAgent: LINUX } ) ).toBe( 'desktop' );
		expect( platform( {} ) ).toBe( 'desktop' );
	} );

	it( 'asks the device contract whether the page runs installed', () => {
		expect( installed( { SitePwa: { installed: () => true } } ) ).toBe( true );
		expect( installed( { SitePwa: { installed: () => false } } ) ).toBe( false );
		expect( installed( { navigator: { standalone: true } } ) ).toBe( false );
	} );
} );
