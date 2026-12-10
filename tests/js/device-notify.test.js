import { describe, it, expect, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { NOTIFY_KEY, NOTIFY_TITLE_MAX, NOTIFY_BODY_MAX, create } = require( '../../assets/js/device.js' );

/** Storage holding `value` under the switch's key, or nothing. */
const storage = ( value ) => ( { getItem: ( k ) => ( NOTIFY_KEY === k ? value : null ) } );

/** A Notification constructor with a permission, recording what it shows. */
function notification( permission, answer = permission ) {
	const shown = [];
	function Note( title, options ) {
		this.title = title;
		this.options = options;
		this.close = vi.fn();
		shown.push( this );
	}
	Note.permission = permission;
	Note.requestPermission = vi.fn( () => Promise.resolve( answer ) );
	Note.shown = shown;
	return Note;
}

/** A window on https://example.org. */
function windowAt() {
	return {
		location: { href: 'https://example.org/app/s/console/', origin: 'https://example.org', assign: vi.fn() },
		focus: vi.fn(),
	};
}

/** A service worker container whose registration shows notifications. */
function workers( registration ) {
	return { getRegistration: vi.fn( () => Promise.resolve( registration ) ) };
}

describe( 'notify (#261)', () => {
	it( 'is supported only where the browser has notifications', () => {
		expect( create( { Notification: notification( 'default' ) } ).supports( 'notify' ) ).toBe( true );
		expect( create( { navigator: {} } ).supports( 'notify' ) ).toBe( false );
	} );

	it( 'shows through the service worker, cut and plain, with a same-site address', async () => {
		const registration = { showNotification: vi.fn( () => Promise.resolve() ) };
		const Note = notification( 'granted' );
		const device = create( { Notification: Note, navigator: { serviceWorker: workers( registration ) }, window: windowAt(), storage: storage( null ) } );
		const long = 'x'.repeat( 300 );
		const result = await device.notify( { title: '<b>New</b>   ticket ' + long, body: long, tag: 'queue-1', url: '/app/s/console/' } );
		expect( result ).toEqual( { ok: true, value: null } );
		const [ title, options ] = registration.showNotification.mock.calls[ 0 ];
		expect( title.startsWith( 'New ticket x' ) ).toBe( true );
		expect( title.length ).toBe( NOTIFY_TITLE_MAX );
		expect( options.body.length ).toBe( NOTIFY_BODY_MAX );
		expect( options.tag ).toBe( 'queue-1' );
		expect( options.data ).toEqual( { url: 'https://example.org/app/s/console/' } );
		expect( Note.shown ).toHaveLength( 0 );
		expect( Note.requestPermission ).not.toHaveBeenCalled();
	} );

	it( 'leaves no tag behind when tags are nested', async () => {
		const registration = { showNotification: vi.fn( () => Promise.resolve() ) };
		const device = create( { Notification: notification( 'granted' ), navigator: { serviceWorker: workers( registration ) }, window: windowAt(), storage: storage( null ) } );
		await device.notify( { title: '<<b>script>alert(1)<</b>/script>', body: 'a <<i>img src=x>b' } );
		const [ title, options ] = registration.showNotification.mock.calls[ 0 ];
		expect( title ).toBe( 'script>alert(1)/script>' );
		expect( options.body ).toBe( 'a img src=x>b' );
	} );

	it( 'drops an address on another site', async () => {
		const registration = { showNotification: vi.fn( () => Promise.resolve() ) };
		const device = create( { Notification: notification( 'granted' ), navigator: { serviceWorker: workers( registration ) }, window: windowAt() } );
		await device.notify( { title: 'Hi', url: 'https://evil.example/x' } );
		await device.notify( { title: 'Hi', url: 'javascript:alert(1)' } );
		expect( registration.showNotification.mock.calls[ 0 ][ 1 ].data ).toEqual( {} );
		expect( registration.showNotification.mock.calls[ 1 ][ 1 ].data ).toEqual( {} );
		expect( registration.showNotification.mock.calls[ 0 ][ 1 ] ).not.toHaveProperty( 'tag' );
	} );

	it( 'falls back to a page notification whose click opens the address', async () => {
		const Note = notification( 'granted' );
		const win = windowAt();
		const device = create( { Notification: Note, navigator: { serviceWorker: workers( undefined ) }, window: win } );
		expect( await device.notify( { title: 'New ticket', url: '/app/' } ) ).toEqual( { ok: true, value: null } );
		expect( Note.shown ).toHaveLength( 1 );
		Note.shown[ 0 ].onclick();
		expect( Note.shown[ 0 ].close ).toHaveBeenCalled();
		expect( win.focus ).toHaveBeenCalled();
		expect( win.location.assign ).toHaveBeenCalledWith( 'https://example.org/app/' );

		const plain = create( { Notification: Note, navigator: {}, window: win } );
		expect( await plain.notify( { title: 'No worker' } ) ).toEqual( { ok: true, value: null } );
		Note.shown[ 1 ].onclick();
		expect( win.location.assign ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'asks the browser once when it has not been asked, and answers its refusal', async () => {
		const granting = notification( 'default', 'granted' );
		const device = create( { Notification: granting, window: windowAt() } );
		expect( ( await device.notify( { title: 'Hi' } ) ).ok ).toBe( true );
		expect( granting.requestPermission ).toHaveBeenCalledTimes( 1 );

		const refusing = notification( 'default', 'denied' );
		expect( await create( { Notification: refusing } ).notify( { title: 'Hi' } ) ).toEqual( { ok: false, error: 'denied' } );

		const blocked = notification( 'denied' );
		expect( await create( { Notification: blocked } ).notify( { title: 'Hi' } ) ).toEqual( { ok: false, error: 'denied' } );
		expect( blocked.requestPermission ).not.toHaveBeenCalled();
	} );

	it( 'asks only inside a tap, where the browser tells (#295)', async () => {
		const idle = notification( 'default', 'granted' );
		const away = create( { Notification: idle, navigator: { userActivation: { isActive: false, hasBeenActive: true } } } );
		expect( await away.notify( { title: 'Hi' } ) ).toEqual( { ok: false, error: 'denied' } );
		expect( idle.requestPermission ).not.toHaveBeenCalled();

		const tapped = notification( 'default', 'granted' );
		const inTap = create( { Notification: tapped, window: windowAt(), navigator: { userActivation: { isActive: true, hasBeenActive: true } } } );
		expect( ( await inTap.notify( { title: 'Hi' } ) ).ok ).toBe( true );
		expect( tapped.requestPermission ).toHaveBeenCalledTimes( 1 );

		const granted = notification( 'granted' );
		const later = create( { Notification: granted, window: windowAt(), navigator: { userActivation: { isActive: false, hasBeenActive: true } } } );
		expect( ( await later.notify( { title: 'Hi' } ) ).ok ).toBe( true );
	} );

	it( 'answers denied without asking when the person turned it off', async () => {
		const Note = notification( 'default', 'granted' );
		const device = create( { Notification: Note, storage: storage( '0' ) } );
		expect( await device.notify( { title: 'Hi' } ) ).toEqual( { ok: false, error: 'denied' } );
		expect( Note.requestPermission ).not.toHaveBeenCalled();
	} );

	it( 'fails without a title, and is unsupported without notifications', async () => {
		const device = create( { Notification: notification( 'granted' ) } );
		expect( await device.notify( { title: '  <i></i> ' } ) ).toEqual( { ok: false, error: 'failed' } );
		expect( await device.notify() ).toEqual( { ok: false, error: 'failed' } );
		expect( await create( {} ).notify( { title: 'Hi' } ) ).toEqual( { ok: false, error: 'unsupported' } );
	} );

	it( 'falls back to a page notification when the worker lookup fails', async () => {
		const Note = notification( 'granted' );
		const device = create( { Notification: Note, navigator: { serviceWorker: { getRegistration: () => Promise.reject( new Error( 'no' ) ) } } } );
		expect( ( await device.notify( { title: 'Hi' } ) ).ok ).toBe( true );
		expect( Note.shown ).toHaveLength( 1 );
	} );
} );
