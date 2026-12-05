/**
 * @vitest-environment jsdom
 */
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const { LOCATE_KEY, LOCATE_TIMEOUT, LOCATE_TIMEOUT_MAX, create } = require( '../../assets/js/device.js' );

/** The frame's explanation and notice, as templates/frame.php prints them. */
function frame() {
	document.body.innerHTML = '<p data-site-pwa-toast data-location-denied="blocked" data-location-off="off" data-location-failed="not found" hidden></p>'
		+ '<button id="before">screen</button>'
		+ '<div data-site-pwa-locate data-reason="default reason" hidden>'
		+ '<p data-locate-reason></p>'
		+ '<button data-locate-cancel>Not now</button><button data-locate-continue>Continue</button>'
		+ '</div>';
	return document.querySelector( '[data-site-pwa-locate]' );
}

const toast = () => document.querySelector( '[data-site-pwa-toast]' );

/** A position at the given point. */
const at = ( latitude, longitude ) => ( { coords: { latitude, longitude, accuracy: 12 }, timestamp: 1700000000000 } );

/**
 * A navigator whose permission is `state` and whose position answers with
 * `answer( success, error, options )`.
 */
function phone( state, answer ) {
	const getCurrentPosition = vi.fn( answer );
	return {
		geolocation: { getCurrentPosition },
		permissions: state ? { query: vi.fn( () => Promise.resolve( { state } ) ) } : undefined,
	};
}

const storage = ( value ) => ( { getItem: ( k ) => ( LOCATE_KEY === k ? value : null ) } );

/** Let the promise chain reach the dialog. */
const settle = () => new Promise( ( r ) => setTimeout( r, 0 ) );

