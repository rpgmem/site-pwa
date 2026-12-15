import { describe, it, expect, beforeEach, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { init, bytes, ios } = require( '../../assets/js/push.js' );

const ANDROID = 'Mozilla/5.0 (Linux; Android 14) Chrome/131 Mobile';
const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X)';

function card() {
	document.body.innerHTML = `
		<div data-site-pwa-push data-key="BAEC" data-rest="https://x.test/wp-json/site-pwa/v1/push/" data-nonce="fake-nonce"
			data-sent-none="none" data-sent-one="one" data-sent-many="%d sent" data-failed="failed" data-saved="saved">
			<p data-push-state="wait"></p>
			<p data-push-state="unsupported" hidden></p>
			<p data-push-state="install" hidden></p>
			<p data-push-state="denied" hidden></p>
			<div data-push-state="off" hidden><button data-push-on></button></div>
			<div data-push-state="on" hidden><button data-push-test></button><button data-push-off></button></div>
			<label data-push-type-row hidden><input type="checkbox" data-push-type="calls" checked></label>
			<p data-push-status></p>
		</div>`;
	return document.querySelector( '[data-site-pwa-push]' );
}

const shown = ( root ) => root.querySelector( '[data-push-state]:not([hidden])' ).getAttribute( 'data-push-state' );
const flush = () => new Promise( ( resolve ) => setTimeout( resolve, 0 ) );

function browser( { subscription = null, permission = 'default', answer = 'granted', agent = ANDROID, standalone = false } = {} ) {
	const json = { endpoint: 'https://fcm.googleapis.com/fcm/send/fake', keys: { p256dh: 'BB', auth: 'AA' } };
	const made = { endpoint: json.endpoint, toJSON: () => json, unsubscribe: vi.fn( () => Promise.resolve( true ) ) };
	const pushManager = {
		getSubscription: vi.fn( () => Promise.resolve( subscription ? made : null ) ),
		subscribe: vi.fn( () => Promise.resolve( made ) ),
	};
	const fetch = vi.fn( ( url ) => Promise.resolve( { ok: true, json: () => Promise.resolve( url.endsWith( 'test' ) ? { sent: 2 } : {} ) } ) );
	return {
		made,
		pushManager,
		fetch,
		win: {
			navigator: { userAgent: agent, maxTouchPoints: 5, standalone, serviceWorker: { ready: Promise.resolve( { pushManager } ) } },
			PushManager: function () {},
			Notification: { permission, requestPermission: vi.fn( () => Promise.resolve( answer ) ) },
			SitePwa: { installed: () => standalone },
			fetch,
		},
	};
}

