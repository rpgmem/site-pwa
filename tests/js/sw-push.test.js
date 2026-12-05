import { describe, it, expect, beforeEach, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { ACTIONS_MAX, notification, target, picture, counted } = require( '../../assets/js/sw.js' );

const config = { origin: 'https://example.org', appPath: '/app/', name: 'Viva', icon: 'https://example.org/icon.png' };

describe( 'push messages in the worker (#117)', () => {
	it( 'opens only this site, and the app\'s home otherwise', () => {
		expect( target( '/app/s/calls/', config ) ).toBe( 'https://example.org/app/s/calls/' );
		expect( target( 'https://example.org/app/?p=4', config ) ).toBe( 'https://example.org/app/?p=4' );
		expect( target( 'https://evil.example.com/x', config ) ).toBe( 'https://example.org/app/' );
		expect( target( '', config ) ).toBe( 'https://example.org/app/' );
		expect( target( 'http://[bad', config ) ).toBe( 'https://example.org/app/' );
	} );

	it( 'shows the site\'s message, and the app\'s name for anything else', () => {
		const shown = notification( JSON.stringify( { title: 'New call', body: 'Open the app.', url: '/app/s/calls/', tag: 'call', icon: 'https://example.org/i.png' } ), config );
		expect( shown.title ).toBe( 'New call' );
		expect( shown.options ).toEqual( { body: 'Open the app.', icon: 'https://example.org/i.png', badge: config.icon, tag: 'call', data: { url: 'https://example.org/app/s/calls/' } } );

		const plain = notification( 'not json', config );
		expect( plain.title ).toBe( 'Viva' );
		expect( plain.options.body ).toBe( '' );
		expect( plain.options.icon ).toBe( config.icon );
		expect( plain.options.tag ).toBeUndefined();
		expect( notification( 'null', config ).title ).toBe( 'Viva' );
		expect( notification( '', config ).title ).toBe( 'Viva' );
	} );

	it( 'shows up to two buttons, each opening a place on this site (#245)', () => {
		const shown = notification( JSON.stringify( {
			title: 'Call',
			url: '/app/s/calls/',
			actions: [
				{ title: 'Confirm', url: '/app/s/calls/?confirm=1' },
				{ title: 'Elsewhere', url: 'https://evil.example.com/' },
				{ title: 'Agenda', url: 'https://example.org/app/s/agenda/' },
				{ title: 'Third', url: '/app/' },
			],
		} ), config );
		expect( ACTIONS_MAX ).toBe( 2 );
		expect( shown.options.actions ).toEqual( [ { action: 'a0', title: 'Confirm' } ] );
		expect( shown.options.data.actions ).toEqual( { a0: 'https://example.org/app/s/calls/?confirm=1' } );

		const none = notification( JSON.stringify( { title: 'x', actions: [ null, { title: 4, url: '/app/' }, { title: 'No url' } ] } ), config );
		expect( none.options.actions ).toBeUndefined();
		expect( none.options.data.actions ).toBeUndefined();
		expect( notification( JSON.stringify( { title: 'x', actions: 'nope' } ), config ).options.actions ).toBeUndefined();
	} );

	it( 'shows a picture from this site only (#153)', () => {
		expect( picture( '/wp-content/uploads/a.jpg', config ) ).toBe( 'https://example.org/wp-content/uploads/a.jpg' );
		expect( picture( 'https://example.org/a.jpg', config ) ).toBe( 'https://example.org/a.jpg' );
		expect( picture( 'https://cdn.example.com/a.jpg', config ) ).toBe( '' );
		expect( picture( '//evil.example.com/a.jpg', config ) ).toBe( '' );
		expect( picture( 'http://[bad', config ) ).toBe( '' );
		expect( picture( 4, config ) ).toBe( '' );
		expect( picture( '', config ) ).toBe( '' );

		expect( notification( JSON.stringify( { title: 'x', image: 'https://example.org/a.jpg' } ), config ).options.image ).toBe( 'https://example.org/a.jpg' );
		expect( notification( JSON.stringify( { title: 'x', image: 'https://evil.example.com/a.jpg' } ), config ).options ).not.toHaveProperty( 'image' );
		expect( notification( JSON.stringify( { title: 'x' } ), config ).options ).not.toHaveProperty( 'image' );
	} );

	it( 'carries the address a tap is counted at, on this site only (#142)', async () => {
		const open = 'https://example.org/wp-json/site-pwa/v1/push/opened?n=1';
		expect( notification( JSON.stringify( { title: 'x', open } ), config ).options.data.open ).toBe( open );
		expect( notification( JSON.stringify( { title: 'x', open: 'https://evil.example.com/o' } ), config ).options.data ).not.toHaveProperty( 'open' );

		const fetch = vi.fn( () => Promise.reject( new Error( 'offline' ) ) );
		globalThis.fetch = fetch;
		await expect( counted( open ) ).resolves.toBeUndefined();
		expect( fetch ).toHaveBeenCalledWith( open, { method: 'POST', credentials: 'omit', keepalive: true } );
		await counted( undefined );
		expect( fetch ).toHaveBeenCalledTimes( 1 );
	} );
} );

describe( 'the worker\'s push events', () => {
	let listeners;
	let scope;

	beforeEach( () => {
		listeners = {};
		scope = {
			SITE_PWA_CONFIG: { ...config, cachePrefix: 'site-pwa-', cache: 'site-pwa-x', offlineUrl: '', precache: [] },
			location: { origin: 'https://example.org' },
			addEventListener: ( type, fn ) => {
				listeners[ type ] = fn;
			},
			registration: { showNotification: vi.fn( () => Promise.resolve() ) },
			clients: { matchAll: vi.fn(), openWindow: vi.fn( () => Promise.resolve() ) },
		};
		globalThis.self = scope;
		delete require.cache[ require.resolve( '../../assets/js/sw.js' ) ];
		require( '../../assets/js/sw.js' );
	} );

	it( 'shows a push', async () => {
		let done;
		listeners.push( { data: { text: () => '{"title":"Hi","url":"/app/"}' }, waitUntil: ( p ) => ( done = p ) } );
		await done;
		expect( scope.registration.showNotification ).toHaveBeenCalledWith( 'Hi', expect.objectContaining( { data: { url: 'https://example.org/app/' } } ) );

		listeners.push( { data: null, waitUntil: ( p ) => ( done = p ) } );
		await done;
		expect( scope.registration.showNotification ).toHaveBeenLastCalledWith( 'Viva', expect.any( Object ) );
	} );

	it( 'a tap reuses an open app window, or opens one', async () => {
		const close = vi.fn();
		const navigate = vi.fn( () => Promise.resolve() );
		const client = { url: 'https://example.org/app/news/', focus: () => Promise.resolve( { navigate } ), navigate };
		scope.clients.matchAll = vi.fn( () => Promise.resolve( [ { url: 'https://example.org/blog/' }, client ] ) );
		let done;
		listeners.notificationclick( { notification: { close, data: { url: '/app/s/calls/' } }, waitUntil: ( p ) => ( done = p ) } );
		await done;
		expect( close ).toHaveBeenCalled();
		expect( navigate ).toHaveBeenCalledWith( 'https://example.org/app/s/calls/' );
		expect( scope.clients.openWindow ).not.toHaveBeenCalled();

		scope.clients.matchAll = vi.fn( () => Promise.resolve( [] ) );
		listeners.notificationclick( { notification: { close, data: null }, waitUntil: ( p ) => ( done = p ) } );
		await done;
		expect( scope.clients.openWindow ).toHaveBeenCalledWith( 'https://example.org/app/' );
	} );

	it( 'a tap on a button opens its own place, anywhere else the message\'s (#245)', async () => {
		scope.clients.matchAll = vi.fn( () => Promise.resolve( [] ) );
		const data = { url: '/app/s/calls/', actions: { a0: 'https://example.org/app/s/calls/?confirm=1' } };
		let done;
		listeners.notificationclick( { action: 'a0', notification: { close: vi.fn(), data }, waitUntil: ( p ) => ( done = p ) } );
		await done;
		expect( scope.clients.openWindow ).toHaveBeenLastCalledWith( 'https://example.org/app/s/calls/?confirm=1' );

		listeners.notificationclick( { action: '', notification: { close: vi.fn(), data }, waitUntil: ( p ) => ( done = p ) } );
		await done;
		expect( scope.clients.openWindow ).toHaveBeenLastCalledWith( 'https://example.org/app/s/calls/' );

		listeners.notificationclick( { action: 'a1', notification: { close: vi.fn(), data }, waitUntil: ( p ) => ( done = p ) } );
		await done;
		expect( scope.clients.openWindow ).toHaveBeenLastCalledWith( 'https://example.org/app/s/calls/' );
	} );

	it( 'a tap on a counted message reports it', async () => {
		const fetch = vi.fn( () => Promise.resolve( {} ) );
		globalThis.fetch = fetch;
		scope.clients.matchAll = vi.fn( () => Promise.resolve( [] ) );
		let done;
		listeners.notificationclick( { notification: { close: vi.fn(), data: { url: '/app/', open: 'https://example.org/o' } }, waitUntil: ( p ) => ( done = p ) } );
		await done;
		expect( fetch ).toHaveBeenCalledWith( 'https://example.org/o', expect.objectContaining( { method: 'POST' } ) );
	} );
} );
