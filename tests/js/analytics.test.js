import { describe, it, expect, beforeEach, vi } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { start, initSwitch, consent, location, agreed } = require( '../../assets/js/analytics.js' );

const KEY = 'site-pwa-stats';

function memory( initial = {} ) {
	const data = new Map( Object.entries( initial ) );
	return {
		data,
		getItem: ( k ) => ( data.has( k ) ? data.get( k ) : null ),
		setItem: ( k, v ) => data.set( k, String( v ) ),
		removeItem: ( k ) => data.delete( k ),
	};
}

function fakeWindow( href, standalone = false ) {
	return {
		location: { href },
		navigator: { standalone },
		matchMedia: () => ( { matches: false } ),
	};
}

function calls( win ) {
	return win.dataLayer.map( ( args ) => Array.from( args ) );
}

describe( 'analytics.js (#216)', () => {
	beforeEach( () => {
		document.head.innerHTML = '';
		document.body.innerHTML = '';
	} );

	it( 'never grants advertising, and analytics only on agreement', () => {
		expect( consent( false ) ).toEqual( { analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' } );
		expect( consent( true ).analytics_storage ).toBe( 'granted' );
		expect( consent( true ).ad_storage ).toBe( 'denied' );
	} );

	it( 'reads agreement as "1" only, and as none when storage fails', () => {
		expect( agreed( memory( { [ KEY ]: '1' } ), KEY ) ).toBe( true );
		expect( agreed( memory( { [ KEY ]: 'yes' } ), KEY ) ).toBe( false );
		expect( agreed( null, KEY ) ).toBe( false );
		expect( agreed( { getItem() {
			throw new Error( 'blocked' );
		} }, KEY ) ).toBe( false );
	} );

	it( 'keeps the app path and a numeric p, and drops every other argument', () => {
		expect( location( { href: 'https://site.test/app/news/?pg=2&utm_source=x' } ) ).toBe( 'https://site.test/app/news/' );
		expect( location( { href: 'https://site.test/app/?p=42&email=a@b.test' } ) ).toBe( 'https://site.test/app/?p=42' );
		expect( location( { href: 'https://site.test/app/?p=abc' } ) ).toBe( 'https://site.test/app/' );
	} );

	it( 'sets the consent default before config, then asks for gtag.js', () => {
		const win = fakeWindow( 'https://site.test/app/?p=7&token=secret', true );
		expect( start( { win, doc: document, id: 'G-ABC123', key: KEY, storage: memory() } ) ).toBe( true );

		const sent = calls( win );
		expect( sent[ 0 ] ).toEqual( [ 'consent', 'default', consent( false ) ] );
		expect( sent[ 1 ][ 0 ] ).toBe( 'js' );
		expect( sent[ 2 ] ).toEqual( [ 'config', 'G-ABC123', { page_location: 'https://site.test/app/?p=7', app_display_mode: 'standalone' } ] );

		const script = document.head.querySelector( 'script' );
		expect( script.src ).toBe( 'https://www.googletagmanager.com/gtag/js?id=G-ABC123' );
		expect( script.async ).toBe( true );
	} );

	it( 'starts granted on a device that agreed, and says browser outside the installed app', () => {
		const win = fakeWindow( 'https://site.test/app/' );
		start( { win, doc: document, id: 'G-ABC123', key: KEY, storage: memory( { [ KEY ]: '1' } ) } );
		const sent = calls( win );
		expect( sent[ 0 ][ 2 ].analytics_storage ).toBe( 'granted' );
		expect( sent[ 2 ][ 2 ].app_display_mode ).toBe( 'browser' );
	} );

	it( 'does nothing without an ID in GA4 shape', () => {
		const win = fakeWindow( 'https://site.test/app/' );
		expect( start( { win, doc: document, id: 'UA-1-1', key: KEY, storage: memory() } ) ).toBe( false );
		expect( start( { win, doc: document, id: null, key: KEY, storage: memory() } ) ).toBe( false );
		expect( win.dataLayer ).toBeUndefined();
		expect( document.head.querySelector( 'script' ) ).toBeNull();
	} );

	it( 'the switch keeps the choice on this device and updates consent at once', () => {
		document.body.innerHTML = '<input type="checkbox" role="switch" data-site-pwa-stats-switch>';
		const input = document.querySelector( 'input' );
		const storage = memory();
		const gtag = vi.fn();
		initSwitch( input, storage, KEY, gtag );
		expect( input.checked ).toBe( false );

		input.checked = true;
		input.dispatchEvent( new Event( 'change' ) );
		expect( storage.getItem( KEY ) ).toBe( '1' );
		expect( gtag ).toHaveBeenLastCalledWith( 'consent', 'update', consent( true ) );

		input.checked = false;
		input.dispatchEvent( new Event( 'change' ) );
		expect( storage.getItem( KEY ) ).toBeNull();
		expect( gtag ).toHaveBeenLastCalledWith( 'consent', 'update', consent( false ) );

		initSwitch( input, memory( { [ KEY ]: '1' } ), KEY, gtag );
		expect( input.checked ).toBe( true );
	} );

	it( 'turns the switch back off and grants nothing when storage refuses', () => {
		document.body.innerHTML = '<input type="checkbox" role="switch" data-site-pwa-stats-switch>';
		const input = document.querySelector( 'input' );
		const gtag = vi.fn();
		initSwitch( input, null, KEY, gtag );
		input.checked = true;
		input.dispatchEvent( new Event( 'change' ) );
		expect( input.checked ).toBe( false );
		expect( gtag ).toHaveBeenLastCalledWith( 'consent', 'update', consent( false ) );
		expect( () => initSwitch( null, null, KEY, gtag ) ).not.toThrow();
	} );
} );