describe( 'push.js', () => {
	beforeEach( () => {
		document.body.innerHTML = '';
	} );

	it( 'decodes the server key', () => {
		expect( Array.from( bytes( 'AQID' ) ) ).toEqual( [ 1, 2, 3 ] );
		expect( Array.from( bytes( '-_8' ) ) ).toEqual( [ 251, 255 ] );
		expect( ios( { userAgent: IPHONE } ) ).toBe( true );
		expect( ios( { userAgent: 'Macintosh', maxTouchPoints: 5 } ) ).toBe( true );
		expect( ios( { userAgent: ANDROID } ) ).toBe( false );
	} );

	it( 'asks for the install on an iPhone outside the app, and says when it cannot', async () => {
		const root = card();
		expect( await init( root, browser( { agent: IPHONE } ).win ) ).toBe( 'install' );
		expect( await init( card(), { ...browser().win, PushManager: undefined } ) ).toBe( 'unsupported' );
		expect( await init( card(), browser( { permission: 'denied' } ).win ) ).toBe( 'denied' );
		const broken = browser();
		broken.win.navigator.serviceWorker = { ready: Promise.reject( new Error( 'no worker' ) ) };
		expect( await init( card(), broken.win ) ).toBe( 'unsupported' );
	} );

	it( 'turns notifications on with the browser\'s permission and tells the site', async () => {
		const root = card();
		const env = browser();
		expect( await init( root, env.win ) ).toBe( 'off' );
		expect( root.querySelector( '[data-push-type-row]' ).hidden ).toBe( true );

		root.querySelector( '[data-push-on]' ).click();
		await flush();
		await flush();
		expect( env.pushManager.subscribe ).toHaveBeenCalledWith( { userVisibleOnly: true, applicationServerKey: expect.any( Uint8Array ) } );
		const [ url, request ] = env.fetch.mock.calls[ 0 ];
		expect( url ).toBe( 'https://x.test/wp-json/site-pwa/v1/push/subscription' );
		expect( request.method ).toBe( 'POST' );
		expect( request.headers[ 'X-WP-Nonce' ] ).toBe( 'fake-nonce' );
		expect( JSON.parse( request.body ).endpoint ).toContain( 'fcm.googleapis.com' );
		expect( shown( root ) ).toBe( 'on' );
		expect( root.querySelector( '[data-push-type-row]' ).hidden ).toBe( false );
	} );

	it( 'stays off when the person says no', async () => {
		const root = card();
		await init( root, browser( { answer: 'denied' } ).win );
		root.querySelector( '[data-push-on]' ).click();
		await flush();
		expect( shown( root ) ).toBe( 'denied' );

		const later = card();
		await init( later, browser( { answer: 'default' } ).win );
		later.querySelector( '[data-push-on]' ).click();
		await flush();
		expect( shown( later ) ).toBe( 'off' );
	} );

	it( 'shows a subscription as on when the site cannot take it back on a visit', async () => {
		const root = card();
		const env = browser( { subscription: true } );
		env.fetch.mockImplementation( () => Promise.reject( new TypeError( 'Failed to fetch' ) ) );
		expect( await init( root, env.win ) ).toBe( 'on' );
		await flush();
		expect( shown( root ) ).toBe( 'on' );
	} );

	it( 'syncs an existing subscription, tests, saves a kind and turns off', async () => {
		const root = card();
		const env = browser( { subscription: true } );
		expect( await init( root, env.win ) ).toBe( 'on' );
		expect( env.fetch ).toHaveBeenCalledTimes( 1 );

		root.querySelector( '[data-push-test]' ).click();
		await flush();
		await flush();
		expect( root.querySelector( '[data-push-status]' ).textContent ).toBe( '2 sent' );

		const kind = root.querySelector( '[data-push-type]' );
		kind.checked = false;
		kind.dispatchEvent( new Event( 'change' ) );
		await flush();
		await flush();
		expect( JSON.parse( env.fetch.mock.calls.at( -1 )[ 1 ].body ) ).toEqual( { type: 'calls', on: false } );
		expect( root.querySelector( '[data-push-status]' ).textContent ).toBe( 'saved' );

		root.querySelector( '[data-push-off]' ).click();
		await flush();
		await flush();
		await flush();
		expect( env.made.unsubscribe ).toHaveBeenCalled();
		expect( env.fetch.mock.calls.at( -1 )[ 1 ].method ).toBe( 'DELETE' );
		expect( shown( root ) ).toBe( 'off' );
	} );

	it( 'says when the site refuses, and puts a kind back', async () => {
		const root = card();
		const env = browser( { subscription: true } );
		await init( root, env.win );
		env.fetch.mockImplementation( () => Promise.resolve( { ok: false, status: 403 } ) );

		const kind = root.querySelector( '[data-push-type]' );
		kind.checked = false;
		kind.dispatchEvent( new Event( 'change' ) );
		await flush();
		await flush();
		expect( kind.checked ).toBe( true );
		expect( root.querySelector( '[data-push-status]' ).textContent ).toBe( 'failed' );

		root.querySelector( '[data-push-test]' ).click();
		await flush();
		await flush();
		expect( root.querySelector( '[data-push-status]' ).textContent ).toBe( 'failed' );

		env.fetch.mockImplementation( ( url ) => Promise.resolve( { ok: true, json: () => Promise.resolve( url.endsWith( 'test' ) ? { sent: 0 } : {} ) } ) );
		root.querySelector( '[data-push-test]' ).click();
		await flush();
		await flush();
		expect( root.querySelector( '[data-push-status]' ).textContent ).toBe( 'none' );
		env.fetch.mockImplementation( () => Promise.resolve( { ok: true, json: () => Promise.resolve( { sent: 1 } ) } ) );
		root.querySelector( '[data-push-test]' ).click();
		await flush();
		await flush();
		expect( root.querySelector( '[data-push-status]' ).textContent ).toBe( 'one' );
	} );

	it( 'says when turning on or off fails, and turns off a device that holds nothing', async () => {
		const root = card();
		const env = browser();
		await init( root, env.win );
		env.pushManager.subscribe.mockImplementation( () => Promise.reject( new Error( 'refused' ) ) );
		root.querySelector( '[data-push-on]' ).click();
		await flush();
		await flush();
		expect( root.querySelector( '[data-push-status]' ).textContent ).toBe( 'failed' );
		expect( shown( root ) ).toBe( 'off' );

		root.querySelector( '[data-push-status]' ).textContent = '';
		root.querySelector( '[data-push-off]' ).click();
		await flush();
		await flush();
		expect( shown( root ) ).toBe( 'off' );
		expect( env.fetch ).not.toHaveBeenCalled();
		expect( root.querySelector( '[data-push-status]' ).textContent ).not.toBe( 'failed' );

		const held = card();
		const subscribed = browser( { subscription: true } );
		await init( held, subscribed.win );
		subscribed.made.unsubscribe.mockImplementation( () => Promise.reject( new Error( 'gone' ) ) );
		held.querySelector( '[data-push-off]' ).click();
		await flush();
		await flush();
		expect( held.querySelector( '[data-push-status]' ).textContent ).toBe( 'failed' );
		expect( shown( held ) ).toBe( 'on' );
	} );
} );