describe( 'locate (#233)', () => {
	beforeEach( () => {
		frame();
	} );

	it( 'is supported only where the browser has geolocation', () => {
		expect( create( { navigator: phone( null, () => {} ), document } ).supports( 'locate' ) ).toBe( true );
		expect( create( { navigator: {}, document } ).supports( 'locate' ) ).toBe( false );
	} );

	it( 'answers the position without a word once the browser granted it, with bounded options', async () => {
		const nav = phone( 'granted', ( ok ) => ok( at( -23.5, -46.6 ) ) );
		const device = create( { navigator: nav, document } );
		const result = await device.locate( { accuracy: 'high', timeout: 999999, maxAge: -5 } );
		expect( result ).toEqual( { ok: true, value: { latitude: -23.5, longitude: -46.6, accuracy: 12, at: 1700000000000 } } );
		expect( nav.geolocation.getCurrentPosition.mock.calls[ 0 ][ 2 ] ).toEqual( { enableHighAccuracy: true, timeout: LOCATE_TIMEOUT_MAX, maximumAge: 60000 } );
		expect( document.querySelector( '[data-site-pwa-locate]' ).hidden ).toBe( true );

		await device.locate();
		expect( nav.geolocation.getCurrentPosition.mock.calls[ 1 ][ 2 ] ).toEqual( { enableHighAccuracy: false, timeout: LOCATE_TIMEOUT, maximumAge: 60000 } );
	} );

	it( 'explains first while the browser has yet to ask, then asks on Continue', async () => {
		const nav = phone( 'prompt', ( ok ) => ok( at( 1, 2 ) ) );
		const device = create( { navigator: nav, document } );
		document.getElementById( 'before' ).focus();
		const pending = device.locate( { reason: 'To check you in at the school.' } );
		await settle();
		const box = document.querySelector( '[data-site-pwa-locate]' );
		expect( box.hidden ).toBe( false );
		expect( box.querySelector( '[data-locate-reason]' ).textContent ).toBe( 'To check you in at the school.' );
		expect( device.isBusy() ).toBe( true );
		expect( document.activeElement ).toBe( box.querySelector( '[data-locate-continue]' ) );
		expect( nav.geolocation.getCurrentPosition ).not.toHaveBeenCalled();

		box.querySelector( '[data-locate-continue]' ).click();
		expect( ( await pending ).value.latitude ).toBe( 1 );
		expect( box.hidden ).toBe( true );
		expect( device.isBusy() ).toBe( false );
		expect( document.activeElement.id ).toBe( 'before' );
	} );

	it( 'explains with the default reason where the browser cannot say its permission', async () => {
		const nav = phone( null, ( ok ) => ok( at( 1, 2 ) ) );
		const device = create( { navigator: nav, document } );
		const pending = device.locate();
		await settle();
		const box = document.querySelector( '[data-site-pwa-locate]' );
		expect( box.querySelector( '[data-locate-reason]' ).textContent ).toBe( 'default reason' );
		box.querySelector( '[data-locate-continue]' ).click();
		expect( ( await pending ).ok ).toBe( true );
	} );

	it( 'answers cancelled on Not now, Escape or hide, without asking the browser', async () => {
		const nav = phone( 'prompt', ( ok ) => ok( at( 1, 2 ) ) );
		const device = create( { navigator: nav, document } );
		const box = document.querySelector( '[data-site-pwa-locate]' );

		let pending = device.locate();
		await settle();
		box.querySelector( '[data-locate-cancel]' ).click();
		expect( await pending ).toEqual( { ok: false, error: 'cancelled' } );

		pending = device.locate();
		await settle();
		document.dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) );
		expect( await pending ).toEqual( { ok: false, error: 'cancelled' } );

		pending = device.locate();
		await settle();
		Object.defineProperty( document, 'visibilityState', { value: 'hidden', configurable: true } );
		document.dispatchEvent( new Event( 'visibilitychange' ) );
		expect( await pending ).toEqual( { ok: false, error: 'cancelled' } );
		Object.defineProperty( document, 'visibilityState', { value: 'visible', configurable: true } );

		expect( nav.geolocation.getCurrentPosition ).not.toHaveBeenCalled();
		expect( box.hidden ).toBe( true );
		expect( toast().hidden ).toBe( true );
	} );

	it( 'answers denied with its notice when the site is blocked, or the person refuses the browser', async () => {
		const blocked = phone( 'denied', ( ok ) => ok( at( 1, 2 ) ) );
		expect( await create( { navigator: blocked, document } ).locate() ).toEqual( { ok: false, error: 'denied' } );
		expect( blocked.geolocation.getCurrentPosition ).not.toHaveBeenCalled();
		expect( toast().textContent ).toBe( 'blocked' );

		frame();
		const refused = phone( 'granted', ( ok, err ) => err( { code: 1 } ) );
		expect( await create( { navigator: refused, document } ).locate() ).toEqual( { ok: false, error: 'denied' } );
		expect( toast().textContent ).toBe( 'blocked' );
	} );

	it( 'answers denied without asking when Location is off on this device', async () => {
		const nav = phone( 'granted', ( ok ) => ok( at( 1, 2 ) ) );
		const device = create( { navigator: nav, document, storage: storage( '0' ) } );
		expect( await device.locate() ).toEqual( { ok: false, error: 'denied' } );
		expect( nav.geolocation.getCurrentPosition ).not.toHaveBeenCalled();
		expect( toast().textContent ).toBe( 'off' );
	} );

	it( 'answers failed on a timeout or no position, and leaves the message to a caller that asks', async () => {
		const slow = phone( 'granted', ( ok, err ) => err( { code: 3 } ) );
		expect( await create( { navigator: slow, document } ).locate() ).toEqual( { ok: false, error: 'failed' } );
		expect( toast().textContent ).toBe( 'not found' );

		frame();
		const empty = phone( 'granted', ( ok ) => ok( { coords: { latitude: NaN, longitude: 1 } } ) );
		expect( await create( { navigator: empty, document } ).locate( { notice: false } ) ).toEqual( { ok: false, error: 'failed' } );
		expect( toast().hidden ).toBe( true );
	} );

	it( 'refuses a second call while one is open, and takes the next once it ends', async () => {
		let answer;
		const nav = phone( 'granted', ( ok ) => {
			answer = ok;
		} );
		const device = create( { navigator: nav, document } );
		const first = device.locate();
		await settle();
		expect( await device.locate() ).toEqual( { ok: false, error: 'failed' } );
		answer( at( 3, 4 ) );
		expect( ( await first ).ok ).toBe( true );
		const next = device.locate();
		await settle();
		answer( at( 5, 6 ) );
		expect( ( await next ).value.latitude ).toBe( 5 );
	} );

	it( 'goes straight to the browser on a page without the explanation, and survives a permission query that throws', async () => {
		document.body.innerHTML = '';
		const nav = phone( 'prompt', ( ok ) => ok( at( 7, 8 ) ) );
		nav.permissions.query = () => {
			throw new Error( 'no such permission' );
		};
		expect( ( await create( { navigator: nav, document } ).locate() ).value.latitude ).toBe( 7 );
	} );
} );
