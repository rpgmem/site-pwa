import { describe, it, expect, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { subscribe, plain } = require( '../../assets/js/push-to.js' );

const CONFIG = { key: 'BAEC', sw: 'https://x.test/app/sw.js', scope: '/' };
const JSON_SUB = { endpoint: 'https://fcm.googleapis.com/fcm/send/fake', keys: { p256dh: 'BB', auth: 'AA' } };

function browser( { permission = 'granted', existing = null, fails = false } = {} ) {
	const made = { toJSON: () => JSON_SUB };
	const pushManager = {
		getSubscription: vi.fn( () => Promise.resolve( existing ) ),
		subscribe: vi.fn( () => ( fails ? Promise.reject( new Error( 'no' ) ) : Promise.resolve( made ) ) ),
	};
	const registration = { pushManager };
	const register = vi.fn( () => Promise.resolve( registration ) );
	const win = {
		PushManager: function () {},
		Notification: { requestPermission: vi.fn( () => Promise.resolve( permission ) ) },
		navigator: { serviceWorker: { register, ready: Promise.resolve( registration ) } },
	};
	return { win, register, pushManager };
}

describe( 'SitePwa.push.subscribe() (#375)', () => {
	it( 'registers the app worker at its scope and resolves to the plain subscription', async () => {
		const { win, register, pushManager } = browser();
		await expect( subscribe( win, CONFIG ) ).resolves.toEqual( { endpoint: JSON_SUB.endpoint, p256dh: 'BB', auth: 'AA' } );
		expect( register ).toHaveBeenCalledWith( CONFIG.sw, { scope: '/' } );
		expect( pushManager.subscribe.mock.calls[ 0 ][ 0 ].userVisibleOnly ).toBe( true );
		expect( pushManager.subscribe.mock.calls[ 0 ][ 0 ].applicationServerKey ).toBeInstanceOf( Uint8Array );
	} );

	it( 'reuses a subscription this browser already has', async () => {
		const { win, pushManager } = browser( { existing: { toJSON: () => JSON_SUB } } );
		await expect( subscribe( win, CONFIG ) ).resolves.toEqual( { endpoint: JSON_SUB.endpoint, p256dh: 'BB', auth: 'AA' } );
		expect( pushManager.subscribe ).not.toHaveBeenCalled();
	} );

	it( 'resolves to null when permission is refused, without registering', async () => {
		const { win, register } = browser( { permission: 'denied' } );
		await expect( subscribe( win, CONFIG ) ).resolves.toBeNull();
		expect( register ).not.toHaveBeenCalled();
	} );

	it( 'resolves to null where push is missing, the channel is off or subscribing fails', async () => {
		const missing = browser().win;
		delete missing.PushManager;
		await expect( subscribe( missing, CONFIG ) ).resolves.toBeNull();
		await expect( subscribe( browser().win, undefined ) ).resolves.toBeNull();
		await expect( subscribe( browser( { fails: true } ).win, CONFIG ) ).resolves.toBeNull();
	} );

	it( 'keeps only a subscription with both keys', () => {
		expect( plain( null ) ).toBeNull();
		expect( plain( { toJSON: () => ( { endpoint: 'x', keys: { p256dh: 'BB' } } ) } ) ).toBeNull();
	} );
} );
